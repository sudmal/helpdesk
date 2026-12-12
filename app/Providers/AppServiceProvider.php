<?php

namespace App\Providers;

use App\Models\Ticket;
use App\Models\Act;
use App\Models\ConnectionRequest;
use App\Policies\TicketPolicy;
use App\Policies\ActPolicy;
use App\Policies\ConnectionRequestPolicy;
use App\Observers\TicketObserver;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider;
use Illuminate\Support\Facades\Gate;

class AppServiceProvider extends AuthServiceProvider
{
    protected $policies = [
        Ticket::class => TicketPolicy::class,
        ConnectionRequest::class => ConnectionRequestPolicy::class,
        Act::class => ActPolicy::class,
    ];

    public function boot(): void
    {

        $this->registerPolicies();

        // Регистрируем Observer
        Ticket::observe(TicketObserver::class);

        Gate::define('view-general-reports', fn ($user) => $user->canManageSettings());

        // Gate для проверки настроек -- роль + обязательно доверенная сеть
        // (тот же редактируемый белый список, что и для логина, см.
        // LoginThrottleService), чтобы адм. действия нельзя было выполнить
        // даже с правильным паролем, но не из офиса/VPN.
        Gate::define('manage-settings', function ($user) {
            if (!$user->canManageSettings()) {
                return \Illuminate\Auth\Access\Response::deny('Недостаточно прав для доступа к настройкам.');
            }
            if (!app(\App\Services\LoginThrottleService::class)->isWhitelisted(request()->ip())) {
                return \Illuminate\Auth\Access\Response::deny(
                    'Настройки доступны только из доверенной сети -- ваш IP не в списке доверенных.'
                );
            }
            return true;
        });
    }
}
