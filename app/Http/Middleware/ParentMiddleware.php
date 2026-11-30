<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Middleware ParentMiddleware — réserve une route aux comptes parents.
 *
 * S'applique en complément de « auth:sanctum » : l'utilisateur est déjà
 * authentifié, on vérifie ici son rôle applicatif. Un superadmin qui
 * appellerait une route parent reçoit un 403 (séparation stricte des
 * espaces, aucune élévation implicite de privilèges).
 */
class ParentMiddleware
{
    /**
     * @param  Request  $request  Requête entrante.
     * @param  Closure  $next     Suite de la chaîne de middleware.
     */
    public function handle(Request $request, Closure $next)
    {
        if (! $request->user() || $request->user()->role !== 'parent') {
            return response()->json(['message' => 'Accès non autorisé'], 403);
        }

        return $next($request);
    }
}
