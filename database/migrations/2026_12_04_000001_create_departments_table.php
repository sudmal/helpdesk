<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('slug', 50)->unique();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('department_id')->nullable()->after('role_id')
                ->constrained()->nullOnDelete();
        });

        // Отдел -- орг.единица, не то же самое, что роль (права доступа).
        // Нескольким ролям соответствует один реальный отдел (Оператор ТП +
        // Начальник ТП -- оба отдел "ТП", просто разный ранг; Бригадир +
        // Монтажник -- оба "Монтаж"). У Администратора отдел НЕ выводится
        // из роли автоматически -- админ-права дают разным людям из разных
        // настоящих отделов (повод завести эту таблицу вообще), для них
        // department_id остаётся NULL до ручной простановки.
        $departments = [
            ['name' => 'ТП',        'slug' => 'tp',              'sort_order' => 1, 'role_slugs' => ['head_support', 'operator']],
            ['name' => 'Монтаж',    'slug' => 'montage',         'sort_order' => 2, 'role_slugs' => ['foreman', 'technician']],
            ['name' => 'Абонотдел', 'slug' => 'subscriber_dept', 'sort_order' => 3, 'role_slugs' => ['subscriber_dept']],
            ['name' => 'ПЭО',       'slug' => 'peo',             'sort_order' => 4, 'role_slugs' => ['peo']],
            ['name' => 'Логистика', 'slug' => 'logistics',        'sort_order' => 5, 'role_slugs' => ['logistics']],
        ];

        foreach ($departments as $d) {
            $departmentId = DB::table('departments')->insertGetId([
                'name'       => $d['name'],
                'slug'       => $d['slug'],
                'sort_order' => $d['sort_order'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $roleIds = DB::table('roles')->whereIn('slug', $d['role_slugs'])->pluck('id');
            if ($roleIds->isNotEmpty()) {
                DB::table('users')->whereIn('role_id', $roleIds)->update(['department_id' => $departmentId]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('department_id');
        });
        Schema::dropIfExists('departments');
    }
};
