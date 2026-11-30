<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('equipment_table')) {
            return;
        }

        if (! Schema::hasColumn('equipment_table', 'equipment_is_borrowable')) {
            Schema::table('equipment_table', function (Blueprint $table) {
                $table->boolean('equipment_is_borrowable')->default(true)->after('equipment_tracking_mode');
            });

            // Mark obvious non-borrowable fixed/fixture equipment as false by default
            $nonBorrowableKeywords = [
                'air conditioner', 'airconditioner', 'aircon', 'ac unit', 'hvac',
                'door knob', 'doorknob', 'ceiling fan', 'wall fan', 'exhaust fan',
                'whiteboard', 'blackboard', 'cctv', 'security camera',
                'desktop computer', 'wire', 'bulb', 'light', 'fixture',
            ];

            $rows = DB::table('equipment_table')->select('equipment_id', 'equipment_name')->get();
            $nonBorrowableIds = [];
            foreach ($rows as $row) {
                $name = mb_strtolower(trim((string) ($row->equipment_name ?? '')));
                foreach ($nonBorrowableKeywords as $kw) {
                    if ($name !== '' && str_contains($name, $kw)) {
                        $nonBorrowableIds[] = (int) $row->equipment_id;
                        break;
                    }
                }
            }

            if (! empty($nonBorrowableIds)) {
                DB::table('equipment_table')
                    ->whereIn('equipment_id', $nonBorrowableIds)
                    ->update(['equipment_is_borrowable' => false]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('equipment_table') && Schema::hasColumn('equipment_table', 'equipment_is_borrowable')) {
            Schema::table('equipment_table', function (Blueprint $table) {
                $table->dropColumn('equipment_is_borrowable');
            });
        }
    }
};
