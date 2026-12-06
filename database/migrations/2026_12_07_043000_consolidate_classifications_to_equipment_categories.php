<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('equipment_categories_table')) {
            return;
        }

        // 1. Add description, status, and updated_at columns to equipment_categories_table.
        Schema::table('equipment_categories_table', function (Blueprint $table) {
            if (! Schema::hasColumn('equipment_categories_table', 'equipment_category_description')) {
                $table->string('equipment_category_description', 255)->nullable()->after('equipment_category_name');
            }
            if (! Schema::hasColumn('equipment_categories_table', 'equipment_category_status')) {
                $table->string('equipment_category_status', 20)->default('Active')->after('equipment_category_description');
            }
            if (! Schema::hasColumn('equipment_categories_table', 'equipment_category_updated_at')) {
                $table->dateTime('equipment_category_updated_at')->nullable()->after('equipment_category_created_at');
            }
        });

        // 2. Ensure every item_categories_table row exists in equipment_categories_table
        //    and copy description/status over, building an old_id => new_id map.
        $idMap = [];
        if (Schema::hasTable('item_categories_table')) {
            $itemCats = DB::table('item_categories_table')->get();
            foreach ($itemCats as $ic) {
                $clean = trim((string) (preg_replace('/\s+/u', ' ', (string) $ic->item_category_name) ?? $ic->item_category_name));
                if ($clean === '') {
                    continue;
                }
                $equipRow = DB::table('equipment_categories_table')
                    ->whereRaw('LOWER(TRIM(equipment_category_name)) = ?', [mb_strtolower($clean)])
                    ->first();

                if ($equipRow) {
                    $update = [];
                    if (empty($equipRow->equipment_category_description) && ! empty($ic->item_category_description)) {
                        $update['equipment_category_description'] = $ic->item_category_description;
                    }
                    if (! empty($ic->item_category_status) && $ic->item_category_status !== 'Active') {
                        $update['equipment_category_status'] = $ic->item_category_status;
                    }
                    if ($update !== []) {
                        DB::table('equipment_categories_table')
                            ->where('equipment_category_id', $equipRow->equipment_category_id)
                            ->update($update);
                    }
                    $idMap[(int) $ic->item_category_id] = (int) $equipRow->equipment_category_id;
                } else {
                    $newId = (int) DB::table('equipment_categories_table')->insertGetId([
                        'equipment_category_name' => $clean,
                        'equipment_category_description' => $ic->item_category_description ?? null,
                        'equipment_category_status' => $ic->item_category_status ?: 'Active',
                        'equipment_category_created_at' => $ic->item_category_created_at ?? now(),
                        'equipment_category_updated_at' => $ic->item_category_updated_at ?? now(),
                    ]);
                    $idMap[(int) $ic->item_category_id] = $newId;
                }
            }
        }

        // 3. Drop old FK on item_subcategories_table, align signed BIGINT type, remap IDs, and add new FK.
        if (Schema::hasTable('item_subcategories_table')) {
            $dbName = DB::getDatabaseName();
            $existingFks = DB::table('information_schema.TABLE_CONSTRAINTS')
                ->where('TABLE_SCHEMA', $dbName)
                ->where('TABLE_NAME', 'item_subcategories_table')
                ->where('CONSTRAINT_TYPE', 'FOREIGN KEY')
                ->pluck('CONSTRAINT_NAME')
                ->all();

            if (in_array('item_subcategories_category_fk', $existingFks, true)) {
                DB::statement('ALTER TABLE `item_subcategories_table` DROP FOREIGN KEY `item_subcategories_category_fk`');
            }

            if (! in_array('item_subcategories_equipment_category_fk', $existingFks, true)) {
                DB::statement('ALTER TABLE `item_subcategories_table` MODIFY `item_category_id` BIGINT NOT NULL');

                // Remap old item_category_id -> equipment_category_id safely (avoid unique key collisions via negative temp IDs).
                if ($idMap !== []) {
                    $subs = DB::table('item_subcategories_table')->select('item_subcategory_id', 'item_category_id')->get();
                    foreach ($subs as $sub) {
                        $oldCatId = (int) $sub->item_category_id;
                        if (isset($idMap[$oldCatId]) && $idMap[$oldCatId] !== $oldCatId) {
                            DB::table('item_subcategories_table')
                                ->where('item_subcategory_id', $sub->item_subcategory_id)
                                ->update(['item_category_id' => -1 * (int) $sub->item_subcategory_id]);
                        }
                    }
                    foreach ($subs as $sub) {
                        $oldCatId = (int) $sub->item_category_id;
                        if (isset($idMap[$oldCatId]) && $idMap[$oldCatId] !== $oldCatId) {
                            DB::table('item_subcategories_table')
                                ->where('item_subcategory_id', $sub->item_subcategory_id)
                                ->update(['item_category_id' => $idMap[$oldCatId]]);
                        }
                    }
                }

                DB::statement(
                    'ALTER TABLE `item_subcategories_table` ADD CONSTRAINT `item_subcategories_equipment_category_fk` '
                    .'FOREIGN KEY (`item_category_id`) REFERENCES `equipment_categories_table` (`equipment_category_id`) ON DELETE RESTRICT'
                );
            }
        }
    }

    public function down(): void
    {
        // Consolidation migration; non-destructive rollback.
    }
};
