<?php

namespace Tests\Feature;

use App\Models\Classe;
use App\Models\Ecole;
use App\Models\Eleve;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Code d'invitation des écoles.
 *
 * Vérifie qu'un code unique est généré, qu'il est masqué par défaut et
 * jamais exposé aux parents, qu'il est visible côté super admin et renvoyé à
 * la création, que l'ajout d'un élève l'exige et le valide (y compris après
 * normalisation), qu'un changement d'école l'exige pour la nouvelle école,
 * que la régénération invalide l'ancien code, et qu'un parent ne peut pas
 * régénérer de code.
 */
class SchoolInvitationCodeTest extends TestCase
{
    use RefreshDatabase;

    private function makeParentWithSchool(): array
    {
        $parent = User::factory()->create(['role' => 'parent']);
        $ecole = Ecole::factory()->create();
        $classe = Classe::factory()->create(['ecole_id' => $ecole->id]);

        return [$parent, $ecole, $classe];
    }

    public function test_schools_receive_a_unique_code_that_is_hidden_by_default(): void
    {
        $first = Ecole::factory()->create();
        $second = Ecole::factory()->create();

        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{10}$/', $first->code_invitation);
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{10}$/', $second->code_invitation);
        $this->assertNotSame($first->code_invitation, $second->code_invitation);
        $this->assertArrayNotHasKey('code_invitation', $first->toArray());
    }

    public function test_parent_school_list_never_exposes_codes(): void
    {
        [$parent, $ecole] = $this->makeParentWithSchool();

        Sanctum::actingAs($parent);

        $response = $this->getJson('/api/ecoles')->assertOk();

        $this->assertArrayNotHasKey('code_invitation', $response->json('0'));
        $this->assertStringNotContainsString($ecole->code_invitation, $response->getContent());
    }

    public function test_superadmin_school_list_exposes_codes(): void
    {
        $admin = User::factory()->superadmin()->create();
        $ecole = Ecole::factory()->create();

        Sanctum::actingAs($admin);

        $this->getJson('/api/superadmin/ecoles')
            ->assertOk()
            ->assertJsonPath('0.code_invitation', $ecole->code_invitation);
    }

    public function test_superadmin_creating_a_school_returns_its_invitation_code(): void
    {
        $admin = User::factory()->superadmin()->create();

        Sanctum::actingAs($admin);

        $response = $this->postJson('/api/superadmin/ecoles', [
            'nom' => 'Nouvelle école',
            'email' => 'nouvelle.ecole@example.com',
            'telephone' => '69000010',
            'adresse' => 'Cotonou',
        ])->assertCreated();

        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{10}$/', $response->json('code_invitation'));
    }

    public function test_adding_a_student_requires_the_school_invitation_code(): void
    {
        [$parent, $ecole, $classe] = $this->makeParentWithSchool();

        Sanctum::actingAs($parent);

        $this->postJson('/api/parent/eleves', [
            'nom' => 'Sans',
            'prenom' => 'Code',
            'date_naissance' => '2012-05-10',
            'ecole_id' => $ecole->id,
            'classe_id' => $classe->id,
        ])->assertStatus(422)
            ->assertJsonValidationErrors('code_invitation')
            ->assertJsonPath('errors.code_invitation.0', 'Le code d’invitation de l’école est requis.');

        $this->assertDatabaseCount('eleves', 0);
    }

    public function test_adding_a_student_rejects_an_incorrect_school_invitation_code(): void
    {
        [$parent, $ecole, $classe] = $this->makeParentWithSchool();

        Sanctum::actingAs($parent);

        $this->postJson('/api/parent/eleves', [
            'nom' => 'Mauvais',
            'prenom' => 'Code',
            'date_naissance' => '2012-05-10',
            'ecole_id' => $ecole->id,
            'classe_id' => $classe->id,
            'code_invitation' => 'CODEINCORRECT',
        ])->assertStatus(422)
            ->assertJsonValidationErrors('code_invitation')
            ->assertJsonPath('errors.code_invitation.0', 'Le code d’invitation de l’école est incorrect.');

        $this->assertDatabaseCount('eleves', 0);
    }

    public function test_adding_a_student_accepts_a_normalized_school_invitation_code(): void
    {
        [$parent, $ecole, $classe] = $this->makeParentWithSchool();

        Sanctum::actingAs($parent);

        $this->postJson('/api/parent/eleves', [
            'nom' => 'Avec',
            'prenom' => 'Code',
            'date_naissance' => '2012-05-10',
            'ecole_id' => $ecole->id,
            'classe_id' => $classe->id,
            'code_invitation' => '  '.strtolower($ecole->code_invitation).'  ',
        ])->assertCreated();

        $this->assertDatabaseHas('eleves', [
            'nom' => 'Avec',
            'parent_id' => $parent->id,
            'ecole_id' => $ecole->id,
            'classe_id' => $classe->id,
        ]);
    }

