<?php

namespace Tests\Feature;

use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\Ecole;
use App\Models\Eleve;
use App\Models\FraisScolaire;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Années scolaires et barèmes de frais.
 *
 * Vérifie l'accès réservé au super admin, la gestion complète des années
 * (création, unicité du nom, dates valides, non-chevauchement, activation
 * unique), les protections de suppression et de modification de période, la
 * gestion des barèmes, leur pagination avec résumé filtré, la vue parent
 * limitée aux frais de ses enfants, l'accès non authentifié refusé, le
 * blocage des suppressions/déplacements encore référencés, et l'exposition
 * de l'année active et du nombre de frais dans le dashboard.
 */
class SchoolYearAndFeesTest extends TestCase
{
    use RefreshDatabase;

    private function createYear(string $nom, string $debut, string $fin, bool $active = false): AnneeScolaire
    {
        return AnneeScolaire::create([
            'nom' => $nom,
            'date_debut' => $debut,
            'date_fin' => $fin,
            'active' => $active,
        ]);
    }

    private function createFrais(AnneeScolaire $annee, Classe $classe, array $attributes = []): FraisScolaire
    {
        return FraisScolaire::create(array_merge([
            'annee_scolaire_id' => $annee->id,
            'ecole_id' => $classe->ecole_id,
            'classe_id' => $classe->id,
            'libelle' => 'Frais de scolarité',
            'montant' => 150000,
            'date_echeance' => null,
        ], $attributes));
    }

    public function test_parent_cannot_access_superadmin_school_year_and_fee_endpoints(): void
    {
        $parent = User::factory()->create(['role' => 'parent']);
        Sanctum::actingAs($parent);

        $this->getJson('/api/superadmin/annees-scolaires')->assertForbidden();
        $this->postJson('/api/superadmin/annees-scolaires')->assertForbidden();
        $this->getJson('/api/superadmin/frais-scolaires')->assertForbidden();
        $this->postJson('/api/superadmin/frais-scolaires')->assertForbidden();
    }

    public function test_superadmin_can_manage_school_years(): void
    {
        $admin = User::factory()->superadmin()->create();
        Sanctum::actingAs($admin);

        $first = $this->postJson('/api/superadmin/annees-scolaires', [
            'nom' => '2026-2027',
            'date_debut' => '2026-09-01',
            'date_fin' => '2027-06-30',
        ])->assertCreated()
            ->assertJsonPath('nom', '2026-2027')
            ->assertJsonPath('active', true)
            ->assertJsonPath('frais_scolaires_count', 0)
            ->json();

        $this->assertDatabaseHas('annees_scolaires', [
            'id' => $first['id'],
            'active' => true,
        ]);

        $second = $this->postJson('/api/superadmin/annees-scolaires', [
            'nom' => '2027-2028',
            'date_debut' => '2027-09-01',
            'date_fin' => '2028-06-30',
        ])->assertCreated()
            ->assertJsonPath('active', false)
            ->json();

        $this->getJson('/api/superadmin/annees-scolaires?all=1')
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonPath('0.id', $first['id'])
            ->assertJsonPath('1.id', $second['id']);

        $this->putJson("/api/superadmin/annees-scolaires/{$second['id']}", [
            'nom' => '2027-2028 révisée',
            'date_debut' => '2027-09-01',
            'date_fin' => '2028-07-15',
        ])->assertOk()
            ->assertJsonPath('nom', '2027-2028 révisée');

        $this->deleteJson("/api/superadmin/annees-scolaires/{$second['id']}")
            ->assertOk();

        $this->assertDatabaseMissing('annees_scolaires', ['id' => $second['id']]);
    }

