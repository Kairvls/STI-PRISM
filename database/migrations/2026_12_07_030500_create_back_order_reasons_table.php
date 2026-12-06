<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('back_order_reasons_table')) {
            Schema::create('back_order_reasons_table', function (Blueprint $table) {
                $table->id('back_order_reason_id');
                $table->string('reason_key', 64)->unique();
                $table->string('reason_label', 80);
                $table->boolean('is_active')->default(true);
                $table->boolean('is_system')->default(false);
                $table->unsignedSmallInteger('sort_order')->default(100);
                $table->timestamps();
            });
        }

        $now = now();
        $defaults = [
            ['reason_key' => 'out_of_stock', 'reason_label' => 'Out of stock', 'is_active' => true, 'is_system' => false, 'sort_order' => 10],
            ['reason_key' => 'wrong_delivery', 'reason_label' => 'Wrong delivery', 'is_active' => true, 'is_system' => false, 'sort_order' => 20],
            ['reason_key' => 'damaged', 'reason_label' => 'Damaged on arrival', 'is_active' => true, 'is_system' => false, 'sort_order' => 30],
            ['reason_key' => 'other', 'reason_label' => 'Other', 'is_active' => true, 'is_system' => true, 'sort_order' => 999],
        ];

        foreach ($defaults as $row) {
            DB::table('back_order_reasons_table')->updateOrInsert(
                ['reason_key' => $row['reason_key']],
                array_merge($row, ['created_at' => $now, 'updated_at' => $now])
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('back_order_reasons_table');
    }
};
