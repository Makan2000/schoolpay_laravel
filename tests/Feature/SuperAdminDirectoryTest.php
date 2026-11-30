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
 * Annuaire super admin : écoles, classes, utilisateurs et paiements.
 *
 * Vérifie l'accès réservé au super admin, la recherche et la pagination sur
 * chaque référentiel, le filtrage des classes par école, l'absence de
 * données de mot de passe dans la liste des utilisateurs, et la validation
 * des paramètres de pagination et de filtrage.
 */
class SuperAdminDirectoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_parent_cannot_access_superadmin_directory_endpoints(): void
    {
        $parent = User::factory()->create(['role' => 'parent']);
        Sanctum::actingAs($parent);

        foreach (['ecoles', 'classes', 'users', 'paiements'] as $endpoint) {
            $this->getJson("/api/superadmin/{$endpoint}?per_page=10")->assertForbidden();
        }
    }

    public function test_superadmin_can_search_and_paginate_schools(): void
    {
        $admin = User::factory()->superadmin()->create();
        Sanctum::actingAs($admin);

        Ecole::factory()->count(10)->create();
        $target = Ecole::factory()->create(['nom' => 'École Recherchée']);
        Classe::factory()->count(2)->create(['ecole_id' => $target->id]);

        $this->getJson('/api/superadmin/ecoles?per_page=10')
            ->assertOk()
            ->assertJsonPath('total', 11)
            ->assertJsonPath('per_page', 10)
            ->assertJsonPath('last_page', 2)
            ->assertJsonCount(10, 'data');

        $this->getJson('/api/superadmin/ecoles?search=Recherch%C3%A9e&per_page=10')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $target->id)
            ->assertJsonPath('data.0.classes_count', 2)
            ->assertJsonPath('data.0.code_invitation', $target->code_invitation);
    }

    public function test_superadmin_can_search_filter_and_paginate_classes(): void
    {
        $admin = User::factory()->superadmin()->create();
        $parent = User::factory()->create(['role' => 'parent']);
        $ecole = Ecole::factory()->create();
        $otherEcole = Ecole::factory()->create();

        Sanctum::actingAs($admin);

        Classe::factory()->count(10)->create(['ecole_id' => $ecole->id]);
        $target = Classe::factory()->create([
            'ecole_id' => $ecole->id,
            'nom' => 'CM2 Recherche',
        ]);
        Classe::factory()->create(['ecole_id' => $otherEcole->id]);
        Eleve::factory()->forClasse($target)->create(['parent_id' => $parent->id]);

        $this->getJson("/api/superadmin/classes?ecole_id={$ecole->id}&per_page=10")
            ->assertOk()
            ->assertJsonPath('total', 11)
            ->assertJsonPath('last_page', 2)
            ->assertJsonCount(10, 'data');

        $this->getJson('/api/superadmin/classes?search=CM2%20Recherche&per_page=10')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $target->id)
            ->assertJsonPath('data.0.ecole.id', $ecole->id)
            ->assertJsonPath('data.0.eleves_count', 1);
    }

    public function test_superadmin_can_search_filter_and_paginate_users_without_password_data(): void
    {
        $admin = User::factory()->superadmin()->create();
        $ecole = Ecole::factory()->create();
        $classe = Classe::factory()->create(['ecole_id' => $ecole->id]);
        $target = User::factory()->create([
            'nom' => 'Cible Recherche',
            'email' => 'cible@example.test',
            'role' => 'parent',
        ]);
        Eleve::factory()->forClasse($classe)->create(['parent_id' => $target->id]);
        User::factory()->count(10)->create(['role' => 'parent']);

        Sanctum::actingAs($admin);

        $this->getJson('/api/superadmin/users?per_page=10')
            ->assertOk()
            ->assertJsonPath('total', 12)
            ->assertJsonPath('last_page', 2)
            ->assertJsonCount(10, 'data');

        $this->getJson('/api/superadmin/users?search=Cible%20Recherche&per_page=10')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $target->id)
            ->assertJsonPath('data.0.eleves_count', 1)
            ->assertJsonMissingPath('data.0.password');

        $this->getJson('/api/superadmin/users?role=superadmin&per_page=10')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $admin->id);

        $this->getJson('/api/superadmin/users?role=parent&per_page=10')
            ->assertOk()
            ->assertJsonPath('total', 11);
    }

    public function test_superadmin_can_search_filter_and_paginate_payments(): void
    {
        $admin = User::factory()->superadmin()->create();
        $parent = User::factory()->create(['role' => 'parent']);
        $ecole = Ecole::factory()->create();
        $classe = Classe::factory()->create(['ecole_id' => $ecole->id]);
        $student = Eleve::factory()->forClasse($classe)->create(['parent_id' => $parent->id]);

        Sanctum::actingAs($admin);

        Paiement::factory()->count(10)->forEleve($student)->create();
        $target = Paiement::factory()->forEleve($student)->create([
            'reference_transaction' => 'PAY-CIBLE-123',
            'statut' => 'en_attente',
            'date_paiement' => null,
        ]);

        $this->getJson('/api/superadmin/paiements?per_page=10')
            ->assertOk()
            ->assertJsonPath('total', 11)
            ->assertJsonPath('last_page', 2)
            ->assertJsonCount(10, 'data');

        $this->getJson('/api/superadmin/paiements?search=PAY-CIBLE&per_page=10')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $target->id)
            ->assertJsonPath('data.0.statut', 'en_attente');

        $this->getJson('/api/superadmin/paiements?statut=en_attente&per_page=10')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $target->id);

        $this->getJson("/api/superadmin/paiements?ecole_id={$ecole->id}&classe_id={$classe->id}&per_page=10")
            ->assertOk()
            ->assertJsonPath('total', 11);

        $this->getJson("/api/superadmin/paiements?parent_id={$parent->id}&per_page=10")
            ->assertOk()
            ->assertJsonPath('total', 11);
    }

    public function test_directory_endpoints_reject_invalid_pagination_and_filter_values(): void
    {
        $admin = User::factory()->superadmin()->create();
        $ecole = Ecole::factory()->create();
        $otherEcole = Ecole::factory()->create();
        $classe = Classe::factory()->create(['ecole_id' => $ecole->id]);

        Sanctum::actingAs($admin);

        foreach (['ecoles', 'classes', 'users', 'paiements'] as $endpoint) {
            $this->getJson("/api/superadmin/{$endpoint}?per_page=1")
                ->assertStatus(422)
                ->assertJsonValidationErrors('per_page');

            $this->getJson("/api/superadmin/{$endpoint}?per_page=101")
                ->assertStatus(422)
                ->assertJsonValidationErrors('per_page');
        }

        $this->getJson('/api/superadmin/users?role=inconnu')
            ->assertStatus(422)
            ->assertJsonValidationErrors('role');

        $this->getJson('/api/superadmin/paiements?statut=inconnu')
            ->assertStatus(422)
            ->assertJsonValidationErrors('statut');

        $otherClasse = Classe::factory()->create(['ecole_id' => $otherEcole->id]);

        $this->getJson("/api/superadmin/paiements?ecole_id={$ecole->id}&classe_id={$otherClasse->id}")
            ->assertStatus(422)
            ->assertJsonValidationErrors('classe_id');
    }
}
