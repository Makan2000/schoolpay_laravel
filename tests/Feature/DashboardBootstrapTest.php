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
 * Points d'entrée regroupés des tableaux de bord.
 *
 * Le chargement initial ne doit plus multiplier les allers-retours HTTP :
 *  - superadmin : écoles, classes et parents en une réponse ;
 *  - parent : profil, référentiel, élèves, historique et statut téléphone.
 *
 * Ces tests vérifient la forme des réponses, l'étanchéité entre rôles et que
 * le cache est bien invalidé dès qu'une donnée change.
 */
class DashboardBootstrapTest extends TestCase
{
    use RefreshDatabase;

    public function test_superadmin_options_returns_all_referentials(): void
    {
        $admin = User::factory()->superadmin()->create();
        $parent = User::factory()->create();
        $ecole = Ecole::factory()->create();
        Classe::factory()->for($ecole)->create();

        Sanctum::actingAs($admin);

        $this->getJson('/api/superadmin/options')
            ->assertOk()
            ->assertJsonStructure([
                'ecoles' => [['id', 'nom', 'classes_count']],
                'classes' => [['id', 'nom', 'ecole', 'eleves_count']],
                'parents' => [['id', 'nom', 'email', 'telephone']],
            ])
            ->assertJsonFragment(['id' => $ecole->id])
            ->assertJsonFragment(['id' => $parent->id]);
    }

    public function test_superadmin_options_invalidate_the_cache_on_create(): void
    {
        $admin = User::factory()->superadmin()->create();
        Sanctum::actingAs($admin);

        // Premier appel : la liste est mise en cache.
        $this->getJson('/api/superadmin/options')->assertOk()->assertJsonCount(0, 'ecoles');

        $this->postJson('/api/superadmin/ecoles', [
            'nom' => 'École Nouvelle',
            'email' => 'nouvelle.ecole@example.com',
        ])->assertCreated();

        // La création doit invalider le cache : l'école apparaît aussitôt.
        $this->getJson('/api/superadmin/options')
            ->assertOk()
            ->assertJsonCount(1, 'ecoles')
            ->assertJsonFragment(['nom' => 'École Nouvelle']);
    }

    public function test_parent_bootstrap_returns_dashboard_data(): void
    {
        $parent = User::factory()->create();
        $eleve = Eleve::factory()->for($parent, 'parent')->create();

        Sanctum::actingAs($parent);

        $this->getJson('/api/parent/bootstrap')
            ->assertOk()
            ->assertJsonStructure([
                'user' => ['id', 'nom', 'email', 'role'],
                'referentiel',
                'eleves' => [['id', 'nom', 'ecole', 'classe', 'paiements_count', 'factures_count']],
                'paiements',
                'telephone' => ['verifie', 'code_length'],
            ])
            ->assertJsonPath('user.id', $parent->id)
            ->assertJsonPath('eleves.0.id', $eleve->id)
            ->assertJsonPath('telephone.verifie', false)
            ->assertJsonCount(1, 'eleves');
    }

    public function test_parent_bootstrap_is_forbidden_for_superadmin(): void
    {
        $admin = User::factory()->superadmin()->create();
        Sanctum::actingAs($admin);

        $this->getJson('/api/parent/bootstrap')->assertForbidden();
    }
}
