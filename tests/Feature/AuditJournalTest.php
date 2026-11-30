<?php

namespace Tests\Feature;

use App\Models\Classe;
use App\Models\Ecole;
use App\Models\JournalAudit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Journal d'audit des actions administratives.
 *
 * Vérifie que :
 *  - seules les requêtes mutantes (POST/PUT/PATCH/DELETE) d'un super admin
 *    sont journalisées, avec l'acteur, l'IP et le user-agent ;
 *  - les échecs (4xx/5xx) sont tracés avec leur code HTTP ;
 *  - les lectures ne produisent aucune entrée ;
 *  - le payload est expurgé des secrets et tronqué s'il est trop volumineux ;
 *  - la consultation est réservée aux super admins et supporte filtres,
 *    pagination et résumé ;
 *  - la trace survit à la suppression du compte utilisateur ;
 *  - la commande de purge respecte la rétention et refuse une valeur trop
 *    faible.
 */
class AuditJournalTest extends TestCase
{
    use RefreshDatabase;

    public function test_superadmin_mutation_is_journalised_with_actor_and_redacted_payload(): void
    {
        $admin = User::factory()->superadmin()->create([
            'nom' => 'Admin Audit',
            'email' => 'audit.admin@example.test',
        ]);

        Sanctum::actingAs($admin);

        $this->withHeader('User-Agent', 'SchoolPay-Test-Agent')
            ->postJson('/api/superadmin/users', [
                'nom' => 'Parent Audité',
                'email' => 'parent.audite@example.test',
                'password' => 'StrongPass123!',
                'password_confirmation' => 'StrongPass123!',
                'role' => 'parent',
                'telephone' => '69000003',
            ])
            ->assertCreated();

        $audit = JournalAudit::query()->firstOrFail();

        $this->assertSame($admin->id, $audit->user_id);
        $this->assertSame('Admin Audit', $audit->user_nom);
        $this->assertSame('audit.admin@example.test', $audit->user_email);
        $this->assertSame('utilisateur.creation', $audit->action);
        $this->assertSame('POST', $audit->methode);
        $this->assertSame('/api/superadmin/users', $audit->chemin);
        $this->assertSame('superadmin.users.store', $audit->route_nom);
        $this->assertSame(201, $audit->statut_http);
        $this->assertSame('127.0.0.1', $audit->ip_address);
        $this->assertSame('SchoolPay-Test-Agent', $audit->user_agent);
        $this->assertSame('Parent Audité', $audit->payload['nom']);
        $this->assertSame('[expurgé]', $audit->payload['password']);
        $this->assertSame('[expurgé]', $audit->payload['password_confirmation']);
        $this->assertStringNotContainsString('StrongPass123!', json_encode($audit->payload));

        $response = $this->getJson('/api/superadmin/journal')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.utilisateur_nom', 'Admin Audit')
            ->assertJsonPath('data.0.utilisateur_email', 'audit.admin@example.test')
            ->assertJsonPath('data.0.action', 'utilisateur.creation')
            ->assertJsonPath('data.0.action_libelle', 'Création d’un utilisateur')
            ->assertJsonPath('data.0.resultat', 'succes')
            ->assertJsonPath('resume.total', 1)
            ->assertJsonPath('resume.succes', 1)
            ->assertJsonPath('resume.refuses', 0)
            ->assertJsonPath('resume.erreurs', 0);

        $this->assertArrayNotHasKey('payload', $response->json('data.0'));
    }

    public function test_failed_admin_mutations_are_journalised_with_http_status(): void
    {
        $admin = User::factory()->superadmin()->create();
        $ecole = Ecole::factory()->create();
        Classe::factory()->create(['ecole_id' => $ecole->id]);

        Sanctum::actingAs($admin);

        $this->postJson('/api/superadmin/ecoles', [
            'nom' => 'École invalide',
            'email' => 'pas-un-email',
        ])->assertStatus(422);

        $this->deleteJson("/api/superadmin/ecoles/{$ecole->id}")->assertStatus(409);

        $audits = JournalAudit::query()->orderBy('id')->get();

        $this->assertCount(2, $audits);
        $this->assertSame('ecole.creation', $audits[0]->action);
        $this->assertSame(422, $audits[0]->statut_http);
        $this->assertSame('refuse', $audits[0]->resultat());
        $this->assertSame('pas-un-email', $audits[0]->payload['email']);

        $this->assertSame('ecole.suppression', $audits[1]->action);
        $this->assertSame(409, $audits[1]->statut_http);
        $this->assertSame('refuse', $audits[1]->resultat());
    }

