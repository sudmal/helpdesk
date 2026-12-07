<?php

namespace App\Services;

class HealthReportService
{
    private const BACKUPS_DIR = '/var/backups/helpdesk';

    public function collect(): array
    {
        $disk        = $this->disk();
        $diskHistory = $this->diskHistory();

        return [
            'disk'               => $disk,
            'disk_history'       => $diskHistory,
            'disk_forecast_days' => $this->diskForecastDays($diskHistory, $disk['total_bytes']),
            'smart'    => $this->smart(),
            'raid'     => $this->raid(),
            'cpu'      => $this->cpu(),
            'memory'   => $this->memory(),
            'uptime'   => $this->uptime(),
            'services' => $this->services(),
            'backups'  => $this->backups(),
            'history'  => $this->history(),
        ];
    }

    private function backups(): array
    {
        if (!is_dir(self::BACKUPS_DIR)) {
            return [];
        }

        return collect(scandir(self::BACKUPS_DIR))
            ->reject(fn ($f) => in_array($f, ['.', '..']))
            ->map(fn ($f) => [
                'name'  => $f,
                'size'  => filesize(self::BACKUPS_DIR . '/' . $f),
                'mtime' => filemtime(self::BACKUPS_DIR . '/' . $f),
            ])
            ->sortByDesc('mtime')
            ->values()
            ->all();
    }

    private function disk(): array
    {
        $total = disk_total_space('/');
        $free  = disk_free_space('/');
        $used  = $total - $free;

        return [
            'total_bytes' => $total,
            'used_bytes'  => $used,
            'free_bytes'  => $free,
            'used_pct'    => $total > 0 ? round($used / $total * 100, 1) : null,
        ];
    }

    // SMART требует прямого доступа к /dev/sda, который PHP-FPM намеренно не
    // имеет (PrivateDevices в systemd-юните — не ослабляем ради этого таба).
    // Вместо этого читаем снимок, который каждые 10 минут пишет root через
    // smart-snapshot.timer — см. /usr/local/bin/smart-snapshot.sh.
    private const SNAPSHOT_PATH = '/var/cache/vega8-smart.json';

    private function smart(): ?array
    {
        if (!is_file(self::SNAPSHOT_PATH)) {
            return null;
        }

        $raw = @file_get_contents(self::SNAPSHOT_PATH);
        if (!$raw) {
            return null;
        }

        $data = json_decode($raw, true);
        if (!is_array($data) || !isset($data['smart_status'])) {
            \Log::warning('HealthReportService: не удалось разобрать снимок smartctl', ['raw' => $raw]);
            return null;
        }

        $attrs = collect($data['ata_smart_attributes']['table'] ?? []);
        $find  = fn (int $id) => $attrs->firstWhere('id', $id);

        $lifetimeRemaining = $find(202);
        $reallocated       = $find(5);

        return [
            'passed'              => (bool) ($data['smart_status']['passed'] ?? false),
            'lifetime_remain_pct' => $lifetimeRemaining['value'] ?? null,
            'reallocated_blocks'  => $reallocated['raw']['value'] ?? null,
            'power_on_hours'      => $data['power_on_time']['hours'] ?? null,
            'temperature_c'       => $data['temperature']['current'] ?? null,
            'snapshot_at'         => filemtime(self::SNAPSHOT_PATH),
        ];
    }

    // Аппаратный RAID (HP Smart Array/ssacli) есть не на всех серверах (на
    // текущем проде vega8.ru — обычный SATA-диск без контроллера) — тогда
    // снимок пишет {"available": false} или файла нет вовсе, и этот блок
    // просто не показывается. Тот же паттерн, что smart()/history() выше:
    // root читает контроллер через raid-snapshot.timer, PHP только читает
    // JSON — см. /usr/local/bin/raid-snapshot.py.
    private const RAID_SNAPSHOT_PATH = '/var/cache/vega8-raid.json';

    private function raid(): ?array
    {
        if (!is_file(self::RAID_SNAPSHOT_PATH)) {
            return null;
        }

        $raw = @file_get_contents(self::RAID_SNAPSHOT_PATH);
        if (!$raw) {
            return null;
        }

        $data = json_decode($raw, true);
        if (!is_array($data) || !($data['available'] ?? false)) {
            return null;
        }

        return $data;
    }

    private function cpu(): array
    {
        $load = sys_getloadavg();

        return [
            'load1'  => $load[0] ?? null,
            'load5'  => $load[1] ?? null,
            'load15' => $load[2] ?? null,
            'cores'  => (int) (shell_exec('nproc') ?: 0),
        ];
    }

