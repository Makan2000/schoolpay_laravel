<?php

namespace Database\Factories;

use App\Models\Ecole;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Fabrique d'écoles.
 *
 * L'email est unique (contrainte de la table) : `unique()->safeEmail()`
 * garantit qu'aucune collision ne survient entre deux écoles d'un même test.
 *
 * Le code d'invitation n'est pas renseigné ici : il est généré par le modèle
 * à la création, ce qui permet de tester le comportement réel de l'application.
 *
 * @extends Factory<Ecole>
 */
class EcoleFactory extends Factory
{
    /**
     * Modèle produit par la fabrique.
     *
     * @var class-string<Ecole>
     */
    protected $model = Ecole::class;

    /**
     * Définition par défaut.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nom' => fake()->company(),
            'email' => fake()->unique()->safeEmail(),
            'telephone' => fake()->numerify('6########'),
            'adresse' => fake()->address(),
        ];
    }
}
