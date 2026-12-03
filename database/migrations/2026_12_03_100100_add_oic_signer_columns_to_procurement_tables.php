<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('canvass_table')) {
            Schema::table('canvass_table', function (Blueprint $table) {
                if (! Schema::hasColumn('canvass_table', 'canvass_reviewed_by_oic_id')) {
                    $table->unsignedBigInteger('canvass_reviewed_by_oic_id')->nullable()->index('idx_canvass_oic_id');
                }
                if (! Schema::hasColumn('canvass_table', 'canvass_reviewed_by_name')) {
                    $table->string('canvass_reviewed_by_name', 180)->nullable();
                }
            });
        }

        if (Schema::hasTable('requisition_issue_slip_table')) {
            Schema::table('requisition_issue_slip_table', function (Blueprint $table) {
                if (! Schema::hasColumn('requisition_issue_slip_table', 'ris_approved_by_name')) {
                    $table->string('ris_approved_by_name', 180)->nullable();
                }
                if (! Schema::hasColumn('requisition_issue_slip_table', 'ris_issued_by_name')) {
                    $table->string('ris_issued_by_name', 180)->nullable();
                }
                if (! Schema::hasColumn('requisition_issue_slip_table', 'ris_oic_delegation_id')) {
                    $table->unsignedBigInteger('ris_oic_delegation_id')->nullable()->index('idx_ris_oic_id');
                }
            });
        }

        if (Schema::hasTable('authority_to_purchase_table')) {
            Schema::table('authority_to_purchase_table', function (Blueprint $table) {
                if (! Schema::hasColumn('authority_to_purchase_table', 'authority_purchase_oic_delegation_id')) {
                    $table->unsignedBigInteger('authority_purchase_oic_delegation_id')->nullable()->index('idx_atp_oic_id');
                }
            });
        }

        if (Schema::hasTable('request_check_table')) {
            Schema::table('request_check_table', function (Blueprint $table) {
                if (! Schema::hasColumn('request_check_table', 'request_check_oic_delegation_id')) {
                    $table->unsignedBigInteger('request_check_oic_delegation_id')->nullable()->index('idx_rfc_oic_id');
                }
            });
        }

        if (Schema::hasTable('approval_logs_table')) {
            Schema::table('approval_logs_table', function (Blueprint $table) {
                if (! Schema::hasColumn('approval_logs_table', 'approval_log_oic_delegation_id')) {
                    $table->unsignedBigInteger('approval_log_oic_delegation_id')->nullable()->index('idx_alog_oic_id');
                }
                if (! Schema::hasColumn('approval_logs_table', 'approval_log_actor_name')) {
                    $table->string('approval_log_actor_name', 180)->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('canvass_table')) {
            Schema::table('canvass_table', function (Blueprint $table) {
                foreach (['canvass_reviewed_by_oic_id', 'canvass_reviewed_by_name'] as $col) {
                    if (Schema::hasColumn('canvass_table', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('requisition_issue_slip_table')) {
            Schema::table('requisition_issue_slip_table', function (Blueprint $table) {
                foreach (['ris_approved_by_name', 'ris_issued_by_name', 'ris_oic_delegation_id'] as $col) {
                    if (Schema::hasColumn('requisition_issue_slip_table', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('authority_to_purchase_table') && Schema::hasColumn('authority_to_purchase_table', 'authority_purchase_oic_delegation_id')) {
            Schema::table('authority_to_purchase_table', function (Blueprint $table) {
                $table->dropColumn('authority_purchase_oic_delegation_id');
            });
        }

        if (Schema::hasTable('request_check_table') && Schema::hasColumn('request_check_table', 'request_check_oic_delegation_id')) {
            Schema::table('request_check_table', function (Blueprint $table) {
                $table->dropColumn('request_check_oic_delegation_id');
            });
        }

        if (Schema::hasTable('approval_logs_table')) {
            Schema::table('approval_logs_table', function (Blueprint $table) {
                foreach (['approval_log_oic_delegation_id', 'approval_log_actor_name'] as $col) {
                    if (Schema::hasColumn('approval_logs_table', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
