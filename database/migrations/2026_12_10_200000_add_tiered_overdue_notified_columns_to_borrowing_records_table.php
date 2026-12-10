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
            if (! Schema::hasColumn('borrowing_records_table', 'borrowing_due_today_notified_at')) {
                $table->timestamp('borrowing_due_today_notified_at')->nullable();
            }
            if (! Schema::hasColumn('borrowing_records_table', 'borrowing_overdue_7d_notified_at')) {
                $table->timestamp('borrowing_overdue_7d_notified_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('borrowing_records_table')) {
            return;
        }

        Schema::table('borrowing_records_table', function (Blueprint $table) {
            foreach (['borrowing_due_today_notified_at', 'borrowing_overdue_7d_notified_at'] as $col) {
                if (Schema::hasColumn('borrowing_records_table', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
