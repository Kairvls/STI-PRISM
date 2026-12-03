<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (
            Schema::hasTable('oic_delegations_table')
            && ! Schema::hasColumn('oic_delegations_table', 'oic_voucher_encrypted')
        ) {
            Schema::table('oic_delegations_table', function (Blueprint $table) {
                $table->text('oic_voucher_encrypted')->nullable()->after('oic_voucher_hash');
            });
        }
    }

    public function down(): void
    {
        if (
            Schema::hasTable('oic_delegations_table')
            && Schema::hasColumn('oic_delegations_table', 'oic_voucher_encrypted')
        ) {
            Schema::table('oic_delegations_table', function (Blueprint $table) {
                $table->dropColumn('oic_voucher_encrypted');
            });
        }
    }
};
