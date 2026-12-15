<?php

namespace App\Policies;

use App\Models\{Ticket, User};
use Illuminate\Auth\Access\Response;

class TicketPolicy
{
    /** Список заявок */
    public function viewAny(User $user): bool
    {
        // Монтажник и бригадир всегда видят список (фильтрация по территории — в контроллере)
        if ($user->isTechnician() || $user->isForeman()) return true;

        return $user->hasPermission('tickets.view');
    }

    /** Просмотр одной заявки */
    public function view(User $user, Ticket $ticket): bool
    {
        if ($user->hasPermission('tickets.*') || $user->isAdmin()) return true;

        // Монтажник и бригадир: видят заявки своей бригады или назначенные лично
        if ($user->isTechnician() || $user->isForeman()) {
            if ($ticket->assigned_to === $user->id) return true;
            if ($ticket->brigade_id && $user->brigades->contains('id', $ticket->brigade_id)) return true;
            // Также видят заявки по территориям бригады И по личным территориям
            // (объединение, не взаимоисключающий выбор — см. тот же фикс в
            // TicketController::index(), 2026-08-03).
            $brigadeIds = $user->brigades->pluck('id');
            $territoryIds = \App\Models\Territory::whereHas('brigades',
                fn($q) => $q->whereIn('brigades.id', $brigadeIds)
            )->pluck('id')->merge($user->territories->pluck('id'))->unique();

            return $ticket->address && $territoryIds->contains($ticket->address->territory_id);
        }

        return $user->hasPermission('tickets.view');
    }

    /** Создание */
    public function create(User $user): bool
    {
        return $user->hasPermission('tickets.*') || $user->hasPermission('tickets.create');
    }

    /** Редактирование полей */
    public function update(User $user, Ticket $ticket): bool
    {
        if ($user->isAdmin() || $user->isHeadSupport() || $user->isOperator()) return true;
        if ($user->isForeman()) return true;
        return $user->hasPermission('tickets.update');
    }

    /** Удаление — только Админ */
    public function delete(User $user, Ticket $ticket): bool
    {
        if (!$user->isAdmin()) return false;

        // Акт по заявке уже подтверждён бригадиром (approved и далее по цепочке) —
        // удаление заявки каскадно стирает акт/материалы/историю (см. память
        // project-acts-feature), запрещаем, пока акт не в pending_foreman.
        if ($ticket->act && $ticket->act->foreman_reviewed_at !== null) return false;

        return true;
    }

    /** Назначение бригады */
    public function assign(User $user, Ticket $ticket): bool
    {
        return $user->isAdmin()
            || $user->isHeadSupport()
            || $user->isOperator()
            || $user->isForeman()
            || $user->hasPermission('tickets.assign');
    }

    /** Перенос даты */
    public function postpone(User $user, Ticket $ticket): bool
    {
        return $user->isAdmin()
            || $user->isHeadSupport()
            || $user->isOperator()
            || $user->isForeman()
            || $user->isTechnician();
    }

    /** Взять в работу (монтажник/бригадир) */
    public function start(User $user, Ticket $ticket): bool
    {
        if ($ticket->status->slug !== 'new' && $ticket->status->slug !== 'paused') return false;

        return $user->isForeman()
            || $user->isTechnician()
            || $user->isAdmin()
            || $user->hasPermission('tickets.start');
    }

    /** Приостановить */
    public function pause(User $user, Ticket $ticket): bool
    {
        if ($ticket->status->slug !== 'in_progress') return false;

        return $user->isForeman()
            || $user->isTechnician()
            || $user->isAdmin()
            || $user->hasPermission('tickets.pause');
    }

    public function transferToPon(User $user, Ticket $ticket): bool
    {
        return $this->view($user, $ticket)
            && $this->close($user, $ticket)->allowed()
            && $ticket->type?->name === 'Ремонт'
            && $ticket->serviceType?->name === 'Интернет'
            && ($ticket->relationLoaded('act') ? $ticket->act === null : !$ticket->act()->exists());
    }

    /** Закрыть */
    public function close(User $user, Ticket $ticket): Response
    {
        if ($ticket->status?->is_final) {
            return Response::deny('Заявка уже в финальном статусе -- повторное закрытие невозможно, сначала переоткройте её.');
        }

        return $user->hasPermission('tickets.close') || $user->isAdmin()
            ? Response::allow()
            : Response::deny('Нет прав на закрытие заявок.');
    }

    /** Отменить (та же зона ответственности, что и закрытие) */
    public function cancel(User $user, Ticket $ticket): Response
    {
        if ($ticket->status?->is_final) {
            return Response::deny('Заявка уже в финальном статусе -- отмена невозможна.');
        }

        return $user->hasPermission('tickets.close') || $user->isAdmin()
            ? Response::allow()
            : Response::deny('Нет прав на отмену заявок.');
    }

    /** Комментировать */
    public function comment(User $user, Ticket $ticket): bool
    {
        // Все авторизованные пользователи могут оставлять комментарии
        return true;
    }
}
