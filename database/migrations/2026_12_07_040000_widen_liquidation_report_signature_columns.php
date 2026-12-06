<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('liquidation_reports_table')) {
            return;
        }

        // Widen signature columns from TEXT (64KB) to LONGTEXT so drawn/uploaded base64 signatures never truncate.
        foreach ([
            'liquidation_report_submitted_by_signature',
            'liquidation_report_checked_by_accountant',
            'liquidation_report_indorsed_by_supervisor',
            'liquidation_report_recommending_approval',
        ] as $col) {
            if (Schema::hasColumn('liquidation_reports_table', $col)) {
                DB::statement("ALTER TABLE `liquidation_reports_table` MODIFY `{$col}` LONGTEXT NULL");
            }
        }

        Schema::table('liquidation_reports_table', function (Blueprint $table) {
            if (! Schema::hasColumn('liquidation_reports_table', 'liquidation_report_checked_by_name')) {
                $table->string('liquidation_report_checked_by_name', 120)->nullable()->after('liquidation_report_checked_by_accountant');
            }
            if (! Schema::hasColumn('liquidation_reports_table', 'liquidation_report_checked_by_user_id')) {
                $table->unsignedBigInteger('liquidation_report_checked_by_user_id')->nullable()->after('liquidation_report_checked_by_name');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('liquidation_reports_table')) {
            return;
        }

        Schema::table('liquidation_reports_table', function (Blueprint $table) {
            foreach (['liquidation_report_checked_by_user_id', 'liquidation_report_checked_by_name'] as $col) {
                if (Schema::hasColumn('liquidation_reports_table', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
