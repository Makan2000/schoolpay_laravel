<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Contrôleur de réinitialisation de mot de passe.
 *
 * Deux étapes :
 *  1. sendResetLink : envoie un lien si le compte existe, sans jamais
 *     révéler l'existence de l'adresse ;
 *  2. reset : consomme le jeton à usage unique et remplace le mot de passe.
 *
 * Politique de mot de passe :
 *  - 8 caractères minimum, lettres et chiffres, pour tous les comptes ;
 *  - 12 caractères minimum avec majuscules, minuscules, chiffres et
 *    symboles pour les comptes administrateurs (cohérent avec leur
 *    création).
 *
 * Une réinitialisation révoque tous les tokens Sanctum existants :
 * un mot de passe compromis ne laisse aucune session active.
 */
class PasswordResetController extends Controller
{
    /**
     * Envoie un lien de réinitialisation sans révéler si le compte existe.
     *
     * La réponse est toujours la même, que l'email corresponde ou non à un
     * compte. Toute erreur du broker (SMTP indisponible, etc.) est
     * journalisée et absorbée pour conserver cette neutralité.
     */
    public function sendResetLink(Request $request)
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ], [
            'email.required' => 'L’adresse email est obligatoire.',
            'email.email' => 'L’adresse email n’est pas valide.',
            'email.max' => 'L’adresse email est trop longue.',
        ]);

        try {
            Password::sendResetLink([
                'email' => $validated['email'],
            ]);
        } catch (Throwable $exception) {
            // La réponse reste générique pour ne pas révéler l’existence du compte.
            report($exception);
        }

        return response()->json([
            'message' => 'Si un compte est associé à cette adresse email, un lien de réinitialisation a été envoyé.',
        ]);
    }

    /**
     * Réinitialise le mot de passe avec un jeton valide.
     *
     * Le callback du broker applique la politique renforcée des
     * administrateurs, puis met à jour le mot de passe et révoque les tokens
     * dans une transaction : soit tout est appliqué, soit rien.
     *
     * @return \Illuminate\Http\JsonResponse 422 si le jeton est invalide ou expiré.
     */
    public function reset(Request $request)
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => [
                'required',
                'string',
                'max:255',
                'confirmed',
                PasswordRule::min(8)->letters()->numbers(),
            ],
        ], $this->validationMessages());

        $status = Password::reset(
            [
                'token' => $validated['token'],
                'email' => $validated['email'],
                'password' => $validated['password'],
                'password_confirmation' => $request->input('password_confirmation'),
            ],
            function (User $user, string $password): void {
                // Politique renforcée pour les comptes d'administration.
                if ($user->isSuperAdmin() && ! $this->isStrongAdminPassword($password)) {
                    throw ValidationException::withMessages([
                        'password' => ['Pour un compte administrateur, le mot de passe doit contenir au moins 12 caractères, avec majuscules, minuscules, chiffres et symboles.'],
                    ]);
                }

                DB::transaction(function () use ($user, $password) {
                    $user->forceFill([
                        'password' => Hash::make($password),
                        // Rotation du remember_token : invalide les sessions
                        // « se souvenir de moi » existantes.
                        'remember_token' => Str::random(60),
                    ])->save();

                    // Toutes les sessions existantes sont invalidées après une réinitialisation.
                    $user->tokens()->delete();
                });
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return response()->json([
                'message' => 'Ce lien de réinitialisation est invalide ou a expiré. Demandez un nouveau lien.',
            ], 422);
        }

        return response()->json([
            'message' => 'Votre mot de passe a été réinitialisé. Vous pouvez maintenant vous connecter.',
        ]);
    }

    /**
     * Keep the stronger policy used when an administrator account is created.
     *
     * Utilise les mêmes règles Laravel que la création d'administrateur :
     * 12 caractères, majuscules + minuscules, chiffres et symboles.
     */
    private function isStrongAdminPassword(string $password): bool
    {
        return ! Validator::make(
            ['password' => $password],
            ['password' => PasswordRule::min(12)->letters()->mixedCase()->numbers()->symbols()]
        )->fails();
    }

    /**
     * Messages de validation en français pour l'étape de réinitialisation.
     *
     * @return array<string, string>
     */
    private function validationMessages(): array
    {
        return [
            'token.required' => 'Le lien de réinitialisation est incomplet.',
            'token.string' => 'Le lien de réinitialisation est invalide.',
            'token.max' => 'Le lien de réinitialisation est invalide.',
            'email.required' => 'L’adresse email est obligatoire.',
            'email.email' => 'L’adresse email n’est pas valide.',
            'email.max' => 'L’adresse email est trop longue.',
            'password.required' => 'Le nouveau mot de passe est obligatoire.',
            'password.string' => 'Le nouveau mot de passe est invalide.',
            'password.max' => 'Le mot de passe est trop long.',
            'password.confirmed' => 'Les deux mots de passe ne correspondent pas.',
            'password.min' => 'Le mot de passe doit contenir au moins 8 caractères.',
            'password.letters' => 'Le mot de passe doit contenir au moins une lettre.',
            'password.numbers' => 'Le mot de passe doit contenir au moins un chiffre.',
        ];
    }
}
