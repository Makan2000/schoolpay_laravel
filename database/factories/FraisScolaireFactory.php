<?php

namespace Database\Factories;

use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\Ecole;
use App\Models\FraisScolaire;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Fabrique de barèmes de frais scolaires.
 *
 * Complexité principale : la table impose une unicité sur
 * (année, école, classe, libellé) et une cohérence école/classe. La fabrique
 * crée donc la classe à partir de l'école générée, via une closure qui reçoit
 * les attributs déjà résolus.
 *
 * Le suffixe numérique aléatoire sur le libellé évite les collisions
 * d'unicité quand plusieurs barèmes sont créés pour la même classe.
 *
 * Les states `forClasse()` et `forAnneeAndClasse()` permettent d'aligner le
 * barème sur un contexte existant.
 *
 * @extends Factory<FraisScolaire>
 */
class FraisScolaireFactory extends Factory
{
    /**
     * Modèle produit par la fabrique.
     *
     * @var class-string<FraisScolaire>
     */
    protected $model = FraisScolaire::class;

    /**
     * Définition par défaut.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'annee_scolaire_id' => AnneeScolaire::factory(),
            'ecole_id' => Ecole::factory(),
            // La closure reçoit l'école réellement retenue pour cette instance.
            'classe_id' => function (array $attributes) {
                return Classe::factory()->create([
                    'ecole_id' => $attributes['ecole_id'],
                ])->id;
            },
            'libelle' => fake()->randomElement([
                'Frais de scolarité',
                'Frais d’inscription',
                'Frais de cantine',
            ]).' '.fake()->unique()->numerify('####'),
            'montant' => fake()->numberBetween(5000, 250000),
            'date_echeance' => null,
        ];
    }

    /**
     * Rattache le barème à une classe et à son école.
     */
    public function forClasse(Classe $classe): static
    {
        return $this->state(fn (array $attributes) => [
            'ecole_id' => $classe->ecole_id,
            'classe_id' => $classe->id,
        ]);
    }

    /**
     * Rattache le barème à une année scolaire et à une classe cohérente.
     */
    public function forAnneeAndClasse(AnneeScolaire $annee, Classe $classe): static
    {
        return $this->state(fn (array $attributes) => [
            'annee_scolaire_id' => $annee->id,
            'ecole_id' => $classe->ecole_id,
            'classe_id' => $classe->id,
        ]);
    }
}
