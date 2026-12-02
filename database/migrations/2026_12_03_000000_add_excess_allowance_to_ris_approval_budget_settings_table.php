<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (
            Schema::hasTable('ris_approval_budget_settings_table')
            && ! Schema::hasColumn('ris_approval_budget_settings_table', 'direct_approve_excess_limit')
        ) {
            Schema::table('ris_approval_budget_settings_table', function (Blueprint $table) {
                $table->decimal('direct_approve_excess_limit', 14, 2)->default(0.00)->after('direct_approve_limit');
            });
        }
    }

    public function down(): void
    {
        if (
            Schema::hasTable('ris_approval_budget_settings_table')
            && Schema::hasColumn('ris_approval_budget_settings_table', 'direct_approve_excess_limit')
        ) {
            Schema::table('ris_approval_budget_settings_table', function (Blueprint $table) {
                $table->dropColumn('direct_approve_excess_limit');
            });
        }
    }
};