    public function test_school_years_cannot_overlap_or_have_invalid_dates(): void
    {
        $admin = User::factory()->superadmin()->create();
        Sanctum::actingAs($admin);

        $this->postJson('/api/superadmin/annees-scolaires', [
            'nom' => '2026-2027',
            'date_debut' => '2026-09-01',
            'date_fin' => '2027-06-30',
        ])->assertCreated();

        $this->postJson('/api/superadmin/annees-scolaires', [
            'nom' => '2027-2028',
            'date_debut' => '2027-01-01',
            'date_fin' => '2027-12-31',
        ])->assertStatus(422)
            ->assertJsonValidationErrors('date_debut');

        $this->postJson('/api/superadmin/annees-scolaires', [
            'nom' => '2028-2029',
            'date_debut' => '2028-09-01',
            'date_fin' => '2028-08-31',
        ])->assertStatus(422)
            ->assertJsonValidationErrors('date_fin');

        $this->postJson('/api/superadmin/annees-scolaires', [
            'nom' => '2026-2027',
            'date_debut' => '2029-09-01',
            'date_fin' => '2030-06-30',
        ])->assertStatus(422)
            ->assertJsonValidationErrors('nom');
    }

    public function test_only_one_school_year_can_be_active_at_a_time(): void
    {
        $admin = User::factory()->superadmin()->create();
        $yearA = $this->createYear('2026-2027', '2026-09-01', '2027-06-30', true);
        $yearB = $this->createYear('2027-2028', '2027-09-01', '2028-06-30');

        Sanctum::actingAs($admin);

        $this->postJson("/api/superadmin/annees-scolaires/{$yearB->id}/activer")
            ->assertOk()
            ->assertJsonPath('annee_scolaire.active', true)
            ->assertJsonPath('annee_scolaire.id', $yearB->id);

        $this->assertTrue($yearB->fresh()->active);
        $this->assertFalse($yearA->fresh()->active);

        $this->postJson("/api/superadmin/annees-scolaires/{$yearA->id}/activer")
            ->assertOk();

        $this->assertTrue($yearA->fresh()->active);
        $this->assertFalse($yearB->fresh()->active);
    }

    public function test_school_year_deletion_and_period_changes_are_protected(): void
    {
        $admin = User::factory()->superadmin()->create();
        $year = $this->createYear('2026-2027', '2026-09-01', '2027-06-30', true);
        $otherYear = $this->createYear('2027-2028', '2027-09-01', '2028-06-30');
        $ecole = Ecole::factory()->create();
        $classe = Classe::factory()->create(['ecole_id' => $ecole->id]);
        $frais = $this->createFrais($year, $classe, [
            'date_echeance' => '2026-10-31',
        ]);

        Sanctum::actingAs($admin);

        $this->deleteJson("/api/superadmin/annees-scolaires/{$year->id}")
            ->assertStatus(409);

        $this->putJson("/api/superadmin/annees-scolaires/{$year->id}", [
            'nom' => '2026-2027',
            'date_debut' => '2026-11-01',
            'date_fin' => '2027-06-30',
        ])->assertStatus(409);

        $this->postJson("/api/superadmin/annees-scolaires/{$otherYear->id}/activer")
            ->assertOk();

        $this->deleteJson("/api/superadmin/annees-scolaires/{$otherYear->id}")
            ->assertStatus(409);

        $this->assertDatabaseHas('frais_scolaires', ['id' => $frais->id]);
    }

