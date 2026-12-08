<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('receiving_reports_table') && ! Schema::hasColumn('receiving_reports_table', 'receiving_report_petty_cash_id')) {
            Schema::table('receiving_reports_table', function (Blueprint $table) {
                $table->unsignedBigInteger('receiving_report_petty_cash_id')
                    ->nullable()
                    ->after('receiving_report_request_check_id');
                $table->index('receiving_report_petty_cash_id', 'rr_petty_cash_id_idx');
            });
        }

        if (Schema::hasTable('petty_cash_requests_table')) {
            Schema::table('petty_cash_requests_table', function (Blueprint $table) {
                if (! Schema::hasColumn('petty_cash_requests_table', 'petty_cash_receiving_report_id')) {
                    $table->unsignedBigInteger('petty_cash_receiving_report_id')
                        ->nullable()
                        ->after('petty_cash_release_remarks');
                    $table->index('petty_cash_receiving_report_id', 'pc_rr_id_idx');
                }
                if (! Schema::hasColumn('petty_cash_requests_table', 'petty_cash_liquidation_report_id')) {
                    $table->unsignedBigInteger('petty_cash_liquidation_report_id')
                        ->nullable()
                        ->after('petty_cash_receiving_report_id');
                    $table->index('petty_cash_liquidation_report_id', 'pc_liq_id_idx');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('petty_cash_requests_table')) {
            Schema::table('petty_cash_requests_table', function (Blueprint $table) {
                if (Schema::hasColumn('petty_cash_requests_table', 'petty_cash_liquidation_report_id')) {
                    $table->dropIndex('pc_liq_id_idx');
                    $table->dropColumn('petty_cash_liquidation_report_id');
                }
                if (Schema::hasColumn('petty_cash_requests_table', 'petty_cash_receiving_report_id')) {
                    $table->dropIndex('pc_rr_id_idx');
                    $table->dropColumn('petty_cash_receiving_report_id');
                }
            });
        }

        if (Schema::hasTable('receiving_reports_table') && Schema::hasColumn('receiving_reports_table', 'receiving_report_petty_cash_id')) {
            Schema::table('receiving_reports_table', function (Blueprint $table) {
                $table->dropIndex('rr_petty_cash_id_idx');
                $table->dropColumn('receiving_report_petty_cash_id');
            });
        }
    }
};