    public function test_updating_a_student_without_changing_school_does_not_require_a_code(): void
    {
        [$parent, $ecole, $classe] = $this->makeParentWithSchool();
        $student = Eleve::factory()->forClasse($classe)->create(['parent_id' => $parent->id]);

        Sanctum::actingAs($parent);

        $this->putJson("/api/parent/eleves/{$student->id}", [
            'nom' => 'Nom modifié',
            'prenom' => $student->prenom,
            'date_naissance' => $student->date_naissance?->format('Y-m-d'),
            'ecole_id' => $student->ecole_id,
            'classe_id' => $student->classe_id,
        ])->assertOk();

        $this->assertDatabaseHas('eleves', [
            'id' => $student->id,
            'nom' => 'Nom modifié',
            'ecole_id' => $ecole->id,
        ]);
    }

    public function test_changing_a_students_school_requires_the_new_school_code(): void
    {
        [$parent, $ecole, $classe] = $this->makeParentWithSchool();
        $student = Eleve::factory()->forClasse($classe)->create(['parent_id' => $parent->id]);

        $otherEcole = Ecole::factory()->create();
        $otherClasse = Classe::factory()->create(['ecole_id' => $otherEcole->id]);

        Sanctum::actingAs($parent);

        $this->putJson("/api/parent/eleves/{$student->id}", [
            'nom' => $student->nom,
            'prenom' => $student->prenom,
            'date_naissance' => $student->date_naissance?->format('Y-m-d'),
            'ecole_id' => $otherEcole->id,
            'classe_id' => $otherClasse->id,
        ])->assertStatus(422)
            ->assertJsonValidationErrors('code_invitation');

        $this->assertDatabaseHas('eleves', [
            'id' => $student->id,
            'ecole_id' => $ecole->id,
            'classe_id' => $classe->id,
        ]);
    }

    public function test_changing_a_students_school_rejects_an_incorrect_code(): void
    {
        [$parent, $ecole, $classe] = $this->makeParentWithSchool();
        $student = Eleve::factory()->forClasse($classe)->create(['parent_id' => $parent->id]);

        $otherEcole = Ecole::factory()->create();
        $otherClasse = Classe::factory()->create(['ecole_id' => $otherEcole->id]);

        Sanctum::actingAs($parent);

        $this->putJson("/api/parent/eleves/{$student->id}", [
            'nom' => $student->nom,
            'prenom' => $student->prenom,
            'date_naissance' => $student->date_naissance?->format('Y-m-d'),
            'ecole_id' => $otherEcole->id,
            'classe_id' => $otherClasse->id,
            'code_invitation' => 'CODEINCORRECT',
        ])->assertStatus(422)
            ->assertJsonValidationErrors('code_invitation');

        $this->assertDatabaseHas('eleves', [
            'id' => $student->id,
            'ecole_id' => $ecole->id,
            'classe_id' => $classe->id,
        ]);
    }

    public function test_changing_a_students_school_accepts_the_new_school_code(): void
    {
        [$parent, $ecole, $classe] = $this->makeParentWithSchool();
        $student = Eleve::factory()->forClasse($classe)->create(['parent_id' => $parent->id]);

        $otherEcole = Ecole::factory()->create();
        $otherClasse = Classe::factory()->create(['ecole_id' => $otherEcole->id]);

        Sanctum::actingAs($parent);

        $this->putJson("/api/parent/eleves/{$student->id}", [
            'nom' => 'Nom modifié',
            'prenom' => $student->prenom,
            'date_naissance' => $student->date_naissance?->format('Y-m-d'),
            'ecole_id' => $otherEcole->id,
            'classe_id' => $otherClasse->id,
            'code_invitation' => strtolower($otherEcole->code_invitation),
        ])->assertOk();

        $this->assertDatabaseHas('eleves', [
            'id' => $student->id,
            'nom' => 'Nom modifié',
            'ecole_id' => $otherEcole->id,
            'classe_id' => $otherClasse->id,
        ]);
    }

    public function test_superadmin_can_regenerate_a_code_and_the_old_code_stops_working(): void
    {
        $admin = User::factory()->superadmin()->create();
        [$parent, $ecole, $classe] = $this->makeParentWithSchool();
        $oldCode = $ecole->code_invitation;

        Sanctum::actingAs($admin);

        $response = $this->postJson("/api/superadmin/ecoles/{$ecole->id}/regenerate-code")
            ->assertOk()
            ->assertJsonPath(
                'message',
                'Code d’invitation régénéré avec succès. L’ancien code ne fonctionne plus.'
            );

        $newCode = $response->json('code_invitation');

        $this->assertNotSame($oldCode, $newCode);
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{10}$/', $newCode);
        $this->assertSame($newCode, $ecole->fresh()->code_invitation);

        Sanctum::actingAs($parent);

        $payload = [
            'nom' => 'Après',
            'prenom' => 'Régénération',
            'date_naissance' => '2012-05-10',
            'ecole_id' => $ecole->id,
            'classe_id' => $classe->id,
        ];

        $this->postJson('/api/parent/eleves', $payload + ['code_invitation' => $oldCode])
            ->assertStatus(422);

        $this->postJson('/api/parent/eleves', $payload + ['code_invitation' => $newCode])
            ->assertCreated();
    }

    public function test_parent_cannot_regenerate_a_school_code(): void
    {
        [$parent, $ecole] = $this->makeParentWithSchool();
        $oldCode = $ecole->code_invitation;

        Sanctum::actingAs($parent);

        $this->postJson("/api/superadmin/ecoles/{$ecole->id}/regenerate-code")
            ->assertForbidden();

        $this->assertSame($oldCode, $ecole->fresh()->code_invitation);
    }
}
