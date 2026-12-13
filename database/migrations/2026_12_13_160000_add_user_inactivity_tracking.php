<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('last_access_at')->nullable();
            $table->timestamp('inactivity_started_at')->nullable();
            $table->text('description')->nullable();
        });

        DB::table('users')->where('is_active', true)
            ->update(['inactivity_started_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['last_access_at', 'inactivity_started_at', 'description']);
        });
    }
};
