<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (
            Schema::hasTable('canvass_items_table')
            && ! Schema::hasColumn('canvass_items_table', 'canvass_item_non_lowest_justification')
        ) {
            Schema::table('canvass_items_table', function (Blueprint $table) {
                $table->text('canvass_item_non_lowest_justification')->nullable()->after('canvass_item_review_note');
            });
        }
    }

    public function down(): void
    {
        if (
            Schema::hasTable('canvass_items_table')
            && Schema::hasColumn('canvass_items_table', 'canvass_item_non_lowest_justification')
        ) {
            Schema::table('canvass_items_table', function (Blueprint $table) {
                $table->dropColumn('canvass_item_non_lowest_justification');
            });
        }
    }
};
