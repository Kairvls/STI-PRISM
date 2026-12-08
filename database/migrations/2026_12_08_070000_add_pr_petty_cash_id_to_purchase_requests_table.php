<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('purchase_requests_table') && ! Schema::hasColumn('purchase_requests_table', 'pr_petty_cash_id')) {
            Schema::table('purchase_requests_table', function (Blueprint $table) {
                $table->unsignedBigInteger('pr_petty_cash_id')->nullable()->after('pr_canvass_id')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('purchase_requests_table') && Schema::hasColumn('purchase_requests_table', 'pr_petty_cash_id')) {
            Schema::table('purchase_requests_table', function (Blueprint $table) {
                $table->dropColumn('pr_petty_cash_id');
            });
        }
    }
};
