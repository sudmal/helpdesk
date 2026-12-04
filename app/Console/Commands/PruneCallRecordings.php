<?php

namespace App\Console\Commands;

use App\Models\Call;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PruneCallRecordings extends Command
{
    protected $signature   = 'helpdesk:prune-call-recordings {--days=365 : Удалять файлы записей старше N дней}';
    protected $description = 'Удалить файлы записей разговоров старше N дней (метаданные звонка -- duration/disposition -- остаются)';

    public function handle(): int
    {
        $days = (int) $this->option('days');
        $old  = Call::whereNotNull('recording_path')
            ->where('called_at', '<', now()->subDays($days))
            ->get();

        foreach ($old as $call) {
            Storage::disk('local')->delete($call->recording_path);
            $call->update(['recording_path' => null]);
        }

        $this->info("Удалено файлов записей: {$old->count()}");
        return 0;
    }
}
