<?php

use App\Support\ClassificationSync;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! ClassificationSync::bothTablesExist()) {
            return;
        }

        // 1. Copy every Admin classification into Purchaser classifications if missing.
        foreach (DB::table(ClassificationSync::EQUIP_TABLE)->pluck('equipment_category_name') as $name) {
            ClassificationSync::syncToItem((string) $name);
        }

        // 2. Copy every Purchaser classification into Admin classifications if missing.
        foreach (DB::table(ClassificationSync::ITEM_TABLE)->pluck('item_category_name') as $name) {
            ClassificationSync::syncToEquipment((string) $name);
        }
    }

    public function down(): void
    {
        // Data-sync migration; intentionally non-destructive on rollback.
    }
};
