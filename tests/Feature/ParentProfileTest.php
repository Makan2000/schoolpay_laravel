<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Mise à jour du profil parent.
 *
 * Vérifie la modification du nom et du téléphone sans toucher à l'email,
 * l'exigence du mot de passe actuel pour en changer, le rejet d'un mot de
 * passe actuel incorrect, la révocation des tokens après changement, le
 * rejet d'un mot de passe faible et la limitation de débit de la route.
 */
class ParentProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_parent_can_update_name_and_phone_without_changing_email(): void
    {
        $parent = User::factory()->create(['role' => 'parent']);

        Sanctum::actingAs($parent);

        $response = $this->putJson('/api/parent/profil', [
            'nom' => 'Nom Mis à Jour',
            'telephone' => '69000000',
            'email' => 'tentative@example.com',
        ])
            ->assertOk()
            ->assertJsonPath('user.nom', 'Nom Mis à Jour')
            ->assertJsonPath('user.telephone', '+22369000000')
            ->assertJsonPath('user.email', $parent->email);

        $this->assertNull($response->json('token'));
        $this->assertDatabaseHas('users', [
            'id' => $parent->id,
            'email' => $parent->email,
        ]);
    }

    public function test_parent_must_provide_the_current_password_to_change_it(): void
    {
        $parent = User::factory()->create(['role' => 'parent']);

        Sanctum::actingAs($parent);

        $this->putJson('/api/parent/profil', [
            'nom' => $parent->nom,
            'telephone' => $parent->telephone,
            'password' => 'NouveauPass123',
            'password_confirmation' => 'NouveauPass123',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('current_password');

        $this->assertTrue(Hash::check('password', $parent->fresh()->password));
    }

    public function test_parent_cannot_change_password_with_a_wrong_current_password(): void
    {
        $parent = User::factory()->create(['role' => 'parent']);

        Sanctum::actingAs($parent);

        $this->putJson('/api/parent/profil', [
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

    public function test_parent_can_change_password_and_existing_tokens_are_revoked(): void
    {
        $parent = User::factory()->create(['role' => 'parent']);
        $oldToken = $parent->createToken('ancienne-session');
        $oldTokenId = $oldToken->accessToken->id;

        Sanctum::actingAs($parent);

        $response = $this->putJson('/api/parent/profil', [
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

    public function test_weak_password_is_rejected(): void
    {
        $parent = User::factory()->create(['role' => 'parent']);

        Sanctum::actingAs($parent);

        $this->putJson('/api/parent/profil', [
            'nom' => $parent->nom,
            'telephone' => $parent->telephone,
            'current_password' => 'password',
            'password' => 'court',
            'password_confirmation' => 'court',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('password');
    }

    public function test_profile_updates_are_rate_limited(): void
    {
        $parent = User::factory()->create(['role' => 'parent']);

        Sanctum::actingAs($parent);

        for ($i = 0; $i < 10; $i++) {
            $this->putJson('/api/parent/profil', [
                'nom' => 'Parent '.$i,
                'telephone' => '69000000',
            ])->assertOk();
        }

        $this->putJson('/api/parent/profil', [
            'nom' => 'Trop de tentatives',
            'telephone' => '69000000',
        ])->assertStatus(429);
    }
}
