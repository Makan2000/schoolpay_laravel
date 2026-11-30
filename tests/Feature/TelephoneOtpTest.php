<?php

namespace Tests\Feature;

use App\Models\OtpTelephone;
use App\Models\User;
use App\Services\TelephoneService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Vérification du téléphone par code OTP.
 *
 * Vérifie la normalisation E.164 et le rejet d'un numéro invalide, le
 * parcours complet d'envoi et de vérification, le blocage après le nombre
 * maximal de tentatives, le cooldown de renvoi, la limitation de débit de
 * l'envoi, le rejet d'un code expiré, l'intégration des pilotes SMS
 * (Textbelt, Twilio) sans fuite du code, le 502 sans stockage en cas
 * d'échec fournisseur, l'unicité d'un numéro vérifié entre comptes, la
 * réinitialisation de la vérification après changement de numéro (parent et
 * admin), la conservation sans changement, l'accès réservé aux parents, le
 * refus du pilote `log` en production, et la purge des anciens codes.
 */
class TelephoneOtpTest extends TestCase
{
    use RefreshDatabase;

    public function test_phone_numbers_are_normalized_to_e164(): void
    {
        $service = app(TelephoneService::class);

        $this->assertSame('+22369000000', $service->normaliser('69 00 00 00'));
        $this->assertSame('+22369000000', $service->normaliser('069000000'));
        $this->assertSame('+22369000000', $service->normaliser('0022369000000'));
        $this->assertSame('+22369000000', $service->normaliser('22369000000'));
        $this->assertSame('+22369000000', $service->normaliser('+223 69 00 00 00'));
        $this->assertSame('+223690000000', $service->normaliser('690000000'));
        $this->assertSame('+22969000000', $service->normaliser('+229 69 00 00 00'));
    }

