<?php

namespace Database\Factories;

use App\Models\AnneeScolaire;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * Fabrique d'années scolaires pour les tests et le peuplement de données.
 *
 * Le nom suit le format « 2025-2026 » et la période va du 1er septembre au
 * 30 juin. L'année créée n'est jamais active par défaut, pour que les tests
 * contrôlent explicitement l'année courante via le state `active()`.
 *
 * `unique()->numberBetween()` évite une collision de nom si plusieurs
 * factories sont créées dans le même test.
 *
 * @extends Factory<AnneeScolaire>
 */
class AnneeScolaireFactory extends Factory
{
    /**
     * Modèle produit par la fabrique.
     *
     * @var class-string<AnneeScolaire>
     */
    protected $model = AnneeScolaire::class;

    /**
     * Définition par défaut : une année inactive sur une période cohérente.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $startYear = fake()->unique()->numberBetween(1990, 2080);
        $debut = Carbon::create($startYear, 9, 1);
        $fin = Carbon::create($startYear + 1, 6, 30);

        return [
            'nom' => $startYear.'-'.($startYear + 1),
            'date_debut' => $debut->toDateString(),
            'date_fin' => $fin->toDateString(),
            'active' => false,
        ];
    }

    /**
     * État « année active ».
     *
     * La fabrique ne désactive pas les autres années : la cohérence de
     * l'unicité est de la responsabilité du modèle (`activate()`).
     */
    public function active(): static
    {
        return $this->state(fn (array $attributes) => [
            'active' => true,
        ]);
    }
}
