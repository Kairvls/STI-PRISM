<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('oic_delegations_table')) {
            Schema::create('oic_delegations_table', function (Blueprint $table) {
                $table->bigIncrements('oic_id');
                $table->string('oic_scope', 32)->index(); // 'school_admin' | 'president'
                $table->unsignedBigInteger('oic_delegator_user_id')->index();
                $table->string('oic_full_name', 150);
                $table->string('oic_position_title', 120)->nullable();
                $table->string('oic_reason', 255)->nullable();
                $table->string('oic_voucher_prefix', 24)->index();
                $table->string('oic_voucher_hash', 255);
                $table->unsignedSmallInteger('oic_duration_days')->default(1);
                $table->timestamp('oic_starts_at')->nullable();
                $table->timestamp('oic_expires_at')->nullable()->index();
                $table->timestamp('oic_revoked_at')->nullable();
                $table->unsignedBigInteger('oic_revoked_by')->nullable();
                $table->string('oic_revoke_reason', 255)->nullable();
                $table->longText('oic_saved_signature')->nullable();
                $table->timestamp('oic_last_login_at')->nullable();
                $table->string('oic_last_login_ip', 45)->nullable();
                $table->unsignedInteger('oic_login_count')->default(0);
                $table->timestamp('oic_created_at')->nullable();
                $table->timestamp('oic_updated_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('oic_delegations_table');
    }
};
