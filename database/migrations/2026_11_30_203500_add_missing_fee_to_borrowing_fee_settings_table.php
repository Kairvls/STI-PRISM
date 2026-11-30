<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('borrowing_fee_settings_table')) {
            return;
        }

        if (! Schema::hasColumn('borrowing_fee_settings_table', 'missing_fee')) {
            Schema::table('borrowing_fee_settings_table', function (Blueprint $table) {
                $table->decimal('missing_fee', 10, 2)->default(0)->after('damage_fee');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('borrowing_fee_settings_table') && Schema::hasColumn('borrowing_fee_settings_table', 'missing_fee')) {
            Schema::table('borrowing_fee_settings_table', function (Blueprint $table) {
                $table->dropColumn('missing_fee');
            });
        }
    }
};
