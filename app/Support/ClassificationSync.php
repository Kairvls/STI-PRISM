<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Keeps Purchaser Classifications (`item_categories_table`) and
 * System Admin Classifications (`equipment_categories_table`) unified and in sync
 * while preserving existing foreign keys on `item_subcategories_table` and `equipment_table`.
 */
class ClassificationSync
{
    public const ITEM_TABLE = 'item_categories_table';
    public const EQUIP_TABLE = 'equipment_categories_table';

    public static function bothTablesExist(): bool
    {
        return Schema::hasTable(self::ITEM_TABLE) && Schema::hasTable(self::EQUIP_TABLE);
    }

    public static function normalize(string $name): string
    {
        return trim((string) (preg_replace('/\s+/u', ' ', $name) ?? $name));
    }

    /**
     * Mirror a create or rename from Purchaser (`item_categories_table`) into Admin (`equipment_categories_table`).
     */
    public static function syncToEquipment(string $name, ?string $previousName = null): void
    {
        if (! Schema::hasTable(self::EQUIP_TABLE)) {
            return;
        }

        $clean = self::normalize($name);
        if ($clean === '') {
            return;
        }

        if ($previousName !== null) {
            $prevClean = self::normalize($previousName);
            if ($prevClean !== '' && mb_strtolower($prevClean) !== mb_strtolower($clean)) {
                $existingTarget = DB::table(self::EQUIP_TABLE)
                    ->whereRaw('LOWER(TRIM(equipment_category_name)) = ?', [mb_strtolower($clean)])
                    ->first();

                if (! $existingTarget) {
                    $prevRow = DB::table(self::EQUIP_TABLE)
                        ->whereRaw('LOWER(TRIM(equipment_category_name)) = ?', [mb_strtolower($prevClean)])
                        ->first();
                    if ($prevRow) {
                        DB::table(self::EQUIP_TABLE)
                            ->where('equipment_category_id', $prevRow->equipment_category_id)
                            ->update(['equipment_category_name' => $clean]);
                        return;
                    }
                }
            }
        }

        $exists = DB::table(self::EQUIP_TABLE)
            ->whereRaw('LOWER(TRIM(equipment_category_name)) = ?', [mb_strtolower($clean)])
            ->exists();

        if (! $exists) {
            $payload = ['equipment_category_name' => $clean];
            if (Schema::hasColumn(self::EQUIP_TABLE, 'equipment_category_created_at')) {
                $payload['equipment_category_created_at'] = now();
            }
            DB::table(self::EQUIP_TABLE)->insert($payload);
        }
    }

    /**
     * Mirror a create or rename from Admin (`equipment_categories_table`) into Purchaser (`item_categories_table`).
     */
    public static function syncToItem(string $name, ?string $previousName = null): void
    {
        if (! Schema::hasTable(self::ITEM_TABLE)) {
            return;
        }

        $clean = self::normalize($name);
        if ($clean === '') {
            return;
        }

        $now = now();

        if ($previousName !== null) {
            $prevClean = self::normalize($previousName);
            if ($prevClean !== '' && mb_strtolower($prevClean) !== mb_strtolower($clean)) {
                $existingTarget = DB::table(self::ITEM_TABLE)
                    ->whereRaw('LOWER(TRIM(item_category_name)) = ?', [mb_strtolower($clean)])
                    ->first();

                if (! $existingTarget) {
                    $prevRow = DB::table(self::ITEM_TABLE)
                        ->whereRaw('LOWER(TRIM(item_category_name)) = ?', [mb_strtolower($prevClean)])
                        ->first();
                    if ($prevRow) {
                        $update = ['item_category_name' => $clean];
                        if (Schema::hasColumn(self::ITEM_TABLE, 'item_category_updated_at')) {
                            $update['item_category_updated_at'] = $now;
                        }
                        DB::table(self::ITEM_TABLE)
                            ->where('item_category_id', $prevRow->item_category_id)
                            ->update($update);
                        return;
                    }
                }
            }
        }

        $exists = DB::table(self::ITEM_TABLE)
            ->whereRaw('LOWER(TRIM(item_category_name)) = ?', [mb_strtolower($clean)])
            ->exists();

        if (! $exists) {
            $payload = [
                'item_category_name' => $clean,
                'item_category_status' => 'Active',
            ];
            if (Schema::hasColumn(self::ITEM_TABLE, 'item_category_created_at')) {
                $payload['item_category_created_at'] = $now;
            }
            if (Schema::hasColumn(self::ITEM_TABLE, 'item_category_updated_at')) {
                $payload['item_category_updated_at'] = $now;
            }
            DB::table(self::ITEM_TABLE)->insert($payload);
        }
    }