    public function test_superadmin_can_manage_fee_scales(): void
    {
        $admin = User::factory()->superadmin()->create();
        $year = $this->createYear('2026-2027', '2026-09-01', '2027-06-30', true);
        $ecole = Ecole::factory()->create();
        $classe = Classe::factory()->create(['ecole_id' => $ecole->id]);
        $otherEcole = Ecole::factory()->create();
        $otherClasse = Classe::factory()->create(['ecole_id' => $otherEcole->id]);

        Sanctum::actingAs($admin);

        $payload = [
            'annee_scolaire_id' => $year->id,
            'ecole_id' => $ecole->id,
            'classe_id' => $classe->id,
            'libelle' => 'Frais de scolarité',
            'montant' => 150000,
            'date_echeance' => '2026-10-31',
        ];

        $created = $this->postJson('/api/superadmin/frais-scolaires', $payload)
            ->assertCreated()
            ->assertJsonPath('libelle', 'Frais de scolarité')
            ->assertJsonPath('annee_scolaire.id', $year->id)
            ->assertJsonPath('ecole.id', $ecole->id)
            ->assertJsonPath('classe.id', $classe->id)
            ->json();

        $this->postJson('/api/superadmin/frais-scolaires', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('libelle');

        $this->postJson('/api/superadmin/frais-scolaires', [
            ...$payload,
            'classe_id' => $otherClasse->id,
            'libelle' => 'Frais incohérents',
        ])->assertStatus(422)
            ->assertJsonValidationErrors('classe_id');

        $this->postJson('/api/superadmin/frais-scolaires', [
            ...$payload,
            'libelle' => 'Frais hors période',
            'date_echeance' => '2027-07-01',
        ])->assertStatus(422)
            ->assertJsonValidationErrors('date_echeance');

        $this->putJson("/api/superadmin/frais-scolaires/{$created['id']}", [
            ...$payload,
            'libelle' => 'Frais de scolarité annuel',
            'montant' => 175000,
        ])->assertOk()
            ->assertJsonPath('libelle', 'Frais de scolarité annuel')
            ->assertJsonPath('montant', '175000.00');

        $this->getJson('/api/superadmin/frais-scolaires?search=scolarit%C3%A9')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $created['id']);

        $this->getJson("/api/superadmin/frais-scolaires?annee_scolaire_id={$year->id}&ecole_id={$ecole->id}&classe_id={$classe->id}")
            ->assertOk()
            ->assertJsonCount(1);

        $this->deleteJson("/api/superadmin/frais-scolaires/{$created['id']}")
            ->assertOk();

        $this->assertDatabaseMissing('frais_scolaires', ['id' => $created['id']]);
    }

    public function test_fee_scales_are_paginated_with_a_filtered_summary(): void
    {
        $admin = User::factory()->superadmin()->create();
        $year = $this->createYear('2026-2027', '2026-09-01', '2027-06-30', true);
        $ecole = Ecole::factory()->create();
        $classe = Classe::factory()->create(['ecole_id' => $ecole->id]);
        $otherEcole = Ecole::factory()->create();
        $otherClasse = Classe::factory()->create(['ecole_id' => $otherEcole->id]);

        FraisScolaire::factory()
            ->count(11)
            ->forAnneeAndClasse($year, $classe)
            ->create(['date_echeance' => null]);

        $montantTotal = (float) FraisScolaire::sum('montant');

        Sanctum::actingAs($admin);

        $response = $this->getJson('/api/superadmin/frais-scolaires?per_page=10')
            ->assertOk()
            ->assertJsonPath('total', 11)
            ->assertJsonPath('current_page', 1)
            ->assertJsonPath('last_page', 2)
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('resume.nombre_frais', 11);

        $this->assertEquals($montantTotal, $response->json('resume.montant_total'));

        $this->getJson('/api/superadmin/frais-scolaires')
            ->assertOk()
            ->assertJsonCount(11);

        $this->getJson("/api/superadmin/frais-scolaires?ecole_id={$ecole->id}&classe_id={$otherClasse->id}&per_page=10")
            ->assertStatus(422)
            ->assertJsonValidationErrors('classe_id');
    }

