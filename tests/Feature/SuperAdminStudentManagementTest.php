<?php

namespace Tests\Feature;

use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\Ecole;
use App\Models\Eleve;
use App\Models\Facture;
use App\Models\Paiement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Gestion des élèves par le super admin.
 *
 * Vérifie l'accès réservé, la liste avec recherche, filtres et pagination, la
 * création (parent obligatoirement de rôle `parent`, classe cohérente avec
 * l'école), la modification avec réaffectation, le refus de changer le
 * parent lorsqu'un paiement ou une facture existe, la suppression autorisée
 * sans historique et refusée avec paiements, et la liste des comptes parents
 * destinée au formulaire.
 */
class SuperAdminStudentManagementTest extends TestCase
{
    use RefreshDatabase;

    private function makeContext(): array
    {
        $admin = User::factory()->superadmin()->create();
        $parent = User::factory()->create(['role' => 'parent']);
        $otherParent = User::factory()->create(['role' => 'parent']);
        $ecole = Ecole::factory()->create();
        $classe = Classe::factory()->create(['ecole_id' => $ecole->id]);

        return [$admin, $parent, $otherParent, $ecole, $classe];
    }

    public function test_parent_cannot_access_superadmin_student_management(): void
    {
        $parent = User::factory()->create(['role' => 'parent']);
        Sanctum::actingAs($parent);

        $this->getJson('/api/superadmin/eleves')->assertForbidden();
        $this->getJson('/api/superadmin/parents')->assertForbidden();
    }

    public function test_superadmin_can_list_search_filter_and_paginate_students(): void
    {
        [$admin, $parent, $otherParent, $ecole, $classe] = $this->makeContext();
        $otherEcole = Ecole::factory()->create();
        $otherClasse = Classe::factory()->create(['ecole_id' => $otherEcole->id]);

        $studentA = Eleve::factory()->forClasse($classe)->create([
            'parent_id' => $parent->id,
            'nom' => 'Dossou',
            'prenom' => 'Alice',
        ]);
        $studentB = Eleve::factory()->forClasse($otherClasse)->create([
            'parent_id' => $otherParent->id,
            'nom' => 'Kiki',
            'prenom' => 'Bob',
        ]);
        Paiement::factory()->forEleve($studentA)->create();

        Sanctum::actingAs($admin);

        $this->getJson('/api/superadmin/eleves')
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonCount(2, 'data');

        $this->getJson('/api/superadmin/eleves?search=Dossou')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $studentA->id)
            ->assertJsonPath('data.0.paiements_count', 1);

        $this->getJson('/api/superadmin/eleves?search='.urlencode($otherEcole->nom))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $studentB->id);

        $this->getJson("/api/superadmin/eleves?ecole_id={$ecole->id}")
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $studentA->id);

        $this->getJson("/api/superadmin/eleves?classe_id={$otherClasse->id}")
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $studentB->id);

        $this->getJson("/api/superadmin/eleves?parent_id={$parent->id}")
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $studentA->id);

        Eleve::factory()->count(9)->forClasse($classe)->create(['parent_id' => $parent->id]);

        $this->getJson('/api/superadmin/eleves?per_page=10')
            ->assertOk()
            ->assertJsonPath('total', 11)
            ->assertJsonPath('current_page', 1)
            ->assertJsonPath('last_page', 2)
            ->assertJsonCount(10, 'data');
    }

    public function test_superadmin_can_create_a_student(): void
    {
        [$admin, $parent, , $ecole, $classe] = $this->makeContext();

        Sanctum::actingAs($admin);

        $this->postJson('/api/superadmin/eleves', [
            'nom' => 'Nouvel',
            'prenom' => 'Élève',
            'date_naissance' => '2012-05-10',
            'parent_id' => $parent->id,
            'ecole_id' => $ecole->id,
            'classe_id' => $classe->id,
        ])->assertCreated()
            ->assertJsonPath('parent.id', $parent->id)
            ->assertJsonPath('ecole.id', $ecole->id)
            ->assertJsonPath('classe.id', $classe->id)
            ->assertJsonPath('paiements_count', 0);

        $this->assertDatabaseHas('eleves', [
            'nom' => 'Nouvel',
            'prenom' => 'Élève',
            'parent_id' => $parent->id,
            'ecole_id' => $ecole->id,
            'classe_id' => $classe->id,
        ]);
    }

    public function test_creating_a_student_requires_a_parent_account(): void
    {
        [$admin, , , $ecole, $classe] = $this->makeContext();

        Sanctum::actingAs($admin);

        $this->postJson('/api/superadmin/eleves', [
            'nom' => 'Mauvais',
            'parent_id' => $admin->id,
            'ecole_id' => $ecole->id,
            'classe_id' => $classe->id,
        ])->assertStatus(422)
            ->assertJsonValidationErrors('parent_id');

        $this->assertDatabaseCount('eleves', 0);
    }

    public function test_creating_a_student_rejects_a_class_from_another_school(): void
    {
        [$admin, $parent, , $ecole] = $this->makeContext();
        $otherEcole = Ecole::factory()->create();
        $otherClasse = Classe::factory()->create(['ecole_id' => $otherEcole->id]);

        Sanctum::actingAs($admin);

        $this->postJson('/api/superadmin/eleves', [
            'nom' => 'Incohérent',
            'parent_id' => $parent->id,
            'ecole_id' => $ecole->id,
            'classe_id' => $otherClasse->id,
        ])->assertStatus(422)
            ->assertJsonValidationErrors('classe_id');

        $this->assertDatabaseCount('eleves', 0);
    }

    public function test_superadmin_can_update_and_reassign_a_student(): void
    {
        [$admin, $parent, $otherParent, $ecole, $classe] = $this->makeContext();
        $student = Eleve::factory()->forClasse($classe)->create([
            'parent_id' => $parent->id,
            'nom' => 'Ancien',
        ]);

        $otherEcole = Ecole::factory()->create();
        $otherClasse = Classe::factory()->create(['ecole_id' => $otherEcole->id]);

        Sanctum::actingAs($admin);

        $this->putJson("/api/superadmin/eleves/{$student->id}", [
            'nom' => 'Nouveau',
            'prenom' => 'Prénom',
            'date_naissance' => '2011-03-04',
            'parent_id' => $otherParent->id,
            'ecole_id' => $otherEcole->id,
            'classe_id' => $otherClasse->id,
        ])->assertOk()
            ->assertJsonPath('nom', 'Nouveau')
            ->assertJsonPath('parent.id', $otherParent->id)
            ->assertJsonPath('ecole.id', $otherEcole->id)
            ->assertJsonPath('classe.id', $otherClasse->id);

        $this->assertDatabaseHas('eleves', [
            'id' => $student->id,
            'nom' => 'Nouveau',
            'parent_id' => $otherParent->id,
            'ecole_id' => $otherEcole->id,
            'classe_id' => $otherClasse->id,
        ]);
    }

    public function test_updating_a_student_rejects_a_class_from_another_school(): void
    {
        [$admin, $parent, , $ecole, $classe] = $this->makeContext();
        $student = Eleve::factory()->forClasse($classe)->create(['parent_id' => $parent->id]);

        $otherEcole = Ecole::factory()->create();
        $otherClasse = Classe::factory()->create(['ecole_id' => $otherEcole->id]);

        Sanctum::actingAs($admin);

        $this->putJson("/api/superadmin/eleves/{$student->id}", [
            'nom' => $student->nom,
            'prenom' => $student->prenom,
            'date_naissance' => $student->date_naissance?->format('Y-m-d'),
            'parent_id' => $parent->id,
            'ecole_id' => $ecole->id,
            'classe_id' => $otherClasse->id,
        ])->assertStatus(422)
            ->assertJsonValidationErrors('classe_id');

        $this->assertDatabaseHas('eleves', [
            'id' => $student->id,
            'ecole_id' => $ecole->id,
            'classe_id' => $classe->id,
        ]);
    }

    public function test_changing_parent_is_refused_when_payments_exist(): void
    {
        [$admin, $parent, $otherParent, , $classe] = $this->makeContext();
        $student = Eleve::factory()->forClasse($classe)->create(['parent_id' => $parent->id]);
        Paiement::factory()->forEleve($student)->create();

        Sanctum::actingAs($admin);

        $this->putJson("/api/superadmin/eleves/{$student->id}", [
            'nom' => $student->nom,
            'prenom' => $student->prenom,
            'date_naissance' => $student->date_naissance?->format('Y-m-d'),
            'parent_id' => $otherParent->id,
            'ecole_id' => $student->ecole_id,
            'classe_id' => $student->classe_id,
        ])->assertStatus(409);

        $this->assertDatabaseHas('eleves', [
            'id' => $student->id,
            'parent_id' => $parent->id,
        ]);
    }

    public function test_changing_parent_is_refused_when_an_invoice_exists(): void
    {
        [$admin, $parent, $otherParent, $ecole, $classe] = $this->makeContext();
        $student = Eleve::factory()->forClasse($classe)->create(['parent_id' => $parent->id]);
        $annee = AnneeScolaire::factory()->create();

        Facture::create([
            'reference' => 'FAC-TEST-000001',
            'annee_scolaire_id' => $annee->id,
            'parent_id' => $parent->id,
            'eleve_id' => $student->id,
            'ecole_id' => $ecole->id,
            'classe_id' => $classe->id,
            'total' => 100000,
            'date_emission' => '2026-09-15',
        ]);

        Sanctum::actingAs($admin);

        $this->putJson("/api/superadmin/eleves/{$student->id}", [
            'nom' => $student->nom,
            'prenom' => $student->prenom,
            'date_naissance' => $student->date_naissance?->format('Y-m-d'),
            'parent_id' => $otherParent->id,
            'ecole_id' => $student->ecole_id,
            'classe_id' => $student->classe_id,
        ])->assertStatus(409);

        $this->assertDatabaseHas('eleves', [
            'id' => $student->id,
            'parent_id' => $parent->id,
        ]);

        $this->putJson("/api/superadmin/eleves/{$student->id}", [
            'nom' => 'Nom conservé',
            'prenom' => $student->prenom,
            'date_naissance' => $student->date_naissance?->format('Y-m-d'),
            'parent_id' => $parent->id,
            'ecole_id' => $student->ecole_id,
            'classe_id' => $student->classe_id,
        ])->assertOk()
            ->assertJsonPath('nom', 'Nom conservé');
    }

    public function test_superadmin_can_delete_a_student_without_payments(): void
    {
        [$admin, $parent, , , $classe] = $this->makeContext();
        $student = Eleve::factory()->forClasse($classe)->create(['parent_id' => $parent->id]);

        Sanctum::actingAs($admin);

        $this->deleteJson("/api/superadmin/eleves/{$student->id}")->assertOk();

        $this->assertDatabaseMissing('eleves', ['id' => $student->id]);
    }

    public function test_superadmin_cannot_delete_a_student_with_payments(): void
    {
        [$admin, $parent, , , $classe] = $this->makeContext();
        $student = Eleve::factory()->forClasse($classe)->create(['parent_id' => $parent->id]);
        Paiement::factory()->forEleve($student)->create();

        Sanctum::actingAs($admin);

        $this->deleteJson("/api/superadmin/eleves/{$student->id}")
            ->assertStatus(409);

        $this->assertDatabaseHas('eleves', ['id' => $student->id]);
    }

    public function test_superadmin_can_list_parent_accounts_for_the_student_form(): void
    {
        $admin = User::factory()->superadmin()->create();
        $parent = User::factory()->create(['role' => 'parent']);

        Sanctum::actingAs($admin);

        $this->getJson('/api/superadmin/parents')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $parent->id)
            ->assertJsonMissingPath('0.password');
    }
}
