<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('helpdesk:disable-inactive-users')->hourly()->withoutOverlapping();

// Утренняя сводка и вечерний отчёт — запускаются каждую минуту, время задаётся в настройках
Schedule::command('helpdesk:daily-summary --scheduled')->everyMinute()->withoutOverlapping()->runInBackground();
Schedule::command('helpdesk:evening-report --scheduled')->everyMinute()->withoutOverlapping()->runInBackground();

// Автозакрытие просроченных — каждую ночь в 03:00
Schedule::command('helpdesk:close-overdue --days=30')
    ->dailyAt('03:00')
    ->withoutOverlapping()
    ->runInBackground();

Schedule::command('helpdesk:morning-report --scheduled')->everyMinute()->withoutOverlapping()->runInBackground();

// Очистка неопределённых звонков (без адреса из биллинга) старше 2 дней — каждую ночь в 03:30
Schedule::command('helpdesk:prune-calls --days=2')
    ->dailyAt('03:30')
    ->withoutOverlapping()
    ->runInBackground();

// Очистка логов ответов биллинга по IVR-звонкам старше 2 лет --
// без ротации росли бесконечно 2026-12-03; срок сознательно длинный --
// эти записи имеют реальную ценность для расследования багов биллинга.
Schedule::command('helpdesk:prune-ivr-logs --days=730')
    ->dailyAt('03:35')
    ->withoutOverlapping()
    ->runInBackground();

// Удаляет только файлы записей разговора старше года (метаданные звонка --
// duration/disposition -- остаются навсегда), см. project «MIKO call recordings».
Schedule::command('helpdesk:prune-call-recordings --days=365')
    ->dailyAt('03:40')
    ->withoutOverlapping()
    ->runInBackground();

// Агрегация почасовой статистики звонков:
// -- в 00:05 за вчера (полные данные за истёкшие сутки)
Schedule::command('helpdesk:aggregate-call-stats')
    ->dailyAt('00:05')
    ->withoutOverlapping()
    ->runInBackground();
// -- каждый час за сегодня (чтобы текущий день отображался в отчёте)
Schedule::command('helpdesk:aggregate-call-stats today')
    ->hourly()
    ->withoutOverlapping()
    ->runInBackground();

// Отчёты по сменам -- генерирует итог для каждой завершившейся смены
// (раз в 5 минут, идемпотентно: пропускает уже посчитанные)
Schedule::command('helpdesk:generate-shift-reports')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->runInBackground();

// Автоназначение территории новым улицам без эталона (геокодирование +
// ближайший сосед) -- см. AddressSyncController (там же territory_id
// подставляется сразу по большинству для уже известных улиц). Раз в сутки
// достаточно: новых улиц мало, а Nominatim даёт максимум 1 запрос/сек.
Schedule::command('addresses:backfill-territories')
    ->dailyAt('03:45')
    ->withoutOverlapping()
    ->runInBackground();

// Здоровье сервера (диск/SMART/CPU/RAM/сервисы) -- алерт админу при аномалиях.
// Раньше жил только в App\Console\Kernel::schedule(), который в Laravel 11
// не подключён (bootstrap/app.php регистрирует расписание только отсюда) --
// поэтому фактически никогда не запускался.
Schedule::command('helpdesk:check-health')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->runInBackground();