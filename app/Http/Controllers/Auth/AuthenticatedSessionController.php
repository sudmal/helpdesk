<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\LoginThrottleService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    public function __construct(private LoginThrottleService $throttle) {}

    public function create(Request $request): Response
    {
        $ip       = $request->ip();
        $attempts = $this->throttle->getAttemptCount($ip);
        $captchaT = (int) SystemSetting::get('login_captcha_attempts', 3);
        $blockT   = (int) SystemSetting::get('login_block_attempts', 6);
        $blockMin = (int) SystemSetting::get('login_block_minutes', 60);

        $captchaImage = null;
        if ($attempts >= $captchaT && $attempts < $blockT) {
            $captchaImage = $this->makeCaptcha($request);
        }

        return Inertia::render('Auth/Login', [
            'showCaptcha'  => $captchaImage !== null,
            'captchaImage' => $captchaImage,
            'isBlocked'    => $this->throttle->isBlocked($ip),
            'blockMinutes' => $blockMin,
        ]);
    }

    public function store(Request $request): \Illuminate\Http\RedirectResponse
    {
        $ip       = $request->ip();
        $captchaT = (int) SystemSetting::get('login_captcha_attempts', 3);
        $blockT   = (int) SystemSetting::get('login_block_attempts', 6);
        $blockMin = (int) SystemSetting::get('login_block_minutes', 60);
        $attempts = $this->throttle->getAttemptCount($ip);

        if ($this->throttle->isBlocked($ip)) {
            $this->throttle->recordAttempt($ip, $request->email, $request->password, 'web', false, true);
            return back()->withErrors(['email' => "IP-адрес заблокирован на {$blockMin} мин. из-за многократных неверных попыток."]);
        }

        $request->validate([
            'email'    => 'required|string',
            'password' => 'required|string',
        ]);

        if ($attempts >= $captchaT) {
            $given  = (int) $request->input('captcha', -1);
            $stored = (int) $request->session()->get('captcha_answer', -999);
            $request->session()->forget('captcha_answer');

            if ($given !== $stored || $stored === -999) {
                $caused = $this->throttle->handleFailure($ip);
                $this->throttle->recordAttempt($ip, $request->email, $request->password, 'web', false, false, $caused);
                return back()->withErrors(['captcha' => 'Неверная капча. Попробуйте ещё раз.']);
            }
        }

        $loginField  = filter_var($request->email, FILTER_VALIDATE_EMAIL) ? 'email' : 'login';
        $credentials = [$loginField => $request->email, 'password' => $request->password];

        $denied = null;
        $allowed = function (User $user) use ($ip, &$denied): bool {
            if (!$this->throttle->allowsLoginFrom($user, $ip)) {
                $denied = LoginThrottleService::TRUSTED_NETWORK_REQUIRED;
            } elseif (!$user->is_active || !$user->recordAccess(web: true)) {
                $denied = 'Ваш аккаунт деактивирован. Обратитесь к администратору.';
            }

            return $denied === null;
        };

        if (!Auth::attemptWhen($credentials, $allowed, $request->boolean('remember'))) {
            if ($denied !== null) {
                $this->throttle->recordAttempt($ip, $request->email, null, 'web', false);

                return back()->withErrors(['email' => $denied]);
            }

            $caused = $this->throttle->handleFailure($ip);
            $this->throttle->recordAttempt($ip, $request->email, $request->password, 'web', false, false, $caused);
            if ($caused) {
                return back()->withErrors(['email' => "IP-адрес заблокирован на {$blockMin} мин."]);
            }
            return back()->withErrors(['email' => 'Неверный логин/email или пароль']);
        }

        $this->throttle->handleSuccess($ip);
        $this->throttle->recordAttempt($ip, $request->email, null, 'web', true);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    public function destroy(Request $request): \Illuminate\Http\RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('login');
    }

    private function makeCaptcha(Request $request): string
    {
        $a  = random_int(1, 9);
        $b  = random_int(1, 9);
        $op = random_int(0, 1) ? '+' : '-';
        if ($op === '-' && $a < $b) { [$a, $b] = [$b, $a]; }
        $answer = ($op === '+') ? ($a + $b) : ($a - $b);
        $request->session()->put('captcha_answer', $answer);

        $noise = '';
        for ($i = 0; $i < 5; $i++) {
            $x1 = random_int(5, 175); $y1 = random_int(5, 45);
            $x2 = random_int(5, 175); $y2 = random_int(5, 45);
            $noise .= "<line x1=\"{$x1}\" y1=\"{$y1}\" x2=\"{$x2}\" y2=\"{$y2}\" stroke=\"#1e3a5f\" stroke-width=\"1.5\"/>";
        }

        $expr = htmlspecialchars("{$a} {$op} {$b} = ?");
        $svg  = "<svg xmlns=\"http://www.w3.org/2000/svg\" width=\"180\" height=\"54\">"
              . "<rect width=\"180\" height=\"54\" fill=\"#0f172a\" rx=\"8\"/>"
              . $noise
              . "<text x=\"90\" y=\"36\" text-anchor=\"middle\" font-size=\"23\" "
              . "font-family=\"Courier New, monospace\" font-weight=\"bold\" fill=\"#93c5fd\" letter-spacing=\"5\">"
              . $expr
              . "</text></svg>";

        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }
}