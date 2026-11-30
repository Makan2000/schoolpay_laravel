<?php

namespace Tests\Feature;

use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\Ecole;
use App\Models\Eleve;
use App\Models\Paiement;
use App\Models\RecuPaiement;
use App\Models\User;
use App\Services\RecuPaiementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Annuaire des reçus (listes et fiches).
 *
 * Vérifie que la liste d'un parent est limitée à ses propres reçus, qu'il ne
 * peut ouvrir que les siens, que la recherche et les filtres (statut, dates)
 * fonctionnent, que le super admin voit tout et filtre par école, que la
 * fiche administrateur expose le snapshot du parent, que l'annuaire est
 * protégé par authentification et rôle, que les filtres sont validés, que
 * la pagination est appliquée, et que le snapshot reste utilisé après
 * modification des entités sources.
 */
class ReceiptDirectoryTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $parent;

    private User $otherParent;

    private Ecole $ecoleA;

    private Ecole $ecoleB;

    private Eleve $eleveA;

    private Eleve $eleveB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->superadmin()->create();
        $this->parent = User::factory()->create([
            'role' => 'parent',
            'nom' => 'Awa Diop',
        ]);
        $this->otherParent = User::factory()->create([
            'role' => 'parent',
            'nom' => 'Moussa Kane',
        ]);

        $this->ecoleA = Ecole::factory()->create(['nom' => 'École Les Palmiers']);
        $this->ecoleB = Ecole::factory()->create(['nom' => 'Collège Horizon']);

        $classeA = Classe::factory()->create([
            'ecole_id' => $this->ecoleA->id,
            'nom' => 'CM2 A',
        ]);
        $classeB = Classe::factory()->create([
            'ecole_id' => $this->ecoleB->id,
            'nom' => '6e B',
        ]);

        $this->eleveA = Eleve::factory()->forClasse($classeA)->create([
            'parent_id' => $this->parent->id,
            'nom' => 'Diop',
            'prenom' => 'Aminata',
        ]);
        $this->eleveB = Eleve::factory()->forClasse($classeB)->create([
            'parent_id' => $this->otherParent->id,
            'nom' => 'Kane',
            'prenom' => 'Ibrahima',
        ]);

        AnneeScolaire::create([
            'nom' => '2026-2027',
            'date_debut' => '2026-09-01',
            'date_fin' => '2027-06-30',
            'active' => true,
        ]);
    }

    private function paiement(Eleve $eleve, float $montant, string $reference): Paiement
    {
        return Paiement::factory()->forEleve($eleve)->create([
            'montant' => $montant,
            'reference_transaction' => $reference,
            'mode_paiement' => 'mobile_money',
            'date_paiement' => '2026-10-20 10:30:00',
            'statut' => 'valide',
        ]);
    }

    private function recu(Paiement $paiement): RecuPaiement
    {
        return app(RecuPaiementService::class)->generer($paiement);
    }

    public function test_parent_receipt_list_is_scoped_to_the_authenticated_parent(): void
    {
        $this->recu($this->paiement($this->eleveA, 25000, 'PAY-PARENT-A1'));
        $this->recu($this->paiement($this->eleveA, 40000, 'PAY-PARENT-A2'));
        $this->recu($this->paiement($this->eleveB, 15000, 'PAY-PARENT-B1'));

        Sanctum::actingAs($this->parent);

        $response = $this->getJson('/api/parent/recus?per_page=10')
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('summary.total', 2)
            ->assertJsonPath('summary.montant_total', 65000)
            ->assertJsonPath('summary.valides', 2)
            ->assertJsonPath('summary.en_attente', 0)
            ->assertJsonPath('summary.echoues', 0)
            ->assertJsonCount(2, 'data');

        $codes = collect($response->json('data'))->pluck('code');

        $this->assertTrue($codes->every(fn ($code) => str_starts_with($code, 'SP')));
        $this->assertNotContains(
            RecuPaiement::query()
                ->where('paiement_id', Paiement::query()->where('reference_transaction', 'PAY-PARENT-B1')->value('id'))
                ->value('code'),
            $codes
        );
    }

    public function test_parent_can_open_only_their_own_receipt(): void
    {
        $recuParent = $this->recu($this->paiement($this->eleveA, 25000, 'PAY-OWN'));
        $recuAutre = $this->recu($this->paiement($this->eleveB, 15000, 'PAY-OTHER'));

        Sanctum::actingAs($this->parent);

        $this->getJson("/api/parent/recus/{$recuParent->code}")
            ->assertOk()
            ->assertJsonPath('valide', true)
            ->assertJsonPath('recu.parent_nom', 'Awa Diop')
            ->assertJsonPath('recu.code', $recuParent->code);

        $codeFormate = strtolower(implode('-', str_split($recuParent->code, 4)));

        $this->getJson("/api/parent/recus/{$codeFormate}")
            ->assertOk()
            ->assertJsonPath('recu.code', $recuParent->code);

        $this->getJson("/api/parent/recus/{$recuAutre->code}")
            ->assertNotFound();
    }

    public function test_parent_receipt_list_supports_search_status_and_date_filters(): void
    {
        $premier = $this->recu($this->paiement($this->eleveA, 25000, 'PAY-AMI-1'));
        $second = $this->recu($this->paiement($this->eleveA, 40000, 'PAY-AMI-2'));

        $premier->update(['emis_le' => '2026-10-01 09:00:00']);
        $second->update(['emis_le' => '2026-10-15 09:00:00']);

        $second->paiement->update(['statut' => 'echoue']);

        Sanctum::actingAs($this->parent);

        $this->getJson('/api/parent/recus?search=Aminata')
            ->assertOk()
            ->assertJsonPath('total', 2);

        $this->getJson('/api/parent/recus?statut=echoue')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.code', $second->code)
            ->assertJsonPath('summary.echoues', 1);

        $this->getJson('/api/parent/recus?date_debut=2026-10-01&date_fin=2026-10-01')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.code', $premier->code);

        $this->getJson('/api/parent/recus?date_debut=2026-10-31')
            ->assertOk()
            ->assertJsonPath('total', 0)
            ->assertJsonPath('summary.montant_total', 0);
    }

    public function test_superadmin_receipt_list_sees_every_receipt_and_filters_by_school(): void
    {
        $recuA = $this->recu($this->paiement($this->eleveA, 25000, 'PAY-ADMIN-A'));
        $recuB = $this->recu($this->paiement($this->eleveB, 15000, 'PAY-ADMIN-B'));

        Sanctum::actingAs($this->admin);

        $this->getJson('/api/superadmin/recus')
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('summary.total', 2)
            ->assertJsonPath('summary.montant_total', 40000);

        $this->getJson("/api/superadmin/recus?ecole_id={$this->ecoleA->id}")
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.code', $recuA->code)
            ->assertJsonPath('data.0.ecole_nom', 'École Les Palmiers');

        $codeFormate = implode('-', str_split($recuB->code, 4));

        $this->getJson('/api/superadmin/recus?search='.urlencode($codeFormate))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.code', $recuB->code);
    }

    public function test_superadmin_receipt_detail_exposes_the_parent_snapshot(): void
    {
        $recu = $this->recu($this->paiement($this->eleveB, 15000, 'PAY-DETAIL-B'));

        Sanctum::actingAs($this->admin);

        $this->getJson("/api/superadmin/recus/{$recu->code}")
            ->assertOk()
            ->assertJsonPath('recu.code', $recu->code)
            ->assertJsonPath('recu.parent_nom', 'Moussa Kane')
            ->assertJsonPath('recu.eleve_nom', 'Kane Ibrahima')
            ->assertJsonPath('recu.ecole_nom', 'Collège Horizon');
    }

    public function test_receipt_directory_is_protected_by_authentication_and_role(): void
    {
        $this->getJson('/api/parent/recus')->assertUnauthorized();
        $this->getJson('/api/superadmin/recus')->assertUnauthorized();

        Sanctum::actingAs($this->parent);

        $this->getJson('/api/superadmin/recus')->assertForbidden();
        $this->getJson('/api/parent/recus')->assertOk();

        Sanctum::actingAs($this->admin);

        $this->getJson('/api/parent/recus')->assertForbidden();
        $this->getJson('/api/superadmin/recus')->assertOk();
    }

    public function test_receipt_list_validates_filters(): void
    {
        Sanctum::actingAs($this->admin);

        $this->getJson('/api/superadmin/recus?statut=inconnu')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('statut');

        $this->getJson('/api/superadmin/recus?date_debut=2026-10-15&date_fin=2026-10-01')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('date_fin');

        $this->getJson('/api/superadmin/recus?per_page=5')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('per_page');

        $this->getJson('/api/superadmin/recus?ecole_id=999999')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ecole_id');
    }

    public function test_receipt_list_is_paginated(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            $this->recu($this->paiement($this->eleveA, 10000, 'PAY-PAGE-'.$i));
        }

        Sanctum::actingAs($this->parent);

        $this->getJson('/api/parent/recus?per_page=10')
            ->assertOk()
            ->assertJsonPath('total', 12)
            ->assertJsonPath('current_page', 1)
            ->assertJsonPath('last_page', 2)
            ->assertJsonCount(10, 'data');

        $this->getJson('/api/parent/recus?per_page=10&page=2')
            ->assertOk()
            ->assertJsonPath('current_page', 2)
            ->assertJsonCount(2, 'data');
    }

    public function test_receipt_snapshot_is_used_in_the_directory_after_source_changes(): void
    {
        $recu = $this->recu($this->paiement($this->eleveA, 25000, 'PAY-SNAPSHOT'));

        $this->ecoleA->update(['nom' => 'École Renommée']);
        $this->eleveA->update(['nom' => 'Konaté', 'prenom' => 'Fatou']);

        Sanctum::actingAs($this->parent);

        $this->getJson('/api/parent/recus')
            ->assertOk()
            ->assertJsonPath('data.0.ecole_nom', 'École Les Palmiers')
            ->assertJsonPath('data.0.eleve_nom', 'Diop Aminata');

        $this->getJson("/api/parent/recus/{$recu->code}")
            ->assertOk()
            ->assertJsonPath('recu.ecole_nom', 'École Les Palmiers')
            ->assertJsonPath('recu.eleve_nom', 'Diop Aminata');
    }
}
