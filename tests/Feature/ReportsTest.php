<?php

namespace Tests\Feature;

use App\Models\Classe;
use App\Models\Ecole;
use App\Models\Eleve;
use App\Models\Paiement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Rapports de paiement et export CSV.
 *
 * Vérifie l'accès réservé au super admin, les totaux et ventilations par
 * statut, école et classe, les filtres école/classe/statut/période, le repli
 * sur `created_at` pour un paiement en attente sans date de paiement, la
 * pagination, le rejet de filtres incohérents ou d'une période inversée,
 * l'export CSV filtré, la neutralisation des formules de tableur, et
 * l'enregistrement d'une date de paiement lors de la confirmation manuelle.
 */
class ReportsTest extends TestCase
{
    use RefreshDatabase;

    private function makeContext(): array
    {
        $ecole = Ecole::factory()->create();
        $classe = Classe::factory()->create(['ecole_id' => $ecole->id]);

        return [$ecole, $classe];
    }

    private function makePayment(Ecole $ecole, Classe $classe, array $attributes = []): Paiement
    {
        $parent = User::factory()->create(['role' => 'parent']);
        $eleve = Eleve::factory()->forClasse($classe)->create([
            'parent_id' => $parent->id,
        ]);

        return Paiement::factory()->forEleve($eleve)->create($attributes);
    }

    public function test_superadmin_can_view_payment_report(): void
    {
        $admin = User::factory()->superadmin()->create();
        [$ecole, $classe] = $this->makeContext();
        $payment = $this->makePayment($ecole, $classe, ['montant' => 15000]);

        Sanctum::actingAs($admin);

        $this->getJson('/api/superadmin/rapports/paiements')
            ->assertOk()
            ->assertJsonStructure([
                'resume' => [
                    'nombre_paiements',
                    'montant_total',
                    'montant_valide',
                    'montant_en_attente',
                    'montant_echoue',
                    'par_statut',
                ],
                'par_ecole',
                'par_classe',
                'paiements' => [
                    'data',
                    'current_page',
                    'last_page',
                    'per_page',
                    'total',
                ],
            ])
            ->assertJsonPath('resume.nombre_paiements', 1)
            ->assertJsonPath('paiements.total', 1)
            ->assertJsonPath('paiements.data.0.id', $payment->id);
    }

    public function test_parent_cannot_access_payment_reports(): void
    {
        $parent = User::factory()->create(['role' => 'parent']);

        Sanctum::actingAs($parent);

        $this->getJson('/api/superadmin/rapports/paiements')->assertForbidden();
        $this->get('/api/superadmin/rapports/paiements/export')->assertForbidden();
    }

    public function test_report_filters_by_school_class_status_and_period(): void
    {
        $admin = User::factory()->superadmin()->create();
        [$ecoleA, $classeA] = $this->makeContext();
        [$ecoleB, $classeB] = $this->makeContext();

        $included = $this->makePayment($ecoleA, $classeA, [
            'statut' => 'valide',
            'montant' => 12500,
            'date_paiement' => '2026-10-05 10:00:00',
        ]);

        $this->makePayment($ecoleA, $classeA, [
            'statut' => 'en_attente',
            'montant' => 9000,
            'date_paiement' => '2026-10-06 10:00:00',
        ]);

        $this->makePayment($ecoleB, $classeB, [
            'statut' => 'valide',
            'montant' => 5000,
            'date_paiement' => '2026-10-07 10:00:00',
        ]);

        Sanctum::actingAs($admin);

        $response = $this->getJson('/api/superadmin/rapports/paiements?'.http_build_query([
            'ecole_id' => $ecoleA->id,
            'classe_id' => $classeA->id,
            'statut' => 'valide',
            'date_debut' => '2026-10-01',
            'date_fin' => '2026-10-31',
        ]))
            ->assertOk()
            ->assertJsonPath('resume.nombre_paiements', 1)
            ->assertJsonPath('paiements.total', 1)
            ->assertJsonPath('paiements.data.0.id', $included->id);

        $this->assertSame(12500.0, (float) $response->json('resume.montant_total'));
        $this->assertSame($ecoleA->id, $response->json('par_ecole.0.ecole_id'));
        $this->assertSame($classeA->id, $response->json('par_classe.0.classe_id'));
    }

