<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // addr_city_street (city, street) -- строгий префикс addr_city_street_building
        // (city, street, building), созданного той же исходной миграцией. Любой
        // запрос, который мог использовать первый, с тем же успехом использует
        // второй -- индекс просто лишний, занимает место и чуть замедляет запись.
        // Проверка на существование -- на проде индекс уже был удалён вручную
        // 2026-12-03 во время анализа БД, миграция лишь фиксирует это в схеме.
        $exists = DB::selectOne(
            "SELECT 1 FROM information_schema.statistics
             WHERE table_schema = DATABASE() AND table_name = 'addresses' AND index_name = 'addr_city_street'
             LIMIT 1"
        );
        if ($exists) {
            DB::statement('ALTER TABLE addresses DROP INDEX addr_city_street');
        }
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE addresses ADD INDEX addr_city_street (city, street)");
    }
};
