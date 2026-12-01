<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('borrowing_records_table')) {
            return;
        }

        if (DB::getDriverName() === 'mysql') {
            DB::statement(
                "ALTER TABLE `borrowing_records_table` MODIFY `borrowing_status` ENUM('Pending','Ready for Pickup','Borrowed','Returned','Overdue','Denied') NOT NULL DEFAULT 'Borrowed'"
            );
        }

        Schema::table('borrowing_records_table', function (Blueprint $table) {
            if (! Schema::hasColumn('borrowing_records_table', 'borrowing_released_at')) {
                $table->timestamp('borrowing_released_at')->nullable()->after('borrowing_decided_at');
            }
            if (! Schema::hasColumn('borrowing_records_table', 'borrowing_released_by')) {
                $table->unsignedBigInteger('borrowing_released_by')->nullable()->after('borrowing_released_at');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('borrowing_records_table')) {
            return;
        }

        DB::table('borrowing_records_table')
            ->where('borrowing_status', 'Ready for Pickup')
            ->update(['borrowing_status' => 'Borrowed']);

        if (DB::getDriverName() === 'mysql') {
            DB::statement(
                "ALTER TABLE `borrowing_records_table` MODIFY `borrowing_status` ENUM('Pending','Borrowed','Returned','Overdue','Denied') NOT NULL DEFAULT 'Borrowed'"
            );
        }

        Schema::table('borrowing_records_table', function (Blueprint $table) {
            if (Schema::hasColumn('borrowing_records_table', 'borrowing_released_by')) {
                $table->dropColumn('borrowing_released_by');
            }
            if (Schema::hasColumn('borrowing_records_table', 'borrowing_released_at')) {
                $table->dropColumn('borrowing_released_at');
            }
        });
    }
};
