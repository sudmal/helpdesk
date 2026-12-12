<?php

namespace App\Http\Controllers;

use App\Services\TelegramService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class TelegramController extends Controller
{
    private function webhookSecret(): ?string
    {
        $token = config('services.telegram.token');

        return is_string($token) && trim($token) !== ''
            ? hash_hmac('sha256', 'helpdesk.telegram.webhook.v1', $token)
            : null;
    }

    public function webhook(Request $request, TelegramService $telegram)
    {
        $secret = $this->webhookSecret();
        $provided = $request->header('X-Telegram-Bot-Api-Secret-Token');
        abort_unless($secret !== null && is_string($provided) && hash_equals($secret, $provided), 403);

        $telegram->handleUpdate($request->all());

        return response()->json(['ok' => true]);
    }

    public function setWebhook()
    {
        $secret = $this->webhookSecret();
        abort_if($secret === null, 503);

        try {
            $result = Http::timeout(8)->post(
                rtrim(config('services.telegram.api_base'), '/') . '/bot' . config('services.telegram.token') . '/setWebhook',
                ['url' => rtrim(config('app.url'), '/') . '/telegram/webhook', 'secret_token' => $secret]
            );
        } catch (\Illuminate\Http\Client\ConnectionException) {
            return response()->json(['ok' => false], 502);
        }

        $ok = $result->ok() && $result->json('ok') === true;

        return response()->json(['ok' => $ok], $ok ? 200 : 502);
    }
}
