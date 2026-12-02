<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('canvass_suppliers_table')) {
            return;
        }

        if (! Schema::hasColumn('canvass_suppliers_table', 'canvass_supplier_payment_method')) {
            Schema::table('canvass_suppliers_table', function (Blueprint $table) {
                $table->string('canvass_supplier_payment_method', 64)
                    ->nullable()
                    ->after('supplier_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('canvass_suppliers_table')
            && Schema::hasColumn('canvass_suppliers_table', 'canvass_supplier_payment_method')) {
            Schema::table('canvass_suppliers_table', function (Blueprint $table) {
                $table->dropColumn('canvass_supplier_payment_method');
            });
        }
    }
};
