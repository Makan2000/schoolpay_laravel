<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Profil partagé via PUT /api/me/profil.
 *
 * Vérifie que les deux rôles peuvent mettre à jour leur compte avec les
 * bonnes règles (téléphone obligatoire côté parent, facultatif côté admin ;
 * politique de mot de passe différenciée), le rejet d'un mot de passe actuel
 * incorrect, la réinitialisation de la vérification du téléphone, la
 * révocation des tokens et l'absence d'accès non authentifié.
 */
class AccountSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_parent_can_update_name_and_phone(): void
    {
        $parent = User::factory()->create(['role' => 'parent']);

        Sanctum::actingAs($parent);

        $this->putJson('/api/me/profil', [
            'nom' => 'Nom Mis à Jour',
            'telephone' => '69000000',
        ])
            ->assertOk()
            ->assertJsonPath('user.nom', 'Nom Mis à Jour')
            ->assertJsonPath('user.telephone', '+22369000000')
            ->assertJsonPath('user.email', $parent->email);
    }

    public function test_superadmin_can_update_name_without_telephone(): void
    {
        $admin = User::factory()->create(['role' => 'superadmin', 'telephone' => null]);

        Sanctum::actingAs($admin);

        $this->putJson('/api/me/profil', [
            'nom' => 'Admin Mis à Jour',
        ])
            ->assertOk()
            ->assertJsonPath('user.nom', 'Admin Mis à Jour');
    }

    public function test_phone_change_resets_verification(): void
    {
        $parent = User::factory()->create([
            'role' => 'parent',
            'telephone' => '+22369000000',
            'telephone_verified_at' => now(),
        ]);

        Sanctum::actingAs($parent);

        $this->putJson('/api/me/profil', [
            'nom' => $parent->nom,
            'telephone' => '70000000',
        ])->assertOk();

        $this->assertNull($parent->fresh()->telephone_verified_at);
    }

    public function test_wrong_current_password_is_rejected(): void
    {
        $parent = User::factory()->create(['role' => 'parent']);

        Sanctum::actingAs($parent);

        $this->putJson('/api/me/profil', [
            'nom' => $parent->nom,
            'telephone' => $parent->telephone,
            'current_password' => 'incorrect',
            'password' => 'NouveauPass123',
            'password_confirmation' => 'NouveauPass123',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('current_password');

        $this->assertTrue(Hash::check('password', $parent->fresh()->password));
    }

    public function test_parent_weak_password_is_rejected(): void
    {
        $parent = User::factory()->create(['role' => 'parent']);

        Sanctum::actingAs($parent);

        $this->putJson('/api/me/profil', [
            'nom' => $parent->nom,
            'telephone' => $parent->telephone,
            'current_password' => 'password',
            'password' => 'court',
            'password_confirmation' => 'court',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('password');
    }

    public function test_superadmin_weak_password_is_rejected(): void
    {
        $admin = User::factory()->create(['role' => 'superadmin']);

        Sanctum::actingAs($admin);

        $this->putJson('/api/me/profil', [
            'nom' => $admin->nom,
            'password' => 'court',
            'password_confirmation' => 'court',
            'current_password' => 'password',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('password');
    }

    public function test_password_change_revokes_tokens_and_returns_a_new_one(): void
    {
        $parent = User::factory()->create(['role' => 'parent']);
        $oldToken = $parent->createToken('ancienne-session');
        $oldTokenId = $oldToken->accessToken->id;

        Sanctum::actingAs($parent);

        $response = $this->putJson('/api/me/profil', [
            'nom' => $parent->nom,
            'telephone' => $parent->telephone,
            'current_password' => 'password',
            'password' => 'NouveauPass123',
            'password_confirmation' => 'NouveauPass123',
        ])
            ->assertOk()
            ->assertJsonStructure(['user', 'token']);

        $this->assertNotEmpty($response->json('token'));
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $oldTokenId]);
        $this->assertSame(1, $parent->tokens()->count());
        $this->assertTrue(Hash::check('NouveauPass123', $parent->fresh()->password));
    }

    public function test_email_and_role_are_not_changed(): void
    {
        $parent = User::factory()->create(['role' => 'parent']);

        Sanctum::actingAs($parent);

        $this->putJson('/api/me/profil', [
            'nom' => $parent->nom,
            'telephone' => $parent->telephone,
            'email' => 'hack@example.com',
            'role' => 'superadmin',
        ])
            ->assertOk();

        $fresh = $parent->fresh();
        $this->assertSame($parent->email, $fresh->email);
        $this->assertSame('parent', $fresh->role);
    }

    public function test_guest_cannot_update_profile(): void
    {
        $this->putJson('/api/me/profil', [
            'nom' => 'Anonyme',
        ])->assertStatus(401);
    }
}