    public function test_read_only_admin_requests_are_not_journalised(): void
    {
        $admin = User::factory()->superadmin()->create();
        Sanctum::actingAs($admin);

        $this->getJson('/api/superadmin/dashboard')->assertOk();
        $this->getJson('/api/superadmin/journal')->assertOk();

        $this->assertDatabaseCount('journal_audits', 0);
    }

    public function test_journal_is_reserved_to_superadmins(): void
    {
        $parent = User::factory()->create(['role' => 'parent']);

        $this->getJson('/api/superadmin/journal')->assertUnauthorized();

        Sanctum::actingAs($parent);

        $this->getJson('/api/superadmin/journal')->assertForbidden();
        $this->getJson('/api/superadmin/journal/1')->assertForbidden();
    }

    public function test_journal_supports_filters_pagination_and_summary(): void
    {
        $admin = User::factory()->superadmin()->create([
            'nom' => 'Admin Filtre',
            'email' => 'filtre.admin@example.test',
        ]);

        Sanctum::actingAs($admin);

        $this->makeAudit([
            'user_id' => $admin->id,
            'user_nom' => $admin->nom,
            'user_email' => $admin->email,
            'action' => 'paiement.statut',
            'methode' => 'PUT',
            'statut_http' => 200,
            'created_at' => now()->subDays(2),
        ]);

        $this->makeAudit([
            'user_id' => $admin->id,
            'user_nom' => $admin->nom,
            'user_email' => $admin->email,
            'action' => 'paiement.statut',
            'methode' => 'PUT',
            'statut_http' => 422,
            'payload' => ['statut' => 'invalide'],
            'created_at' => now()->subDay(),
        ]);

        $this->makeAudit([
            'user_id' => null,
            'user_nom' => 'Ancien Admin',
            'user_email' => 'ancien.admin@example.test',
            'action' => 'ecole.suppression',
            'methode' => 'DELETE',
            'statut_http' => 409,
            'created_at' => now(),
        ]);

        $response = $this->getJson('/api/superadmin/journal?action=paiement.statut&resultat=succes&methode=put&per_page=10')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.action', 'paiement.statut')
            ->assertJsonPath('resume.total', 1)
            ->assertJsonPath('resume.succes', 1)
            ->assertJsonPath('resume.refuses', 0);

        $this->assertArrayNotHasKey('payload', $response->json('data.0'));
        $this->assertNotEmpty($response->json('options.actions'));
        $this->assertSame($admin->id, $response->json('options.utilisateurs.0.id'));
        $this->assertSame(365, $response->json('configuration.retention_jours'));

        $this->getJson('/api/superadmin/journal?statut=422')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.statut_http', 422);

        $this->getJson('/api/superadmin/journal?user_id='.$admin->id)
            ->assertOk()
            ->assertJsonPath('total', 2);

        $this->getJson('/api/superadmin/journal?du='.now()->subDay()->format('Y-m-d').'&au='.now()->format('Y-m-d'))
            ->assertOk()
            ->assertJsonPath('total', 2);

        $this->getJson('/api/superadmin/journal?search=Ancien')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.utilisateur_nom', 'Ancien Admin');

        $this->getJson('/api/superadmin/journal?search=ancien&resultat=refuse')
            ->assertOk()
            ->assertJsonPath('total', 1);

        $this->getJson('/api/superadmin/journal?du=2026-10-26&au=2026-10-25')
            ->assertStatus(422)
            ->assertJsonValidationErrors('au');

        foreach (range(1, 9) as $index) {
            $this->makeAudit([
                'action' => 'utilisateur.modification',
                'methode' => 'PUT',
                'statut_http' => 200,
                'chemin' => '/api/superadmin/users/'.$index,
                'created_at' => now()->subMinutes($index),
            ]);
        }

        $this->getJson('/api/superadmin/journal?per_page=10')
            ->assertOk()
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('total', 12)
            ->assertJsonPath('per_page', 10)
            ->assertJsonPath('last_page', 2);
    }

