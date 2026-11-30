<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Middleware SuperAdminMiddleware — réserve une route aux administrateurs.
 *
 * S'applique après « auth:sanctum ». Seul le rôle « superadmin » est admis ;
 * un parent authentifié reçoit un 403. Cette séparation est volontairement
 * stricte : aucune route d'administration n'est accessible au rôle parent,
 * même en lecture.
 */
class SuperAdminMiddleware
{
    /**
     * @param  Request  $request  Requête entrante.
     * @param  Closure  $next     Suite de la chaîne de middleware.
     */
    public function handle(Request $request, Closure $next)
    {
        if (! $request->user() || $request->user()->role !== 'superadmin') {
            return response()->json(['message' => 'Accès non autorisé'], 403);
        }

        return $next($request);
    }
}
