<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/**
 * Réinitialisation du mot de passe.
 *
 * Vérifie l'envoi d'un lien vers le frontend pour un email connu, la réponse
 * strictement identique pour un email inconnu (pas de divulgation), la
 * limitation de débit, l'usage unique du jeton, la révocation de toutes les
 * sessions après réinitialisation, le rejet d'un jeton invalide ou expiré,
 * l'exigence d'une confirmation concordante et d'un mot de passe suffisant,
 * la politique renforcée pour les administrateurs, l'impossibilité
 * d'utiliser un jeton avec l'email d'un autre compte, et la limitation de
 * débit des tentatives.
 */
class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private const GENERIC_MESSAGE = 'Si un compte est associé à cette adresse email, un lien de réinitialisation a été envoyé.';

    private const INVALID_TOKEN_MESSAGE = 'Ce lien de réinitialisation est invalide ou a expiré. Demandez un nouveau lien.';

    public function test_known_email_receives_a_reset_notification_with_a_frontend_link(): void
    {
        Notification::fake();
        config(['app.frontend_url' => 'https://app.schoolpay.test/']);

        $user = User::factory()->create([
            'email' => 'parent+reset@example.com',
        ]);

        $this->postJson('/api/forgot-password', [
            'email' => $user->email,
        ])->assertOk()
            ->assertJsonPath('message', self::GENERIC_MESSAGE);

        Notification::assertSentTo(
            $user,
            ResetPasswordNotification::class,
            function (ResetPasswordNotification $notification) use ($user) {
                $url = $notification->toMail($user)->actionUrl;
                parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

                return str_starts_with($url, 'https://app.schoolpay.test/reset-password?')
                    && ($query['token'] ?? null) === $notification->token
                    && ($query['email'] ?? null) === $user->email;
            }
        );
    }

    public function test_unknown_email_returns_the_same_generic_response_without_sending_an_email(): void
    {
        Notification::fake();

        $this->postJson('/api/forgot-password', [
            'email' => 'inconnu@example.com',
        ])->assertOk()
            ->assertJsonPath('message', self::GENERIC_MESSAGE);

        Notification::assertNothingSent();
    }

    public function test_known_and_unknown_emails_return_the_same_response(): void
    {
        Notification::fake();

        $user = User::factory()->create(['email' => 'connu@example.com']);

        $knownResponse = $this->postJson('/api/forgot-password', ['email' => $user->email]);
        $unknownResponse = $this->postJson('/api/forgot-password', ['email' => 'inconnu@example.com']);

        $knownResponse->assertOk();
        $unknownResponse->assertOk();
        $this->assertSame($knownResponse->json('message'), $unknownResponse->json('message'));
    }

    public function test_forgot_password_requests_are_rate_limited(): void
    {
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $this->postJson('/api/forgot-password', [
                'email' => 'inconnu@example.com',
            ])->assertOk();
        }

        $this->postJson('/api/forgot-password', [
            'email' => 'inconnu@example.com',
        ])->assertStatus(429);
    }

    public function test_password_can_be_reset_once_and_all_sessions_are_revoked(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('AncienPass123'),
        ]);
        $user->createToken('ancienne-session-1');
        $user->createToken('ancienne-session-2');

        $token = Password::createToken($user);

        $this->postJson('/api/reset-password', [
            'email' => $user->email,
            'token' => $token,
            'password' => 'NouveauPass123',
            'password_confirmation' => 'NouveauPass123',
        ])->assertOk()
            ->assertJsonPath('message', 'Votre mot de passe a été réinitialisé. Vous pouvez maintenant vous connecter.');

        $this->assertTrue(Hash::check('NouveauPass123', $user->fresh()->password));
        $this->assertSame(0, $user->tokens()->count());
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'NouveauPass123',
        ])->assertOk();

        // Le token de réinitialisation ne peut pas être réutilisé.
        $this->postJson('/api/reset-password', [
            'email' => $user->email,
            'token' => $token,
            'password' => 'EncoreUnPass123',
            'password_confirmation' => 'EncoreUnPass123',
        ])->assertStatus(422)
            ->assertJsonPath('message', self::INVALID_TOKEN_MESSAGE);
    }

    public function test_invalid_or_expired_tokens_are_rejected_without_changing_the_password(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('AncienPass123'),
        ]);

        $this->postJson('/api/reset-password', [
            'email' => $user->email,
            'token' => 'token-invalide',
            'password' => 'NouveauPass123',
            'password_confirmation' => 'NouveauPass123',
        ])->assertStatus(422)
            ->assertJsonPath('message', self::INVALID_TOKEN_MESSAGE);

        $this->assertTrue(Hash::check('AncienPass123', $user->fresh()->password));

        $token = Password::createToken($user);
        $this->travel(61)->minutes();

        $this->postJson('/api/reset-password', [
            'email' => $user->email,
            'token' => $token,
            'password' => 'NouveauPass123',
            'password_confirmation' => 'NouveauPass123',
        ])->assertStatus(422)
            ->assertJsonPath('message', self::INVALID_TOKEN_MESSAGE);

        $this->assertTrue(Hash::check('AncienPass123', $user->fresh()->password));

        $this->travelBack();
    }

    public function test_password_reset_requires_a_matching_confirmation_and_a_strong_enough_password(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);

        $this->postJson('/api/reset-password', [
            'email' => $user->email,
            'token' => $token,
            'password' => 'NouveauPass123',
            'password_confirmation' => 'DifferentPass123',
        ])->assertStatus(422)
            ->assertJsonValidationErrors('password')
            ->assertJsonPath('errors.password.0', 'Les deux mots de passe ne correspondent pas.');

        $this->postJson('/api/reset-password', [
            'email' => $user->email,
            'token' => $token,
            'password' => 'court',
            'password_confirmation' => 'court',
        ])->assertStatus(422)
            ->assertJsonValidationErrors('password')
            ->assertJsonPath('errors.password.0', 'Le mot de passe doit contenir au moins 8 caractères.');

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_admin_password_reset_keeps_the_stronger_admin_password_policy(): void
    {
        $admin = User::factory()->superadmin()->create();
        $token = Password::createToken($admin);

        $this->postJson('/api/reset-password', [
            'email' => $admin->email,
            'token' => $token,
            'password' => 'NouveauPass123',
            'password_confirmation' => 'NouveauPass123',
        ])->assertStatus(422)
            ->assertJsonValidationErrors('password');

        $this->assertTrue(Hash::check('password', $admin->fresh()->password));
        $this->assertDatabaseHas('password_reset_tokens', ['email' => $admin->email]);

        $this->postJson('/api/reset-password', [
            'email' => $admin->email,
            'token' => $token,
            'password' => 'NouveauPass123!',
            'password_confirmation' => 'NouveauPass123!',
        ])->assertOk();

        $this->assertTrue(Hash::check('NouveauPass123!', $admin->fresh()->password));
    }

    public function test_a_token_cannot_be_used_with_another_users_email(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $token = Password::createToken($user);

        $this->postJson('/api/reset-password', [
            'email' => $otherUser->email,
            'token' => $token,
            'password' => 'NouveauPass123',
            'password_confirmation' => 'NouveauPass123',
        ])->assertStatus(422)
            ->assertJsonPath('message', self::INVALID_TOKEN_MESSAGE);

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
        $this->assertTrue(Hash::check('password', $otherUser->fresh()->password));
    }

    public function test_reset_attempts_are_rate_limited(): void
    {
        $user = User::factory()->create();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/reset-password', [
                'email' => $user->email,
                'token' => 'token-invalide',
                'password' => 'NouveauPass123',
                'password_confirmation' => 'NouveauPass123',
            ])->assertStatus(422);
        }

        $this->postJson('/api/reset-password', [
            'email' => $user->email,
            'token' => 'token-invalide',
            'password' => 'NouveauPass123',
            'password_confirmation' => 'NouveauPass123',
        ])->assertStatus(429);
    }
}
