<?php

namespace Tests\Feature;

use App\Models\Classe;
use App\Models\Ecole;
use App\Models\Eleve;
use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Vérification de l'adresse email.
 *
 * Couvre l'envoi à l'inscription, la connexion possible avant vérification,
 * la lecture autorisée mais les écritures bloquées pour un compte non
 * vérifié, la validation d'un lien signé, le rejet d'une signature invalide
 * ou expirée, le rejet d'un hachage d'email incorrect, le renvoi limité en
 * débit, l'idempotence pour un compte déjà vérifié, et le cas d'un parent
 * créé par un administrateur.
 */
class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    private const SUCCESS_REDIRECT = 'http://localhost/email-verified?status=success';

    private const INVALID_REDIRECT = 'http://localhost/email-verified?status=invalid';

    private function captureVerificationUrl(User $user): string
    {
        $url = null;

        Notification::assertSentTo(
            $user,
            VerifyEmailNotification::class,
            function (VerifyEmailNotification $notification) use ($user, &$url) {
                $url = $notification->toMail($user)->actionUrl;

                return true;
            }
        );

        $this->assertIsString($url);

        return $url;
    }

    private function visitSignedUrl(string $url)
    {
        $path = parse_url($url, PHP_URL_PATH);
        $query = parse_url($url, PHP_URL_QUERY);

        return $this->get($path.'?'.$query);
    }

    public function test_registration_sends_a_verification_email_and_keeps_the_account_unverified(): void
    {
        Notification::fake();

        $this->postJson('/api/register', [
            'nom' => 'Parent Vérification',
            'email' => 'parent.verification@example.com',
            'password' => 'password123',
            'telephone' => '69000001',
        ])->assertCreated()
            ->assertJsonPath('user.email_verified_at', null);

        $user = User::where('email', 'parent.verification@example.com')->firstOrFail();

        $this->assertFalse($user->hasVerifiedEmail());

        $url = $this->captureVerificationUrl($user);

        $this->assertStringStartsWith("http://localhost/email/verify/{$user->id}/", $url);
    }

    public function test_login_remains_available_for_an_unverified_account(): void
    {
        $user = User::factory()->unverified()->create([
            'email' => 'parent.non.verifie@example.com',
            'password' => Hash::make('password123'),
        ]);

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'password123',
        ])->assertOk()
            ->assertJsonPath('user.email_verified_at', null);
    }

    public function test_unverified_parent_can_read_but_cannot_mutate_students_or_pay(): void
    {
        $parent = User::factory()->unverified()->create();
        $ecole = Ecole::factory()->create();
        $classe = Classe::factory()->create(['ecole_id' => $ecole->id]);
        $student = Eleve::factory()->forClasse($classe)->create(['parent_id' => $parent->id]);

        Sanctum::actingAs($parent);

        $this->getJson('/api/parent/eleves')->assertOk();

        $this->postJson('/api/parent/eleves', [
            'nom' => 'Nouvel',
            'prenom' => 'Élève',
            'date_naissance' => '2012-05-10',
            'ecole_id' => $ecole->id,
            'classe_id' => $classe->id,
        ])->assertForbidden()
            ->assertJsonPath('code', 'email_not_verified');

        $this->putJson("/api/parent/eleves/{$student->id}", [
            'nom' => 'Modifié',
            'prenom' => $student->prenom,
            'date_naissance' => $student->date_naissance?->format('Y-m-d'),
            'ecole_id' => $student->ecole_id,
            'classe_id' => $student->classe_id,
        ])->assertForbidden()
            ->assertJsonPath('code', 'email_not_verified');

        $this->deleteJson("/api/parent/eleves/{$student->id}")
            ->assertForbidden()
            ->assertJsonPath('code', 'email_not_verified');

        $this->postJson('/api/parent/paiements/payer', [
            'eleve_id' => $student->id,
            'ecole_id' => $student->ecole_id,
            'classe_id' => $student->classe_id,
            'montant' => 5000,
        ])->assertForbidden()
            ->assertJsonPath('code', 'email_not_verified');

        $this->assertDatabaseCount('paiements', 0);
        $this->assertDatabaseHas('eleves', ['id' => $student->id, 'nom' => $student->nom]);
    }

    public function test_a_valid_signed_link_marks_the_email_as_verified(): void
    {
        Notification::fake();

        $user = User::factory()->unverified()->create();
        $user->sendEmailVerificationNotification();

        $this->visitSignedUrl($this->captureVerificationUrl($user))
            ->assertRedirect(self::SUCCESS_REDIRECT);

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_an_invalid_signature_does_not_verify_the_email(): void
    {
        Notification::fake();

        $user = User::factory()->unverified()->create();
        $user->sendEmailVerificationNotification();

        $url = preg_replace('/signature=[^&]+/', 'signature='.str_repeat('0', 64), $this->captureVerificationUrl($user));

        $this->visitSignedUrl($url)->assertRedirect(self::INVALID_REDIRECT);

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_an_expired_link_does_not_verify_the_email(): void
    {
        Notification::fake();

        $user = User::factory()->unverified()->create();
        $user->sendEmailVerificationNotification();
        $url = $this->captureVerificationUrl($user);

        $this->travel(61)->minutes();

        $this->visitSignedUrl($url)->assertRedirect(self::INVALID_REDIRECT);

        $this->assertFalse($user->fresh()->hasVerifiedEmail());

        $this->travelBack();
    }

    public function test_a_valid_signature_with_the_wrong_hash_is_rejected(): void
    {
        $user = User::factory()->unverified()->create();

        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id' => $user->id,
            'hash' => sha1('autre-adresse@example.com'),
        ]);

        $this->visitSignedUrl($url)->assertRedirect(self::INVALID_REDIRECT);

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_unverified_parent_can_resend_the_verification_email(): void
    {
        Notification::fake();

        $user = User::factory()->unverified()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/email/verification-notification')
            ->assertOk()
            ->assertJsonPath('verified', false)
            ->assertJsonPath('message', 'Un nouvel email de vérification a été envoyé.');

        Notification::assertSentTo($user, VerifyEmailNotification::class);
    }

    public function test_resend_requests_are_rate_limited(): void
    {
        Notification::fake();

        $user = User::factory()->unverified()->create();
        Sanctum::actingAs($user);

        for ($attempt = 0; $attempt < 3; $attempt++) {
            $this->postJson('/api/email/verification-notification')->assertOk();
        }

        $this->postJson('/api/email/verification-notification')->assertStatus(429);
    }

    public function test_resend_is_a_noop_for_an_already_verified_account(): void
    {
        Notification::fake();

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/email/verification-notification')
            ->assertOk()
            ->assertJsonPath('verified', true)
            ->assertJsonPath('message', 'Votre adresse email est déjà vérifiée.');

        Notification::assertNothingSent();
    }

    public function test_sensitive_actions_work_after_verification_with_the_same_token(): void
    {
        Notification::fake();

        $response = $this->postJson('/api/register', [
            'nom' => 'Parent Vérifié',
            'email' => 'parent.verifie@example.com',
            'password' => 'password123',
            'telephone' => '69000002',
        ])->assertCreated();

        $token = $response->json('token');
        $user = User::where('email', 'parent.verifie@example.com')->firstOrFail();
        $verificationUrl = $this->captureVerificationUrl($user);

        $this->visitSignedUrl($verificationUrl)->assertRedirect(self::SUCCESS_REDIRECT);

        $ecole = Ecole::factory()->create();
        $classe = Classe::factory()->create(['ecole_id' => $ecole->id]);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/parent/eleves', [
                'nom' => 'Élève',
                'prenom' => 'Autorisé',
                'date_naissance' => '2012-05-10',
                'ecole_id' => $ecole->id,
                'classe_id' => $classe->id,
                'code_invitation' => $ecole->code_invitation,
            ])->assertCreated();
    }

    public function test_admin_created_parent_receives_a_verification_email(): void
    {
        Notification::fake();

        $admin = User::factory()->superadmin()->create();
        Sanctum::actingAs($admin);

        $this->postJson('/api/superadmin/users', [
            'nom' => 'Parent Créé',
            'email' => 'parent.cree@example.com',
            'password' => 'StrongPass123!',
            'role' => 'parent',
            'telephone' => '69000003',
        ])->assertCreated();

        $parent = User::where('email', 'parent.cree@example.com')->firstOrFail();

        $this->assertFalse($parent->hasVerifiedEmail());
        Notification::assertSentTo($parent, VerifyEmailNotification::class);
    }

    public function test_admin_email_change_resets_verification_and_sends_a_new_link(): void
    {
        Notification::fake();

        $admin = User::factory()->superadmin()->create();
        $parent = User::factory()->create(['email' => 'ancien.email@example.com']);

        Sanctum::actingAs($admin);

        $this->putJson("/api/superadmin/users/{$parent->id}", [
            'nom' => $parent->nom,
            'email' => 'nouvel.email@example.com',
            'role' => 'parent',
            'telephone' => $parent->telephone,
        ])->assertOk();

        $parent->refresh();

        $this->assertSame('nouvel.email@example.com', $parent->email);
        $this->assertFalse($parent->hasVerifiedEmail());
        Notification::assertSentTo($parent, VerifyEmailNotification::class);
    }
}
