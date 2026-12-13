<?php

namespace App\Http\Middleware;

use App\Services\LoginThrottleService;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

class EnsureUserIsActive
{
    public function __construct(private LoginThrottleService $throttle) {}

    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (!$user) {
            return $next($request);
        }

        if (!$user->is_active) {
            return $this->deny($request, 'Аккаунт деактивирован. Обратитесь к администратору.');
        }

        if (!$this->throttle->allowsLoginFrom($user, $request->ip())) {
            return $this->deny($request, LoginThrottleService::TRUSTED_NETWORK_REQUIRED, revokeToken: false);
        }

        $web = !$request->is('api/*');
        $minuteAgo = now()->subMinute();
        if (!$user->last_access_at || $user->last_access_at->lte($minuteAgo)
            || ($web && (!$user->last_web_seen_at || $user->last_web_seen_at->lte($minuteAgo)))) {
            if (!$user->recordAccess($web)) {
                return $this->deny($request, 'Аккаунт деактивирован. Обратитесь к администратору.');
            }
        }

        return $next($request);
    }

    private function deny(Request $request, string $message, bool $revokeToken = true)
    {
        $token = $request->user()->currentAccessToken();
        if ($revokeToken && $token instanceof PersonalAccessToken) {
            $token->delete();
        }

        if ($request->is('api/*')) {
            return response()->json(['message' => $message], 403);
        }

        auth()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 403);
        }

        return redirect()->route('login')->withErrors(['email' => $message]);
    }
}
