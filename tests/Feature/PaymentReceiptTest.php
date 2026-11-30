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
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Génération et vérification des reçus de paiement.
 *
 * Vérifie la génération d'un reçu avec snapshot pour un paiement du parent,
 * l'idempotence (même reçu renvoyé), le refus pour le paiement d'un autre
 * parent ou un paiement invalide, la génération par le super admin, la
 * vérification publique qui suit le statut courant du paiement, le 404 sur
 * un code inconnu, la stabilité du snapshot après renommage des entités, la
 * protection contre la suppression directe d'un paiement ayant un reçu, et
 * la limitation de débit de la vérification publique.
 */
class PaymentReceiptTest extends TestCase
{
    use RefreshDatabase;

    private function makeContext(): array
    {
        $admin = User::factory()->superadmin()->create();
        $parent = User::factory()->create([
            'role' => 'parent',
            'nom' => 'Mariam Traoré',
        ]);
        $otherParent = User::factory()->create([
            'role' => 'parent',
            'nom' => 'Autre Parent',
        ]);
        $ecole = Ecole::factory()->create(['nom' => 'École Les Palmiers']);
        $classe = Classe::factory()->create([
            'ecole_id' => $ecole->id,
            'nom' => 'CM2 A',
        ]);
        $eleve = Eleve::factory()->forClasse($classe)->create([
            'parent_id' => $parent->id,
            'nom' => 'Diallo',
            'prenom' => 'Aminata',
        ]);
        $annee = AnneeScolaire::create([
            'nom' => '2026-2027',
            'date_debut' => '2026-09-01',
            'date_fin' => '2027-06-30',
            'active' => true,
        ]);
        $paiement = Paiement::factory()->forEleve($eleve)->create([
            'annee_scolaire_id' => $annee->id,
            'montant' => 25000,
            'reference_transaction' => 'PAY-RECU-0001',
            'mode_paiement' => 'mobile_money',
            'date_paiement' => '2026-10-20 10:30:00',
        ]);

        return compact(
            'admin',
            'parent',
            'otherParent',
            'ecole',
            'classe',
            'eleve',
            'annee',
            'paiement'
        );
    }

    private function genererRecu(Paiement $paiement, User $parent): RecuPaiement
    {
        Sanctum::actingAs($parent);

        $this->postJson("/api/parent/paiements/{$paiement->id}/recu")
            ->assertCreated();

        return RecuPaiement::query()
            ->where('paiement_id', $paiement->id)
            ->firstOrFail();
    }

    public function test_parent_can_generate_a_snapshot_receipt_for_own_payment(): void
    {
        ['parent' => $parent, 'paiement' => $paiement, 'eleve' => $eleve, 'ecole' => $ecole, 'classe' => $classe] = $this->makeContext();

        Sanctum::actingAs($parent);

        $response = $this->postJson("/api/parent/paiements/{$paiement->id}/recu")
            ->assertCreated()
            ->assertJsonPath('valide', true)
            ->assertJsonPath('recu.reference_transaction', 'PAY-RECU-0001')
            ->assertJsonPath('recu.eleve_nom', trim($eleve->nom.' '.$eleve->prenom))
            ->assertJsonPath('recu.ecole_nom', $ecole->nom)
            ->assertJsonPath('recu.classe_nom', $classe->nom)
            ->assertJsonPath('recu.annee_scolaire', '2026-2027')
            ->assertJsonPath('recu.parent_nom', 'Mariam Traoré')
            ->assertJsonPath('recu.statut_paiement', 'valide')
            ->assertJsonStructure([
                'message',
                'valide',
                'recu' => [
                    'code',
                    'code_formate',
                    'reference_transaction',
                    'eleve_nom',
                    'ecole_nom',
                    'classe_nom',
                    'annee_scolaire',
                    'montant',
                    'mode_paiement',
                    'date_paiement',
                    'emis_le',
                    'statut_paiement',
                    'parent_nom',
                ],
            ]);

        $this->assertSame(25000, $response->json('recu.montant'));
        $this->assertMatchesRegularExpression('/^SP[A-Z0-9]{14}$/', $response->json('recu.code'));
        $this->assertSame(
            trim(chunk_split($response->json('recu.code'), 4, '-'), '-'),
            $response->json('recu.code_formate')
        );
        $this->assertDatabaseHas('recus_paiements', [
            'paiement_id' => $paiement->id,
            'code' => $response->json('recu.code'),
        ]);
    }

