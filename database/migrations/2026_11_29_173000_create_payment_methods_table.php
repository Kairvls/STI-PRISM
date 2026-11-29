<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('payment_methods_table')) {
            Schema::create('payment_methods_table', function (Blueprint $table) {
                $table->bigIncrements('payment_method_id');
                $table->string('payment_method_code', 64)->unique();
                $table->string('payment_method_name', 100);
                $table->string('payment_method_short_label', 40)->nullable();
                $table->string('payment_method_description', 255)->nullable();
                $table->boolean('payment_method_requires_liquidation')->default(false);
                $table->boolean('payment_method_allows_multi_supplier')->default(false);
                $table->boolean('payment_method_payee_is_purchaser')->default(false);
                $table->string('payment_method_badge_color', 20)->default('blue');
                $table->string('payment_method_icon', 40)->default('credit-card');
                $table->boolean('payment_method_is_core')->default(false);
                $table->boolean('payment_method_is_active')->default(true);
                $table->unsignedSmallInteger('payment_method_sort_order')->default(100);
                $table->unsignedBigInteger('payment_method_created_by')->nullable();
                $table->timestamp('payment_method_created_at')->nullable();
                $table->timestamp('payment_method_updated_at')->nullable();
            });
        }

        $now = now();
        $defaults = [
            [
                'payment_method_code' => 'direct_payment',
                'payment_method_name' => 'Direct Payment',
                'payment_method_short_label' => 'Direct',
                'payment_method_description' => 'Check issued directly to the supplier. Ends at Receiving Report; back orders stick to the original supplier.',
                'payment_method_requires_liquidation' => false,
                'payment_method_allows_multi_supplier' => false,
                'payment_method_payee_is_purchaser' => false,
                'payment_method_badge_color' => 'blue',
                'payment_method_icon' => 'badge-check',
                'payment_method_is_core' => true,
                'payment_method_is_active' => true,
                'payment_method_sort_order' => 10,
                'payment_method_created_at' => $now,
                'payment_method_updated_at' => $now,
            ],
            [
                'payment_method_code' => 'cash_installment',
                'payment_method_name' => 'Cash Installment',
                'payment_method_short_label' => 'Installment',
                'payment_method_description' => 'Staggered check payments to the supplier. Ends at Receiving Report; back orders stick to the original supplier.',
                'payment_method_requires_liquidation' => false,
                'payment_method_allows_multi_supplier' => false,
                'payment_method_payee_is_purchaser' => false,
                'payment_method_badge_color' => 'amber',
                'payment_method_icon' => 'calendar-clock',
                'payment_method_is_core' => true,
                'payment_method_is_active' => true,
                'payment_method_sort_order' => 20,
                'payment_method_created_at' => $now,
                'payment_method_updated_at' => $now,
            ],
            [
                'payment_method_code' => 'cash_advance',
                'payment_method_name' => 'Cash Advance',
                'payment_method_short_label' => 'Cash Advance',
                'payment_method_description' => 'Funds released to the Purchaser. Ends at Liquidation Report; back orders may be refunded and replaced from another supplier.',
                'payment_method_requires_liquidation' => true,
                'payment_method_allows_multi_supplier' => true,
                'payment_method_payee_is_purchaser' => true,
                'payment_method_badge_color' => 'purple',
                'payment_method_icon' => 'banknote',
                'payment_method_is_core' => true,
                'payment_method_is_active' => true,
                'payment_method_sort_order' => 30,
                'payment_method_created_at' => $now,
                'payment_method_updated_at' => $now,
            ],
        ];

        foreach ($defaults as $row) {
            DB::table('payment_methods_table')->updateOrInsert(
                ['payment_method_code' => $row['payment_method_code']],
                $row
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_methods_table');
    }
};
