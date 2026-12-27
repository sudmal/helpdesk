<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        if ($request->secure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=15552000');
        }

        if (str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')) {
            $response->headers->set('Content-Security-Policy-Report-Only',
                "default-src 'self'; base-uri 'self'; object-src 'none'; frame-ancestors 'self'; "
                ."form-action 'self'; img-src 'self' data: blob:; media-src 'self' blob:; "
                ."font-src 'self' data:; worker-src 'self' blob:; report-uri /api/csp-report"
            );
        }

        return $response;
    }
}
