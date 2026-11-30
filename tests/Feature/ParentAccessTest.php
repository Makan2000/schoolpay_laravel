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
 * Cloisonnement de l'espace parent.
 *
 * Vérifie qu'un parent ne voit et ne modifie que ses propres élèves :
 * liste filtrée, compteur de paiements, ajout avec cohérence école/classe,
 * modification et suppression de ses élèves, refus d'accès aux élèves d'un
 * autre parent, et impossibilité de payer pour l'élève d'autrui ou avec des
 * informations de scolarité incohérentes.
 */
class ParentAccessTest extends TestCase
{
    use RefreshDatabase;

    private function makeStudentFor(User $parent): Eleve
    {
        $ecole = Ecole::factory()->create();
        $classe = Classe::factory()->create(['ecole_id' => $ecole->id]);

        return Eleve::factory()->forClasse($classe)->create([
            'parent_id' => $parent->id,
        ]);
    }

    public function test_parent_only_sees_their_own_students(): void
    {
        $parent = User::factory()->create(['role' => 'parent']);
        $otherParent = User::factory()->create(['role' => 'parent']);
        $ownStudent = $this->makeStudentFor($parent);
        $otherStudent = $this->makeStudentFor($otherParent);

        Sanctum::actingAs($parent);

        $this->getJson('/api/parent/eleves')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonFragment(['id' => $ownStudent->id])
            ->assertJsonMissing(['id' => $otherStudent->id]);
    }

    public function test_parent_student_list_includes_payment_count(): void
    {
        $parent = User::factory()->create(['role' => 'parent']);
        $student = $this->makeStudentFor($parent);
        Paiement::factory()->forEleve($student)->create();

        Sanctum::actingAs($parent);

        $this->getJson('/api/parent/eleves')
            ->assertOk()
            ->assertJsonPath('0.paiements_count', 1);
    }

    public function test_parent_can_add_a_student(): void
    {
        $parent = User::factory()->create(['role' => 'parent']);
        $ecole = Ecole::factory()->create();
        $classe = Classe::factory()->create(['ecole_id' => $ecole->id]);

        Sanctum::actingAs($parent);

        $this->postJson('/api/parent/eleves', [
            'nom' => 'Nouvel',
            'prenom' => 'Élève',
            'date_naissance' => '2012-05-10',
            'ecole_id' => $ecole->id,
            'classe_id' => $classe->id,
            'code_invitation' => $ecole->code_invitation,
        ])->assertCreated();

        $this->assertDatabaseHas('eleves', [
            'nom' => 'Nouvel',
            'prenom' => 'Élève',
            'parent_id' => $parent->id,
            'ecole_id' => $ecole->id,
            'classe_id' => $classe->id,
        ]);
    }

    public function test_parent_cannot_add_a_student_with_a_class_from_another_school(): void
    {
        $parent = User::factory()->create(['role' => 'parent']);
        $ecole = Ecole::factory()->create();
        $otherEcole = Ecole::factory()->create();
        $otherClasse = Classe::factory()->create(['ecole_id' => $otherEcole->id]);

        Sanctum::actingAs($parent);

        $this->postJson('/api/parent/eleves', [
            'nom' => 'Incohérent',
            'prenom' => 'Élève',
            'date_naissance' => '2012-05-10',
            'ecole_id' => $ecole->id,
            'classe_id' => $otherClasse->id,
            'code_invitation' => $ecole->code_invitation,
        ])->assertStatus(422)
            ->assertJsonValidationErrors('classe_id');

        $this->assertDatabaseMissing('eleves', ['nom' => 'Incohérent']);
    }

    public function test_parent_can_update_their_own_student(): void
    {
        $parent = User::factory()->create(['role' => 'parent']);
        $student = $this->makeStudentFor($parent);

        Sanctum::actingAs($parent);

        $this->putJson("/api/parent/eleves/{$student->id}", [
            'nom' => 'Nom Modifié',
            'prenom' => $student->prenom,
            'date_naissance' => $student->date_naissance?->format('Y-m-d'),
            'ecole_id' => $student->ecole_id,
            'classe_id' => $student->classe_id,
        ])->assertOk();

        $this->assertDatabaseHas('eleves', [
            'id' => $student->id,
            'nom' => 'Nom Modifié',
        ]);
    }

