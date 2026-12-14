<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ticket_types', function (Blueprint $table) {
            $table->boolean('connection_only')->default(false);
        });

        DB::table('ticket_types')
            ->whereIn('name', ['Подключение', 'Перекл. на PON', 'Переключение на PON'])
            ->update(['connection_only' => true]);
    }

    public function down(): void
    {
        Schema::table('ticket_types', fn (Blueprint $table) => $table->dropColumn('connection_only'));
    }
};
