<?php

namespace App\Http\Controllers;

use App\Services\TelephoneService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Mise à jour du profil de l'utilisateur connecté.
 *
 * Route partagée par les deux rôles (`PUT /api/me/profil`). Elle permet de
 * modifier le nom, le téléphone et le mot de passe sans passer par un module
 * d'administration.
 *
 * Règles appliquées :
 *  - l'email n'est jamais modifiable ici (il reste inchangé) ;
 *  - un téléphone modifié repasse en « non vérifié » et invalide les codes
 *    OTP en cours ;
 *  - un changement de mot de passe exige le mot de passe actuel, révoque tous
 *    les tokens puis en émet un nouveau, retourné au client pour ne pas le
 *    déconnecter ;
 *  - la politique de mot de passe est plus stricte pour un administrateur.
 *
 * La route historique `PUT /api/parent/profil` reste disponible : elle sert
 * toujours au formulaire de profil du tableau de bord parent.
 */
class ProfileController extends Controller
{
    /**
     * Applique les modifications du profil.
     *
     * @return JsonResponse Message, utilisateur à jour et éventuel nouveau token.
     */
    public function update(Request $request): JsonResponse
    {
        $user = $request->user();
        $estParent = $user->isParent();

        // Le téléphone est obligatoire pour un parent (il sert à la
        // vérification OTP et aux paiements) ; il reste facultatif pour un
        // administrateur.
        $validated = $request->validate([
            'nom' => ['required', 'string', 'max:255'],
            'telephone' => [$estParent ? 'required' : 'nullable', 'string', 'max:20'],
            'current_password' => ['nullable', 'string'],
            'password' => [
                'nullable',
                'string',
                'max:255',
                'confirmed',
                $estParent
                    ? Password::min(8)->letters()->numbers()
                    : Password::min(12)->letters()->mixedCase()->numbers()->symbols(),
            ],
        ]);

        $passwordChanged = ! empty($validated['password']);

        // Le mot de passe actuel n'est exigé que pour un changement.
        if ($passwordChanged && ! Hash::check($validated['current_password'] ?? '', $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['Le mot de passe actuel est incorrect.'],
            ]);
        }

        $newToken = null;

        DB::transaction(function () use ($user, $validated, $passwordChanged, &$newToken) {
            $telephoneNormalise = null;

            if (! empty($validated['telephone'])) {
                $telephoneNormalise = app(TelephoneService::class)
                    ->normaliser($validated['telephone']);
            }

            $telephoneModifie = (string) $user->telephone !== (string) $telephoneNormalise;

            $user->nom = $validated['nom'];
            $user->telephone = $telephoneNormalise;

            if ($telephoneModifie) {
                // Un numéro modifié doit être confirmé à nouveau par SMS.
                $user->telephone_verified_at = null;
                $user->otpTelephones()
                    ->whereNull('consomme_le')
                    ->update(['consomme_le' => now()]);
            }

            if ($passwordChanged) {
                $user->password = Hash::make($validated['password']);
            }

            $user->save();

            if ($passwordChanged) {
                // Toutes les anciennes sessions sont invalidées après un
                // changement de mot de passe.
                $user->tokens()->delete();
                $expiration = (int) config('sanctum.expiration', 10080);
                $newToken = $user->createToken(
                    'auth_token',
                    ['*'],
                    now()->addMinutes($expiration)
                )->plainTextToken;
            }
        });

        return response()->json([
            'message' => 'Profil mis à jour avec succès.',
            'user' => $user->fresh(),
            'token' => $newToken,
        ]);
    }

    /**
     * Liste les sessions actives de l'utilisateur connecté.
     *
     * @return JsonResponse
     */
    public function sessions(Request $request): JsonResponse
    {
        $current = $request->user()->currentAccessToken();

        $sessions = $request->user()->tokens()
            ->latest('id')
            ->get()
            ->map(fn ($token) => [
                'id' => $token->id,
                'name' => $token->name,
                'last_used_at' => $token->last_used_at?->toIso8601String(),
                'created_at' => $token->created_at?->toIso8601String(),
                'current' => $current && $token->id === $current->id,
            ]);

        return response()->json(['sessions' => $sessions]);
    }

    /**
     * Révoque une session autre que la courante.
     *
     * @return JsonResponse
     */
    public function revokeSession(Request $request, int $id): JsonResponse
    {
        $token = $request->user()->tokens()->where('id', $id)->first();

        if (! $token) {
            return response()->json(['message' => 'Session introuvable.'], 404);
        }

        if ($request->user()->currentAccessToken()?->id === $token->id) {
            return response()->json([
                'message' => 'Impossible de révoquer la session courante. Utilisez la déconnexion.',
            ], 403);
        }

        $token->delete();

        return response()->json(['message' => 'Session révoquée.']);
    }
}
