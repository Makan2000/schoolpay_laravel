<?php

namespace Tests\Feature;

use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\Ecole;
use App\Models\Eleve;
use App\Models\Facture;
use App\Models\FraisScolaire;
use App\Models\Paiement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Facturation et calcul des soldes.
 *
 * Vérifie la génération idempotente des factures, le respect du périmètre
 * (école / classe / élève), la copie figée des barèmes dans les lignes, le
 * calcul du solde à partir des paiements rattachés ou hérités, les filtres
 * et le résumé de la liste, l'isolation des données côté parent, ainsi que
 * les protections empêchant la suppression d'une facture payée ou la
 * modification d'une période déjà facturée.
 *
 * Vérifie aussi le rattachement automatique d'un paiement parent à l'année
 * scolaire active et l'exposition du compteur de factures dans le dashboard.
 */
class InvoiceAndBalanceTest extends TestCase
{
    use RefreshDatabase;

    private function makeContext(?string $yearName = '2026-2027'): array
    {
        $admin = User::factory()->superadmin()->create();
        $parent = User::factory()->telephoneVerified()->create(['role' => 'parent']);
        $ecole = Ecole::factory()->create();
        $classe = Classe::factory()->create(['ecole_id' => $ecole->id]);
        $eleve = Eleve::factory()->forClasse($classe)->create(['parent_id' => $parent->id]);
        $annee = AnneeScolaire::create([
            'nom' => $yearName,
            'date_debut' => '2026-09-01',
            'date_fin' => '2027-06-30',
            'active' => true,
        ]);

        return compact('admin', 'parent', 'ecole', 'classe', 'eleve', 'annee');
    }

    private function addFrais(
        AnneeScolaire $annee,
        Classe $classe,
        string $libelle = 'Frais de scolarité',
        float $montant = 150000,
        ?string $dateEcheance = null
    ): FraisScolaire {
        return FraisScolaire::create([
            'annee_scolaire_id' => $annee->id,
            'ecole_id' => $classe->ecole_id,
            'classe_id' => $classe->id,
            'libelle' => $libelle,
            'montant' => $montant,
            'date_echeance' => $dateEcheance,
        ]);
    }

    private function addPaiement(
        Eleve $eleve,
        float $montant,
        ?AnneeScolaire $annee = null,
        string $date = '2026-10-01',
        string $statut = 'valide'
    ): Paiement {
        return Paiement::create([
            'parent_id' => $eleve->parent_id,
            'eleve_id' => $eleve->id,
            'ecole_id' => $eleve->ecole_id,
            'classe_id' => $eleve->classe_id,
            'annee_scolaire_id' => $annee?->id,
            'montant' => $montant,
            'statut' => $statut,
            'reference_transaction' => 'TEST_'.Str::uuid(),
            'mode_paiement' => 'mobile_money',
            'date_paiement' => $date.' 10:00:00',
        ]);
    }

    public function test_parent_cannot_access_superadmin_invoice_endpoints(): void
    {
        $parent = User::factory()->create(['role' => 'parent']);
        Sanctum::actingAs($parent);

        $this->getJson('/api/superadmin/factures')->assertForbidden();
        $this->postJson('/api/superadmin/factures/generer')->assertForbidden();
        $this->getJson('/api/superadmin/factures/1')->assertForbidden();
        $this->deleteJson('/api/superadmin/factures/1')->assertForbidden();
    }