    public function test_receipt_generation_is_idempotent(): void
    {
        ['parent' => $parent, 'paiement' => $paiement] = $this->makeContext();

        Sanctum::actingAs($parent);

        $first = $this->postJson("/api/parent/paiements/{$paiement->id}/recu")
            ->assertCreated()
            ->json('recu');

        $second = $this->postJson("/api/parent/paiements/{$paiement->id}/recu")
            ->assertOk()
            ->assertJsonPath('message', 'Reçu déjà généré.')
            ->json('recu');

        $this->assertSame($first['code'], $second['code']);
        $this->assertDatabaseCount('recus_paiements', 1);
    }

    public function test_parent_cannot_generate_a_receipt_for_another_parent_or_invalid_payment(): void
    {
        ['parent' => $parent, 'otherParent' => $otherParent, 'paiement' => $paiement] = $this->makeContext();

        Sanctum::actingAs($otherParent);

        $this->postJson("/api/parent/paiements/{$paiement->id}/recu")
            ->assertNotFound();

        $this->assertDatabaseCount('recus_paiements', 0);

        $paiement->update([
            'statut' => 'en_attente',
            'date_paiement' => null,
        ]);

        Sanctum::actingAs($parent);

        $this->postJson("/api/parent/paiements/{$paiement->id}/recu")
            ->assertStatus(409)
            ->assertJsonPath('message', 'Un reçu ne peut être généré que pour un paiement validé.');

        $this->assertDatabaseCount('recus_paiements', 0);
    }

    public function test_superadmin_can_generate_a_receipt_for_any_valid_payment(): void
    {
        ['admin' => $admin, 'paiement' => $paiement] = $this->makeContext();

        Sanctum::actingAs($admin);

        $this->postJson("/api/superadmin/paiements/{$paiement->id}/recu")
            ->assertCreated()
            ->assertJsonPath('recu.parent_nom', 'Mariam Traoré');

        $this->assertDatabaseHas('recus_paiements', [
            'paiement_id' => $paiement->id,
        ]);
    }

    public function test_public_verification_checks_the_current_payment_status(): void
    {
        ['admin' => $admin, 'parent' => $parent, 'paiement' => $paiement] = $this->makeContext();

        $recu = $this->genererRecu($paiement, $parent);
        $codeDashes = implode('-', str_split(strtolower($recu->code), 4));

        $this->getJson("/api/recus/{$codeDashes}")
            ->assertOk()
            ->assertJsonPath('valide', true)
            ->assertJsonPath('recu.statut_paiement', 'valide')
            ->assertJsonMissingPath('recu.parent_nom');

        Sanctum::actingAs($admin);

        $this->putJson("/api/superadmin/paiements/{$paiement->id}/statut", [
            'statut' => 'echoue',
        ])->assertOk();

        $this->getJson("/api/recus/{$recu->code}")
            ->assertOk()
            ->assertJsonPath('valide', false)
            ->assertJsonPath('recu.statut_paiement', 'echoue')
            ->assertJsonPath(
                'message',
                'Ce reçu n’est plus valide : le paiement associé n’est pas validé.'
            );
    }

    public function test_public_verification_returns_not_found_for_unknown_code(): void
    {
        $this->getJson('/api/recus/SPAAAAAAAAAAAAAA')
            ->assertNotFound()
            ->assertJsonPath('message', 'Aucun reçu ne correspond à ce code.');
    }

    public function test_receipt_snapshot_is_frozen_after_directory_changes(): void
    {
        [
            'parent' => $parent,
            'paiement' => $paiement,
            'eleve' => $eleve,
            'ecole' => $ecole,
            'classe' => $classe,
        ] = $this->makeContext();

        $recu = $this->genererRecu($paiement, $parent);

        $ecole->update(['nom' => 'École Renommée']);
        $classe->update(['nom' => 'CM2 B']);
        $eleve->update(['nom' => 'Konaté', 'prenom' => 'Fatou']);

        $this->getJson("/api/recus/{$recu->code}")
            ->assertOk()
            ->assertJsonPath('recu.ecole_nom', 'École Les Palmiers')
            ->assertJsonPath('recu.classe_nom', 'CM2 A')
            ->assertJsonPath('recu.eleve_nom', 'Diallo Aminata');
    }

    public function test_payment_with_receipt_cannot_be_deleted_directly(): void
    {
        ['parent' => $parent, 'paiement' => $paiement] = $this->makeContext();

        app(RecuPaiementService::class)->generer($paiement);

        try {
            $paiement->delete();
            $this->fail('La suppression d’un paiement avec reçu aurait dû échouer.');
        } catch (QueryException $exception) {
            $this->assertDatabaseHas('paiements', ['id' => $paiement->id]);
        }
    }

    public function test_public_verification_is_rate_limited(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $code = 'SP'.str_pad((string) $i, 14, 'A', STR_PAD_LEFT);

            $this->getJson("/api/recus/{$code}")->assertNotFound();
        }

        $this->getJson('/api/recus/SPAAAAAAAAAAAAAA')
            ->assertStatus(429);
    }
}