    /**
     * Delete matching unused classification from Admin (`equipment_categories_table`).
     */
    public static function deleteFromEquipment(string $name): void
    {
        if (! Schema::hasTable(self::EQUIP_TABLE)) {
            return;
        }

        $clean = self::normalize($name);
        if ($clean === '') {
            return;
        }

        $row = DB::table(self::EQUIP_TABLE)
            ->whereRaw('LOWER(TRIM(equipment_category_name)) = ?', [mb_strtolower($clean)])
            ->first();
        if (! $row) {
            return;
        }

        if (Schema::hasTable('equipment_table')
            && DB::table('equipment_table')->where('equipment_category_id', $row->equipment_category_id)->exists()) {
            return;
        }

        DB::table(self::EQUIP_TABLE)->where('equipment_category_id', $row->equipment_category_id)->delete();
    }

    /**
     * Delete matching unused classification from Purchaser (`item_categories_table`).
     */
    public static function deleteFromItem(string $name): void
    {
        if (! Schema::hasTable(self::ITEM_TABLE)) {
            return;
        }

        $clean = self::normalize($name);
        if ($clean === '') {
            return;
        }

        $row = DB::table(self::ITEM_TABLE)
            ->whereRaw('LOWER(TRIM(item_category_name)) = ?', [mb_strtolower($clean)])
            ->first();
        if (! $row) {
            return;
        }

        if (Schema::hasTable('item_subcategories_table')
            && DB::table('item_subcategories_table')->where('item_category_id', $row->item_category_id)->exists()) {
            return;
        }

        DB::table(self::ITEM_TABLE)->where('item_category_id', $row->item_category_id)->delete();
    }

    /**
     * Lowercased names of classifications currently referenced by `equipment_table` (Admin side).
     *
     * @return array<string, bool>
     */
    public static function equipmentUsedNameMap(): array
    {
        if (! Schema::hasTable(self::EQUIP_TABLE) || ! Schema::hasTable('equipment_table')) {
            return [];
        }

        return DB::table(self::EQUIP_TABLE)
            ->join('equipment_table', 'equipment_categories_table.equipment_category_id', '=', 'equipment_table.equipment_category_id')
            ->selectRaw('DISTINCT LOWER(TRIM(equipment_categories_table.equipment_category_name)) as k')
            ->pluck('k')
            ->filter()
            ->mapWithKeys(fn ($k) => [(string) $k => true])
            ->all();
    }

    /**
     * Check if a classification name is used by `equipment_table` on the Admin side.
     */
    public static function isUsedByEquipment(string $name): bool
    {
        $clean = mb_strtolower(self::normalize($name));
        if ($clean === '') {
            return false;
        }

        return isset(self::equipmentUsedNameMap()[$clean]);
    }

    /**
     * Check if a classification name is used by `item_subcategories_table` on the Purchaser side.
     */
    public static function isUsedBySubcategories(string $name): bool
    {
        if (! Schema::hasTable(self::ITEM_TABLE) || ! Schema::hasTable('item_subcategories_table')) {
            return false;
        }

        $clean = mb_strtolower(self::normalize($name));
        if ($clean === '') {
            return false;
        }

        return DB::table(self::ITEM_TABLE)
            ->join('item_subcategories_table', 'item_categories_table.item_category_id', '=', 'item_subcategories_table.item_category_id')
            ->whereRaw('LOWER(TRIM(item_categories_table.item_category_name)) = ?', [$clean])
            ->exists();
    }
}
