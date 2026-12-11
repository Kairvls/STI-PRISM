<?php

use Illuminate\Database\Migrations\Migration;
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
                "ALTER TABLE `borrowing_records_table` MODIFY `borrowing_status` ENUM('Pending','Ready for Pickup','Borrowed','Returned','Overdue','Denied','Cancelled') NOT NULL DEFAULT 'Borrowed'"
            );
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('borrowing_records_table')) {
            return;
        }

        DB::table('borrowing_records_table')
            ->where('borrowing_status', 'Cancelled')
            ->update(['borrowing_status' => 'Denied']);

        if (DB::getDriverName() === 'mysql') {
            DB::statement(
                "ALTER TABLE `borrowing_records_table` MODIFY `borrowing_status` ENUM('Pending','Ready for Pickup','Borrowed','Returned','Overdue','Denied') NOT NULL DEFAULT 'Borrowed'"
            );
        }
    }
};
