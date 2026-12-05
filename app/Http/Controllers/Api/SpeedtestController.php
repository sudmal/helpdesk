<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SpeedtestResult;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Приём результатов внутреннего speedtest (OpenSpeedTest на speed.vega8.ru).
 *
 * Вызывается СЕРВЕРОМ speedtest (nginx проксирует браузерный POST и подставляет
 * токен), не браузером абонента -- токен не светится в JS. Тот же паттерн, что
 * ConnectionRequestController::storeFromWebsite(): Bearer-токен + опциональный
 * IP-allowlist.
 *
 * Формат тела -- как его шлёт OpenSpeedTest (saveData): сырая строка
 *   https://<host>/results/show.php?&d=<вниз Мбит/с>&u=<вверх>&p=<пинг мс>&j=<джиттер мс>&dd=<МБ вниз>&ud=<МБ вверх>&ua=<User-Agent>
 * Поддерживается и обычный JSON/form с теми же ключами (d,u,p,j,dd,ud,ua).
 * Реальный IP клиента приходит в заголовке X-Speedtest-Client-IP (его ставит nginx).
 */
class SpeedtestController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $allowedIps = array_filter(array_map('trim', explode(',', (string) config('services.speedtest_intake.allowed_ips', ''))));
        if (!empty($allowedIps) && !in_array($request->ip(), $allowedIps, true)) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $expected = (string) config('services.speedtest_intake.token');
        $token    = (string) ($request->bearerToken() ?? '');
        if ($expected === '' || $token === '' || !hash_equals($expected, $token)) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $raw = trim((string) $request->getContent());
        $params = [];
        if ($raw !== '' && $raw[0] === '{') {
            $params = json_decode($raw, true) ?: [];
        } elseif ($raw !== '') {
            $pos = strpos($raw, '?');
            parse_str($pos === false ? $raw : substr($raw, $pos + 1), $params);
        }
        if (!$params) {
            $params = $request->all();
        }

        $v = Validator::make($params, [
            'd'  => 'required|numeric|min:0|max:100000',
            'u'  => 'required|numeric|min:0|max:100000',
            'p'  => 'nullable|numeric|min:0|max:100000',
            'j'  => 'nullable|numeric|min:0|max:100000',
            'dd' => 'nullable|numeric|min:0|max:10000000',
            'ud' => 'nullable|numeric|min:0|max:10000000',
            'ua' => 'nullable|string',
        ]);
        if ($v->fails()) {
            return response()->json(['error' => 'Invalid data', 'details' => $v->errors()], 422);
        }
        $d = $v->validated();

        $clientIp = (string) $request->header('X-Speedtest-Client-IP', '');
        if (!filter_var($clientIp, FILTER_VALIDATE_IP)) {
            $clientIp = (string) $request->ip();
        }

        $row = SpeedtestResult::create([
            'client_ip'     => $clientIp,
            'download_mbps' => $d['d'],
            'upload_mbps'   => $d['u'],
            'ping_ms'       => $d['p'] ?? null,
            'jitter_ms'     => $d['j'] ?? null,
            'data_down_mb'  => $d['dd'] ?? null,
            'data_up_mb'    => $d['ud'] ?? null,
            'user_agent'    => isset($d['ua']) ? mb_substr($d['ua'], 0, 255) : null,
            'server'        => mb_substr((string) $request->header('X-Speedtest-Server', ''), 0, 64) ?: null,
        ]);

        return response()->json(['id' => $row->id], 201);
    }
}
