<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('report_sla_settings_table')) {
            Schema::create('report_sla_settings_table', function (Blueprint $table) {
                $table->id('report_sla_setting_id');
                $table->string('priority', 20)->unique();
                $table->unsignedInteger('response_hours');
                $table->unsignedInteger('resolution_hours');
                $table->timestamps();
            });

            $now = now();
            DB::table('report_sla_settings_table')->insert([
                ['priority' => 'Critical', 'response_hours' => 1, 'resolution_hours' => 4, 'created_at' => $now, 'updated_at' => $now],
                ['priority' => 'High', 'response_hours' => 4, 'resolution_hours' => 24, 'created_at' => $now, 'updated_at' => $now],
                ['priority' => 'Medium', 'response_hours' => 24, 'resolution_hours' => 72, 'created_at' => $now, 'updated_at' => $now],
                ['priority' => 'Low', 'response_hours' => 48, 'resolution_hours' => 168, 'created_at' => $now, 'updated_at' => $now],
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('report_sla_settings_table');
    }
};
