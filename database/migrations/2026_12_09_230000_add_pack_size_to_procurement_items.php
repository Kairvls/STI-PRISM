<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('requisition_issue_slip_items_table')) {
            Schema::table('requisition_issue_slip_items_table', function (Blueprint $table) {
                if (! Schema::hasColumn('requisition_issue_slip_items_table', 'ris_item_units_per_pack')) {
                    $table->decimal('ris_item_units_per_pack', 10, 2)->default(1)->after('ris_unit_cost');
                }
                if (! Schema::hasColumn('requisition_issue_slip_items_table', 'ris_item_pack_base_unit')) {
                    $table->string('ris_item_pack_base_unit', 30)->nullable()->after('ris_item_units_per_pack');
                }
            });
        }

        if (Schema::hasTable('authority_to_purchase_items_table')) {
            Schema::table('authority_to_purchase_items_table', function (Blueprint $table) {
                if (! Schema::hasColumn('authority_to_purchase_items_table', 'atp_units_per_pack')) {
                    $table->decimal('atp_units_per_pack', 10, 2)->default(1)->after('atp_unit');
                }
                if (! Schema::hasColumn('authority_to_purchase_items_table', 'atp_pack_base_unit')) {
                    $table->string('atp_pack_base_unit', 30)->nullable()->after('atp_units_per_pack');
                }
            });
        }

        if (Schema::hasTable('receiving_report_items_table')) {
            Schema::table('receiving_report_items_table', function (Blueprint $table) {
                if (! Schema::hasColumn('receiving_report_items_table', 'receiving_report_item_units_per_pack')) {
                    $table->decimal('receiving_report_item_units_per_pack', 10, 2)->default(1)->after('receiving_report_item_unit');
                }
                if (! Schema::hasColumn('receiving_report_items_table', 'receiving_report_item_pack_base_unit')) {
                    $table->string('receiving_report_item_pack_base_unit', 30)->nullable()->after('receiving_report_item_units_per_pack');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('requisition_issue_slip_items_table')) {
            Schema::table('requisition_issue_slip_items_table', function (Blueprint $table) {
                foreach (['ris_item_pack_base_unit', 'ris_item_units_per_pack'] as $col) {
                    if (Schema::hasColumn('requisition_issue_slip_items_table', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
        if (Schema::hasTable('authority_to_purchase_items_table')) {
            Schema::table('authority_to_purchase_items_table', function (Blueprint $table) {
                foreach (['atp_pack_base_unit', 'atp_units_per_pack'] as $col) {
                    if (Schema::hasColumn('authority_to_purchase_items_table', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
        if (Schema::hasTable('receiving_report_items_table')) {
            Schema::table('receiving_report_items_table', function (Blueprint $table) {
                foreach (['receiving_report_item_pack_base_unit', 'receiving_report_item_units_per_pack'] as $col) {
                    if (Schema::hasColumn('receiving_report_items_table', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
