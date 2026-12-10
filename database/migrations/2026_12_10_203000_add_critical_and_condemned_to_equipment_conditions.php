<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('equipment_table') && Schema::hasColumn('equipment_table', 'equipment_condition_status')) {
            DB::statement(
                "ALTER TABLE equipment_table MODIFY equipment_condition_status
                ENUM('Good','Under Maintenance','Critical','Defective','Damaged','Condemned','Missing','Disposed')
                NOT NULL DEFAULT 'Good'"
            );
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('equipment_table') && Schema::hasColumn('equipment_table', 'equipment_condition_status')) {
            DB::table('equipment_table')
                ->whereIn('equipment_condition_status', ['Critical', 'Condemned'])
                ->update(['equipment_condition_status' => 'Damaged']);

            DB::statement(
                "ALTER TABLE equipment_table MODIFY equipment_condition_status
                ENUM('Good','Under Maintenance','Defective','Damaged','Missing','Disposed')
                NOT NULL DEFAULT 'Good'"
            );
        }
    }
};
