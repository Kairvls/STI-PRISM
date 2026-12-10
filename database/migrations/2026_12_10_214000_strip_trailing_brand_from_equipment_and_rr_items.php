<?php

use App\Support\EquipmentBrands;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (
            Schema::hasTable('equipment_table')
            && Schema::hasColumn('equipment_table', 'equipment_name')
            && Schema::hasColumn('equipment_table', 'equipment_brand_name')
        ) {
            DB::table('equipment_table')
                ->whereNotNull('equipment_brand_name')
                ->where('equipment_brand_name', '!=', '')
                ->select(['equipment_id', 'equipment_name', 'equipment_brand_name'])
                ->orderBy('equipment_id')
                ->chunk(200, function ($rows) {
                    foreach ($rows as $row) {
                        $raw = trim((string) ($row->equipment_name ?? ''));
                        $clean = EquipmentBrands::stripTrailingBrand($raw, (string) $row->equipment_brand_name);
                        if ($clean !== '' && $clean !== $raw) {
                            DB::table('equipment_table')
                                ->where('equipment_id', (int) $row->equipment_id)
                                ->update(['equipment_name' => $clean]);
                        }
                    }
                });
        }

        if (
            Schema::hasTable('receiving_report_items_table')
            && Schema::hasColumn('receiving_report_items_table', 'receiving_report_item_article')
            && Schema::hasColumn('receiving_report_items_table', 'receiving_report_item_brand')
        ) {
            DB::table('receiving_report_items_table')
                ->whereNotNull('receiving_report_item_brand')
                ->where('receiving_report_item_brand', '!=', '')
                ->select(['receiving_report_item_id', 'receiving_report_item_article', 'receiving_report_item_brand'])
                ->orderBy('receiving_report_item_id')
                ->chunk(200, function ($rows) {
                    foreach ($rows as $row) {
                        $raw = trim((string) ($row->receiving_report_item_article ?? ''));
                        $clean = EquipmentBrands::stripTrailingBrand($raw, (string) $row->receiving_report_item_brand);
                        if ($clean !== '' && $clean !== $raw) {
                            DB::table('receiving_report_items_table')
                                ->where('receiving_report_item_id', (int) $row->receiving_report_item_id)
                                ->update(['receiving_report_item_article' => $clean]);
                        }
                    }
                });
        }
    }

    public function down(): void
    {
        // Non-destructive cleanup of redundant trailing "(Brand)" suffixes.
    }
};
