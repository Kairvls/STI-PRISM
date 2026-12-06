<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('canvass_table') && ! Schema::hasColumn('canvass_table', 'canvass_review_images')) {
            Schema::table('canvass_table', function (Blueprint $table) {
                $table->json('canvass_review_images')->nullable()->after('canvass_review_note');
            });
        }

        if (Schema::hasTable('canvass_items_table') && ! Schema::hasColumn('canvass_items_table', 'canvass_item_review_images')) {
            Schema::table('canvass_items_table', function (Blueprint $table) {
                $table->json('canvass_item_review_images')->nullable()->after('canvass_item_review_note');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('canvass_table') && Schema::hasColumn('canvass_table', 'canvass_review_images')) {
            Schema::table('canvass_table', function (Blueprint $table) {
                $table->dropColumn('canvass_review_images');
            });
        }

        if (Schema::hasTable('canvass_items_table') && Schema::hasColumn('canvass_items_table', 'canvass_item_review_images')) {
            Schema::table('canvass_items_table', function (Blueprint $table) {
                $table->dropColumn('canvass_item_review_images');
            });
        }
    }
};
