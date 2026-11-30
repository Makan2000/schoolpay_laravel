<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Commande de création (ou de mise à jour) d'un super administrateur.
 *
 * Utilisation : `php artisan schoolpay:create-admin`.
 *
 * Elle sert à amorcer un environnement de production : les comptes
 * administrateurs ne peuvent pas être créés via l'API publique, qui
 * n'inscrit que des parents.
 *
 * La commande est idempotente : relancée avec le même email, elle met à jour
 * le nom et le mot de passe du compte existant. Elle refuse en revanche
 * d'écraser un compte parent qui utiliserait déjà l'adresse.
 *
 * Deux précautions :
 *  - le mot de passe est demandé en saisie masquée par défaut, car une option
 *    en ligne de commande reste dans l'historique du terminal ;
 *  - tous les tokens existants sont révoqués après l'opération.
 */
class CreateSuperAdmin extends Command
{
    /**
     * Nom, options et arguments de la commande.
     *
     * Les trois options sont facultatives : si elles sont omises, la commande
     * les demande interactivement.
     *
     * @var string
     */
    protected $signature = 'schoolpay:create-admin
        {--name= : Nom complet du super administrateur}
        {--email= : Adresse email du super administrateur}
        {--password= : Mot de passe (préférer la saisie interactive)}';

    /**
     * Description affichée par `php artisan list`.
     *
     * @var string
     */
    protected $description = 'Crée ou met à jour un compte super administrateur de production.';

    /**
     * Exécute la commande.
     *
     * Étapes : collecte des informations, validation, contrôle de conflit
     * d'email, création ou mise à jour, révocation des sessions.
     *
     * @return int Code de sortie (SUCCESS ou FAILURE).
     */
    public function handle(): int
    {
        // Repli interactif : les options absentes sont demandées.
        $name = $this->option('name') ?: $this->ask('Nom complet du super administrateur');
        $email = $this->option('email') ?: $this->ask('Adresse email');

        if ($this->option('password')) {
            $this->warn('Le mot de passe passé en option peut rester dans l’historique du terminal.');
        }

        // `secret()` masque la saisie ; l'option reste prioritaire si fournie.
        $password = $this->option('password') ?: $this->secret(
            'Mot de passe (12 caractères min., majuscule, minuscule, chiffre et symbole)'
        );

        // Politique identique à celle appliquée dans les contrôleurs.
        $validator = Validator::make(
            [
                'nom' => $name,
                'email' => $email,
                'password' => $password,
            ],
            [
                'nom' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255'],
                'password' => [
                    'required',
                    'string',
                    'max:255',
                    Password::min(12)->letters()->mixedCase()->numbers()->symbols(),
                ],
            ]
        );

        if ($validator->fails()) {
            // Toutes les erreurs sont affichées, pas seulement la première.
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $existingUser = User::where('email', $email)->first();

        // Sécurité : ne jamais transformer silencieusement un parent en admin.
        if ($existingUser && $existingUser->role !== 'superadmin') {
            $this->error('Un compte non administrateur utilise déjà cette adresse email.');

            return self::FAILURE;
        }

        $user = User::updateOrCreate(
            ['email' => $email],
            [
                'nom' => $name,
                'password' => Hash::make($password),
                'role' => 'superadmin',
                // Compte créé directement par l'exploitant sur le serveur.
                'email_verified_at' => now(),
            ]
        );

        // Un changement de mot de passe doit invalider les sessions existantes.
        $user->tokens()->delete();

        $this->info("Super administrateur prêt : {$user->email}");

        return self::SUCCESS;
    }
}
