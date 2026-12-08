<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('purchase_requests_table')) {
            Schema::create('purchase_requests_table', function (Blueprint $table) {
                $table->id('pr_id');
                $table->string('pr_number', 40)->unique();
                $table->string('pr_status', 30)->default('Draft');
                // Draft | Submitted | Minor Revision | Approved | Canvassed | Rejected
                $table->string('pr_department', 120)->nullable();
                $table->string('pr_purpose', 1000);
                $table->string('pr_urgency', 20)->default('Non-Urgent');
                $table->date('pr_date_needed')->nullable();

                // Requestor (Purchaser)
                $table->unsignedBigInteger('pr_requested_by');
                $table->string('pr_requested_by_name', 120)->nullable();
                $table->timestamp('pr_submitted_at')->nullable();

                // School Administrator Review
                $table->unsignedBigInteger('pr_reviewed_by')->nullable();
                $table->string('pr_reviewed_by_name', 120)->nullable();
                $table->timestamp('pr_reviewed_at')->nullable();
                $table->text('pr_review_notes')->nullable();

                // Linked Canvass once Purchaser starts canvassing
                $table->unsignedBigInteger('pr_canvass_id')->nullable();

                $table->boolean('pr_is_archived')->default(false);
                $table->timestamps();

                $table->index(['pr_status', 'pr_is_archived'], 'pr_status_arch_idx');
                $table->index('pr_requested_by', 'pr_requested_by_idx');
                $table->index('pr_canvass_id', 'pr_canvass_id_idx');
            });
        }

        if (! Schema::hasTable('purchase_request_items_table')) {
            Schema::create('purchase_request_items_table', function (Blueprint $table) {
                $table->id('pr_item_id');
                $table->unsignedBigInteger('pr_id');
                $table->string('item_name', 150);
                $table->unsignedInteger('quantity')->default(1);
                $table->string('unit', 30)->default('pcs');
                $table->string('specifications', 255)->nullable();

                $table->foreign('pr_id', 'pr_items_request_fk')
                    ->references('pr_id')
                    ->on('purchase_requests_table')
                    ->onDelete('cascade');
            });
        }

        if (Schema::hasTable('canvass_table') && ! Schema::hasColumn('canvass_table', 'canvass_purchase_request_id')) {
            Schema::table('canvass_table', function (Blueprint $table) {
                $table->unsignedBigInteger('canvass_purchase_request_id')
                    ->nullable()
                    ->after('canvass_procurement_request_id');
                $table->index('canvass_purchase_request_id', 'canvass_pr_id_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('canvass_table') && Schema::hasColumn('canvass_table', 'canvass_purchase_request_id')) {
            Schema::table('canvass_table', function (Blueprint $table) {
                $table->dropIndex('canvass_pr_id_idx');
                $table->dropColumn('canvass_purchase_request_id');
            });
        }

        Schema::dropIfExists('purchase_request_items_table');
        Schema::dropIfExists('purchase_requests_table');
    }
};