    public function test_parent_cannot_update_a_student_with_a_class_from_another_school(): void
    {
        $parent = User::factory()->create(['role' => 'parent']);
        $student = $this->makeStudentFor($parent);
        $otherEcole = Ecole::factory()->create();
        $otherClasse = Classe::factory()->create(['ecole_id' => $otherEcole->id]);

        Sanctum::actingAs($parent);

        $this->putJson("/api/parent/eleves/{$student->id}", [
            'nom' => $student->nom,
            'prenom' => $student->prenom,
            'date_naissance' => $student->date_naissance?->format('Y-m-d'),
            'ecole_id' => $student->ecole_id,
            'classe_id' => $otherClasse->id,
        ])->assertStatus(422)
            ->assertJsonValidationErrors('classe_id');

        $this->assertDatabaseHas('eleves', [
            'id' => $student->id,
            'classe_id' => $student->classe_id,
        ]);
    }

    public function test_parent_cannot_update_another_parents_student(): void
    {
        $parent = User::factory()->create(['role' => 'parent']);
        $otherParent = User::factory()->create(['role' => 'parent']);
        $student = $this->makeStudentFor($otherParent);

        Sanctum::actingAs($parent);

        $this->putJson("/api/parent/eleves/{$student->id}", [
            'nom' => 'Tentative',
            'prenom' => 'Interdite',
            'date_naissance' => '2010-01-01',
            'ecole_id' => $student->ecole_id,
            'classe_id' => $student->classe_id,
        ])->assertNotFound();

        $this->assertDatabaseHas('eleves', [
            'id' => $student->id,
            'nom' => $student->nom,
        ]);
    }

    public function test_parent_can_delete_their_own_student(): void
    {
        $parent = User::factory()->create(['role' => 'parent']);
        $student = $this->makeStudentFor($parent);

        Sanctum::actingAs($parent);

        $this->deleteJson("/api/parent/eleves/{$student->id}")->assertOk();

        $this->getJson('/api/parent/eleves')
            ->assertOk()
            ->assertJsonCount(0);
    }

    public function test_parent_cannot_delete_another_parents_student(): void
    {
        $parent = User::factory()->create(['role' => 'parent']);
        $otherParent = User::factory()->create(['role' => 'parent']);
        $student = $this->makeStudentFor($otherParent);

        Sanctum::actingAs($parent);

        $this->deleteJson("/api/parent/eleves/{$student->id}")->assertNotFound();

        $this->assertDatabaseHas('eleves', ['id' => $student->id]);
    }

    public function test_parent_cannot_pay_for_another_parents_student(): void
    {
        $parent = User::factory()->telephoneVerified()->create(['role' => 'parent']);
        $otherParent = User::factory()->create(['role' => 'parent']);
        $student = $this->makeStudentFor($otherParent);

        Sanctum::actingAs($parent);

        $this->postJson('/api/parent/paiements/payer', [
            'eleve_id' => $student->id,
            'ecole_id' => $student->ecole_id,
            'classe_id' => $student->classe_id,
            'montant' => 5000,
        ])->assertNotFound();

        $this->assertDatabaseCount('paiements', 0);
    }

    public function test_payment_school_and_class_must_match_the_student(): void
    {
        $parent = User::factory()->telephoneVerified()->create(['role' => 'parent']);
        $student = $this->makeStudentFor($parent);
        $otherEcole = Ecole::factory()->create();
        $otherClasse = Classe::factory()->create(['ecole_id' => $otherEcole->id]);

        Sanctum::actingAs($parent);

        $this->postJson('/api/parent/paiements/payer', [
            'eleve_id' => $student->id,
            'ecole_id' => $otherEcole->id,
            'classe_id' => $otherClasse->id,
            'montant' => 5000,
        ])->assertStatus(422)
            ->assertJsonValidationErrors('ecole_id');

        $this->assertDatabaseCount('paiements', 0);
    }
}
