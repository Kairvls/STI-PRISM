<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Support\ProcurementPortal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ItemController extends Controller
{
    public function store(Request $request)
    {
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.item_name' => ['required', 'string', 'max:255'],
            'items.*.item_category_id' => ['nullable', 'integer'],
            'items.*.item_status' => ['required', 'in:Active,Inactive'],
        ]);

        $rows = collect($validated['items'])
            ->map(fn ($row) => [
                'name' => self::normalizeName($row['item_name'] ?? ''),
                'category_id' => ! empty($row['item_category_id']) ? (int) $row['item_category_id'] : null,
                'status' => $row['item_status'],
            ])
            ->filter(fn ($row) => $row['name'] !== '')
            ->values();

        $keys = $rows->map(fn ($row) => mb_strtolower($row['name']));
        if ($keys->count() !== $keys->unique()->count()) {
            throw ValidationException::withMessages([
                'items' => 'Duplicate item names in this form. Each name must be unique.',
            ]);
        }

        $existing = self::findByNames($keys->all())->pluck('item_name');
        if ($existing->isNotEmpty()) {
            throw ValidationException::withMessages([
                'items' => 'These items already exist: '.$existing->implode(', '),
            ]);
        }

        $now = now();
        $hasCatCol = \Illuminate\Support\Facades\Schema::hasColumn('items_table', 'item_category_id');
        DB::transaction(function () use ($rows, $now, $hasCatCol) {
            foreach ($rows as $row) {
                $payload = [
                    'item_name' => $row['name'],
                    'item_status' => $row['status'],
                    'item_created_at' => $now,
                    'item_updated_at' => $now,
                ];
                if ($hasCatCol) {
                    $payload['item_category_id'] = $row['category_id'];
                }
                Item::create($payload);
            }
        });

        $message = $rows->count() === 1
            ? 'Item created successfully.'
            : $rows->count().' items created successfully.';

        return ProcurementPortal::redirect('file-maintenance.index', ['tab' => 'items'])->with('success', $message);
    }

    /**
     * Inline add from the RIS item dropdown. Reuses (and reactivates) a
     * same-named item instead of failing on duplicates.
     */
    public function quickStore(Request $request)
    {
        $validated = $request->validate([
            'item_name' => ['required', 'string', 'max:255'],
            'item_category_id' => ['nullable', 'integer'],
        ]);

        $name = self::normalizeName($validated['item_name']);
        if ($name === '') {
            throw ValidationException::withMessages(['item_name' => 'Enter an item name.']);
        }

        $categoryId = ! empty($validated['item_category_id']) ? (int) $validated['item_category_id'] : null;
        $hasCatCol = \Illuminate\Support\Facades\Schema::hasColumn('items_table', 'item_category_id');
        $item = self::findByNames([mb_strtolower($name)])->first();
        $created = false;

        if ($item) {
            $upd = [];
            if ($item->item_status !== 'Active') {
                $upd['item_status'] = 'Active';
            }
            if ($hasCatCol && $categoryId && empty($item->item_category_id)) {
                $upd['item_category_id'] = $categoryId;
            }
            if ($upd !== []) {
                $upd['item_updated_at'] = now();
                $item->update($upd);
            }
        } else {
            $payload = [
                'item_name' => $name,
                'item_status' => 'Active',
                'item_created_at' => now(),
                'item_updated_at' => now(),
            ];
            if ($hasCatCol && $categoryId) {
                $payload['item_category_id'] = $categoryId;
            }
            $item = Item::create($payload);
            $created = true;
        }

        return response()->json([
            'id' => (string) $item->item_id,
            'label' => (string) $item->item_name,
            'created' => $created,
        ], $created ? 201 : 200);
    }

    private function itemInUse(Item $item): bool
    {
        $usedInCanvass = \Illuminate\Support\Facades\Schema::hasTable('canvass_items_table')
            && \Illuminate\Support\Facades\Schema::hasColumn('canvass_items_table', 'item_id')
            && \Illuminate\Support\Facades\DB::table('canvass_items_table')->where('item_id', $item->item_id)->exists();
        $nameLower = mb_strtolower(trim((string) $item->item_name));
        $usedInRisName = \Illuminate\Support\Facades\Schema::hasTable('requisition_issue_slip_items_table')
            && \Illuminate\Support\Facades\Schema::hasColumn('requisition_issue_slip_items_table', 'ris_item_name')
            && \Illuminate\Support\Facades\DB::table('requisition_issue_slip_items_table')
                ->whereRaw('LOWER(TRIM(ris_item_name)) = ?', [$nameLower])
                ->exists();
        $usedInRisDesc = \Illuminate\Support\Facades\Schema::hasTable('requisition_issue_slip_items_table')
            && \Illuminate\Support\Facades\Schema::hasColumn('requisition_issue_slip_items_table', 'ris_item_name_description')
            && \Illuminate\Support\Facades\DB::table('requisition_issue_slip_items_table')
                ->whereRaw('LOWER(TRIM(ris_item_name_description)) = ?', [$nameLower])
                ->exists();

        $usedInPr = \Illuminate\Support\Facades\Schema::hasTable('purchase_request_items_table')
            && (
                (\Illuminate\Support\Facades\Schema::hasColumn('purchase_request_items_table', 'item_id')
                    && \Illuminate\Support\Facades\DB::table('purchase_request_items_table')->where('item_id', $item->item_id)->exists())
                || (\Illuminate\Support\Facades\Schema::hasColumn('purchase_request_items_table', 'item_name')
                    && \Illuminate\Support\Facades\DB::table('purchase_request_items_table')
                        ->whereRaw('LOWER(TRIM(item_name)) = ?', [$nameLower])
                        ->exists())
            );

        return $usedInCanvass || $usedInRisName || $usedInRisDesc || $usedInPr;
    }

    public function update(Request $request, $itemId)
    {
        $item = Item::findOrFail($itemId);

        if ($this->itemInUse($item)) {
            $statusValidated = $request->validate([
                'item_status' => ['required', 'in:Active,Inactive'],
            ]);
            $requestedName = self::normalizeName((string) $request->input('item_name', $item->item_name));
            if (mb_strtolower($requestedName) !== mb_strtolower(trim((string) $item->item_name))) {
                return ProcurementPortal::redirect('file-maintenance.index', ['tab' => 'items'])
                    ->with('error', 'This item is in use; its name cannot be changed, but you can deactivate or reactivate its status.');
            }
            $item->update([
                'item_status' => $statusValidated['item_status'],
                'item_updated_at' => now(),
            ]);

            return ProcurementPortal::redirect('file-maintenance.index', ['tab' => 'items'])
                ->with('success', 'Item status updated to '.$statusValidated['item_status'].'.');
        }

        $validated = $request->validate([
            'item_name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('items_table', 'item_name')->ignore($item->item_id, 'item_id'),
            ],
            'item_category_id' => ['nullable', 'integer'],
            'item_status' => ['required', 'in:Active,Inactive'],
        ]);

        $upd = [
            'item_name' => self::normalizeName($validated['item_name']),
            'item_status' => $validated['item_status'],
            'item_updated_at' => now(),
        ];
        if (\Illuminate\Support\Facades\Schema::hasColumn('items_table', 'item_category_id')) {
            $upd['item_category_id'] = ! empty($validated['item_category_id']) ? (int) $validated['item_category_id'] : null;
        }
        $item->update($upd);

        return ProcurementPortal::redirect('file-maintenance.index', ['tab' => 'items'])->with('success', 'Item updated successfully.');
    }

    public function destroy($itemId)
    {
        $item = Item::findOrFail($itemId);

        if ($this->itemInUse($item)) {
            return ProcurementPortal::redirect('file-maintenance.index', ['tab' => 'items'])->with('error', 'This item is referenced by existing Canvass or RIS records and cannot be deleted.');
        }

        $item->delete();

        return ProcurementPortal::redirect('file-maintenance.index', ['tab' => 'items'])->with('success', 'Item deleted successfully.');
    }

    private static function normalizeName(string $name): string
    {
        return trim(preg_replace('/\s+/', ' ', $name));
    }

    /**
     * @param  array<int, string>  $lowerNames
     */
    private static function findByNames(array $lowerNames)
    {
        if ($lowerNames === []) {
            return collect();
        }

        return Item::query()
            ->where(function ($q) use ($lowerNames) {
                foreach ($lowerNames as $name) {
                    $q->orWhereRaw('LOWER(item_name) = ?', [$name]);
                }
            })
            ->get();
    }
}
