<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('addresses', function (Blueprint $table) {
            // Дедуп по городу+дому (без улицы -- она сверяется в PHP через
            // normalizeStreet) используется и в AddressController::store()/
            // update(), и в AddressSyncController -- существующие составные
            // индексы начинаются с city+street+building, не помогают запросу
            // без street посередине.
            $table->index(['city', 'building'], 'addr_city_building');
        });
    }

    public function down(): void
    {
        Schema::table('addresses', function (Blueprint $table) {
            $table->dropIndex('addr_city_building');
        });
    }
};