    private function memory(): array
    {
        $meminfo = @file_get_contents('/proc/meminfo');
        if (!$meminfo) {
            return [];
        }

        preg_match_all('/^(\w+):\s+(\d+)\s+kB$/m', $meminfo, $matches, PREG_SET_ORDER);
        $kb = [];
        foreach ($matches as $m) {
            $kb[$m[1]] = (int) $m[2];
        }

        $totalKb     = $kb['MemTotal'] ?? 0;
        $availableKb = $kb['MemAvailable'] ?? 0;
        $swapTotalKb = $kb['SwapTotal'] ?? 0;
        $swapFreeKb  = $kb['SwapFree'] ?? 0;

        return [
            'total_bytes'      => $totalKb * 1024,
            'available_bytes'  => $availableKb * 1024,
            'used_bytes'       => ($totalKb - $availableKb) * 1024,
            'used_pct'         => $totalKb > 0 ? round(($totalKb - $availableKb) / $totalKb * 100, 1) : null,
            'swap_total_bytes' => $swapTotalKb * 1024,
            'swap_used_bytes'  => ($swapTotalKb - $swapFreeKb) * 1024,
        ];
    }

    // История CPU/RAM за последний час для графика на вкладке "Здоровье сервера".
    // PHP видит только МГНОВЕННЫЙ снимок (sys_getloadavg/meminfo на момент запроса)
    // -- historyю копит root через resource-snapshot.timer раз в минуту, тем же
    // паттерном, что и SMART выше (root пишет в /var/cache, PHP-FPM только читает).
    private const HISTORY_PATH = '/var/cache/vega8-resource-history.jsonl';

    // История занятости диска за ~90 дней для графика и прогноза на вкладке
    // "Здоровье сервера" -- disk-history-snapshot.timer пишет раз в сутки,
    // тот же паттерн root-пишет/www-data-читает, что и history() выше.
    private const DISK_HISTORY_PATH = '/var/cache/vega8-disk-history.jsonl';

    private function history(): array
    {
        if (!is_file(self::HISTORY_PATH)) {
            return [];
        }

        $raw = @file_get_contents(self::HISTORY_PATH);
        if (!$raw) {
            return [];
        }

        $cutoff = now()->timestamp - 3600;
        $rows   = [];
        foreach (explode("\n", trim($raw)) as $line) {
            if ($line === '') {
                continue;
            }
            $row = json_decode($line, true);
            if (!is_array($row) || !isset($row['ts']) || $row['ts'] < $cutoff) {
                continue;
            }
            $rows[] = [
                'ts'           => $row['ts'],
                'load1'        => $row['load1'] ?? null,
                'mem_used_pct' => $row['mem_used_pct'] ?? null,
            ];
        }

        return $rows;
    }

    private function diskHistory(): array
    {
        if (!is_file(self::DISK_HISTORY_PATH)) {
            return [];
        }

        $raw = @file_get_contents(self::DISK_HISTORY_PATH);
        if (!$raw) {
            return [];
        }

        $rows = [];
        foreach (explode("\n", trim($raw)) as $line) {
            if ($line === '') {
                continue;
            }
            $row = json_decode($line, true);
            if (!is_array($row) || !isset($row['ts'], $row['used_bytes'], $row['total_bytes'])) {
                continue;
            }
            $rows[] = [
                'ts'          => $row['ts'],
                'used_bytes'  => $row['used_bytes'],
                'total_bytes' => $row['total_bytes'],
                'used_pct'    => $row['total_bytes'] > 0 ? round($row['used_bytes'] / $row['total_bytes'] * 100, 1) : null,
            ];
        }

        return $rows;
    }

    // Линейная регрессия used_bytes(ts) по накопленной истории -- прогноз,
    // через сколько дней место закончится при текущем темпе роста. null,
    // если точек мало или тренд не растёт (уменьшение/стабильность пугать
    // пользователя не должно).
    private function diskForecastDays(array $history, int $totalBytes): ?int
    {
        $n = count($history);
        if ($n < 3) {
            return null;
        }

        $sumX = $sumY = $sumXY = $sumXX = 0;
        $t0 = $history[0]['ts'];
        foreach ($history as $row) {
            $x = $row['ts'] - $t0;
            $y = $row['used_bytes'];
            $sumX  += $x;
            $sumY  += $y;
            $sumXY += $x * $y;
            $sumXX += $x * $x;
        }

        $denom = $n * $sumXX - $sumX * $sumX;
        if ($denom == 0) {
            return null;
        }

        $slope = ($n * $sumXY - $sumX * $sumY) / $denom; // байт/сек
        if ($slope <= 0) {
            return null;
        }

        $lastUsed = end($history)['used_bytes'];
        $remainingBytes = $totalBytes - $lastUsed;
        if ($remainingBytes <= 0) {
            return 0;
        }

        return (int) round(($remainingBytes / $slope) / 86400);
    }

