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
 * Listes de gestion du super admin (variante de non-régression).
 *
 * Reprend les scénarios de recherche, filtrage et pagination sur les écoles,
 * classes, utilisateurs et paiements, en insistant sur la validation des
 * filtres. Complète SuperAdminDirectoryTest avec des jeux de données
 * différents.
 */
class SuperAdminListManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_superadmin_can_search_and_paginate_schools(): void
    {
        $admin = User::factory()->superadmin()->create();
        $matching = Ecole::factory()->create([
            'nom' => 'College Horizon Unique',
            'email' => 'horizon-unique@example.com',
        ]);
        Ecole::factory()->count(11)->create();

        Sanctum::actingAs($admin);

        $this->getJson('/api/superadmin/ecoles?per_page=10')
            ->assertOk()
            ->assertJsonPath('total', 12)
            ->assertJsonPath('current_page', 1)
            ->assertJsonPath('last_page', 2)
            ->assertJsonCount(10, 'data');

        $this->getJson('/api/superadmin/ecoles?search=horizon-unique@example.com&per_page=10')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $matching->id)
            ->assertJsonPath('data.0.code_invitation', $matching->code_invitation);

        $allResponse = $this->getJson('/api/superadmin/ecoles?all=1')->assertOk();
        $this->assertIsArray($allResponse->json());
        $this->assertCount(12, $allResponse->json());

        $legacyResponse = $this->getJson('/api/superadmin/ecoles')->assertOk();
        $this->assertIsArray($legacyResponse->json());
        $this->assertCount(12, $legacyResponse->json());
    }

    public function test_superadmin_can_search_and_filter_classes(): void
    {
        $admin = User::factory()->superadmin()->create();
        $ecole = Ecole::factory()->create(['nom' => 'Lycee Alpha Unique']);
        $otherEcole = Ecole::factory()->create(['nom' => 'Lycee Beta Unique']);
        $matching = Classe::factory()->create([
            'nom' => 'Terminale C Unique',
            'ecole_id' => $ecole->id,
        ]);
        $otherClasse = Classe::factory()->create([
            'nom' => 'Sixieme D Unique',
            'ecole_id' => $otherEcole->id,
        ]);
        Classe::factory()->count(10)->create();

        Sanctum::actingAs($admin);

        $this->getJson('/api/superadmin/classes?per_page=10')
            ->assertOk()
            ->assertJsonPath('total', 12)
            ->assertJsonPath('current_page', 1)
            ->assertJsonPath('last_page', 2)
            ->assertJsonCount(10, 'data');

        $this->getJson('/api/superadmin/classes?search='.urlencode('Lycee Alpha Unique').'&per_page=10')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $matching->id)
            ->assertJsonPath('data.0.ecole.id', $ecole->id);

        $this->getJson("/api/superadmin/classes?ecole_id={$otherEcole->id}&per_page=10")
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $otherClasse->id);

        $allResponse = $this->getJson('/api/superadmin/classes?all=1')->assertOk();
        $this->assertIsArray($allResponse->json());
        $this->assertCount(12, $allResponse->json());
    }

    public function test_superadmin_can_search_and_filter_users(): void
    {
        $admin = User::factory()->superadmin()->create();
        $parent = User::factory()->create([
            'nom' => 'Dossou Alice Unique',
            'email' => 'alice-unique@example.com',
            'role' => 'parent',
        ]);
        User::factory()->count(10)->create(['role' => 'parent']);
        User::factory()->superadmin()->create();

        Sanctum::actingAs($admin);

        $this->getJson('/api/superadmin/users?per_page=10')
            ->assertOk()
            ->assertJsonPath('total', 13)
            ->assertJsonPath('current_page', 1)
            ->assertJsonPath('last_page', 2)
            ->assertJsonCount(10, 'data');

        $this->getJson('/api/superadmin/users?search=Dossou&per_page=10')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $parent->id)
            ->assertJsonMissingPath('data.0.password');

        $this->getJson('/api/superadmin/users?role=superadmin&per_page=10')
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.role', 'superadmin');

        $legacyResponse = $this->getJson('/api/superadmin/users')->assertOk();
        $this->assertIsArray($legacyResponse->json());
        $this->assertCount(13, $legacyResponse->json());
    }

    public function test_superadmin_can_search_filter_and_paginate_payments(): void
    {
        $admin = User::factory()->superadmin()->create();
        $parent = User::factory()->create([
            'nom' => 'Koffi Unique Parent',
            'email' => 'koffi-unique@example.com',
        ]);
        $otherParent = User::factory()->create(['nom' => 'Other Parent']);
        $ecole = Ecole::factory()->create(['nom' => 'Ecole Unique Payment']);
        $otherEcole = Ecole::factory()->create(['nom' => 'Other School']);
        $classe = Classe::factory()->create([
            'nom' => 'Classe Unique Payment',
            'ecole_id' => $ecole->id,
        ]);
        $otherClasse = Classe::factory()->create(['ecole_id' => $otherEcole->id]);
        $student = Eleve::factory()->forClasse($classe)->create([
            'parent_id' => $parent->id,
            'nom' => 'Eleve Unique Payment',
            'prenom' => 'Alice',
        ]);
        $otherStudent = Eleve::factory()->forClasse($otherClasse)->create([
            'parent_id' => $otherParent->id,
            'nom' => 'Other Student',
        ]);
        $matching = Paiement::factory()->forEleve($student)->create([
            'reference_transaction' => 'REF-UNIQUE-ALPHA',
            'statut' => 'valide',
        ]);
        $pending = Paiement::factory()->forEleve($otherStudent)->enAttente()->create([
            'reference_transaction' => 'REF-BETA',
        ]);
        Paiement::factory()->count(9)->forEleve($student)->create();

        Sanctum::actingAs($admin);

        $this->getJson('/api/superadmin/paiements?per_page=10')
            ->assertOk()
            ->assertJsonPath('total', 11)
            ->assertJsonPath('current_page', 1)
            ->assertJsonPath('last_page', 2)
            ->assertJsonCount(10, 'data');

        $this->getJson('/api/superadmin/paiements?search=REF-UNIQUE-ALPHA&per_page=10')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $matching->id);

        $this->getJson('/api/superadmin/paiements?search=Koffi&per_page=10')
            ->assertOk()
            ->assertJsonPath('total', 10);

        $this->getJson('/api/superadmin/paiements?search='.urlencode('Ecole Unique Payment').'&per_page=10')
            ->assertOk()
            ->assertJsonPath('total', 10);

        $this->getJson('/api/superadmin/paiements?search='.urlencode('Classe Unique Payment').'&per_page=10')
            ->assertOk()
            ->assertJsonPath('total', 10);

        $this->getJson('/api/superadmin/paiements?search='.urlencode('Other Student').'&per_page=10')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $pending->id);

        $this->getJson('/api/superadmin/paiements?statut=en_attente&per_page=10')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $pending->id);

        $this->getJson("/api/superadmin/paiements?ecole_id={$ecole->id}&per_page=10")
            ->assertOk()
            ->assertJsonPath('total', 10);

        $this->getJson("/api/superadmin/paiements?classe_id={$classe->id}&per_page=10")
            ->assertOk()
            ->assertJsonPath('total', 10);

        $this->getJson("/api/superadmin/paiements?parent_id={$parent->id}&per_page=10")
            ->assertOk()
            ->assertJsonPath('total', 10);

        $legacyResponse = $this->getJson('/api/superadmin/paiements')->assertOk();
        $this->assertIsArray($legacyResponse->json());
        $this->assertCount(11, $legacyResponse->json());
    }

    public function test_list_filters_are_validated(): void
    {
        $admin = User::factory()->superadmin()->create();
        Sanctum::actingAs($admin);

        $this->getJson('/api/superadmin/ecoles?per_page=5')
            ->assertStatus(422)
            ->assertJsonValidationErrors('per_page');

        $this->getJson('/api/superadmin/classes?ecole_id=999999')
            ->assertStatus(422)
            ->assertJsonValidationErrors('ecole_id');

        $this->getJson('/api/superadmin/users?role=inconnu')
            ->assertStatus(422)
            ->assertJsonValidationErrors('role');

        $this->getJson('/api/superadmin/paiements?statut=inconnu')
            ->assertStatus(422)
            ->assertJsonValidationErrors('statut');
    }
}
