<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Sécurité de la gestion des comptes par un administrateur.
 *
 * Couvre les garde-fous qui protègent l'accès à la plateforme :
 *  - politique de mot de passe renforcée (12 caractères, mixte, chiffres,
 *    symboles) à la création comme à la modification ;
 *  - révocation des tokens existants lors d'un changement de mot de passe ;
 *  - conservation de la session courante lorsque l'administrateur modifie
 *    son propre email ou mot de passe ;
 *  - vérification du nouvel email via le lien signé ;
 *  - impossibilité de se rétrograder soi-même et de rétrograder le dernier
 *    super administrateur ;
 *  - impossibilité de supprimer son propre compte.
 *
 * Ces tests vérifient le comportement observable (codes HTTP, état des
 * tokens, contenu des réponses), pas l'implémentation interne.
 */
class AdminUserSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_cannot_create_a_user_with_a_weak_password(): void
    {
        $admin = User::factory()->superadmin()->create();
        Sanctum::actingAs($admin);

        $this->postJson('/api/superadmin/users', [
            'nom' => 'Parent Faible',
            'email' => 'weak.parent@example.com',
            'password' => 'weakpass',
            'role' => 'parent',
            'telephone' => '69000001',
        ])->assertStatus(422)
            ->assertJsonValidationErrors('password');

        $this->assertDatabaseMissing('users', ['email' => 'weak.parent@example.com']);
    }

    public function test_admin_can_create_a_user_with_a_strong_password(): void
    {
        $admin = User::factory()->superadmin()->create();
        Sanctum::actingAs($admin);

        $password = 'StrongPass123!';

        $this->postJson('/api/superadmin/users', [
            'nom' => 'Parent Solide',
            'email' => 'strong.parent@example.com',
            'password' => $password,
            'role' => 'parent',
            'telephone' => '69000002',
        ])->assertCreated();

        $user = User::where('email', 'strong.parent@example.com')->firstOrFail();

        $this->assertSame('parent', $user->role);
        $this->assertTrue(Hash::check($password, $user->password));
    }

    public function test_admin_cannot_update_a_user_with_a_weak_password(): void
    {
        $admin = User::factory()->superadmin()->create();
        $parent = User::factory()->create(['role' => 'parent']);
        Sanctum::actingAs($admin);

        $this->putJson("/api/superadmin/users/{$parent->id}", [
            'nom' => $parent->nom,
            'email' => $parent->email,
            'password' => 'weak',
            'role' => 'parent',
            'telephone' => $parent->telephone,
        ])->assertStatus(422)
            ->assertJsonValidationErrors('password');
    }

    public function test_password_change_revokes_the_users_existing_tokens(): void
    {
        $admin = User::factory()->superadmin()->create();
        $parent = User::factory()->create(['role' => 'parent']);
        $parent->createToken('parent-session');
        Sanctum::actingAs($admin);

        $this->putJson("/api/superadmin/users/{$parent->id}", [
            'nom' => $parent->nom,
            'email' => $parent->email,
            'password' => 'NewStrongPass123!',
            'role' => 'parent',
            'telephone' => $parent->telephone,
        ])->assertOk();

        $this->assertTrue(Hash::check('NewStrongPass123!', $parent->fresh()->password));
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_admin_can_update_their_own_email_and_password_without_losing_current_session(): void
    {
        Notification::fake();

        $admin = User::factory()->superadmin()->create(['email' => 'admin.old@example.com']);
        $currentToken = $admin->createToken('current-session');
        $otherToken = $admin->createToken('other-device');

        $this->withHeader('Authorization', 'Bearer '.$currentToken->plainTextToken)
            ->putJson("/api/superadmin/users/{$admin->id}", [
                'nom' => 'Admin Renomme',
                'email' => 'admin.new@example.com',
                'password' => 'NewStrongPass123!',
                'role' => 'superadmin',
                'telephone' => $admin->telephone,
            ])->assertOk();

        $admin->refresh();

        $this->assertSame('admin.new@example.com', $admin->email);
        $this->assertSame('Admin Renomme', $admin->nom);
        $this->assertTrue(Hash::check('NewStrongPass123!', $admin->password));
        $this->assertNull($admin->email_verified_at);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $currentToken->accessToken->id]);
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $otherToken->accessToken->id]);

        Notification::assertSentTo(
            $admin,
            VerifyEmailNotification::class,
            fn ($notification, $channels) => in_array('mail', $channels, true)
        );
    }

    public function test_admin_can_verify_their_new_email_with_the_signed_link(): void
    {
        Notification::fake();

        $admin = User::factory()->superadmin()->create(['email' => 'admin.old@example.com']);
        $token = $admin->createToken('current-session');

        $this->withHeader('Authorization', 'Bearer '.$token->plainTextToken)
            ->putJson("/api/superadmin/users/{$admin->id}", [
                'nom' => $admin->nom,
                'email' => 'admin.new@example.com',
                'role' => 'superadmin',
                'telephone' => $admin->telephone,
            ])->assertOk();

        $admin->refresh();

        $this->assertSame('admin.new@example.com', $admin->email);
        $this->assertNull($admin->email_verified_at);

        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $admin->id,
            'hash' => sha1($admin->email),
        ]);

        $this->get($url)->assertRedirectContains('/email-verified?status=success');

        $this->assertNotNull($admin->fresh()->email_verified_at);
    }

    public function test_last_superadmin_cannot_demote_themselves(): void
    {
        $admin = User::factory()->superadmin()->create();
        Sanctum::actingAs($admin);

        $this->putJson("/api/superadmin/users/{$admin->id}", [
            'nom' => $admin->nom,
            'email' => $admin->email,
            'role' => 'parent',
            'telephone' => $admin->telephone,
        ])->assertForbidden();

        $this->assertDatabaseHas('users', [
            'id' => $admin->id,
            'role' => 'superadmin',
        ]);
    }

    public function test_admin_can_demote_another_superadmin_when_they_are_not_the_last_one(): void
    {
        $admin = User::factory()->superadmin()->create();
        $otherAdmin = User::factory()->superadmin()->create();
        Sanctum::actingAs($admin);

        $this->putJson("/api/superadmin/users/{$otherAdmin->id}", [
            'nom' => $otherAdmin->nom,
            'email' => $otherAdmin->email,
            'role' => 'parent',
            'telephone' => $otherAdmin->telephone,
        ])->assertOk();

        $this->assertSame('parent', $otherAdmin->fresh()->role);
    }

    public function test_superadmin_cannot_delete_their_own_account(): void
    {
        $admin = User::factory()->superadmin()->create();
        Sanctum::actingAs($admin);

        $this->deleteJson("/api/superadmin/users/{$admin->id}")->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }
}