    private function uptime(): ?float
    {
        $raw = @file_get_contents('/proc/uptime');
        if (!$raw) {
            return null;
        }

        return (float) explode(' ', trim($raw))[0];
    }

    /**
     * Список проблем по отчёту collect() — общая логика для алертов и для
     * подсветки проблемных значений на вкладке в Настройках.
     * @return string[] человекочитаемые описания найденных проблем
     */
    public function evaluateAnomalies(array $report): array
    {
        $issues = [];

        if (($report['disk']['used_pct'] ?? 0) >= 90) {
            $issues[] = "Диск заполнен на {$report['disk']['used_pct']}%";
        }

        if (($report['disk_forecast_days'] ?? null) !== null && $report['disk_forecast_days'] <= 14) {
            $issues[] = "Прогноз: место на диске закончится примерно через {$report['disk_forecast_days']} дн.";
        }

        // Бэкап — раз в сутки в 03:00, порог с запасом на случай задержки
        $lastBackup = collect($report['backups'])->max('mtime');
        if ($lastBackup === null) {
            $issues[] = 'Бэкапы не найдены';
        } elseif (now()->timestamp - $lastBackup > 30 * 3600) {
            $hoursAgo = round((now()->timestamp - $lastBackup) / 3600);
            $issues[] = "Последний бэкап был {$hoursAgo} ч. назад";
        }

        $smart = $report['smart'];
        if ($smart !== null) {
            if ($smart['passed'] === false) {
                $issues[] = 'SMART: диск сообщает об ошибке (health check failed)';
            }
            if (($smart['reallocated_blocks'] ?? 0) > 0) {
                $issues[] = "SMART: обнаружены reallocated-блоки ({$smart['reallocated_blocks']})";
            }
            if ($smart['lifetime_remain_pct'] !== null && $smart['lifetime_remain_pct'] < 10) {
                $issues[] = "SMART: ресурс SSD на исходе — осталось {$smart['lifetime_remain_pct']}%";
            }
        }

        foreach (($report['raid']['controllers'] ?? []) as $ctrl) {
            $model = $ctrl['model'] ?? 'RAID-контроллер';
            if (($ctrl['controller_status'] ?? 'OK') !== 'OK') {
                $issues[] = "{$model}: статус контроллера — {$ctrl['controller_status']}";
            }
            if (str_contains((string) ($ctrl['battery_status'] ?? ''), 'Fail')) {
                $issues[] = "{$model}: батарея/конденсатор кэша — {$ctrl['battery_status']}";
            }
            foreach (($ctrl['arrays'] ?? []) as $array) {
                if (($array['status'] ?? 'OK') !== 'OK') {
                    $issues[] = "{$model}: массив {$array['name']} в статусе {$array['status']}";
                }
                foreach (($array['physical_drives'] ?? []) as $pd) {
                    if (($pd['status'] ?? 'OK') !== 'OK') {
                        $issues[] = "{$model}: диск {$pd['id']} ({$pd['model']}) в статусе {$pd['status']}";
                    }
                }
            }
        }

        foreach ($report['services'] as $service) {
            if (!$service['active']) {
                $issues[] = "Сервис не активен: {$service['name']}";
            }
        }

        if (($report['memory']['used_pct'] ?? 0) >= 95) {
            $issues[] = "Память заполнена на {$report['memory']['used_pct']}%";
        }

        $cores = $report['cpu']['cores'] ?: 1;
        if (($report['cpu']['load1'] ?? 0) > $cores * 4) {
            $issues[] = "Высокая нагрузка CPU: load1={$report['cpu']['load1']} при {$cores} ядрах";
        }

        return $issues;
    }

    private function services(): array
    {
        // tg-tunnel остановлен и отключён 2026-11-23 -- доставка Telegram
        // переехала на HTTPS-релей mail.megatren.eu:54219 (внешний сервер,
        // не локальный systemd-юнит, тут нечего мониторить), см. память
        // project-telegram-relay-megatren-20261123.
        $names = ['nginx', 'php8.2-fpm', 'mariadb', 'redis-server', 'supervisor', 'fail2ban'];
        $cmd   = 'systemctl is-active ' . implode(' ', $names) . ' 2>&1';
        $out   = trim((string) shell_exec($cmd));
        $lines = $out !== '' ? explode("\n", $out) : [];

        $result = [];
        foreach ($names as $i => $name) {
            $result[] = [
                'name'   => $name,
                'active' => ($lines[$i] ?? '') === 'active',
            ];
        }

        return $result;
    }
}
