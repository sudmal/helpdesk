<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->string('short_name', 10)->nullable()->after('name');
            $table->string('color', 7)->default('#6B7280')->after('short_name');
        });

        // Бэйдж отдела (список заявок/подключений, календарь) читает цвет и
        // сокращение прямо из этой таблицы -- заполняем те же значения,
        // что раньше были зашиты в JS-картах по slug (теперь карты убраны).
        $values = [
            'tp'              => ['short_name' => 'ТП',  'color' => '#1D4ED8'],
            'montage'         => ['short_name' => 'Мон', 'color' => '#047857'],
            'subscriber_dept' => ['short_name' => 'АО',  'color' => '#B45309'],
            'peo'             => ['short_name' => 'ПЭО', 'color' => '#6D28D9'],
            'logistics'       => ['short_name' => 'Лог', 'color' => '#C2410C'],
        ];
        foreach ($values as $slug => $v) {
            DB::table('departments')->where('slug', $slug)->update($v);
        }
    }

    public function down(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->dropColumn(['short_name', 'color']);
        });
    }
};
