<?php

namespace Database\Factories;

use App\Models\Classe;
use App\Models\Ecole;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Fabrique de classes.
 *
 * Le nom est tiré d'une liste de niveaux courants. L'école parente est créée
 * automatiquement par `Ecole::factory()` lorsque l'appelant n'en fournit pas.
 *
 * @extends Factory<Classe>
 */
class ClasseFactory extends Factory
{
    /**
     * Modèle produit par la fabrique.
     *
     * @var class-string<Classe>
     */
    protected $model = Classe::class;

    /**
     * Définition par défaut.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nom' => fake()->randomElement(['6ème', '5ème', '4ème', '3ème', 'Seconde', 'Première', 'Tle']),
            'ecole_id' => Ecole::factory(),
        ];
    }
}
