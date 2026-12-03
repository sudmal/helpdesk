<?php

namespace App\Console\Commands;

use App\Models\IvrLog;
use Illuminate\Console\Command;

class PruneIvrLogs extends Command
{
    protected $signature   = 'helpdesk:prune-ivr-logs {--days=730 : Удалять записи старше N дней}';
    protected $description = 'Удалить из базы старые логи ответов биллинга по IVR-звонкам';

    public function handle(): int
    {
        $days    = (int) $this->option('days');
        $deleted = IvrLog::where('created_at', '<', now()->subDays($days))->delete();

        $this->info("Удалено логов IVR: {$deleted}");
        return 0;
    }
}