    public function test_superadmin_can_generate_invoices_idempotently(): void
    {
        ['admin' => $admin, 'ecole' => $ecole, 'classe' => $classe, 'eleve' => $eleve, 'annee' => $annee] = $this->makeContext();

        $this->addFrais($annee, $classe, 'Frais de scolarité', 100000, '2026-10-31');
        $this->addFrais($annee, $classe, 'Frais de cantine', 50000, '2027-01-15');

        Sanctum::actingAs($admin);

        $this->postJson('/api/superadmin/factures/generer', [
            'annee_scolaire_id' => $annee->id,
        ])->assertOk()
            ->assertJsonPath('resultat.eleves_examines', 1)
            ->assertJsonPath('resultat.factures_creees', 1)
            ->assertJsonPath('resultat.ignorees_existantes', 0)
            ->assertJsonPath('resultat.ignorees_sans_frais', 0);

        $facture = Facture::with('lignes')->firstOrFail();

        $this->assertSame(
            'FAC-'.$annee->id.'-'.str_pad((string) $eleve->id, 6, '0', STR_PAD_LEFT),
            $facture->reference
        );
        $this->assertSame(150000.0, (float) $facture->total);
        $this->assertSame('2026-10-31', $facture->date_echeance->toDateString());
        $this->assertSame($ecole->id, $facture->ecole_id);
        $this->assertSame($classe->id, $facture->classe_id);
        $this->assertCount(2, $facture->lignes);
        $this->assertSame(150000.0, (float) $facture->lignes->sum('montant'));

        $this->postJson('/api/superadmin/factures/generer', [
            'annee_scolaire_id' => $annee->id,
        ])->assertOk()
            ->assertJsonPath('resultat.factures_creees', 0)
            ->assertJsonPath('resultat.ignorees_existantes', 1);

        $this->assertDatabaseCount('factures', 1);
    }

    public function test_invoice_generation_respects_scope_and_skips_students_without_fees(): void
    {
        ['admin' => $admin, 'parent' => $parent, 'ecole' => $ecole, 'classe' => $classe, 'eleve' => $eleve, 'annee' => $annee] = $this->makeContext();

        $classeSansFrais = Classe::factory()->create(['ecole_id' => $ecole->id]);
        $sansFrais = Eleve::factory()->forClasse($classeSansFrais)->create(['parent_id' => $parent->id]);

        $autreEcole = Ecole::factory()->create();
        $autreClasse = Classe::factory()->create(['ecole_id' => $autreEcole->id]);
        $eleveAutreClasse = Eleve::factory()->forClasse($autreClasse)->create(['parent_id' => $parent->id]);

        $this->addFrais($annee, $classe, 'Frais de scolarité', 100000, null);
        $this->addFrais($annee, $autreClasse, 'Frais de scolarité', 200000, null);

        Sanctum::actingAs($admin);

        $this->postJson('/api/superadmin/factures/generer', [
            'annee_scolaire_id' => $annee->id,
            'ecole_id' => $ecole->id,
            'classe_id' => $classe->id,
        ])->assertOk()
            ->assertJsonPath('resultat.eleves_examines', 1)
            ->assertJsonPath('resultat.factures_creees', 1)
            ->assertJsonPath('resultat.ignorees_sans_frais', 0);

        $this->assertDatabaseHas('factures', ['eleve_id' => $eleve->id]);
        $this->assertDatabaseCount('factures', 1);

        $this->postJson('/api/superadmin/factures/generer', [
            'annee_scolaire_id' => $annee->id,
            'ecole_id' => $ecole->id,
            'classe_id' => $autreClasse->id,
        ])->assertStatus(422)
            ->assertJsonValidationErrors('classe_id');

        $this->postJson('/api/superadmin/factures/generer', [
            'annee_scolaire_id' => $annee->id,
            'ecole_id' => $ecole->id,
            'eleve_id' => $eleveAutreClasse->id,
        ])->assertStatus(422)
            ->assertJsonValidationErrors('eleve_id');

        $this->postJson('/api/superadmin/factures/generer', [
            'annee_scolaire_id' => $annee->id,
            'classe_id' => $classeSansFrais->id,
            'eleve_id' => $sansFrais->id,
        ])->assertOk()
            ->assertJsonPath('resultat.eleves_examines', 1)
            ->assertJsonPath('resultat.factures_creees', 0)
            ->assertJsonPath('resultat.ignorees_sans_frais', 1);

        $this->assertDatabaseCount('factures', 1);
    }

