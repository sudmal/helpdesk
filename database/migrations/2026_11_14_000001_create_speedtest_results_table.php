<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Результаты внутреннего speedtest (speed.vega8.ru, OpenSpeedTest на сервере
// Astra/IPTV). Приходят по API (POST /api/public/speedtest-results) с nginx
// самого speedtest-сервера -- отчёт "Speedtest" во вкладке Отчёты.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('speedtest_results', function (Blueprint $table) {
            $table->id();
            $table->string('client_ip', 45)->index();
            $table->decimal('download_mbps', 10, 3);
            $table->decimal('upload_mbps', 10, 3);
            $table->decimal('ping_ms', 8, 1)->nullable();
            $table->decimal('jitter_ms', 8, 1)->nullable();
            $table->decimal('data_down_mb', 10, 3)->nullable();
            $table->decimal('data_up_mb', 10, 3)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->string('server', 64)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('speedtest_results');
    }
};
