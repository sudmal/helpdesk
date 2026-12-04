<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('addresses', function (Blueprint $table) {
            $table->string('felix_id')->nullable()->after('lanbilling_data');
            $table->json('felix_data')->nullable()->after('felix_id');
            $table->index('felix_id');
        });
    }

    public function down(): void
    {
        Schema::table('addresses', function (Blueprint $table) {
            $table->dropIndex(['felix_id']);
            $table->dropColumn(['felix_id', 'felix_data']);
        });
    }
};
