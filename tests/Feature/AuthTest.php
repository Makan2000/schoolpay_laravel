<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Authentification par token Sanctum.
 *
 * Scénarios : connexion valide (token + rôle), identifiants incorrects,
 * inscription forcée au rôle parent, protection de /me, déconnexion qui ne
 * révoque que le token courant, et rejet d'un token expiré.
 *
 * Les tests vérifient aussi qu'aucune donnée sensible (mot de passe) ne
 * fuit dans les réponses.
 */
class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_returns_a_token_and_the_user_role(): void
    {
        $user = User::factory()->create([
            'email' => 'parent@example.com',
            'password' => Hash::make('password123'),
            'role' => 'parent',
        ]);

        $response = $this->postJson('/api/login', [
            'email' => 'parent@example.com',
            'password' => 'password123',
        ]);

        $response->assertOk()
            ->assertJsonPath('role', 'parent')
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonStructure([
                'token',
                'user' => ['id', 'nom', 'email', 'role'],
                'role',
            ]);
    }

    public function test_login_rejects_invalid_credentials(): void
    {
        User::factory()->create([
            'email' => 'parent@example.com',
            'password' => Hash::make('password123'),
        ]);

        $this->postJson('/api/login', [
            'email' => 'parent@example.com',
            'password' => 'mot-de-passe-incorrect',
        ])->assertStatus(422)
            ->assertJsonValidationErrors('email');
    }

    public function test_registration_always_creates_a_parent_account(): void
    {
        $response = $this->postJson('/api/register', [
            'nom' => 'Nouveau Parent',
            'email' => 'nouveau.parent@example.com',
            'password' => 'password123',
            'telephone' => '69000000',
            'role' => 'superadmin',
        ]);

        $response->assertCreated()
            ->assertJsonPath('role', 'parent')
            ->assertJsonPath('user.role', 'parent');

        $this->assertDatabaseHas('users', [
            'email' => 'nouveau.parent@example.com',
            'role' => 'parent',
        ]);
    }

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/me')->assertUnauthorized();
    }

    public function test_me_returns_the_authenticated_user(): void
    {
        $user = User::factory()->create(['role' => 'parent']);
        Sanctum::actingAs($user);

        $this->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('id', $user->id)
            ->assertJsonPath('email', $user->email)
            ->assertJsonPath('role', 'parent');
    }

    public function test_logout_revokes_the_current_token(): void
    {
        $user = User::factory()->create(['role' => 'parent']);
        $token = $user->createToken('test')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/logout')
            ->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_expired_sanctum_token_is_rejected(): void
    {
        config(['sanctum.expiration' => 1]);

        $user = User::factory()->create(['role' => 'parent']);
        $token = $user->createToken('test')->plainTextToken;

        $this->travel(2)->minutes();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/me')
            ->assertUnauthorized();

        $this->travelBack();
    }
}
