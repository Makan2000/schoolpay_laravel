<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Durcissement de la sécurité.
 *
 * Vérifie les limiteurs de débit (connexion, inscription), la suppression
 * de la route de débogage, l'interdiction de /all-classes aux parents et son
 * maintien pour les super admins, l'inertie des seeders de démonstration en
 * production, le rejet du webhook CinetPay sans jeton valide, l'isolation du
 * statut de paiement entre parents, la signature obligatoire de la page de
 * simulation, la présence des en-têtes de sécurité et le rejet d'un payload
 * surdimensionné.
 */
class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_attempts_are_rate_limited(): void
    {
        User::factory()->create([
            'email' => 'rate.limit@example.com',
            'password' => Hash::make('CorrectPassword123!'),
        ]);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/login', [
                'email' => 'rate.limit@example.com',
                'password' => 'wrong-password',
            ])->assertStatus(422);
        }

        $this->postJson('/api/login', [
            'email' => 'rate.limit@example.com',
            'password' => 'wrong-password',
        ])->assertStatus(429);
    }

    public function test_registration_is_rate_limited(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/register', [
                'nom' => 'Parent '.$attempt,
                'email' => "rate.register{$attempt}@example.com",
                'password' => 'Password123!',
                'telephone' => '6900000'.$attempt,
            ])->assertCreated();
        }

        $this->postJson('/api/register', [
            'nom' => 'Parent bloque',
            'email' => 'rate.register-blocked@example.com',
            'password' => 'Password123!',
            'telephone' => '69000009',
        ])->assertStatus(429);
    }

    public function test_debug_token_route_is_removed(): void
    {
        $this->getJson('/api/verify-token')->assertNotFound();
    }

    public function test_all_classes_is_forbidden_for_parents(): void
    {
        $parent = User::factory()->create(['role' => 'parent']);
        Sanctum::actingAs($parent);

        $this->getJson('/api/all-classes')->assertForbidden();
    }

    public function test_all_classes_remains_available_to_superadmins(): void
    {
        $admin = User::factory()->superadmin()->create();
        Sanctum::actingAs($admin);

        $this->getJson('/api/all-classes')->assertOk();
    }

    public function test_demo_seeders_do_not_create_accounts_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        (new DatabaseSeeder)->run();
        (new SuperAdminSeeder)->run();

        $this->assertSame('production', app()->environment());
        $this->assertDatabaseCount('users', 0);
    }

    public function test_webhook_cinetpay_rejects_invalid_token(): void
    {
        $paiement = \App\Models\Paiement::factory()->create([
            'reference_transaction' => 'TESTREF123456',
            'prestataire' => 'cinetpay',
            'prestataire_transaction_id' => 'TXN-123',
            'prestataire_meta' => [
                'initiation' => ['notify_token' => 'secret-token'],
            ],
            'statut' => 'en_attente',
        ]);

        $this->postJson('/api/paiements/webhook/cinetpay', [
            'notify_token' => 'wrong-token',
            'merchant_transaction_id' => $paiement->reference_transaction,
            'transaction_id' => 'TXN-123',
        ])->assertStatus(401);
    }

    public function test_parent_cannot_access_another_parents_payment_status(): void
    {
        $autreParent = \App\Models\User::factory()->create(['role' => 'parent']);
        $paiement = \App\Models\Paiement::factory()->create([
            'parent_id' => $autreParent->id,
            'statut' => 'en_attente',
        ]);

        $parent = \App\Models\User::factory()->create(['role' => 'parent']);
        \Laravel\Sanctum\Sanctum::actingAs($parent);

        $this->getJson('/api/parent/paiements/'.$paiement->reference_transaction.'/statut')
            ->assertNotFound();
    }

    public function test_simulation_page_requires_signed_url(): void
    {
        $this->get('/api/paiements/simulation/SP-FAKE-REFERENCE-12345')
            ->assertForbidden();
    }

    public function test_security_headers_are_present(): void
    {
        $response = $this->getJson('/api/paiements/configuration');

        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Content-Security-Policy');
    }

    public function test_oversized_payload_is_rejected(): void
    {
        $gros = str_repeat('a', 1024 * 1024 + 100);

        $this->postJson('/api/login', [
            'email' => 'test@example.com',
            'password' => 'password',
            'extra' => $gros,
        ])->assertStatus(413);
    }
}
