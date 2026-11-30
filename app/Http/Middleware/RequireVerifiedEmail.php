<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Middleware RequireVerifiedEmail — bloque les actions sensibles tant que
 * l'adresse email n'est pas confirmée.
 *
 * Utilisé sur les routes de création/modification (élèves, paiements,
 * profil). Deux réponses possibles :
 *  - 401 si aucun utilisateur authentifié ;
 *  - 403 avec le code « email_not_verified » si l'email n'est pas vérifié.
 *
 * Le code métier permet au frontend d'afficher un message dédié et un
 * bouton de renvoi de l'email de vérification, au lieu d'une erreur opaque.
 */
class RequireVerifiedEmail
{
    /**
     * Block sensitive actions until the user has confirmed their email address.
     *
     * @param  Request  $request  Requête entrante.
     * @param  Closure  $next     Suite de la chaîne de middleware.
     */
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['message' => 'Authentification requise.'], 401);
        }

        // hasVerifiedEmail() provient de MustVerifyEmail (contrat Laravel).
        if (! $user->hasVerifiedEmail()) {
            return response()->json([
                'message' => 'Veuillez vérifier votre adresse email avant d’effectuer cette action.',
                'code' => 'email_not_verified',
            ], 403);
        }

        return $next($request);
    }
}
