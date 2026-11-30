<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Séparation des rôles.
 *
 * Vérifie qu'un parent ne peut pas atteindre les routes super admin, qu'un
 * super admin atteint le dashboard mais pas les routes réservées aux
 * parents, et qu'un super admin ne peut pas supprimer un autre super admin.
 */
class SuperAdminAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_parent_cannot_access_superadmin_routes(): void
    {
        $parent = User::factory()->create(['role' => 'parent']);
        Sanctum::actingAs($parent);

        $this->getJson('/api/superadmin/dashboard')->assertForbidden();
        $this->getJson('/api/superadmin/users')->assertForbidden();
        $this->getJson('/api/superadmin/ecoles')->assertForbidden();
        $this->getJson('/api/superadmin/eleves')->assertForbidden();
        $this->postJson('/api/superadmin/eleves', [])->assertForbidden();
    }

    public function test_superadmin_can_access_the_dashboard(): void
    {
        $admin = User::factory()->superadmin()->create();
        Sanctum::actingAs($admin);

        $this->getJson('/api/superadmin/dashboard')
            ->assertOk()
            ->assertJsonStructure([
                'total_ecoles',
                'total_classes',
                'total_eleves',
                'total_parents',
                'total_paiements',
                'montant_total',
                'stats_par_mois',
            ]);
    }

    public function test_superadmin_cannot_access_parent_only_routes(): void
    {
        $admin = User::factory()->superadmin()->create();
        Sanctum::actingAs($admin);

        $this->getJson('/api/parent/eleves')->assertForbidden();
        $this->getJson('/api/parent/paiements/historique')->assertForbidden();
        $this->putJson('/api/parent/profil', [
            'nom' => 'Tentative',
            'telephone' => '69000000',
        ])->assertForbidden();
    }

    public function test_superadmin_cannot_delete_another_superadmin(): void
    {
        $admin = User::factory()->superadmin()->create();
        $otherAdmin = User::factory()->superadmin()->create();
        Sanctum::actingAs($admin);

        $this->deleteJson("/api/superadmin/users/{$otherAdmin->id}")->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => $otherAdmin->id]);
    }
}
