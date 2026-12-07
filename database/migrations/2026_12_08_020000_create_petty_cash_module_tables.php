<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Seed Petty Cash Officer role (role_id = 9)
        if (Schema::hasTable('roles_table')) {
            DB::table('roles_table')->updateOrInsert(
                ['role_id' => 9],
                ['role_name' => 'Petty Cash Officer']
            );
        }

        // 2. Petty Cash Settings (single-row configurable threshold & fund info)
        if (! Schema::hasTable('petty_cash_settings_table')) {
            Schema::create('petty_cash_settings_table', function (Blueprint $table) {
                $table->id();
                $table->decimal('petty_cash_limit', 12, 2)->default(1000.00);
                $table->string('petty_cash_fund_name', 120)->default('Main Petty Cash Fund');
                $table->string('petty_cash_custodian_name', 120)->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamp('updated_at')->nullable();
            });

            DB::table('petty_cash_settings_table')->insert([
                'petty_cash_limit' => 1000.00,
                'petty_cash_fund_name' => 'Main Petty Cash Fund',
                'petty_cash_custodian_name' => null,
                'updated_by' => null,
                'updated_at' => now(),
            ]);
        }

        // 3. Petty Cash Settings Audit Log
        if (! Schema::hasTable('petty_cash_setting_logs_table')) {
            Schema::create('petty_cash_setting_logs_table', function (Blueprint $table) {
                $table->id();
                $table->decimal('previous_limit', 12, 2);
                $table->decimal('new_limit', 12, 2);
                $table->string('reason', 500);
                $table->unsignedBigInteger('changed_by_user_id')->nullable();
                $table->string('changed_by_name', 120)->nullable();
                $table->timestamp('created_at')->useCurrent();
            });
        }

        // 4. Petty Cash Requests & Reimbursements
        if (! Schema::hasTable('petty_cash_requests_table')) {
            Schema::create('petty_cash_requests_table', function (Blueprint $table) {
                $table->id('petty_cash_id');
                $table->string('petty_cash_form_number', 40)->unique();
                $table->string('petty_cash_type', 20)->default('advance'); // advance | reimbursement
                $table->string('petty_cash_status', 30)->default('Draft');
                // Draft | Submitted | Minor Revision | Approved | Ready for Release | Released | Liquidation Submitted | Liquidation Revision | Completed | Rejected
                $table->string('petty_cash_fund_name', 120)->default('Main Petty Cash Fund');
                $table->string('petty_cash_custodian_name', 120)->nullable();
                $table->string('petty_cash_purpose', 500);
                $table->decimal('petty_cash_total_amount', 12, 2)->default(0);
                $table->string('petty_cash_supplier_name', 120)->nullable();
                $table->string('petty_cash_or_number', 40)->nullable();
                $table->date('petty_cash_date_needed')->nullable();

                // Requestor / Purchaser
                $table->unsignedBigInteger('petty_cash_requested_by');
                $table->string('petty_cash_requested_by_name', 120)->nullable();
                $table->longText('petty_cash_requested_by_signature')->nullable();
                $table->timestamp('petty_cash_submitted_at')->nullable();

                // School Administrator Review
                $table->unsignedBigInteger('petty_cash_approved_by')->nullable();
                $table->string('petty_cash_approved_by_name', 120)->nullable();
                $table->longText('petty_cash_approved_by_signature')->nullable();
                $table->timestamp('petty_cash_approved_at')->nullable();
                $table->text('petty_cash_revision_notes')->nullable();

                // Petty Cash Officer Release
                $table->unsignedBigInteger('petty_cash_ready_by')->nullable();
                $table->timestamp('petty_cash_ready_at')->nullable();
                $table->unsignedBigInteger('petty_cash_released_by')->nullable();
                $table->string('petty_cash_released_by_name', 120)->nullable();
                $table->longText('petty_cash_released_by_signature')->nullable();
                $table->decimal('petty_cash_released_amount', 12, 2)->nullable();
                $table->timestamp('petty_cash_released_at')->nullable();
                $table->string('petty_cash_release_remarks', 500)->nullable();

                // Petty Cash Liquidation (always required to close)
                $table->decimal('petty_cash_actual_spent', 12, 2)->nullable();
                $table->decimal('petty_cash_change_amount', 12, 2)->nullable();
                $table->string('petty_cash_liquidation_or_number', 40)->nullable();
                $table->string('petty_cash_change_or_number', 40)->nullable();
                $table->string('petty_cash_liquidation_remarks', 500)->nullable();
                $table->timestamp('petty_cash_liquidated_at')->nullable();
                $table->unsignedBigInteger('petty_cash_verified_by')->nullable();
                $table->string('petty_cash_verified_by_name', 120)->nullable();
                $table->longText('petty_cash_verified_by_signature')->nullable();
                $table->timestamp('petty_cash_verified_at')->nullable();
                $table->text('petty_cash_liquidation_revision_notes')->nullable();

                $table->boolean('petty_cash_is_archived')->default(false);
                $table->timestamps();

                $table->index(['petty_cash_status', 'petty_cash_is_archived'], 'pc_status_arch_idx');
                $table->index('petty_cash_requested_by', 'pc_requested_by_idx');
            });
        }

        // 5. Petty Cash Line Items
        if (! Schema::hasTable('petty_cash_request_items_table')) {
            Schema::create('petty_cash_request_items_table', function (Blueprint $table) {
                $table->id('petty_cash_item_id');
                $table->unsignedBigInteger('petty_cash_id');
                $table->string('item_name', 150);
                $table->unsignedInteger('quantity')->default(1);
                $table->string('unit', 30)->default('pcs');
                $table->decimal('unit_cost', 12, 2)->default(0);
                $table->decimal('line_total', 12, 2)->default(0);
                $table->string('expense_description', 255)->nullable();

                $table->foreign('petty_cash_id', 'pc_items_request_fk')
                    ->references('petty_cash_id')
                    ->on('petty_cash_requests_table')
                    ->onDelete('cascade');
            });
        }

        // 6. Petty Cash Attachments (request ORs & liquidation ORs)
        if (! Schema::hasTable('petty_cash_attachments_table')) {
            Schema::create('petty_cash_attachments_table', function (Blueprint $table) {
                $table->id('petty_cash_attachment_id');
                $table->unsignedBigInteger('petty_cash_id');
                $table->string('attachment_kind', 30)->default('request'); // request | liquidation
                $table->string('file_path', 255);
                $table->string('original_name', 255);
                $table->string('mime_type', 100)->nullable();
                $table->unsignedBigInteger('file_size')->default(0);
                $table->unsignedBigInteger('uploaded_by')->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->foreign('petty_cash_id', 'pc_attachments_request_fk')
                    ->references('petty_cash_id')
                    ->on('petty_cash_requests_table')
                    ->onDelete('cascade');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('petty_cash_attachments_table');
        Schema::dropIfExists('petty_cash_request_items_table');
        Schema::dropIfExists('petty_cash_requests_table');
        Schema::dropIfExists('petty_cash_setting_logs_table');
        Schema::dropIfExists('petty_cash_settings_table');
    }
};
