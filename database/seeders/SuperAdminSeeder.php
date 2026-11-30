<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Seeder d'un compte super administrateur de test.
 *
 * Réservé aux environnements `local` et `testing` : en production, le compte
 * doit être créé avec `php artisan schoolpay:create-admin`, qui demande un
 * mot de passe robuste et ne laisse pas de secret dans le code.
 *
 * `updateOrCreate` rend le seeder rejouable sans erreur d'unicité sur
 * l'email.
 */
class SuperAdminSeeder extends Seeder
{
    /**
     * Crée ou met à jour le compte de test.
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('SuperAdminSeeder ignoré : utiliser schoolpay:create-admin en production.');

            return;
        }

        User::updateOrCreate(
            ['email' => 'superadmin1@schoolpay.com'],
            [
                'nom' => 'Administrateur',
                'password' => Hash::make('password1230'),
                'role' => 'superadmin',
                'telephone' => app(\App\Services\TelephoneService::class)->normaliser('74008589'),
                'email_verified_at' => now(),
            ]
        );
    }
}