    public function test_invoice_lines_are_a_snapshot_of_fee_scales(): void
    {
        ['admin' => $admin, 'classe' => $classe, 'annee' => $annee] = $this->makeContext();

        $frais = $this->addFrais($annee, $classe, 'Frais de scolarité', 100000, '2026-10-31');

        Sanctum::actingAs($admin);

        $this->postJson('/api/superadmin/factures/generer', [
            'annee_scolaire_id' => $annee->id,
        ])->assertOk();

        $facture = Facture::with('lignes')->firstOrFail();
        $ligne = $facture->lignes->firstOrFail();

        $this->putJson("/api/superadmin/frais-scolaires/{$frais->id}", [
            'annee_scolaire_id' => $annee->id,
            'ecole_id' => $classe->ecole_id,
            'classe_id' => $classe->id,
            'libelle' => 'Frais de scolarité',
            'montant' => 250000,
            'date_echeance' => '2026-10-31',
        ])->assertOk();

        $facture->refresh();
        $ligne->refresh();

        $this->assertSame(100000.0, (float) $facture->total);
        $this->assertSame(100000.0, (float) $ligne->montant);
        $this->assertSame('Frais de scolarité', $ligne->libelle);

        $this->deleteJson("/api/superadmin/frais-scolaires/{$frais->id}")->assertOk();

        $ligne->refresh();

        $this->assertNull($ligne->frais_scolaire_id);
        $this->assertSame(100000.0, (float) $ligne->montant);
        $this->assertSame('Frais de scolarité', $ligne->libelle);
    }

    public function test_invoice_balance_uses_linked_and_legacy_payments(): void
    {
        ['admin' => $admin, 'eleve' => $eleve, 'classe' => $classe, 'annee' => $annee] = $this->makeContext();

        $this->addFrais($annee, $classe, 'Frais de scolarité', 200000, '2026-10-31');

        Sanctum::actingAs($admin);

        $this->postJson('/api/superadmin/factures/generer', [
            'annee_scolaire_id' => $annee->id,
        ])->assertOk();

        $this->addPaiement($eleve, 50000, $annee, '2026-10-01');
        $this->addPaiement($eleve, 25000, null, '2026-11-01');
        $this->addPaiement($eleve, 10000, $annee, '2026-10-02', 'echoue');
        $this->addPaiement($eleve, 30000, null, '2026-07-01');

        $this->getJson("/api/superadmin/factures?annee_scolaire_id={$annee->id}")
            ->assertOk()
            ->assertJsonPath('data.0.resume.montant_paye', 75000)
            ->assertJsonPath('data.0.resume.solde', 125000)
            ->assertJsonPath('data.0.resume.statut', 'partielle')
            ->assertJsonPath('resume.total_paye', 75000)
            ->assertJsonPath('resume.solde_total', 125000)
            ->assertJsonPath('resume.nombre_partielles', 1);

        $this->addPaiement($eleve, 125000, $annee, '2026-12-01');

        $this->getJson("/api/superadmin/factures?annee_scolaire_id={$annee->id}")
            ->assertOk()
            ->assertJsonPath('data.0.resume.montant_paye', 200000)
            ->assertJsonPath('data.0.resume.solde', 0)
            ->assertJsonPath('data.0.resume.statut', 'payee')
            ->assertJsonPath('data.0.resume.statut_echeance', 'soldee')
            ->assertJsonPath('resume.nombre_payees', 1);
    }

