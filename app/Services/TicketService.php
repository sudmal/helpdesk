<?php

namespace App\Services;

use App\Models\{Ticket, TicketStatus, TicketAttachment, TicketHistory, User, ServiceType, SystemSetting};
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class TicketService
{
    /**
     * Проверка занятости временного слота
     * Возвращает null если свободно, строку с описанием конфликта если занято
     */
    public function checkSlotConflict(array $data): ?string
    {
        if (empty($data['scheduled_at']) || empty($data['brigade_id'])) {
            return null;
        }

        $step      = (int) SystemSetting::get('schedule_step_minutes', 30);
        $slotStart = Carbon::parse($data['scheduled_at']);
        $slotEnd   = $slotStart->copy()->addMinutes($step);

        $conflict = Ticket::with('address')
            ->where('brigade_id', $data['brigade_id'])
            ->whereNotNull('scheduled_at')
            ->whereHas('status', fn($q) => $q->where('is_final', false))
            ->whereBetween('scheduled_at', [
                $slotStart->copy()->subMinutes($step - 1),
                $slotEnd->copy()->subMinute(),
            ])
            ->when(
                !empty($data['service_type_id']),
                fn($q) => $q->where('service_type_id', $data['service_type_id'])
            )
            ->when(
                !empty($data['id']),
                fn($q) => $q->where('id', '!=', $data['id'])
            )
            ->first();

        if ($conflict) {
            $time = Carbon::parse($conflict->scheduled_at)->format('H:i');
            $addr = $conflict->address
                ? $conflict->address->street . ' ' . $conflict->address->building
                : '—';
            return "Слот {$slotStart->format('H:i')} занят: заявка {$conflict->number} ({$addr} в {$time})";
        }

        return null;
    }

    public function create(array $data, User $creator): Ticket
    {
        return DB::transaction(function () use ($data, $creator) {
            $newStatus = TicketStatus::where('slug', 'new')->firstOrFail();

            // Определяем префикс номера по участку
            $serviceTypeName = !empty($data['service_type_id'])
                ? ServiceType::find($data['service_type_id'])?->name
                : null;

            $ticket = Ticket::createWithGeneratedNumber([
                'status_id'  => $newStatus->id,
                'created_by' => $creator->id,
                ...$data,
            ], fn() => Ticket::generateNumber($serviceTypeName));

            $loaded = $ticket->load(['address', 'type', 'status', 'brigade', 'creator']);
            // Геокодируем адрес если нет координат (defer — не блокирует ответ)
            if ($loaded->address && !$loaded->address->lat) {
                $addrRef = $loaded->address;
                defer(fn() => \App\Console\Commands\GeocodeAddresses::geocodeOne($addrRef));
            }
            return $loaded;
        });
    }

    public function transferToPon(Ticket $ticket, User $user): \App\Models\ConnectionRequest
    {
        return DB::transaction(function () use ($ticket, $user) {
            $source = Ticket::withTrashed()->lockForUpdate()->findOrFail($ticket->id);
            abort_if($source->trashed() && !$source->ponSwitch()->withTrashed()->exists(), 404);
            \Illuminate\Support\Facades\Gate::forUser($user)->authorize('view', $source);

            $existing = $source->ponSwitch()->withTrashed()->first();
            if ($existing) {
                if ($existing->trashed()) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'transfer' => 'Связанная заявка на переключение удалена.',
                    ]);
                }

                \Illuminate\Support\Facades\Gate::forUser($user)->authorize('viewInMobile', $existing);

                return $existing;
            }

            \Illuminate\Support\Facades\Gate::forUser($user)->authorize('transferToPon', $source);

            if (!TicketStatus::where('slug', 'to_pon')->where('is_active', true)->where('is_final', true)->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'transfer' => 'В настройках должен быть активный финальный статус «Перевод на ПОН».',
                ]);
            }

            $address = $source->address;
            $phone = $source->phone ?: $address?->phone;
            if (!$address?->territory_id || blank($source->full_address) || !$source->brigade_id
                || !$source->service_type_id || blank($phone)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'transfer' => 'Перед переводом укажите адрес с территорией, телефон, бригаду и участок.',
                ]);
            }

            $connection = \App\Models\ConnectionRequest::create([
                'source_ticket_id' => $source->id,
                'name' => $address->subscriber_name ?: 'Абонент',
                'phone' => $phone,
                'address_string' => $source->full_address,
                'description' => $source->description,
                'territory_id' => $address->territory_id,
                'brigade_id' => $source->brigade_id,
                'service_type_id' => $source->service_type_id,
                'assigned_to' => $source->assigned_to,
                'created_by' => $user->id,
                'kind' => 'switch',
                'status' => 'scheduled',
                'scheduled_at' => $source->scheduled_at ?? now(),
            ]);

            \Illuminate\Support\Facades\Gate::forUser($user)->authorize('viewInMobile', $connection);
            $number = $connection->assignNumber();
            $connection->logs()->create([
                'user_id' => $user->id,
                'action' => 'created',
                'notes' => "Переведено из ремонтной заявки {$source->number}",
            ]);
            $this->updateStatus($source, 'to_pon', $user, "Продолжено в заявке {$number}: переключение на PON.");

            $source->delete();

            return $connection;
        }, 3);
    }

    public function cancel(Ticket $ticket, User $user, string $reason): Ticket
    {
        return DB::transaction(function () use ($ticket, $user, $reason) {
            $locked = Ticket::lockForUpdate()->findOrFail($ticket->id);
            \Illuminate\Support\Facades\Gate::forUser($user)->authorize('cancel', $locked);

            // Уже утверждённые акты требуют отдельного решения ответственных отделов.
            $act = $locked->act()->whereNull('connection_request_id')
                ->where('status', 'pending_foreman')->lockForUpdate()->first();
            if ($act) {
                $note = "Автоматически при отмене заявки {$locked->number}: {$reason}";
                $act->update([
                    'status' => 'cancelled',
                    'cancelled_by' => $user->id,
                    'cancelled_at' => now(),
                    'cancel_comment' => $note,
                ]);
                $act->history()->create([
                    'user_id' => $user->id,
                    'action' => 'cancelled',
                    'new_value' => $note,
                ]);
            }

            $locked->history()->create([
                'user_id' => $user->id,
                'action' => 'cancelled',
                'new_value' => $reason,
            ]);

            return $this->updateStatus($locked, 'cancelled', $user, $reason);
        });
    }

    public function updateStatus(Ticket $ticket, string $slug, User $user, ?string $comment = null): Ticket
    {
        $newStatus = TicketStatus::where('slug', $slug)->firstOrFail();

        auth()->setUser($user);

        $updates = ['status_id' => $newStatus->id];

        match ($slug) {
            'in_progress'         => $updates['started_at'] = now(),
            'paused'              => $updates['paused_at']  = now(),
            'closed', 'cancelled', 'to_pon' => $updates['closed_at']  = now(),
            default               => null,
        };

        if (in_array($slug, ['closed', 'cancelled', 'to_pon'])) {
            $updates['closed_by'] = $user->id;
        }

        if ($comment) {
            $updates['close_notes'] = $comment;
        }

        $ticket->update($updates);

        return $ticket->fresh(['status']);
    }

    public function assign(Ticket $ticket, ?int $brigadeId, ?int $userId, User $by): Ticket
    {
        auth()->setUser($by);

        $oldName = $ticket->brigade?->name;

        $ticket->update([
            'brigade_id'  => $brigadeId,
            'assigned_to' => $userId,
        ]);

        $ticket->load('brigade');
        $newName = $ticket->brigade?->name;

        $ticket->history()->create([
            'user_id'   => $by->id,
            'action'    => 'assigned',
            'field'     => 'brigade',
            'old_value' => $oldName,
            'new_value' => $newName,
        ]);

        return $ticket->fresh(['brigade', 'assignee']);
    }

    public function storeAttachment(Ticket $ticket, UploadedFile $file, User $user, string $context = 'attachment', ?int $commentId = null): TicketAttachment
    {
        $path = $file->store("tickets/{$ticket->id}/attachments", 'local');
        if ($path === false) {
            throw new \RuntimeException('Unable to store ticket attachment.');
        }

        try {
            return $ticket->attachments()->create([
                'comment_id'    => $commentId,
                'user_id'       => $user->id,
                'original_name' => $file->getClientOriginalName(),
                'stored_path'   => $path,
                'mime_type'     => $file->getMimeType(),
                'size'          => $file->getSize(),
                'context'       => $context,
            ]);
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }
    }
}