    public function test_invalid_phone_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        app(TelephoneService::class)->normaliser('123');
    }

    public function test_parent_can_request_and_verify_a_phone_code(): void
    {
        config(['schoolpay.sms.driver' => 'log']);

        $parent = User::factory()->create([
            'role' => 'parent',
            'telephone' => '69000000',
        ]);

        Sanctum::actingAs($parent);

        $send = $this->postJson('/api/parent/telephone/envoyer-code', [
            'telephone' => '69 00 00 00',
        ])
            ->assertOk()
            ->assertJsonPath('telephone', '+22369000000')
            ->assertJsonPath('cooldown_secondes', 60)
            ->assertJsonStructure([
                'message',
                'telephone',
                'telephone_masque',
                'expire_le',
                'cooldown_secondes',
                'code_test',
            ]);

        $code = $send->json('code_test');

        $this->assertIsString($code);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);

        $otp = OtpTelephone::query()->firstOrFail();

        $this->assertSame($parent->id, $otp->user_id);
        $this->assertSame('+22369000000', $otp->telephone);
        $this->assertNotSame($code, $otp->code_hash);
        $this->assertSame(0, $otp->tentatives);
        $this->assertNull($otp->consomme_le);

        $wrong = $code === '000000' ? '111111' : '000000';

        $this->postJson('/api/parent/telephone/verifier-code', ['code' => $wrong])
            ->assertStatus(422)
            ->assertJsonValidationErrors('code');

        $this->assertSame(1, $otp->fresh()->tentatives);
        $this->assertNull($parent->fresh()->telephone_verified_at);

        $this->postJson('/api/parent/telephone/verifier-code', ['code' => $code])
            ->assertOk()
            ->assertJsonPath('message', 'Votre numéro de téléphone est vérifié.')
            ->assertJsonPath('user.telephone', '+22369000000');

        $this->assertNotNull($parent->fresh()->telephone_verified_at);
        $this->assertNotNull($otp->fresh()->consomme_le);

        $this->getJson('/api/parent/telephone/statut')
            ->assertOk()
            ->assertJsonPath('verifie', true)
            ->assertJsonPath('telephone', '+22369000000')
            ->assertJsonPath('indicatif', '+223')
            ->assertJsonPath('code_length', 6);

        // Un code déjà utilisé ne peut pas être rejoué.
        $this->postJson('/api/parent/telephone/verifier-code', ['code' => $code])
            ->assertStatus(422)
            ->assertJsonValidationErrors('code');
    }

    public function test_otp_is_blocked_after_max_attempts(): void
    {
        config(['schoolpay.sms.driver' => 'log']);

        $parent = User::factory()->create(['role' => 'parent']);
        Sanctum::actingAs($parent);

        $code = $this->postJson('/api/parent/telephone/envoyer-code', [
            'telephone' => '69000000',
        ])->assertOk()->json('code_test');

        $wrong = $code === '000000' ? '111111' : '000000';

        for ($tentative = 0; $tentative < 5; $tentative++) {
            $this->postJson('/api/parent/telephone/verifier-code', ['code' => $wrong])
                ->assertStatus(422);
        }

        $otp = OtpTelephone::query()->firstOrFail();

        $this->assertSame(5, $otp->tentatives);
        $this->assertNotNull($otp->consomme_le);

        $this->postJson('/api/parent/telephone/verifier-code', ['code' => $code])
            ->assertStatus(422);

        $this->assertNull($parent->fresh()->telephone_verified_at);
    }

    public function test_otp_resend_is_rate_limited_by_cooldown(): void
    {
        config([
            'schoolpay.sms.driver' => 'log',
            'schoolpay.otp.cooldown_secondes' => 60,
        ]);

        $parent = User::factory()->create(['role' => 'parent']);
        Sanctum::actingAs($parent);

        $this->postJson('/api/parent/telephone/envoyer-code', [
            'telephone' => '69000000',
        ])->assertOk();

        $response = $this->postJson('/api/parent/telephone/envoyer-code', [
            'telephone' => '69000000',
        ])->assertStatus(429);

        $this->assertGreaterThan(0, $response->json('retry_after'));
        $this->assertNotNull($response->headers->get('Retry-After'));
    }

    public function test_otp_send_endpoint_is_rate_limited(): void
    {
        config([
            'schoolpay.sms.driver' => 'log',
            'schoolpay.otp.cooldown_secondes' => 0,
        ]);

        $parent = User::factory()->create(['role' => 'parent']);
        Sanctum::actingAs($parent);

        for ($tentative = 0; $tentative < 3; $tentative++) {
            $this->postJson('/api/parent/telephone/envoyer-code', [
                'telephone' => '69000000',
            ])->assertOk();
        }

        $this->postJson('/api/parent/telephone/envoyer-code', [
            'telephone' => '69000000',
        ])->assertStatus(429);
    }

    public function test_expired_otp_is_rejected(): void
    {
        config(['schoolpay.sms.driver' => 'log']);

        $parent = User::factory()->create(['role' => 'parent']);
        Sanctum::actingAs($parent);

        $code = $this->postJson('/api/parent/telephone/envoyer-code', [
            'telephone' => '69000000',
        ])->assertOk()->json('code_test');

        $this->travel(11)->minutes();

        $this->postJson('/api/parent/telephone/verifier-code', ['code' => $code])
            ->assertStatus(422)
            ->assertJsonValidationErrors('code');

        $this->assertNull($parent->fresh()->telephone_verified_at);
        $this->assertNotNull(OtpTelephone::query()->firstOrFail()->consomme_le);
    }

    public function test_textbelt_driver_sends_the_code_without_exposing_it(): void
    {
        config([
            'schoolpay.sms.driver' => 'textbelt',
            'schoolpay.sms.textbelt.key' => 'test-key',
        ]);

        Http::fake([
            'textbelt.com/*' => Http::response([
                'success' => true,
                'textId' => 'textbelt-1',
                'quotaRemaining' => 0,
            ]),
        ]);

        $parent = User::factory()->create(['role' => 'parent']);
        Sanctum::actingAs($parent);

        $response = $this->postJson('/api/parent/telephone/envoyer-code', [
            'telephone' => '69000000',
        ])->assertOk();

        $this->assertNull($response->json('code_test'));
        $this->assertSame('+22369000000', $response->json('telephone'));

        $code = null;

        Http::assertSent(function ($request) use (&$code) {
            if (! str_contains($request->url(), 'textbelt.com')) {
                return false;
            }

            $this->assertSame('+22369000000', $request['phone']);
            $this->assertSame('test-key', $request['key']);
            $this->assertStringContainsString('SchoolPay', $request['message']);

            preg_match('/\b(\d{6})\b/', (string) $request['message'], $matches);
            $code = $matches[1] ?? null;

            return true;
        });

        $this->assertIsString($code);

        $this->postJson('/api/parent/telephone/verifier-code', ['code' => $code])
            ->assertOk();
    }

    public function test_textbelt_failure_returns_502_without_storing_a_code(): void
    {
        config([
            'schoolpay.sms.driver' => 'textbelt',
            'schoolpay.sms.textbelt.key' => 'test-key',
        ]);

        Http::fake([
            'textbelt.com/*' => Http::response([
                'success' => false,
                'error' => 'quota exceeded',
            ]),
        ]);

        $parent = User::factory()->create(['role' => 'parent']);
        Sanctum::actingAs($parent);

        $response = $this->postJson('/api/parent/telephone/envoyer-code', [
            'telephone' => '69000000',
        ])->assertStatus(502);

        $this->assertSame(
            'Impossible d’envoyer le SMS pour le moment. Réessayez plus tard.',
            $response->json('message')
        );
        $this->assertDatabaseCount('otp_telephones', 0);
        $this->assertNull($parent->fresh()->telephone_verified_at);
    }

    public function test_twilio_driver_sends_the_code(): void
    {
        config([
            'schoolpay.sms.driver' => 'twilio',
            'schoolpay.sms.twilio.sid' => 'AC123',
            'schoolpay.sms.twilio.token' => 'secret-token',
            'schoolpay.sms.twilio.from' => '+22370000000',
        ]);

        Http::fake([
            'api.twilio.com/*' => Http::response(['sid' => 'SM123'], 201),
        ]);

        $parent = User::factory()->create(['role' => 'parent']);
        Sanctum::actingAs($parent);

        $this->postJson('/api/parent/telephone/envoyer-code', [
            'telephone' => '69000000',
        ])->assertOk()->assertJsonPath('code_test', null);

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'api.twilio.com')) {
                return false;
            }

            $this->assertStringContainsString('/Accounts/AC123/Messages.json', $request->url());
            $this->assertSame('+22369000000', $request['To']);
            $this->assertSame('+22370000000', $request['From']);
            $this->assertTrue($request->hasHeader('Authorization'));

            return true;
        });
    }

    public function test_phone_already_verified_by_another_account_is_rejected(): void
    {
        User::factory()->telephoneVerified()->create([
            'telephone' => '+22369000000',
        ]);

        $parent = User::factory()->create(['role' => 'parent']);
        Sanctum::actingAs($parent);

        $this->postJson('/api/parent/telephone/envoyer-code', [
            'telephone' => '69000000',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('telephone');

        $this->assertDatabaseCount('otp_telephones', 0);
    }

    public function test_same_phone_cannot_be_verified_by_two_accounts(): void
    {
        config(['schoolpay.sms.driver' => 'log']);

        $premier = User::factory()->create([
            'role' => 'parent',
            'telephone' => '+22370000000',
        ]);
        $second = User::factory()->create([
            'role' => 'parent',
            'telephone' => '+22370000001',
        ]);

        Sanctum::actingAs($premier);
        $premierCode = $this->postJson('/api/parent/telephone/envoyer-code', [
            'telephone' => '69000000',
        ])->assertOk()->json('code_test');

        Sanctum::actingAs($second);
        $secondCode = $this->postJson('/api/parent/telephone/envoyer-code', [
            'telephone' => '69000000',
        ])->assertOk()->json('code_test');

        Sanctum::actingAs($premier);
        $this->postJson('/api/parent/telephone/verifier-code', [
            'code' => $premierCode,
        ])->assertOk();

        Sanctum::actingAs($second);
        $this->postJson('/api/parent/telephone/verifier-code', [
            'code' => $secondCode,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('code');

        $this->assertNotNull($premier->fresh()->telephone_verified_at);
        $this->assertNull($second->fresh()->telephone_verified_at);
        $this->assertSame('+22370000001', $second->fresh()->telephone);
    }

    public function test_profile_phone_change_resets_verification_and_pending_codes(): void
    {
        $parent = User::factory()->telephoneVerified()->create([
            'role' => 'parent',
            'telephone' => '+22369000000',
        ]);

        $otp = OtpTelephone::create([
            'user_id' => $parent->id,
            'telephone' => '+22369000000',
            'code_hash' => Hash::make('123456'),
            'tentatives' => 0,
            'expires_at' => now()->addMinutes(10),
        ]);

        Sanctum::actingAs($parent);

        $this->putJson('/api/parent/profil', [
            'nom' => 'Parent Modifié',
            'telephone' => '70000000',
        ])
            ->assertOk()
            ->assertJsonPath('user.telephone', '+22370000000');

        $this->assertNull($parent->fresh()->telephone_verified_at);
        $this->assertNotNull($otp->fresh()->consomme_le);

        $this->getJson('/api/parent/telephone/statut')
            ->assertOk()
            ->assertJsonPath('verifie', false);
    }

    public function test_admin_phone_change_resets_verification_and_pending_codes(): void
    {
        $admin = User::factory()->superadmin()->create();
        $parent = User::factory()->telephoneVerified()->create([
            'role' => 'parent',
            'telephone' => '+22369000000',
        ]);

        $otp = OtpTelephone::create([
            'user_id' => $parent->id,
            'telephone' => '+22369000000',
            'code_hash' => Hash::make('123456'),
            'tentatives' => 0,
            'expires_at' => now()->addMinutes(10),
        ]);

        Sanctum::actingAs($admin);

        $this->putJson("/api/superadmin/users/{$parent->id}", [
            'nom' => $parent->nom,
            'email' => $parent->email,
            'role' => 'parent',
            'telephone' => '70000000',
        ])
            ->assertOk()
            ->assertJsonPath('telephone', '+22370000000');

        $this->assertNull($parent->fresh()->telephone_verified_at);
        $this->assertNotNull($otp->fresh()->consomme_le);
    }

    public function test_admin_update_without_phone_keeps_verification(): void
    {
        $admin = User::factory()->superadmin()->create();
        $parent = User::factory()->telephoneVerified()->create([
            'role' => 'parent',
            'telephone' => '+22369000000',
        ]);

        $otp = OtpTelephone::create([
            'user_id' => $parent->id,
            'telephone' => '+22369000000',
            'code_hash' => Hash::make('123456'),
            'tentatives' => 0,
            'expires_at' => now()->addMinutes(10),
        ]);

        Sanctum::actingAs($admin);

        $this->putJson("/api/superadmin/users/{$parent->id}", [
            'nom' => 'Nom Administrateur',
            'email' => $parent->email,
            'role' => 'parent',
        ])
            ->assertOk()
            ->assertJsonPath('nom', 'Nom Administrateur')
            ->assertJsonPath('telephone', '+22369000000');

        $this->assertNotNull($parent->fresh()->telephone_verified_at);
        $this->assertNull($otp->fresh()->consomme_le);
    }

    public function test_otp_routes_are_reserved_to_parents(): void
    {
        $this->getJson('/api/parent/telephone/statut')->assertUnauthorized();

        $admin = User::factory()->superadmin()->create();
        Sanctum::actingAs($admin);

        $this->getJson('/api/parent/telephone/statut')->assertForbidden();
        $this->postJson('/api/parent/telephone/envoyer-code', [
            'telephone' => '69000000',
        ])->assertForbidden();
    }

    public function test_log_driver_is_refused_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        config(['schoolpay.sms.driver' => 'log']);

        $parent = User::factory()->create(['role' => 'parent']);
        Sanctum::actingAs($parent);

        $this->postJson('/api/parent/telephone/envoyer-code', [
            'telephone' => '69000000',
        ])->assertStatus(502);

        $this->assertDatabaseCount('otp_telephones', 0);
        $this->assertNull($parent->fresh()->telephone_verified_at);
    }

    public function test_purge_command_removes_only_old_otp_entries(): void
    {
        $parent = User::factory()->create(['role' => 'parent']);

        $ancien = OtpTelephone::create([
            'user_id' => $parent->id,
            'telephone' => '+22369000000',
            'code_hash' => Hash::make('123456'),
            'tentatives' => 0,
            'expires_at' => now()->addMinutes(10),
        ]);
        $ancien->forceFill(['created_at' => now()->subDays(8)])->save();

        $recent = OtpTelephone::create([
            'user_id' => $parent->id,
            'telephone' => '+22369000000',
            'code_hash' => Hash::make('654321'),
            'tentatives' => 0,
            'expires_at' => now()->addMinutes(10),
        ]);

        $this->artisan('schoolpay:purger-otp-telephone', ['--dry-run' => true])
            ->assertSuccessful();

        $this->assertDatabaseCount('otp_telephones', 2);

        $this->artisan('schoolpay:purger-otp-telephone')
            ->assertSuccessful();

        $this->assertDatabaseMissing('otp_telephones', ['id' => $ancien->id]);
        $this->assertDatabaseHas('otp_telephones', ['id' => $recent->id]);
    }

    public function test_purge_command_refuses_an_invalid_retention(): void
    {
        $this->artisan('schoolpay:purger-otp-telephone', ['--jours' => 0])
            ->assertExitCode(1);

        $this->artisan('schoolpay:purger-otp-telephone', ['--jours' => 'abc'])
            ->assertExitCode(1);
    }
}
