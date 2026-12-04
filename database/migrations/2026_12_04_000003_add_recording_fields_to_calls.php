<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('calls', function (Blueprint $table) {
            // UNIQUEID из CDR МИКО (cdr_general.UNIQUEID) -- ключ идемпотентности
            // пуша записи разговора, чтобы повтор/ретрай curl не плодил дубли.
            $table->string('uniqueid', 64)->nullable()->unique()->after('id');
            $table->unsignedInteger('duration')->nullable()->after('wait_seconds');
            $table->string('disposition', 20)->nullable()->after('duration');
            // Путь на диске Хелпдеска (storage/app, приватный disk) -- null,
            // если записи ещё нет (звонок без записи) ИЛИ она уже вычищена
            // ротацией (helpdesk:prune-call-recordings) -- метаданные звонка
            // (duration/disposition) при этом остаются навсегда.
            $table->string('recording_path')->nullable()->after('disposition');
        });
    }

    public function down(): void
    {
        Schema::table('calls', function (Blueprint $table) {
            $table->dropColumn(['uniqueid', 'duration', 'disposition', 'recording_path']);
        });
    }
};
