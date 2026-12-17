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

        $targets = [
            ['requisition_issue_slip_table', 'ris_checked_by_signature'],
            ['requisition_issue_slip_table', 'ris_approved_by_signature'],
            ['requisition_issue_slip_table', 'ris_issued_by_signature'],
            ['requisition_issue_slip_table', 'ris_received_by_signature'],
            ['authority_to_purchase_table', 'authority_purchase_authorized_by_signature'],
            ['request_check_table', 'request_check_approved_by_signature'],
        ];

        foreach ($targets as [$table, $column]) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, $column)) {
                DB::statement("ALTER TABLE `{$table}` MODIFY `{$column}` LONGTEXT NULL");
            }
        }
    }

    public function down(): void
    {
        $driver = DB::getDriverName();
        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            return;
        }

        $targets = [
            ['requisition_issue_slip_table', 'ris_checked_by_signature'],
            ['requisition_issue_slip_table', 'ris_approved_by_signature'],
            ['requisition_issue_slip_table', 'ris_issued_by_signature'],
            ['requisition_issue_slip_table', 'ris_received_by_signature'],
            ['authority_to_purchase_table', 'authority_purchase_authorized_by_signature'],
            ['request_check_table', 'request_check_approved_by_signature'],
        ];

        foreach ($targets as [$table, $column]) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, $column)) {
                DB::statement("ALTER TABLE `{$table}` MODIFY `{$column}` TEXT NULL");
            }
        }
    }
};