    public function test_report_date_filter_uses_creation_date_for_pending_payment_without_payment_date(): void
    {
        $admin = User::factory()->superadmin()->create();
        [$ecole, $classe] = $this->makeContext();

        $pending = $this->makePayment($ecole, $classe, [
            'statut' => 'en_attente',
            'date_paiement' => null,
        ]);
        $pending->forceFill(['created_at' => '2026-10-12 09:00:00'])->save();

        Sanctum::actingAs($admin);

        $this->getJson('/api/superadmin/rapports/paiements?'.http_build_query([
            'statut' => 'en_attente',
            'date_debut' => '2026-10-01',
            'date_fin' => '2026-10-31',
        ]))
            ->assertOk()
            ->assertJsonPath('resume.nombre_paiements', 1)
            ->assertJsonPath('paiements.data.0.id', $pending->id);
    }

    public function test_report_paginates_filtered_payments(): void
    {
        $admin = User::factory()->superadmin()->create();
        [$ecole, $classe] = $this->makeContext();

        for ($i = 0; $i < 12; $i++) {
            $this->makePayment($ecole, $classe, ['montant' => 1000 + $i]);
        }

        Sanctum::actingAs($admin);

        $this->getJson('/api/superadmin/rapports/paiements?'.http_build_query([
            'per_page' => 10,
            'page' => 2,
        ]))
            ->assertOk()
            ->assertJsonPath('paiements.per_page', 10)
            ->assertJsonPath('paiements.current_page', 2)
            ->assertJsonPath('paiements.last_page', 2)
            ->assertJsonPath('paiements.total', 12)
            ->assertJsonCount(2, 'paiements.data');
    }

    public function test_report_rejects_incoherent_filters_and_invalid_period(): void
    {
        $admin = User::factory()->superadmin()->create();
        [$ecole] = $this->makeContext();
        [, $otherClasse] = $this->makeContext();

        Sanctum::actingAs($admin);

        $this->getJson('/api/superadmin/rapports/paiements?'.http_build_query([
            'ecole_id' => $ecole->id,
            'classe_id' => $otherClasse->id,
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('classe_id');

        $this->getJson('/api/superadmin/rapports/paiements?'.http_build_query([
            'date_debut' => '2026-10-10',
            'date_fin' => '2026-10-01',
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('date_fin');
    }

    public function test_superadmin_can_export_filtered_payments_as_csv(): void
    {
        $admin = User::factory()->superadmin()->create();
        [$ecoleA, $classeA] = $this->makeContext();
        [$ecoleB, $classeB] = $this->makeContext();

        $this->makePayment($ecoleA, $classeA, [
            'reference_transaction' => 'PAY-REPORT-001',
            'montant' => 12500,
            'date_paiement' => '2026-10-05 10:00:00',
        ]);
        $this->makePayment($ecoleB, $classeB, [
            'reference_transaction' => 'PAY-OTHER-002',
        ]);

        Sanctum::actingAs($admin);

        $response = $this->get('/api/superadmin/rapports/paiements/export?'.http_build_query([
            'ecole_id' => $ecoleA->id,
        ]));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('content-type'));
        $this->assertStringContainsString('attachment', (string) $response->headers->get('content-disposition'));

        $csv = $response->streamedContent();
        $this->assertIsString($csv);
        $this->assertStringContainsString('Référence;Date;Parent;Élève;École;Classe;Statut', $csv);
        $this->assertStringContainsString('PAY-REPORT-001', $csv);
        $this->assertStringNotContainsString('PAY-OTHER-002', $csv);
    }

    public function test_csv_export_neutralizes_spreadsheet_formulas(): void
    {
        $admin = User::factory()->superadmin()->create();
        $ecole = Ecole::factory()->create([
            'nom' => '=HYPERLINK("http://example.test")',
        ]);
        $classe = Classe::factory()->create(['ecole_id' => $ecole->id]);

        $this->makePayment($ecole, $classe, [
            'reference_transaction' => 'PAY-FORMULA-001',
        ]);

        Sanctum::actingAs($admin);

        $response = $this->get('/api/superadmin/rapports/paiements/export');
        $response->assertOk();

        $csv = $response->streamedContent();
        $this->assertIsString($csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
    }

    public function test_confirming_a_pending_payment_records_a_payment_date_for_reports(): void
    {
        $admin = User::factory()->superadmin()->create();
        [$ecole, $classe] = $this->makeContext();
        $payment = $this->makePayment($ecole, $classe, [
            'statut' => 'en_attente',
            'date_paiement' => null,
        ]);

        Sanctum::actingAs($admin);

        $this->putJson("/api/superadmin/paiements/{$payment->id}/statut", [
            'statut' => 'valide',
        ])->assertOk();

        $this->assertNotNull($payment->fresh()->date_paiement);
    }
}