    public function test_journal_detail_exposes_the_sanitized_payload(): void
    {
        $admin = User::factory()->superadmin()->create();
        Sanctum::actingAs($admin);

        $audit = $this->makeAudit([
            'payload' => [
                'statut' => 'valide',
                'montant' => 25000,
                'password' => 'secret-non-conserve',
            ],
        ]);

        $response = $this->getJson("/api/superadmin/journal/{$audit->id}")
            ->assertOk()
            ->assertJsonPath('data.action', 'paiement.statut')
            ->assertJsonPath('data.payload.statut', 'valide')
            ->assertJsonPath('data.payload.montant', 25000);

        $this->assertSame('[expurgé]', $response->json('data.payload.password'));
        $this->assertStringNotContainsString('secret-non-conserve', json_encode($response->json('data.payload')));

        $this->getJson('/api/superadmin/journal/999999')->assertNotFound();
    }

    public function test_audit_snapshot_survives_user_deletion(): void
    {
        $ancien = User::factory()->create([
            'nom' => 'Ancien Acteur',
            'email' => 'ancien.acteur@example.test',
        ]);

        $audit = $this->makeAudit([
            'user_id' => $ancien->id,
            'user_nom' => $ancien->nom,
            'user_email' => $ancien->email,
        ]);

        $ancien->delete();

        $this->assertDatabaseHas('journal_audits', [
            'id' => $audit->id,
            'user_id' => null,
            'user_nom' => 'Ancien Acteur',
            'user_email' => 'ancien.acteur@example.test',
        ]);
    }

    public function test_purge_command_removes_only_entries_older_than_retention(): void
    {
        $ancienne = $this->makeAudit();
        $ancienne->forceFill(['created_at' => now()->subDays(366)])->save();

        $recente = $this->makeAudit();

        $this->artisan('schoolpay:purger-journal-audit', ['--dry-run' => true])
            ->assertSuccessful();

        $this->assertDatabaseCount('journal_audits', 2);

        $this->artisan('schoolpay:purger-journal-audit')
            ->assertSuccessful();

        $this->assertDatabaseMissing('journal_audits', ['id' => $ancienne->id]);
        $this->assertDatabaseHas('journal_audits', ['id' => $recente->id]);
    }

    public function test_purge_command_refuses_an_unsafe_retention(): void
    {
        $this->artisan('schoolpay:purger-journal-audit', ['--jours' => 10])
            ->assertExitCode(1);

        $this->artisan('schoolpay:purger-journal-audit', ['--jours' => 'abc'])
            ->assertExitCode(1);
    }

    public function test_oversized_payload_is_truncated(): void
    {
        config(['schoolpay.audit.payload_max_octets' => 1024]);

        $admin = User::factory()->superadmin()->create();
        Sanctum::actingAs($admin);

        $this->postJson('/api/superadmin/ecoles', [
            'nom' => 'École Payload',
            'email' => 'payload.ecole@example.test',
            'adresse' => str_repeat('A', 2000),
        ])->assertCreated();

        $audit = JournalAudit::query()->firstOrFail();

        $this->assertTrue($audit->payload['_tronque']);
        $this->assertArrayHasKey('cles', $audit->payload);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makeAudit(array $attributes = []): JournalAudit
    {
        $createdAt = $attributes['created_at'] ?? null;
        unset($attributes['created_at']);

        $audit = JournalAudit::create(array_merge([
            'user_id' => null,
            'user_nom' => 'Admin Test',
            'user_email' => 'admin.test@example.test',
            'action' => 'paiement.statut',
            'methode' => 'PUT',
            'chemin' => '/api/superadmin/paiements/1/statut',
            'route_nom' => 'superadmin.paiements.update.statut',
            'statut_http' => 200,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'payload' => ['statut' => 'valide'],
        ], $attributes));

        if ($createdAt !== null) {
            $audit->forceFill(['created_at' => $createdAt])->save();
            $audit->refresh();
        }

        return $audit;
    }
}
