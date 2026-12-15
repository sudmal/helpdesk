<?php

namespace Tests\Feature;

use App\Models\{Call, Role, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TelephonyJournalTest extends TestCase
{
    use RefreshDatabase;

    public function test_groups_and_extension_filters_use_the_journal_directory(): void
    {
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        $admin = User::whereHas('role', fn ($query) => $query->where('slug', 'admin'))->firstOrFail();
        $operator = User::factory()->create(['role_id' => Role::where('slug', 'operator')->sole()->id]);
        $groups = [['id' => 'abonotdel', 'name' => 'Абонотдел', 'members' => [
            ['extension' => '413', 'name' => 'Оператор 413'],
            ['extension' => '412', 'name' => null],
        ]]];

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])->actingAs($operator)
            ->putJson(route('calls.telephony-groups.update'), ['groups' => $groups])->assertForbidden();
        $this->actingAs($admin)->put(route('calls.telephony-groups.update'), ['groups' => $groups])
            ->assertRedirect()->assertSessionHasNoErrors();

        Call::create(['phone' => '79990000001', 'called_at' => now(), 'event' => 'recording', 'operator_ext' => '413', 'direction' => 'outgoing']);
        Call::create(['phone' => '79990000002', 'called_at' => now(), 'event' => 'queue', 'operator_ext' => '412']);
        Call::create(['phone' => '79990000003', 'called_at' => now(), 'event' => 'recording', 'operator_ext' => '106']);
        $this->get(route('calls.index', ['telephony_group' => 'abonotdel']))
            ->assertOk()->assertInertia(fn ($page) => $page->where('stats.total', 2)
                ->where('telephonyGroups.0.members.0.name', 'Оператор 413'));
        $this->get(route('calls.index', ['extensions' => '106, 413']))
            ->assertOk()->assertInertia(fn ($page) => $page->where('stats.total', 2));
        $this->get(route('calls.index', ['telephony_group' => 'abonotdel', 'direction' => 'outgoing']))
            ->assertOk()->assertInertia(fn ($page) => $page->where('stats.total', 1)->where('calls.data.0.operator_ext', '413'));
        $this->get(route('calls.index', ['direction' => 'incoming']))
            ->assertOk()->assertInertia(fn ($page) => $page->where('stats.total', 1)->where('calls.data.0.direction', 'incoming'));
    }
}
