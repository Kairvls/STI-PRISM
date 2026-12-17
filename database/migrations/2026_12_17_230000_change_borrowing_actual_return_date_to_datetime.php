<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();
        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            return;
        }

        if (Schema::hasTable('borrowing_records_table') && Schema::hasColumn('borrowing_records_table', 'borrowing_actual_return_date')) {
            DB::statement('ALTER TABLE `borrowing_records_table` MODIFY `borrowing_actual_return_date` DATETIME NULL');
        }
    }

    public function down(): void
    {
        $driver = DB::getDriverName();
        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            return;
        }

        if (Schema::hasTable('borrowing_records_table') && Schema::hasColumn('borrowing_records_table', 'borrowing_actual_return_date')) {
            DB::statement('ALTER TABLE `borrowing_records_table` MODIFY `borrowing_actual_return_date` DATE NULL');
        }
    }
};
