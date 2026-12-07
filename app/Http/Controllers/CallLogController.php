<?php

namespace App\Http\Controllers;

use App\Models\Call;
use App\Models\IvrLog;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class CallLogController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->hasPermission('calls.view'), 403);

        $q = Call::with('address')->latest('called_at');

        if ($request->filled('phone')) {
            $digits = preg_replace('/\D/', '', $request->phone);
            $suffix = substr($digits, -7);
            $q->where('phone', 'like', "%{$suffix}");
        }
        if ($request->filled('address')) {
            $parts     = preg_split('/\s+/', trim($request->address));
            $textParts = [];
            $numParts  = [];
            foreach ($parts as $part) {
                if ($part === '') continue;
                if (preg_match('/^\d+$/', $part)) {
                    $numParts[] = $part;
                } else {
                    $textParts[] = $part;
                }
            }
            $q->where(function ($query) use ($textParts, $numParts) {
                foreach ($textParts as $text) {
                    $query->where('address_string', 'like', '%' . $text . '%');
                }
                if (isset($numParts[0])) {
                    $query->where('address_string', 'like', '%дом ' . $numParts[0] . '%');
                }
                if (isset($numParts[1])) {
                    $query->where('address_string', 'like', '%кв ' . $numParts[1] . '%');
                }
            });
        }
        // default to today if no date filter provided (initial load)
        $dateFrom = $request->has('date_from') ? $request->date_from : now()->toDateString();
        $dateTo   = $request->has('date_to')   ? $request->date_to   : now()->toDateString();
        if ($dateFrom) { $q->whereDate('called_at', '>=', $dateFrom); }
        if ($dateTo)   { $q->whereDate('called_at', '<=', $dateTo);   }
        if ($request->matched === 'yes') {
            $q->whereNotNull('address_id');
        } elseif ($request->matched === 'no') {
            $q->whereNull('address_id');
        }
        if ($request->filled('queue_status')) {
            $q->where('queue_status', $request->queue_status);
        }
        if ($request->filled('ivr_action')) {
            $ivrAction = $request->ivr_action;
            $q->whereExists(function ($sub) use ($ivrAction) {
                $sub->from('ivr_logs')
                    ->whereColumn('ivr_logs.phone', 'calls.phone')
                    ->where('ivr_logs.action', $ivrAction)
                    ->whereRaw('ivr_logs.created_at BETWEEN DATE_SUB(calls.called_at, INTERVAL 30 MINUTE) AND DATE_ADD(calls.called_at, INTERVAL 2 MINUTE)');
            });
        }

        $qStats = clone $q;
        $stats = [
            'total'     => (clone $qStats)->count(),
            'answered'  => (clone $qStats)->where('queue_status', 'answered')->count(),
            'missed'    => (clone $qStats)->where('queue_status', 'missed')->count(),
            'no_status' => (clone $qStats)->whereNull('queue_status')->count(),
        ];

        $calls = $q->paginate(50)->withQueryString();

        // Обогащаем IVR-данными: для каждого звонка — последняя запись ivr_logs в окне [-30..+2] мин
        $callsData = $calls->getCollection();
        if ($callsData->isNotEmpty()) {
            $phones   = $callsData->pluck('phone')->unique()->values()->all();
            $minDate  = Carbon::parse($callsData->min('called_at'))->subMinutes(30);
            $maxDate  = Carbon::parse($callsData->max('called_at'))->addMinutes(2);

            $ivrMap = IvrLog::whereIn('phone', $phones)
                ->whereBetween('created_at', [$minDate, $maxDate])
                ->orderBy('created_at', 'desc')
                ->get()
                ->groupBy('phone');

            $filterAction = $request->filled('ivr_action') ? $request->ivr_action : null;
            $callsData->transform(function ($call) use ($ivrMap, $filterAction) {
                $calledAt = Carbon::parse($call->called_at);
                $logs = $ivrMap->get($call->phone) ?? collect();
                // Если активен фильтр по action — берём первый совпадающий лог в окне
                // Иначе — просто первый (самый свежий) в окне [-30..+2] мин
                $ivr = $logs->first(function ($log) use ($calledAt, $filterAction) {
                    $t = Carbon::parse($log->created_at);
                    $inWindow = $t->between($calledAt->copy()->subMinutes(30), $calledAt->copy()->addMinutes(2));
                    if (!$inWindow) return false;
                    if ($filterAction !== null && $log->action !== $filterAction) return false;
                    return true;
                });
                // Если фильтр есть, но с нужным action не нашли — берём любой в окне (fallback)
                if ($ivr === null && $filterAction !== null) {
                    $ivr = $logs->first(function ($log) use ($calledAt) {
                        $t = Carbon::parse($log->created_at);
                        return $t->between($calledAt->copy()->subMinutes(30), $calledAt->copy()->addMinutes(2));
                    });
                }
                $call->ivr_subscriber_name = $ivr?->subscriber_name;
                $call->ivr_agreement_num   = $ivr?->agreement_num;
                $call->ivr_address         = $ivr?->address;
                $call->ivr_balance         = $ivr?->balance;
                $call->ivr_blocked         = $ivr?->blocked;
                $call->ivr_action          = $ivr?->action;
                return $call;
            });
        }

        return Inertia::render('Calls/Index', [
            'canViewReports'  => $request->user()->isAdmin() || $request->user()->isHeadSupport() || $request->user()->hasPermission('reports.view'),
            'calls'   => $calls,
            'stats'   => $stats,
            'filters' => array_merge(
                $request->only(['phone', 'address', 'matched', 'queue_status', 'ivr_action']),
                ['date_from' => $dateFrom, 'date_to' => $dateTo]
            ),
            'actionLabels'  => IvrLog::$actionLabels,
            'blockedLabels' => IvrLog::$blockedLabels,
            'showSessionIcon' => (bool) \App\Models\SystemSetting::get('calls_show_session_icon', true),
            'canAccessRecordings' => $request->user()->canAccessCallRecordings() || app(\App\Services\LoginThrottleService::class)->isWhitelisted($request->ip()),
        ]);
    }

    /** Прослушивание записи разговора -- файл лежит на приватном disk 'local',
     * отдаётся только через этот авторизованный маршрут, никакой публичной ссылки. */
    public function recording(\App\Models\Call $call)
    {
        abort_unless(request()->user()->hasPermission('calls.view'), 403);
        // Прослушивание разговоров с абонентами -- доверенная сеть ИЛИ отделы ТП/АО/админ.
        abort_unless(
            request()->user()->canAccessCallRecordings()
            || app(\App\Services\LoginThrottleService::class)->isWhitelisted(request()->ip()),
            403,
            "Запись доступна отделам ТП/АО/администратору либо из доверенной сети."
        );
        abort_unless($call->recording_path && Storage::disk('local')->exists($call->recording_path), 404);

        // Storage::response() отдаёт StreamedResponse -- она не умеет в HTTP
        // Range, поэтому плеер не может перемотать на середину записи (браузер
        // шлёт Range: bytes=.., а сервер всегда отвечал 200 с полным файлом).
        // response()->file() -- BinaryFileResponse, Range/206 обрабатывается
        // автоматически (Router::toResponse() вызывает $response->prepare()).
        return response()->file(Storage::disk('local')->path($call->recording_path), [
            'Content-Disposition' => 'inline',
        ]);
    }

    /** Скачивание той же записи с Content-Disposition: attachment (плеер отдаёт inline). */
    public function downloadRecording(\App\Models\Call $call)
    {
        abort_unless(request()->user()->hasPermission('calls.view'), 403);
        abort_unless(
            request()->user()->canAccessCallRecordings()
            || app(\App\Services\LoginThrottleService::class)->isWhitelisted(request()->ip()),
            403,
            "Запись доступна отделам ТП/АО/администратору либо из доверенной сети."
        );
        abort_unless($call->recording_path && Storage::disk('local')->exists($call->recording_path), 404);

        $phone = preg_replace('/[^0-9]/', '', (string) $call->phone) ?: 'unknown';
        $name  = 'call_' . $phone . '_' . $call->called_at->format('Y-m-d_Hi') . '.mp3';

        return Storage::disk('local')->download($call->recording_path, $name);
    }
}