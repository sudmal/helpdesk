<?php

namespace Tests\Feature;

use App\Models\{Role, SystemSetting, User};
use App\Services\LoginThrottleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserInactivityTest extends TestCase
{
    use RefreshDatabase;

    private function account(array $overrides = []): User
    {
        $role = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Администратор', 'permissions' => ['*']]);

        return User::factory()->create($overrides + [
            'role_id' => $role->id,
            'login' => 'account-'.\Illuminate\Support\Str::uuid(),
            'password' => Hash::make('inactivity-test-password'),
            'is_active' => true,
        ]);
    }

    public function test_inactivity_uses_configured_limit_and_preserves_history(): void
    {
        $this->freezeTime();
        $old = now()->subDays(12);
        $inactive = $this->account(['created_at' => $old]);
        $inactive->forceFill(['description' => 'Существующее описание', 'remember_token' => 'old'])->save();
        $inactive->createToken('mobile');

        $active = $this->account(['created_at' => $old]);
        $active->forceFill(['last_access_at' => now()->subDays(2)])->save();
        $reactivated = $this->account(['created_at' => $old]);
        $reactivated->forceFill(['inactivity_started_at' => now()->subDays(2)])->save();
        $main = $this->account(['created_at' => $old]);
        $main->forceFill(['is_superadmin' => true])->save();
        $new = $this->account(['created_at' => now()->subDays(2)]);

        SystemSetting::set('user_inactivity_days', 15);
        $this->artisan('helpdesk:disable-inactive-users')->expectsOutput('Disabled accounts: 0')->assertSuccessful();
        SystemSetting::set('user_inactivity_days', 10);
        $this->artisan('helpdesk:disable-inactive-users --dry-run')->expectsOutput('Eligible accounts: 1')->assertSuccessful();
        $this->assertTrue($inactive->refresh()->is_active);
        $this->artisan('helpdesk:disable-inactive-users')->expectsOutput('Disabled accounts: 1')->assertSuccessful();
        $this->artisan('helpdesk:disable-inactive-users')->expectsOutput('Disabled accounts: 0')->assertSuccessful();
        $this->assertFalse($inactive->refresh()->is_active);
        $this->assertNull($inactive->remember_token);
        $this->assertSame("Существующее описание\nОтключён по неактивности ".now()->format('d.m.Y H:i'), $inactive->description);
        $this->assertSame(0, $inactive->tokens()->count());
        foreach ([$active, $main, $reactivated, $new] as $user) {
            $this->assertTrue($user->refresh()->is_active);
        }
    }

    public function test_web_entry_records_new_activity(): void
    {
        $u = $this->account();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.42'])->post('/login', [
            'email' => $u->login, 'password' => 'inactivity-test-password',
        ])->assertSessionHasNoErrors()->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($u);
        $this->assertNotNull($u->refresh()->last_access_at);
        $this->assertNotNull($u->last_web_seen_at);
    }

    public function test_main_administrator_web_entry_requires_trusted_ip(): void
    {
        $u = $this->account();
        $u->forceFill(['is_superadmin' => true])->save();
        $payload = ['email' => $u->login, 'password' => 'inactivity-test-password', 'remember' => true];
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.42'])->post('/login', $payload)
            ->assertSessionHasErrors(['email' => LoginThrottleService::TRUSTED_NETWORK_REQUIRED]);
        $this->assertGuest();
        $this->assertNull($u->refresh()->last_access_at);
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])->post('/login', $payload)
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($u);
    }

    public function test_android_and_pwa_login_and_activity_are_counted(): void
    {
        $u = $this->account();
        $payload = ['login' => $u->login, 'password' => 'inactivity-test-password'];
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.42'])
            ->postJson('/api/auth/login', $payload)->assertOk()->assertJsonStructure(['token']);
        $this->assertNotNull($u->refresh()->last_access_at);
        $u->forceFill(['last_access_at' => null])->save();

        $token = $this->postJson('/api/auth/login', $payload + ['client' => 'pwa'])->assertOk()->json('token');
        $this->assertNotNull($u->refresh()->last_access_at);
        $this->assertSame(['mobile', 'pwa'], $u->tokens()->pluck('name')->sort()->values()->all());
        $u->forceFill(['last_access_at' => now()->subDays(9)])->save();
        $this->withToken($token)->getJson('/api/profile')->assertOk();
        $this->assertTrue($u->refresh()->last_access_at->gt(now()->subMinute()));
    }

    public function test_main_administrator_api_entry_and_existing_token_require_trusted_ip(): void
    {
        $u = $this->account();
        $u->forceFill(['is_superadmin' => true])->save();
        $payload = ['login' => $u->login, 'password' => 'inactivity-test-password'];
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.42'])
            ->postJson('/api/auth/login', $payload)->assertForbidden();
        $this->assertSame(0, $u->tokens()->count());
        $token = $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])
            ->postJson('/api/auth/login', $payload + ['client' => 'pwa'])->assertOk()->json('token');
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.42'])->withToken($token)
            ->getJson('/api/profile')->assertForbidden();
        $this->assertSame(1, $u->tokens()->count());
    }
}
