<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('borrowing_records_table')) {
            return;
        }

        Schema::table('borrowing_records_table', function (Blueprint $table) {
            if (! Schema::hasColumn('borrowing_records_table', 'borrowing_fee_status')) {
                $table->string('borrowing_fee_status', 20)->nullable()->after('borrowing_damage_fee');
            }
            if (! Schema::hasColumn('borrowing_records_table', 'borrowing_fee_or_number')) {
                $table->string('borrowing_fee_or_number', 60)->nullable()->after('borrowing_fee_status');
            }
            if (! Schema::hasColumn('borrowing_records_table', 'borrowing_fee_paid_at')) {
                $table->timestamp('borrowing_fee_paid_at')->nullable()->after('borrowing_fee_or_number');
            }
            if (! Schema::hasColumn('borrowing_records_table', 'borrowing_fee_recorded_by')) {
                $table->unsignedBigInteger('borrowing_fee_recorded_by')->nullable()->after('borrowing_fee_paid_at');
            }
            if (! Schema::hasColumn('borrowing_records_table', 'borrowing_fee_settlement_notes')) {
                $table->string('borrowing_fee_settlement_notes', 255)->nullable()->after('borrowing_fee_recorded_by');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('borrowing_records_table')) {
            return;
        }

        Schema::table('borrowing_records_table', function (Blueprint $table) {
            foreach ([
                'borrowing_fee_settlement_notes',
                'borrowing_fee_recorded_by',
                'borrowing_fee_paid_at',
                'borrowing_fee_or_number',
                'borrowing_fee_status',
            ] as $col) {
                if (Schema::hasColumn('borrowing_records_table', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
