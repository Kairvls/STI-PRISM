<?php

namespace App\Http\Controllers;

use App\Models\ItemCategory;
use App\Support\ProcurementPortal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ItemCategoryController extends Controller
{
    public function store(Request $request)
    {
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.item_category_name' => ['required', 'string', 'max:150'],
            'items.*.item_category_description' => ['nullable', 'string', 'max:255'],
            'items.*.item_category_status' => ['required', 'in:Active,Inactive'],
        ]);

        $names = collect($validated['items'])
            ->map(fn ($row) => mb_strtolower(trim((string) ($row['item_category_name'] ?? ''))))
            ->filter()
            ->values();

        if ($names->count() !== $names->unique()->count()) {
            throw ValidationException::withMessages([
                'items' => 'Duplicate classification names in this form. Each name must be unique.',
            ]);
        }

        $existing = ItemCategory::query()
            ->where(function ($q) use ($names) {
                foreach ($names as $name) {
                    $q->orWhereRaw('LOWER(TRIM(equipment_category_name)) = ?', [$name]);
                }
            })
            ->pluck('equipment_category_name');

        if ($existing->isNotEmpty()) {
            throw ValidationException::withMessages([
                'items' => 'These classifications already exist: '.$existing->implode(', '),
            ]);
        }

        $now = now();
        $created = 0;

        DB::transaction(function () use ($validated, $now, &$created) {
            foreach ($validated['items'] as $row) {
                $name = trim((string) $row['item_category_name']);
                if ($name === '') {
                    continue;
                }

                ItemCategory::create([
                    'equipment_category_name' => $name,
                    'equipment_category_description' => filled($row['item_category_description'] ?? null)
                        ? trim((string) $row['item_category_description'])
                        : null,
                    'equipment_category_status' => $row['item_category_status'],
                    'equipment_category_created_at' => $now,
                    'equipment_category_updated_at' => $now,
                ]);
                $created++;
            }
        });

        $message = $created === 1
            ? 'Classification created successfully.'
            : $created.' classifications created successfully.';

        return ProcurementPortal::redirect('file-maintenance.index', ['tab' => 'categories'])->with('success', $message);
    }

    private function isInUse(ItemCategory $category): bool
    {
        if ((int) ($category->subcategories_count ?? 0) > 0) {
            return true;
        }

        return Schema::hasTable('equipment_table')
            && DB::table('equipment_table')->where('equipment_category_id', $category->equipment_category_id)->exists();
    }

    public function update(Request $request, $categoryId)
    {
        $category = ItemCategory::withCount('subcategories')->findOrFail($categoryId);

        if ($this->isInUse($category)) {
            return ProcurementPortal::redirect('file-maintenance.index', ['tab' => 'categories'])->with('error', 'This classification is currently in use and cannot be edited.');
        }

        $validated = $request->validate([
            'item_category_name' => [
                'required',
                'string',
                'max:150',
                Rule::unique('equipment_categories_table', 'equipment_category_name')->ignore($category->equipment_category_id, 'equipment_category_id'),
            ],
            'item_category_description' => ['nullable', 'string', 'max:255'],
            'item_category_status' => ['required', 'in:Active,Inactive'],
        ]);

        $category->update([
            'equipment_category_name' => trim($validated['item_category_name']),
            'equipment_category_description' => filled($validated['item_category_description'] ?? null) ? trim($validated['item_category_description']) : null,
            'equipment_category_status' => $validated['item_category_status'],
            'equipment_category_updated_at' => now(),
        ]);

        return ProcurementPortal::redirect('file-maintenance.index', ['tab' => 'categories'])->with('success', 'Classification updated successfully.');
    }

    public function destroy($categoryId)
    {
        $category = ItemCategory::withCount('subcategories')->findOrFail($categoryId);

        if ($this->isInUse($category)) {
            return ProcurementPortal::redirect('file-maintenance.index', ['tab' => 'categories'])->with('error', 'This classification is currently in use and cannot be deleted.');
        }

        $category->delete();

        return ProcurementPortal::redirect('file-maintenance.index', ['tab' => 'categories'])->with('success', 'Classification deleted successfully.');
    }
}
