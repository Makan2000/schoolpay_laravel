<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Middleware SecurityHeaders — ajoute les en-têtes de sécurité HTTP.
 *
 * Appliqué à toutes les réponses sortantes :
 *  - X-Content-Type-Options: nosniff → interdit le reniflage de type MIME ;
 *  - X-Frame-Options: DENY → interdit l'intégration en iframe (anti-clickjacking) ;
 *  - Referrer-Policy → limite les fuites d'URL vers des sites tiers ;
 *  - Permissions-Policy → désactive géolocalisation, micro et caméra ;
 *  - Content-Security-Policy → restreint les sources de scripts, styles,
 *    images, polices et connexions ;
 *  - Strict-Transport-Security → uniquement en production et en HTTPS,
 *    pour imposer TLS pendant un an.
 *
 * La CSP autorise « unsafe-inline » et « unsafe-eval » car Vue/Vite injecte
 * du code inline au démarrage ; c'est un compromis assumé, documenté ici.
 */
class SecurityHeaders
{
    /**
     * @param  Request  $request  Requête entrante.
     * @param  Closure  $next     Suite de la chaîne de middleware.
     */
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'geolocation=(), microphone=(), camera=()');

        // Politique complète : seules les ressources same-origin sont
        // autorisées, hors images et polices en data:.
        $csp = "default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; "
            ."style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self' data:; "
            ."connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'";

        // CSP appliquée (enforce). La politique reste permissive pour les
        // scripts/styles inline nécessaires à Vue/Vite.
        $response->headers->set('Content-Security-Policy', $csp);

        // HSTS uniquement lorsque le navigateur est réellement en HTTPS :
        // l'émettre sur HTTP serait ignoré, voire dangereux en développement.
        if (app()->environment('production') && $request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
