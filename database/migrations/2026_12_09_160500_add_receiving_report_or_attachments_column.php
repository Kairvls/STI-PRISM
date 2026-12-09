<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('receiving_reports_table') && ! Schema::hasColumn('receiving_reports_table', 'receiving_report_or_attachments')) {
            Schema::table('receiving_reports_table', function (Blueprint $table) {
                $table->longText('receiving_report_or_attachments')->nullable()->after('receiving_report_or_attachment_mime');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('receiving_reports_table') && Schema::hasColumn('receiving_reports_table', 'receiving_report_or_attachments')) {
            Schema::table('receiving_reports_table', function (Blueprint $table) {
                $table->dropColumn('receiving_report_or_attachments');
            });
        }
    }
};
