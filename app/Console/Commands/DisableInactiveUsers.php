<?php

namespace App\Console\Commands;

use App\Models\SystemSetting;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class DisableInactiveUsers extends Command
{
    protected $signature = 'helpdesk:disable-inactive-users {--dry-run : Only count affected accounts}';

    protected $description = 'Disable accounts that have not accessed HelpDesk within the configured period';

    public function handle(): int
    {
        $at = now();
        $days = max(1, (int) SystemSetting::get('user_inactivity_days', User::DEFAULT_INACTIVITY_DAYS));
        $cutoff = $at->copy()->subDays($days);

        if ($this->option('dry-run')) {
            $this->info('Eligible accounts: '.$this->eligible($cutoff)->count());

            return self::SUCCESS;
        }

        $disabled = 0;
        $this->eligible($cutoff)->select('id')->chunkById(100, function ($users) use ($cutoff, $at, &$disabled) {
            foreach ($users as $candidate) {
                $disabled += DB::transaction(function () use ($candidate, $cutoff, $at) {
                    $user = $this->eligible($cutoff)->lockForUpdate()->find($candidate->id);
                    if (!$user) {
                        return 0;
                    }

                    $note = 'Отключён по неактивности '.$at->format('d.m.Y H:i');
                    $description = rtrim((string) $user->description);
                    $user->forceFill([
                        'is_active' => false,
                        'remember_token' => null,
                        'description' => $description === '' ? $note : $description."\n".$note,
                    ])->save();
                    $user->tokens()->delete();

                    return 1;
                }, 3);
            }
        });

        $this->info("Disabled accounts: {$disabled}");

        return self::SUCCESS;
    }

    private function eligible(CarbonInterface $cutoff): Builder
    {
        return User::query()->where('is_active', true)->where('is_superadmin', false)
            ->where(fn (Builder $q) => $q->whereNull('created_at')->orWhere('created_at', '<=', $cutoff))
            ->where(fn (Builder $q) => $q->whereNull('last_access_at')->orWhere('last_access_at', '<=', $cutoff))
            ->where(fn (Builder $q) => $q->whereNull('inactivity_started_at')->orWhere('inactivity_started_at', '<=', $cutoff));
    }
}
