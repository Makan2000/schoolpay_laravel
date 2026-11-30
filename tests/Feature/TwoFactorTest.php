<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_requires_second_factor_when_enabled(): void
    {
        $user = User::factory()->create(['role' => 'parent']);
        $google2fa = new Google2FA();
        $secret = $google2fa->generateSecretKey();
        $user->two_factor_secret = $secret;
        $user->two_factor_recovery_codes = [];
        $user->two_factor_confirmed_at = now();
        $user->save();

        $response = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertOk();

        $this->assertTrue($response->json('requires_2fa'));
        $this->assertNotEmpty($response->json('two_factor_token'));
        $this->assertNull($response->json('token'));
    }

    public function test_login_two_factor_accepts_valid_totp_code(): void
    {
        $user = User::factory()->create(['role' => 'parent']);
        $google2fa = new Google2FA();
        $secret = $google2fa->generateSecretKey();
        $user->two_factor_secret = $secret;
        $user->two_factor_recovery_codes = [];
        $user->two_factor_confirmed_at = now();
        $user->save();

        $login = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertOk();

        $code = $google2fa->getCurrentOtp($secret);

        $this->postJson('/api/login/2fa', [
            'two_factor_token' => $login->json('two_factor_token'),
            'code' => $code,
        ])
            ->assertOk()
            ->assertJsonStructure(['token', 'user', 'role']);
    }

    public function test_login_two_factor_rejects_invalid_code(): void
    {
        $user = User::factory()->create(['role' => 'parent']);
        $google2fa = new Google2FA();
        $secret = $google2fa->generateSecretKey();
        $user->two_factor_secret = $secret;
        $user->two_factor_recovery_codes = [];
        $user->two_factor_confirmed_at = now();
        $user->save();

        $login = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertOk();

        $this->postJson('/api/login/2fa', [
            'two_factor_token' => $login->json('two_factor_token'),
            'code' => '000000',
        ])->assertStatus(422);
    }

    public function test_setup_and_confirm_enables_two_factor(): void
    {
        $user = User::factory()->create(['role' => 'parent']);
        Sanctum::actingAs($user);

        $setup = $this->postJson('/api/me/2fa/setup')->assertOk();
        $secret = $setup->json('secret');
        $this->assertNotEmpty($secret);

        $google2fa = new Google2FA();
        $code = $google2fa->getCurrentOtp($secret);

        $confirm = $this->postJson('/api/me/2fa/confirm', ['code' => $code])->assertOk();
        $this->assertNotEmpty($confirm->json('recovery_codes'));
        $this->assertCount(8, $confirm->json('recovery_codes'));

        $this->assertTrue($user->fresh()->hasTwoFactorEnabled());
    }

    public function test_disable_requires_password(): void
    {
        $user = User::factory()->create(['role' => 'parent']);
        $user->two_factor_secret = 'SECRET';
        $user->two_factor_confirmed_at = now();
        $user->save();

        Sanctum::actingAs($user);

        $this->deleteJson('/api/me/2fa', ['password' => 'wrong'])->assertStatus(422);
        $this->assertTrue($user->fresh()->hasTwoFactorEnabled());

        $this->deleteJson('/api/me/2fa', ['password' => 'password'])->assertOk();
        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());
    }
}