    public function test_parent_only_sees_fees_for_their_own_children(): void
    {
        $parent = User::factory()->create(['role' => 'parent']);
        $otherParent = User::factory()->create(['role' => 'parent']);
        $year = $this->createYear('2026-2027', '2026-09-01', '2027-06-30', true);
        $otherYear = $this->createYear('2027-2028', '2027-09-01', '2028-06-30');

        $ecole = Ecole::factory()->create();
        $classe = Classe::factory()->create(['ecole_id' => $ecole->id]);
        $otherEcole = Ecole::factory()->create();
        $otherClasse = Classe::factory()->create(['ecole_id' => $otherEcole->id]);

        $child = Eleve::factory()->forClasse($classe)->create(['parent_id' => $parent->id]);
        $otherChild = Eleve::factory()->forClasse($otherClasse)->create(['parent_id' => $otherParent->id]);

        $ownFee = $this->createFrais($year, $classe, [
            'libelle' => 'Frais de scolarité',
            'montant' => 100000,
            'date_echeance' => '2026-10-31',
        ]);
        $otherFee = $this->createFrais($year, $otherClasse, [
            'libelle' => 'Frais de scolarité',
            'montant' => 200000,
        ]);
        $nextYearFee = $this->createFrais($otherYear, $classe, [
            'libelle' => 'Frais de scolarité',
            'montant' => 120000,
        ]);

        Sanctum::actingAs($parent);

        $response = $this->getJson('/api/parent/frais-scolaires')
            ->assertOk()
            ->assertJsonPath('annee_selectionnee.id', $year->id)
            ->assertJsonCount(1, 'enfants')
            ->assertJsonPath('enfants.0.eleve.id', $child->id)
            ->assertJsonCount(1, 'enfants.0.frais')
            ->assertJsonPath('total_general', 100000);

        $this->assertSame(
            [$ownFee->id],
            collect($response->json('enfants.0.frais'))->pluck('id')->all()
        );

        $this->getJson("/api/parent/frais-scolaires?annee_scolaire_id={$otherYear->id}")
            ->assertOk()
            ->assertJsonPath('annee_selectionnee.id', $otherYear->id)
            ->assertJsonPath('total_general', 120000);

        $this->assertNotSame($otherFee->id, $nextYearFee->id);

        $this->getJson("/api/parent/frais-scolaires?eleve_id={$otherChild->id}")
            ->assertNotFound();

        $this->getJson("/api/parent/frais-scolaires?eleve_id={$child->id}")
            ->assertOk()
            ->assertJsonCount(1, 'enfants')
            ->assertJsonPath('enfants.0.eleve.id', $child->id);
    }

    public function test_unauthenticated_parent_cannot_view_fees(): void
    {
        $this->getJson('/api/parent/frais-scolaires')->assertUnauthorized();
    }

    public function test_school_and_class_deletion_and_class_move_are_blocked_by_fees(): void
    {
        $admin = User::factory()->superadmin()->create();
        $year = $this->createYear('2026-2027', '2026-09-01', '2027-06-30', true);
        $ecole = Ecole::factory()->create();
        $classe = Classe::factory()->create(['ecole_id' => $ecole->id]);
        $otherEcole = Ecole::factory()->create();
        $this->createFrais($year, $classe);

        Sanctum::actingAs($admin);

        $this->deleteJson("/api/superadmin/ecoles/{$ecole->id}")
            ->assertStatus(409);

        $this->deleteJson("/api/superadmin/classes/{$classe->id}")
            ->assertStatus(409);

        $this->putJson("/api/superadmin/classes/{$classe->id}", [
            'nom' => $classe->nom,
            'ecole_id' => $otherEcole->id,
        ])->assertStatus(409);

        $this->assertDatabaseHas('classes', ['id' => $classe->id, 'ecole_id' => $ecole->id]);
    }

    public function test_dashboard_exposes_active_school_year_and_fee_count(): void
    {
        $admin = User::factory()->superadmin()->create();
        $year = $this->createYear('2026-2027', '2026-09-01', '2027-06-30', true);
        $ecole = Ecole::factory()->create();
        $classe = Classe::factory()->create(['ecole_id' => $ecole->id]);
        $this->createFrais($year, $classe);

        Sanctum::actingAs($admin);

        $this->getJson('/api/superadmin/dashboard')
            ->assertOk()
            ->assertJsonPath('total_annees_scolaires', 1)
            ->assertJsonPath('total_frais_scolaires', 1)
            ->assertJsonPath('annee_scolaire_active.id', $year->id)
            ->assertJsonPath('annee_scolaire_active.nom', '2026-2027');
    }
}
