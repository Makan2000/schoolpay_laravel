<?php

namespace Database\Factories;

use App\Models\Classe;
use App\Models\Ecole;
use App\Models\Eleve;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Fabrique d'élèves.
 *
 * Par défaut, parent, école et classe sont créés indépendamment. Cette
 * configuration suffit pour tester des listes, mais elle ne respecte pas la
 * cohérence école/classe : utiliser `forClasse()` dès que cette cohérence
 * importe (facturation, contrôles d'accès).
 *
 * La date de naissance est tirée entre 5 et 18 ans, ce qui reste dans les
 * bornes acceptées par les contrôleurs (pas de date future).
 *
 * @extends Factory<Eleve>
 */
class EleveFactory extends Factory
{
    /**
     * Modèle produit par la fabrique.
     *
     * @var class-string<Eleve>
     */
    protected $model = Eleve::class;

    /**
     * Définition par défaut.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nom' => fake()->lastName(),
            'prenom' => fake()->firstName(),
            'date_naissance' => fake()->dateTimeBetween('-18 years', '-5 years')->format('Y-m-d'),
            'parent_id' => User::factory(),
            'ecole_id' => Ecole::factory(),
            'classe_id' => Classe::factory(),
        ];
    }

    /**
     * Rattache l'élève à une classe en garantissant la cohérence école/classe.
     */
    public function forClasse(Classe $classe): static
    {
        return $this->state(fn (array $attributes) => [
            'ecole_id' => $classe->ecole_id,
            'classe_id' => $classe->id,
        ]);
    }
}
