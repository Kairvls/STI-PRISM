<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('approval_threshold_logs_table')) {
            Schema::create('approval_threshold_logs_table', function (Blueprint $table) {
                $table->bigIncrements('threshold_log_id');
                $table->decimal('previous_limit', 14, 2)->default(0);
                $table->decimal('new_limit', 14, 2)->default(0);
                $table->decimal('previous_excess', 14, 2)->default(0);
                $table->decimal('new_excess', 14, 2)->default(0);
                $table->string('reason', 500)->nullable();
                $table->unsignedBigInteger('changed_by_user_id')->nullable();
                $table->string('changed_by_name', 150)->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index('created_at', 'idx_threshold_logs_created_at');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_threshold_logs_table');
    }
};
