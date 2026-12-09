<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('equipment_table') || Schema::getConnection()->getDriverName() !== 'mysql') {
            return;
        }

        if (Schema::hasColumn('equipment_table', 'equipment_inventory_status')) {
            DB::statement(
                "ALTER TABLE equipment_table MODIFY equipment_inventory_status
                ENUM('Active','Borrowed','Under Maintenance','Missing','For Replacement','Replaced','Disposed','Pending Disposal')
                DEFAULT 'Active'"
            );
        }

        if (Schema::hasColumn('equipment_table', 'equipment_condition_status')) {
            DB::statement(
                "ALTER TABLE equipment_table MODIFY equipment_condition_status
                ENUM('Good','Under Maintenance','Defective','Damaged','Missing','Disposed')
                NOT NULL DEFAULT 'Good'"
            );
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('equipment_table') || Schema::getConnection()->getDriverName() !== 'mysql') {
            return;
        }

        if (Schema::hasColumn('equipment_table', 'equipment_inventory_status')) {
            DB::table('equipment_table')
                ->where('equipment_inventory_status', 'Missing')
                ->update(['equipment_inventory_status' => 'For Replacement']);

            DB::statement(
                "ALTER TABLE equipment_table MODIFY equipment_inventory_status
                ENUM('Active','Borrowed','Under Maintenance','For Replacement','Replaced','Disposed','Pending Disposal')
                DEFAULT 'Active'"
            );
        }

        if (Schema::hasColumn('equipment_table', 'equipment_condition_status')) {
            DB::table('equipment_table')
                ->where('equipment_condition_status', 'Missing')
                ->update(['equipment_condition_status' => 'Damaged']);

            DB::statement(
                "ALTER TABLE equipment_table MODIFY equipment_condition_status
                ENUM('Good','Under Maintenance','Defective','Damaged','Disposed')
                NOT NULL DEFAULT 'Good'"
            );
        }
    }
};
