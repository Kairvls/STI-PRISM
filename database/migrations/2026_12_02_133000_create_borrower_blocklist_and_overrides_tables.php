<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('borrower_blocklist_table')) {
            Schema::create('borrower_blocklist_table', function (Blueprint $table) {
                $table->id('block_id');
                $table->string('borrower_key', 190)->index();
                $table->string('borrower_name', 190);
                $table->string('borrower_employee_id', 64)->nullable()->index();
                $table->unsignedBigInteger('borrower_custodian_id')->nullable();
                $table->unsignedBigInteger('borrower_reporter_id')->nullable();
                $table->text('block_reason');
                $table->boolean('is_active')->default(true)->index();
                $table->unsignedBigInteger('blocked_by')->nullable();
                $table->timestamp('blocked_at')->useCurrent();
                $table->unsignedBigInteger('unblocked_by')->nullable();
                $table->timestamp('unblocked_at')->nullable();
                $table->string('unblock_remarks', 500)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('borrower_override_requests_table')) {
            Schema::create('borrower_override_requests_table', function (Blueprint $table) {
                $table->id('override_id');
                $table->unsignedBigInteger('block_id')->nullable()->index();
                $table->string('borrower_key', 190)->index();
                $table->string('borrower_name', 190);
                $table->string('borrower_employee_id', 64)->nullable()->index();
                $table->string('borrower_email', 190)->nullable();
                $table->text('urgent_purpose');
                $table->string('status', 24)->default('Pending')->index();
                $table->unsignedInteger('duration_minutes')->default(60);
                $table->unsignedBigInteger('reviewed_by')->nullable();
                $table->timestamp('reviewed_at')->nullable();
                $table->string('review_remarks', 500)->nullable();
                $table->timestamp('pass_starts_at')->nullable();
                $table->timestamp('pass_expires_at')->nullable()->index();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('borrowing_records_table')) {
            Schema::table('borrowing_records_table', function (Blueprint $table) {
                if (! Schema::hasColumn('borrowing_records_table', 'borrowing_is_watched')) {
                    $table->boolean('borrowing_is_watched')->default(false)->index();
                }
                if (! Schema::hasColumn('borrowing_records_table', 'borrowing_override_request_id')) {
                    $table->unsignedBigInteger('borrowing_override_request_id')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('borrowing_records_table')) {
            Schema::table('borrowing_records_table', function (Blueprint $table) {
                if (Schema::hasColumn('borrowing_records_table', 'borrowing_override_request_id')) {
                    $table->dropColumn('borrowing_override_request_id');
                }
                if (Schema::hasColumn('borrowing_records_table', 'borrowing_is_watched')) {
                    $table->dropColumn('borrowing_is_watched');
                }
            });
        }

        Schema::dropIfExists('borrower_override_requests_table');
        Schema::dropIfExists('borrower_blocklist_table');
    }
};
