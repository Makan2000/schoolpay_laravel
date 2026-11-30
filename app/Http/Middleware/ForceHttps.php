<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Middleware ForceHttps — impose HTTPS en production.
 *
 * En dehors de la production (local, test), la requête passe normalement
 * afin de ne pas gêner le développement sur http://127.0.0.1.
 *
 * En production, toute requête non sécurisée reçoit une redirection 301
 * vers la même URL en HTTPS. La redirection est permanente (301) pour que
 * les navigateurs et moteurs de recherche mémorisent le schéma sûr.
 */
class ForceHttps
{
    /**
     * @param  Request  $request  Requête entrante.
     * @param  Closure  $next     Suite de la chaîne de middleware.
     */
    public function handle(Request $request, Closure $next)
    {
        // On ne force le schéma qu'en production et si la requête est en HTTP.
        if (config('app.env') === 'production' && ! $request->isSecure()) {
            return redirect()->secure($request->getRequestUri(), 301);
        }

        return $next($request);
    }
}
