<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('items_table') && ! Schema::hasColumn('items_table', 'item_category_id')) {
            Schema::table('items_table', function (Blueprint $table) {
                $table->unsignedBigInteger('item_category_id')->nullable()->after('item_name')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('items_table') && Schema::hasColumn('items_table', 'item_category_id')) {
            Schema::table('items_table', function (Blueprint $table) {
                $table->dropColumn('item_category_id');
            });
        }
    }
};
