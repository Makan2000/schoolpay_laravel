<?php

namespace Database\Factories;

use App\Models\Classe;
use App\Models\Ecole;
use App\Models\Eleve;
use App\Models\Paiement;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Fabrique de paiements.
 *
 * Par défaut, le paiement est valide et daté du jour, avec une référence
 * unique préfixée `TEST_`. Les clés étrangères sont créées indépendamment,
 * ce qui suffit pour les tests de liste mais pas pour les tests de cohérence :
 * préférer `forEleve()` lorsque le paiement doit être rattaché au bon
 * parent, à la bonne école et à la bonne classe.
 *
 * `enAttente()` produit un paiement sans date de paiement, cohérent avec le
 * cycle de vie d'un paiement en ligne non confirmé.
 *
 * @extends Factory<Paiement>
 */
class PaiementFactory extends Factory
{
    /**
     * Modèle produit par la fabrique.
     *
     * @var class-string<Paiement>
     */
    protected $model = Paiement::class;

    /**
     * Définition par défaut : un paiement validé.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'parent_id' => User::factory(),
            'eleve_id' => Eleve::factory(),
            'ecole_id' => Ecole::factory(),
            'classe_id' => Classe::factory(),
            'montant' => fake()->numberBetween(1000, 100000),
            'statut' => 'valide',
            // UUID : garantit l'unicité de la référence sur de gros volumes.
            'reference_transaction' => 'TEST_'.(string) Str::uuid(),
            'mode_paiement' => 'mobile_money',
            'date_paiement' => now(),
        ];
    }

    /**
     * Rattache le paiement à l'élève et à son contexte scolaire.
     *
     * Reprend parent, école et classe de l'élève : indispensable pour que
     * les filtres et les soldes calculés soient cohérents.
     */
    public function forEleve(Eleve $eleve): static
    {
        return $this->state(fn (array $attributes) => [
            'parent_id' => $eleve->parent_id,
            'eleve_id' => $eleve->id,
            'ecole_id' => $eleve->ecole_id,
            'classe_id' => $eleve->classe_id,
        ]);
    }

    /**
     * Paiement en attente de confirmation.
     *
     * La date de paiement reste nulle tant que le prestataire n'a pas confirmé.
     */
    public function enAttente(): static
    {
        return $this->state(fn (array $attributes) => [
            'statut' => 'en_attente',
            'date_paiement' => null,
        ]);
    }
}
