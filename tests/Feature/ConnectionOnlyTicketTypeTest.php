<?php

namespace Tests\Feature;

use App\Models\{Material, Promotion, Ticket, TicketStatus, TicketType, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConnectionOnlyTicketTypeTest extends TestCase
{
    use RefreshDatabase;

    public function test_connection_type_cannot_be_chosen_for_new_or_existing_ordinary_tickets(): void
    {
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        $admin = User::whereHas('role', fn ($query) => $query->where('slug', 'admin'))->firstOrFail();
        $connection = TicketType::where('name', 'Подключение')->firstOrFail();
        $switch = TicketType::create(['name' => 'Перекл. на PON', 'color' => '#000000', 'connection_only' => true]);
        $repair = TicketType::selectable()->firstOrFail();

        $ticket = Ticket::create([
            'number' => 'T-TYPE-TEST',
            'type_id' => $repair->id,
            'status_id' => TicketStatus::where('slug', 'new')->firstOrFail()->id,
            'description' => 'Проверка типа',
            'priority' => 'normal',
            'created_by' => $admin->id,
        ]);

        foreach ([$connection, $switch] as $reserved) {
            $this->actingAs($admin)->postJson(route('tickets.store'), ['type_id' => $reserved->id])
                ->assertUnprocessable()->assertJsonValidationErrors('type_id');
            $this->putJson(route('tickets.update', $ticket), ['type_id' => $reserved->id])
                ->assertUnprocessable()->assertJsonValidationErrors('type_id');
            $this->postJson(route('tickets.update-type', $ticket), ['type_id' => $reserved->id])
                ->assertUnprocessable()->assertJsonValidationErrors('type_id');
        }
        $this->assertSame($repair->id, $ticket->refresh()->type_id);
        $this->assertSame(1, Ticket::count());
    }

    public function test_existing_legacy_type_is_retained_and_can_close_with_a_promotion(): void
    {
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        $admin = User::whereHas('role', fn ($query) => $query->where('slug', 'admin'))->firstOrFail();
        $legacy = TicketType::where('name', 'Подключение')->firstOrFail();
        $legacy->update(['is_active' => false, 'allows_promotion' => false]);
        $status = TicketStatus::where('slug', 'new')->firstOrFail();
        $ticket = Ticket::create([
            'number' => 'T-LEGACY-TEST',
            'type_id' => $legacy->id,
            'status_id' => $status->id,
            'description' => 'Старая заявка',
            'priority' => 'normal',
            'created_by' => $admin->id,
        ]);

        $this->actingAs($admin)->get(route('tickets.edit', $ticket))
            ->assertOk()->assertInertia(fn ($page) => $page->where('types', fn ($types) => collect($types)->contains('id', $legacy->id)));

        $this->put(route('tickets.update', $ticket), [
            'type_id' => $legacy->id, 'status_id' => $status->id,
            'description' => 'Обновлённое описание', 'priority' => 'normal',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame($legacy->id, $ticket->refresh()->type_id);
        $this->assertSame('Обновлённое описание', $ticket->description);

        $material = Material::create(['name' => 'Кабель', 'unit' => 'м', 'price' => 1]);
        $promotion = Promotion::create(['name' => 'Проверка акции', 'price' => 100]);
        $this->post(route('tickets.close', $ticket), [
            'act_type' => 'regular', 'promotion_id' => $promotion->id,
            'materials' => [['material_id' => $material->id, 'quantity' => 1]],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('acts', ['ticket_id' => $ticket->id, 'promotion_id' => $promotion->id]);
    }
}
