<?php

use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Inertia\Inertia;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->validateCsrfTokens(except: ['telegram/webhook', 'sync/ticket', 'sync/legacy-ticket', 'pbx/queue-status', 'pbx/ivr-log', 'pbx/dnd-log', 'pbx/alert']);
        $middleware->alias([
            'active' => EnsureUserIsActive::class,
        ]);

        $middleware->web(append: [
            HandleInertiaRequests::class,
        ]);

        $middleware->api(prepend: [
            ForceJsonResponse::class,
        ]);

        $middleware->append(SecurityHeaders::class);
    })
    ->withProviders([
        App\Providers\AppServiceProvider::class,
    ])
    ->withExceptions(function (Exceptions $exceptions) {
        // Единая понятная страница ошибок (403/404/419/429/500/503) на русском
        // вместо стандартной англоязычной страницы Laravel — см. память
        // project-acts-feature (найдено по жалобе пользователя на частые "403
        // This action is unauthorized" при клике на недоступное действие).
        $exceptions->respond(function (Response $response, \Throwable $exception, Request $request) {
            $status = $response->getStatusCode();
            $detail = null;
            if ($status >= 500) {
                $id = (string) \Illuminate\Support\Str::uuid();
                logger()->error('Server error reference', [
                    'error_id' => $id, 'status' => $status, 'exception' => get_class($exception),
                    'file' => $exception->getFile(), 'line' => $exception->getLine(),
                ]);
                $detail = "Сервис временно недоступен. Попробуйте позже. Код ошибки: {$id}";
                if ($request->expectsJson()) {
                    $safe = response()->json(['message' => $detail, 'error_id' => $id], $status);
                } else {
                    $safe = Inertia::render('Errors/Show', ['status' => $status, 'detail' => $detail])
                        ->toResponse($request)->setStatusCode($status);
                }
                if ($response->headers->has('Retry-After')) {
                    $safe->headers->set('Retry-After', $response->headers->get('Retry-After'));
                }
                return $safe;
            }

            if (!$request->expectsJson() && in_array($status, [403, 404, 405, 419, 429], true)) {
                if ($status === 403 && $exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                    $message = trim($exception->getMessage());
                    if ($message !== 'This action is unauthorized.' && preg_match('/^[А-Яа-яЁё][^\r\n]{0,250}$/u', $message)) {
                        $detail = $message;
                    }
                }
                $safe = Inertia::render('Errors/Show', ['status' => $status, 'detail' => $detail])
                    ->toResponse($request)->setStatusCode($status);
                foreach (['Retry-After', 'Allow'] as $header) {
                    if ($response->headers->has($header)) {
                        $safe->headers->set($header, $response->headers->get($header));
                    }
                }
                return $safe;
            }

            return $response;
        });
    })->create();