    public function test_invoice_list_filters_and_summary(): void
    {
        ['admin' => $admin, 'parent' => $parent, 'classe' => $classe, 'annee' => $annee] = $this->makeContext();

        $elevePaye = Eleve::factory()->forClasse($classe)->create([
            'parent_id' => $parent->id,
            'nom' => 'Dupont',
            'prenom' => 'Sophie',
        ]);
        $eleveRetard = Eleve::factory()->forClasse($classe)->create([
            'parent_id' => $parent->id,
            'nom' => 'Camara',
            'prenom' => 'Amara',
        ]);
        $elevePartiel = Eleve::factory()->forClasse($classe)->create([
            'parent_id' => $parent->id,
            'nom' => 'Fokou',
            'prenom' => 'Kevin',
        ]);

        $this->addFrais($annee, $classe, 'Frais de scolarité', 100000, '2026-09-30');

        Sanctum::actingAs($admin);

        $this->postJson('/api/superadmin/factures/generer', [
            'annee_scolaire_id' => $annee->id,
        ])->assertOk();

        $this->addPaiement($elevePaye, 100000, $annee);
        $this->addPaiement($elevePartiel, 50000, $annee);

        $this->getJson("/api/superadmin/factures?annee_scolaire_id={$annee->id}&statut=payee")
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.eleve.id', $elevePaye->id)
            ->assertJsonPath('resume.nombre_payees', 1);

        $this->getJson("/api/superadmin/factures?annee_scolaire_id={$annee->id}&statut=partielle")
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.eleve.id', $elevePartiel->id);

        $this->getJson("/api/superadmin/factures?annee_scolaire_id={$annee->id}&echeance=en_retard")
            ->assertOk()
            ->assertJsonPath('total', 3)
            ->assertJsonPath('resume.nombre_en_retard', 3);

        $this->getJson("/api/superadmin/factures?annee_scolaire_id={$annee->id}&search=Camara")
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.eleve.id', $eleveRetard->id);

        $this->getJson("/api/superadmin/factures?annee_scolaire_id={$annee->id}&ecole_id={$classe->ecole_id}&classe_id={$classe->id}")
            ->assertOk()
            ->assertJsonPath('total', 4)
            ->assertJsonPath('resume.nombre_factures', 4)
            ->assertJsonPath('resume.total_facture', 400000)
            ->assertJsonPath('resume.total_paye', 150000)
            ->assertJsonPath('resume.solde_total', 250000);
    }

    public function test_parent_sees_only_their_children_invoices_and_balances(): void
    {
        ['admin' => $admin, 'parent' => $parent, 'ecole' => $ecole, 'classe' => $classe, 'eleve' => $eleve, 'annee' => $annee] = $this->makeContext();

        $autreParent = User::factory()->create(['role' => 'parent']);
        $autreEleve = Eleve::factory()->forClasse($classe)->create(['parent_id' => $autreParent->id]);
        $this->addFrais($annee, $classe, 'Frais de scolarité', 100000, '2026-10-31');

        Sanctum::actingAs($admin);
        $this->postJson('/api/superadmin/factures/generer', ['annee_scolaire_id' => $annee->id])->assertOk();

        $this->addPaiement($eleve, 40000, $annee);
        $autreFacture = Facture::where('eleve_id', $autreEleve->id)->firstOrFail();

        Sanctum::actingAs($parent);

        $this->getJson("/api/parent/frais-scolaires?annee_scolaire_id={$annee->id}")
            ->assertOk()
            ->assertJsonCount(1, 'enfants')
            ->assertJsonPath('enfants.0.eleve.id', $eleve->id)
            ->assertJsonPath('enfants.0.facture.eleve.id', $eleve->id)
            ->assertJsonPath('enfants.0.facture.resume.montant_paye', 40000)
            ->assertJsonPath('enfants.0.facture.resume.solde', 60000)
            ->assertJsonPath('enfants.0.statut_facture', 'partielle')
            ->assertJsonPath('total_paye', 40000)
            ->assertJsonPath('solde_general', 60000)
            ->assertJsonMissing(['reference' => $autreFacture->reference]);

        $this->getJson("/api/parent/frais-scolaires?eleve_id={$autreEleve->id}")
            ->assertNotFound();

        $this->getJson("/api/parent/frais-scolaires?eleve_id={$eleve->id}")
            ->assertOk()
            ->assertJsonCount(1, 'enfants')
            ->assertJsonPath('enfants.0.eleve.id', $eleve->id);
    }

