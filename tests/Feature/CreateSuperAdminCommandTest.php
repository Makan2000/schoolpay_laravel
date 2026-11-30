<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Commande `schoolpay:create-admin`.
 *
 * Vérifie la création d'un compte administrateur, le refus d'un mot de passe
 * faible, le refus de promouvoir un compte parent existant et la révocation
 * des tokens lors d'une réinitialisation de mot de passe.
 */
class CreateSuperAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_creates_a_superadmin(): void
    {
        $this->artisan('schoolpay:create-admin', [
            '--name' => 'Admin Test',
            '--email' => 'admin.test@example.com',
            '--password' => 'StrongPass123!',
        ])->assertSuccessful();

        $this->assertDatabaseHas('users', [
            'email' => 'admin.test@example.com',
            'role' => 'superadmin',
        ]);
    }

    public function test_command_rejects_a_weak_password(): void
    {
        $this->artisan('schoolpay:create-admin', [
            '--name' => 'Admin Faible',
            '--email' => 'admin.weak@example.com',
            '--password' => 'weak',
        ])->assertFailed();

        $this->assertDatabaseMissing('users', ['email' => 'admin.weak@example.com']);
    }

    public function test_command_refuses_to_promote_an_existing_parent(): void
    {
        $parent = User::factory()->create([
            'email' => 'existing.parent@example.com',
            'role' => 'parent',
        ]);

        $this->artisan('schoolpay:create-admin', [
            '--name' => 'Parent Existant',
            '--email' => 'existing.parent@example.com',
            '--password' => 'StrongPass123!',
        ])->assertFailed();

        $this->assertDatabaseHas('users', [
            'id' => $parent->id,
            'role' => 'parent',
        ]);
    }

    public function test_command_revokes_tokens_when_resetting_an_admin_password(): void
    {
        $admin = User::factory()->superadmin()->create([
            'email' => 'admin.reset@example.com',
        ]);
        $admin->createToken('existing-session');

        $this->artisan('schoolpay:create-admin', [
            '--name' => 'Admin Reset',
            '--email' => 'admin.reset@example.com',
            '--password' => 'NewStrongPass123!',
        ])->assertSuccessful();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}
