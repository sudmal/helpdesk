<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            Schema::table('addresses', function (Blueprint $table) {
                $table->unique('lanbilling_id');
                $table->unique('felix_id');
                $table->dropIndex(['lanbilling_id']);
                $table->dropIndex(['felix_id']);
            });
            return;
        }

        $this->alterIndexes(
            'ADD UNIQUE INDEX addresses_lanbilling_id_unique (lanbilling_id),
             ADD UNIQUE INDEX addresses_felix_id_unique (felix_id),
             DROP INDEX addresses_lanbilling_id_index,
             DROP INDEX addresses_felix_id_index'
        );
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            Schema::table('addresses', function (Blueprint $table) {
                $table->index('lanbilling_id');
                $table->index('felix_id');
                $table->dropUnique(['lanbilling_id']);
                $table->dropUnique(['felix_id']);
            });
            return;
        }

        $this->alterIndexes(
            'ADD INDEX addresses_lanbilling_id_index (lanbilling_id),
             ADD INDEX addresses_felix_id_index (felix_id),
             DROP INDEX addresses_lanbilling_id_unique,
             DROP INDEX addresses_felix_id_unique'
        );
    }

    private function alterIndexes(string $operations): void
    {
        $waitTimeout = (int) DB::scalar('SELECT @@SESSION.lock_wait_timeout');
        DB::statement('SET SESSION lock_wait_timeout = 2');

        try {
            DB::statement("ALTER TABLE addresses {$operations}, ALGORITHM=INPLACE, LOCK=NONE");
        } finally {
            DB::statement("SET SESSION lock_wait_timeout = {$waitTimeout}");
        }
    }
};
