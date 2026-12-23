<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('borrowing_fee_history_table')) {
            return;
        }

        Schema::create('borrowing_fee_history_table', function (Blueprint $table) {
            $table->id('borrowing_fee_history_id');
            $table->decimal('previous_late_fee_per_day', 10, 2)->default(0);
            $table->decimal('new_late_fee_per_day', 10, 2)->default(0);
            $table->decimal('previous_damage_fee', 10, 2)->default(0);
            $table->decimal('new_damage_fee', 10, 2)->default(0);
            $table->decimal('previous_missing_fee', 10, 2)->default(0);
            $table->decimal('new_missing_fee', 10, 2)->default(0);
            $table->text('change_reason')->nullable();
            $table->unsignedBigInteger('changed_by_user_id')->nullable()->index();
            $table->string('changed_by_name', 150)->nullable();
            $table->string('changed_by_role', 80)->nullable();
            $table->string('portal_source', 40)->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('borrowing_fee_history_table');
    }
};