    public function test_invoice_deletion_is_blocked_when_payments_exist(): void
    {
        ['admin' => $admin, 'parent' => $parent, 'classe' => $classe, 'eleve' => $eleve, 'annee' => $annee] = $this->makeContext();

        $autreEleve = Eleve::factory()->forClasse($classe)->create(['parent_id' => $parent->id]);
        $this->addFrais($annee, $classe, 'Frais de scolarité', 100000, null);

        Sanctum::actingAs($admin);
        $this->postJson('/api/superadmin/factures/generer', ['annee_scolaire_id' => $annee->id])->assertOk();

        $factureSansPaiement = Facture::where('eleve_id', $autreEleve->id)->firstOrFail();
        $factureAvecPaiement = Facture::where('eleve_id', $eleve->id)->firstOrFail();
        $this->addPaiement($eleve, 10000, $annee);

        $this->deleteJson("/api/superadmin/factures/{$factureSansPaiement->id}")
            ->assertOk();

        $this->assertDatabaseMissing('factures', ['id' => $factureSansPaiement->id]);

        $this->deleteJson("/api/superadmin/factures/{$factureAvecPaiement->id}")
            ->assertStatus(409);

        $this->assertDatabaseHas('factures', ['id' => $factureAvecPaiement->id]);
    }

    public function test_invoice_related_deletions_and_period_changes_are_protected(): void
    {
        ['admin' => $admin, 'parent' => $parent, 'ecole' => $ecole, 'classe' => $classe, 'eleve' => $eleve, 'annee' => $annee] = $this->makeContext();

        $frais = $this->addFrais($annee, $classe, 'Frais de scolarité', 100000, null);

        Sanctum::actingAs($admin);
        $this->postJson('/api/superadmin/factures/generer', ['annee_scolaire_id' => $annee->id])->assertOk();

        $this->deleteJson("/api/superadmin/ecoles/{$ecole->id}")->assertStatus(409);
        $this->deleteJson("/api/superadmin/classes/{$classe->id}")->assertStatus(409);
        $this->putJson("/api/superadmin/classes/{$classe->id}", [
            'nom' => $classe->nom,
            'ecole_id' => Ecole::factory()->create()->id,
        ])->assertStatus(409);
        $this->deleteJson("/api/superadmin/eleves/{$eleve->id}")->assertStatus(409);
        $this->deleteJson("/api/superadmin/users/{$parent->id}")->assertStatus(409);
        $this->putJson("/api/superadmin/annees-scolaires/{$annee->id}", [
            'nom' => $annee->nom,
            'date_debut' => '2026-09-02',
            'date_fin' => '2027-06-29',
        ])->assertStatus(409);

        $this->deleteJson("/api/superadmin/frais-scolaires/{$frais->id}")->assertOk();
        $this->deleteJson("/api/superadmin/annees-scolaires/{$annee->id}")->assertStatus(409);

        $this->assertDatabaseHas('factures', ['annee_scolaire_id' => $annee->id]);
    }

    public function test_parent_payment_is_attached_to_the_active_school_year(): void
    {
        ['parent' => $parent, 'ecole' => $ecole, 'classe' => $classe, 'eleve' => $eleve, 'annee' => $annee] = $this->makeContext();

        Sanctum::actingAs($parent);

        $this->postJson('/api/parent/paiements/payer', [
            'eleve_id' => $eleve->id,
            'ecole_id' => $ecole->id,
            'classe_id' => $classe->id,
            'montant' => 5000,
        ])->assertCreated();

        $this->assertDatabaseHas('paiements', [
            'eleve_id' => $eleve->id,
            'annee_scolaire_id' => $annee->id,
            'statut' => 'en_attente',
            'prestataire' => 'simulation',
        ]);
    }

    public function test_dashboard_exposes_invoice_count_and_unauthenticated_access_is_rejected(): void
    {
        ['admin' => $admin, 'classe' => $classe, 'annee' => $annee] = $this->makeContext();

        $this->getJson('/api/superadmin/factures')->assertUnauthorized();

        $this->addFrais($annee, $classe, 'Frais de scolarité', 100000, null);

        Sanctum::actingAs($admin);
        $this->postJson('/api/superadmin/factures/generer', ['annee_scolaire_id' => $annee->id])->assertOk();

        $this->getJson('/api/superadmin/dashboard')
            ->assertOk()
            ->assertJsonPath('total_factures', 1);
    }
}
