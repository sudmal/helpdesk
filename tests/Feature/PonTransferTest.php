<?php

namespace Tests\Feature;

use App\Models\{Address, Brigade, ConnectionRequest, Material, Promotion, Role, ServiceType, Territory, Ticket, TicketStatus, TicketType, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PonTransferTest extends TestCase
{
    use RefreshDatabase;

    public function test_technician_can_transfer_a_repair_once_and_close_the_switch_with_a_promotion(): void
    {
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        TicketStatus::create(['name' => 'Перевод на ПОН', 'slug' => 'to_pon', 'color' => '#6366f1', 'is_active' => true, 'is_final' => true]);
        $territory = Territory::create(['name' => 'Тест PON']);
        $brigade = Brigade::create(['name' => 'Бригада PON']);
        $brigade->territories()->attach($territory);
        $technician = User::factory()->create(['role_id' => Role::where('slug', 'technician')->sole()->id]);
        $technician->brigades()->attach($brigade);
        $other = User::factory()->create(['role_id' => $technician->role_id]);
        $address = Address::create(['city' => 'Тест', 'street' => 'Улица', 'building' => '1', 'territory_id' => $territory->id]);
        $service = ServiceType::firstOrCreate(['name' => 'Интернет'], ['color' => '#000000']);
        $ticket = Ticket::create([
            'number' => 'T-PON-TEST', 'type_id' => TicketType::where('name', 'Ремонт')->sole()->id,
            'status_id' => TicketStatus::where('slug', 'new')->sole()->id,
            'address_id' => $address->id, 'apartment' => '10', 'phone' => '79990000000',
            'brigade_id' => $brigade->id, 'service_type_id' => $service->id,
            'assigned_to' => $technician->id, 'created_by' => $technician->id,
            'description' => 'Переключение с витой пары', 'priority' => 'normal', 'scheduled_at' => now(),
        ]);
        $path = "/api/tickets/{$ticket->id}/transfer-to-pon";

        Sanctum::actingAs($other);
        $this->postJson($path)->assertForbidden();
        $this->assertDatabaseCount('connection_requests', 0);

        Sanctum::actingAs($technician);
        $tv = ServiceType::firstOrCreate(['name' => 'КТВ'], ['color' => '#000000']);
        $ticket->update(['service_type_id' => $tv->id]);
        $this->getJson("/api/tickets/{$ticket->id}")->assertOk()->assertJsonPath('can.transfer_to_pon', false);
        $this->postJson($path)->assertForbidden();
        $this->assertDatabaseCount('connection_requests', 0);
        $this->assertSame('new', $ticket->refresh()->status->slug);

        $ticket->update(['service_type_id' => $service->id]);
        $this->getJson("/api/tickets/{$ticket->id}")->assertOk()->assertJsonPath('can.transfer_to_pon', true);
        $id = $this->postJson($path)->assertOk()->json('connection_request_id');
        $this->postJson($path)->assertOk()->assertJsonPath('connection_request_id', $id);
        $this->assertDatabaseCount('connection_requests', 1);
        $this->assertSoftDeleted($ticket);
        $this->getJson("/api/tickets/{$ticket->id}")->assertNotFound();
        $this->postJson("/api/tickets/{$ticket->id}/reopen")->assertNotFound();
        $this->assertSame('to_pon', $ticket->refresh()->status->slug);
        $this->assertNotNull($ticket->closed_at);
        $this->assertSame($technician->id, $ticket->closed_by);
        $connection = ConnectionRequest::findOrFail($id);
        $this->assertSame('switch', $connection->kind);
        $this->assertSame('scheduled', $connection->status);
        $this->assertSame($ticket->full_address, $connection->address_string);
        $this->assertSame($ticket->brigade_id, $connection->brigade_id);
        $this->assertSame($ticket->assigned_to, $connection->assigned_to);
        $this->assertSame($ticket->id, $connection->source_ticket_id);
        $material = Material::create(['name' => 'Кабель', 'unit' => 'м', 'price' => 1]);
        $promo = Promotion::create(['name' => 'Акция PON', 'price' => 1]);
        $this->postJson("/api/connection-requests/{$id}/close", [
            'materials' => [['material_id' => $material->id, 'quantity' => 1]],
            'promotion_id' => $promo->id,
        ])->assertOk();
        $this->assertDatabaseHas('acts', ['connection_request_id' => $id, 'promotion_id' => $promo->id]);
    }
}
