<?php

namespace App\Http\Controllers;

use App\Models\Uom;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use App\Support\ProcurementPortal;

class UomController extends Controller
{
    public function quickStore(Request $request)
    {
        $validated = $request->validate([
            'uom_name' => ['required', 'string', 'max:50'],
        ]);

        $name = trim(preg_replace('/\s+/u', ' ', (string) $validated['uom_name']) ?? '');
        if ($name === '') {
            throw ValidationException::withMessages(['uom_name' => 'Enter a unit name.']);
        }

        $uom = Uom::query()
            ->whereRaw('LOWER(uom_name) = ?', [mb_strtolower($name)])
            ->first();
        $created = false;

        if (! $uom) {
            $now = now();
            $uom = Uom::create([
                'uom_name' => $name,
                'uom_description' => null,
                'uom_created_at' => $now,
                'uom_updated_at' => $now,
            ]);
            $created = true;
        }

        return response()->json([
            'id' => (string) $uom->uom_id,
            'label' => (string) $uom->uom_name,
            'created' => $created,
        ], $created ? 201 : 200);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.uom_name' => ['required', 'string', 'max:50'],
            'items.*.uom_description' => ['nullable', 'string', 'max:255'],
        ]);

        $names = collect($validated['items'])
            ->map(fn ($row) => mb_strtolower(trim((string) ($row['uom_name'] ?? ''))))
            ->filter()
            ->values();

        if ($names->count() !== $names->unique()->count()) {
            throw ValidationException::withMessages([
                'items' => 'Duplicate Unit names in this form. Each name must be unique.',
            ]);
        }

        $existing = Uom::query()
            ->where(function ($q) use ($names) {
                foreach ($names as $name) {
                    $q->orWhereRaw('LOWER(uom_name) = ?', [$name]);
                }
            })
            ->pluck('uom_name');

        if ($existing->isNotEmpty()) {
            throw ValidationException::withMessages([
                'items' => 'These Units already exist: '.$existing->implode(', '),
            ]);
        }

        $now = now();
        $created = 0;

        DB::transaction(function () use ($validated, $now, &$created) {
            foreach ($validated['items'] as $row) {
                $name = trim((string) $row['uom_name']);
                if ($name === '') {
                    continue;
                }

                Uom::create([
                    'uom_name' => $name,
                    'uom_description' => filled($row['uom_description'] ?? null) ? trim((string) $row['uom_description']) : null,
                    'uom_created_at' => $now,
                    'uom_updated_at' => $now,
                ]);
                $created++;
            }
        });

        $message = $created === 1
            ? 'Unit created successfully.'
            : $created.' Units created successfully.';

        return ProcurementPortal::redirect('file-maintenance.index', ['tab' => 'uom'])->with('success', $message);
    }

    private function uomInUse(Uom $uom): bool
    {
        $nameLower = mb_strtolower(trim((string) $uom->uom_name));
        $usedInRis = Schema::hasTable('requisition_issue_slip_items_table')
            && Schema::hasColumn('requisition_issue_slip_items_table', 'ris_item_uom_id')
            && DB::table('requisition_issue_slip_items_table')->where('ris_item_uom_id', $uom->uom_id)->exists();
        $usedInRisUnit = Schema::hasTable('requisition_issue_slip_items_table')
            && Schema::hasColumn('requisition_issue_slip_items_table', 'ris_item_unit')
            && DB::table('requisition_issue_slip_items_table')->whereRaw('LOWER(TRIM(ris_item_unit)) = ?', [$nameLower])->exists();
        $usedInCanvassItems = Schema::hasTable('canvass_items_table')
            && Schema::hasColumn('canvass_items_table', 'uom_id')
            && DB::table('canvass_items_table')->where('uom_id', $uom->uom_id)->exists();
        $usedInCanvassOffers = Schema::hasTable('canvass_offers_table')
            && Schema::hasColumn('canvass_offers_table', 'offer_uom_id')
            && DB::table('canvass_offers_table')->where('offer_uom_id', $uom->uom_id)->exists();
        $usedInRrUnit = Schema::hasTable('receiving_report_items_table')
            && Schema::hasColumn('receiving_report_items_table', 'receiving_report_item_unit')
            && DB::table('receiving_report_items_table')->whereRaw('LOWER(TRIM(receiving_report_item_unit)) = ?', [$nameLower])->exists();

        return $usedInRis || $usedInRisUnit || $usedInCanvassItems || $usedInCanvassOffers || $usedInRrUnit;
    }

    public function update(Request $request, $uomId)
    {
        $uom = Uom::findOrFail($uomId);

        if ($this->uomInUse($uom)) {
            return ProcurementPortal::redirect('file-maintenance.index', ['tab' => 'uom'])->with('error', 'This Unit is currently in use and cannot be edited.');
        }

        $validated = $request->validate([
            'uom_name' => [
                'required',
                'string',
                'max:50',
                Rule::unique('uom_table', 'uom_name')->ignore($uom->uom_id, 'uom_id'),
            ],
            'uom_description' => ['nullable', 'string', 'max:255'],
        ]);

        $uom->update([
            'uom_name' => trim($validated['uom_name']),
            'uom_description' => filled($validated['uom_description'] ?? null) ? trim($validated['uom_description']) : null,
            'uom_updated_at' => now(),
        ]);

        return ProcurementPortal::redirect('file-maintenance.index', ['tab' => 'uom'])->with('success', 'Unit updated successfully.');
    }

    public function destroy($uomId)
    {
        $uom = Uom::findOrFail($uomId);

        if ($this->uomInUse($uom)) {
            return ProcurementPortal::redirect('file-maintenance.index', ['tab' => 'uom'])->with('error', 'This Unit is currently used on Canvass, RIS, or RR records and cannot be deleted.');
        }

        $uom->delete();

        return ProcurementPortal::redirect('file-maintenance.index', ['tab' => 'uom'])->with('success', 'Unit deleted successfully.');
    }
}
