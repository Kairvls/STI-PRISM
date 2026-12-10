<?php

use App\Support\EquipmentBrands;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Deduplicate equipment_categories_table (merge duplicate variants into canonical names)
        if (Schema::hasTable('equipment_categories_table')) {
            $mergePairs = [
                'Audio-Visual (AV) Equipment' => 'Audio Visual Equipment',
                'Furniture & Fixtures' => 'Furniture and Fixtures',
            ];

            foreach ($mergePairs as $dupName => $canonicalName) {
                $dup = DB::table('equipment_categories_table')
                    ->where('equipment_category_name', $dupName)
                    ->first();
                $canonical = DB::table('equipment_categories_table')
                    ->where('equipment_category_name', $canonicalName)
                    ->first();

                if (! $dup || ! $canonical || (int) $dup->equipment_category_id === (int) $canonical->equipment_category_id) {
                    continue;
                }

                $dupId = (int) $dup->equipment_category_id;
                $keepId = (int) $canonical->equipment_category_id;

                if (Schema::hasTable('equipment_table') && Schema::hasColumn('equipment_table', 'equipment_category_id')) {
                    DB::table('equipment_table')
                        ->where('equipment_category_id', $dupId)
                        ->update(['equipment_category_id' => $keepId]);
                }

                // Re-point any other tables referencing equipment_categories_table (e.g. item_subcategories_table, items_table)
                $fkRefs = DB::select(
                    'SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE
                     WHERE TABLE_SCHEMA = DATABASE()
                       AND REFERENCED_TABLE_NAME = ?
                       AND REFERENCED_COLUMN_NAME = ?',
                    ['equipment_categories_table', 'equipment_category_id']
                );
                foreach ($fkRefs as $ref) {
                    $refTable = (string) $ref->TABLE_NAME;
                    $refCol = (string) $ref->COLUMN_NAME;
                    if ($refTable === 'equipment_category_types_table' || $refTable === 'equipment_table') {
                        continue;
                    }
                    try {
                        DB::table($refTable)->where($refCol, $dupId)->update([$refCol => $keepId]);
                    } catch (\Throwable $e) {
                        // Ignore duplicate-key collisions on unique subcategory names; delete redundant dup rows
                        DB::table($refTable)->where($refCol, $dupId)->delete();
                    }
                }

                if (Schema::hasTable('equipment_category_types_table') && Schema::hasColumn('equipment_category_types_table', 'equipment_category_id')) {
                    $existingNames = DB::table('equipment_category_types_table')
                        ->where('equipment_category_id', $keepId)
                        ->pluck('type_name')
                        ->map(fn ($v) => mb_strtolower(trim((string) $v)))
                        ->all();

                    $dupTypes = DB::table('equipment_category_types_table')
                        ->where('equipment_category_id', $dupId)
                        ->get();

                    foreach ($dupTypes as $t) {
                        $norm = mb_strtolower(trim((string) ($t->type_name ?? '')));
                        if (in_array($norm, $existingNames, true)) {
                            DB::table('equipment_category_types_table')->where('type_id', (int) $t->type_id)->delete();
                        } else {
                            DB::table('equipment_category_types_table')
                                ->where('type_id', (int) $t->type_id)
                                ->update(['equipment_category_id' => $keepId]);
                        }
                    }
                }

                DB::table('equipment_categories_table')->where('equipment_category_id', $dupId)->delete();
            }
        }

        // 2. Clean remaining "(KnownBrand)" suffixes on RR items and equipment rows where brand was blank
        $knownBrands = [];
        if (Schema::hasTable('brands_table')) {
            $knownBrands = DB::table('brands_table')
                ->whereNotNull('brand_name')
                ->where('brand_name', '!=', '')
                ->pluck('brand_name')
                ->map(fn ($b) => trim((string) $b))
                ->filter()
                ->unique()
                ->values()
                ->all();
        }

        if ($knownBrands !== []) {
            $stripKnown = static function (string $text) use ($knownBrands): array {
                foreach ($knownBrands as $brand) {
                    $stripped = EquipmentBrands::stripTrailingBrand($text, $brand);
                    if ($stripped !== $text) {
                        return [$stripped, $brand];
                    }
                }

                return [$text, null];
            };

            if (Schema::hasTable('receiving_report_items_table')) {
                $hasBrandCol = Schema::hasColumn('receiving_report_items_table', 'receiving_report_item_brand');
                DB::table('receiving_report_items_table')
                    ->where('receiving_report_item_article', 'LIKE', '%(%)%')
                    ->orderBy('receiving_report_item_id')
                    ->chunk(200, function ($rows) use ($stripKnown, $hasBrandCol) {
                        foreach ($rows as $row) {
                            $raw = trim((string) ($row->receiving_report_item_article ?? ''));
                            $existingBrand = $hasBrandCol ? trim((string) ($row->receiving_report_item_brand ?? '')) : '';
                            [$clean, $matchedBrand] = $existingBrand !== ''
                                ? [EquipmentBrands::stripTrailingBrand($raw, $existingBrand), $existingBrand]
                                : $stripKnown($raw);

                            if ($clean !== '' && $clean !== $raw) {
                                $upd = ['receiving_report_item_article' => $clean];
                                if ($hasBrandCol && $existingBrand === '' && $matchedBrand !== null) {
                                    $upd['receiving_report_item_brand'] = $matchedBrand;
                                }
                                DB::table('receiving_report_items_table')
                                    ->where('receiving_report_item_id', (int) $row->receiving_report_item_id)
                                    ->update($upd);
                            }
                        }
                    });
            }

            if (Schema::hasTable('equipment_table')) {
                $hasBrandCol = Schema::hasColumn('equipment_table', 'equipment_brand_name');
                DB::table('equipment_table')
                    ->where('equipment_name', 'LIKE', '%(%)%')
                    ->orderBy('equipment_id')
                    ->chunk(200, function ($rows) use ($stripKnown, $hasBrandCol) {
                        foreach ($rows as $row) {
                            $raw = trim((string) ($row->equipment_name ?? ''));
                            $existingBrand = $hasBrandCol ? trim((string) ($row->equipment_brand_name ?? '')) : '';
                            [$clean, $matchedBrand] = $existingBrand !== ''
                                ? [EquipmentBrands::stripTrailingBrand($raw, $existingBrand), $existingBrand]
                                : $stripKnown($raw);

                            if ($clean !== '' && $clean !== $raw) {
                                $upd = ['equipment_name' => $clean];
                                if ($hasBrandCol && $existingBrand === '' && $matchedBrand !== null) {
                                    $upd['equipment_brand_name'] = $matchedBrand;
                                }
                                DB::table('equipment_table')
                                    ->where('equipment_id', (int) $row->equipment_id)
                                    ->update($upd);
                            }
                        }
                    });
            }
        }
    }

    public function down(): void
    {
        // Safe non-destructive cleanup.
    }
};
