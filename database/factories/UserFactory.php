<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Fabrique d'utilisateurs.
 *
 * Par défaut : un parent dont l'email est vérifié, avec un mot de passe
 * partagé « password » haché une seule fois (cache statique) pour accélérer
 * les suites de tests.
 *
 * Le téléphone est normalisé via TelephoneService afin de produire des
 * numéros au même format que l'application (E.164). Il n'est pas vérifié par
 * défaut : utiliser `telephoneVerified()` pour les scénarios de paiement.
 *
 * States disponibles :
 *  - `superadmin()` : rôle administrateur ;
 *  - `telephoneVerified()` : téléphone vérifié ;
 *  - `unverified()` : email non vérifié.
 *
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * Mot de passe haché, calculé une seule fois pour toute la suite de tests.
     *
     * Le hachage bcrypt est coûteux : le mettre en cache évite de le refaire
     * à chaque utilisateur créé.
     */
    protected static ?string $password;

    /**
     * Définition par défaut.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nom' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'role' => 'parent',
            'telephone' => app(\App\Services\TelephoneService::class)->normaliser(
                fake()->numerify('6########')
            ),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * État « super administrateur ».
     */
    public function superadmin(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => 'superadmin',
        ]);
    }

    /**
     * État « téléphone vérifié ».
     */
    public function telephoneVerified(): static
    {
        return $this->state(fn (array $attributes) => [
            'telephone_verified_at' => now(),
        ]);
    }

    /**
     * État « email non vérifié ».
     *
     * Utilisé pour tester les restrictions d'accès aux écritures parent.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
