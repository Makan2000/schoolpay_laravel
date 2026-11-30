<?php

namespace Tests\Feature;

use App\Models\Classe;
use App\Models\Ecole;
use App\Models\Eleve;
use App\Models\Paiement;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Intégrité des données et protection de l'historique.
 *
 * Vérifie que les suppressions destructrices sont bloquées au niveau HTTP
 * (409) et, pour les paiements, au niveau de la base (contrainte
 * restrictive). Couvre les élèves avec paiements, les écoles avec classes,
 * les classes avec élèves, les parents avec élèves, le déplacement d'une
 * classe non vide, ainsi que les suppressions légitimes d'objets vides.
 */
class DataIntegrityTest extends TestCase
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

    private function makePaymentFor(Eleve $eleve): Paiement
    {
        return Paiement::factory()->forEleve($eleve)->create();
    }

    public function test_parent_cannot_delete_a_student_with_payment_history(): void
    {
        $parent = User::factory()->create(['role' => 'parent']);
        $student = $this->makeStudentFor($parent);
        $payment = $this->makePaymentFor($student);

        Sanctum::actingAs($parent);

        $this->deleteJson("/api/parent/eleves/{$student->id}")
            ->assertStatus(409)
            ->assertJsonFragment([
                'message' => 'Impossible de supprimer cet élève : un historique de paiements y est associé.',
            ]);

        $this->assertDatabaseHas('eleves', ['id' => $student->id]);
        $this->assertDatabaseHas('paiements', ['id' => $payment->id]);
    }

    public function test_superadmin_cannot_delete_a_school_with_classes(): void
    {
        $admin = User::factory()->superadmin()->create();
        $ecole = Ecole::factory()->create();
        $classe = Classe::factory()->create(['ecole_id' => $ecole->id]);

        Sanctum::actingAs($admin);

        $this->deleteJson("/api/superadmin/ecoles/{$ecole->id}")->assertStatus(409);

        $this->assertDatabaseHas('ecoles', ['id' => $ecole->id]);
        $this->assertDatabaseHas('classes', ['id' => $classe->id]);
    }

    public function test_superadmin_cannot_delete_a_class_with_students(): void
    {
        $admin = User::factory()->superadmin()->create();
        $parent = User::factory()->create(['role' => 'parent']);
        $student = $this->makeStudentFor($parent);

        Sanctum::actingAs($admin);

        $this->deleteJson("/api/superadmin/classes/{$student->classe_id}")->assertStatus(409);

        $this->assertDatabaseHas('classes', ['id' => $student->classe_id]);
        $this->assertDatabaseHas('eleves', ['id' => $student->id]);
    }

    public function test_superadmin_cannot_delete_a_parent_with_students(): void
    {
        $admin = User::factory()->superadmin()->create();
        $parent = User::factory()->create(['role' => 'parent']);
        $student = $this->makeStudentFor($parent);

        Sanctum::actingAs($admin);

        $this->deleteJson("/api/superadmin/users/{$parent->id}")->assertStatus(409);

        $this->assertDatabaseHas('users', ['id' => $parent->id]);
        $this->assertDatabaseHas('eleves', ['id' => $student->id]);
    }

    public function test_superadmin_cannot_move_a_class_with_students_to_another_school(): void
    {
        $admin = User::factory()->superadmin()->create();
        $parent = User::factory()->create(['role' => 'parent']);
        $student = $this->makeStudentFor($parent);
        $classe = $student->classe;
        $otherEcole = Ecole::factory()->create();

        Sanctum::actingAs($admin);

        $this->putJson("/api/superadmin/classes/{$classe->id}", [
            'nom' => $classe->nom,
            'ecole_id' => $otherEcole->id,
        ])->assertStatus(409);

        $this->assertDatabaseHas('classes', [
            'id' => $classe->id,
            'ecole_id' => $classe->ecole_id,
        ]);
    }

    public function test_database_restricts_deleting_a_student_with_payments(): void
    {
        $parent = User::factory()->create(['role' => 'parent']);
        $student = $this->makeStudentFor($parent);
        $payment = $this->makePaymentFor($student);

        $blocked = false;

        try {
            DB::table('eleves')->where('id', $student->id)->delete();
        } catch (QueryException) {
            $blocked = true;
        }

        $this->assertTrue($blocked, 'La base de données aurait dû empêcher la suppression de l’élève.');
        $this->assertDatabaseHas('eleves', ['id' => $student->id]);
        $this->assertDatabaseHas('paiements', ['id' => $payment->id]);
    }

    public function test_superadmin_can_delete_an_empty_school(): void
    {
        $admin = User::factory()->superadmin()->create();
        $ecole = Ecole::factory()->create();

        Sanctum::actingAs($admin);

        $this->deleteJson("/api/superadmin/ecoles/{$ecole->id}")->assertOk();

        $this->assertDatabaseMissing('ecoles', ['id' => $ecole->id]);
    }

    public function test_superadmin_can_delete_a_parent_without_students(): void
    {
        $admin = User::factory()->superadmin()->create();
        $parent = User::factory()->create(['role' => 'parent']);

        Sanctum::actingAs($admin);

        $this->deleteJson("/api/superadmin/users/{$parent->id}")->assertOk();

        $this->assertDatabaseMissing('users', ['id' => $parent->id]);
    }
}
