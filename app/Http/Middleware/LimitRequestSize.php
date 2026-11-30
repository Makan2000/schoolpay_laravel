<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Middleware LimitRequestSize — refuse les requêtes trop volumineuses.
 *
 * Protection simple contre les envois massifs (JSON géant, pièce jointe
 * déguisée) avant même le parsing du corps par le framework. La limite est
 * fixée à 1 Mo pour les requêtes classiques. Les envois de photo de profil
 * bénéficient d'une limite dédiée de 3 Mo (photo limitée à 2 Mo côté
 * validation, avec la marge nécessaire au multipart/form-data).
 *
 * Deux sources sont utilisées : l'en-tête Content-Length s'il est présent,
 * sinon la taille réelle du corps déjà lu par PHP. Cela couvre les requêtes
 * « chunked » sans Content-Length.
 */
class LimitRequestSize
{
    /**
     * Taille maximale autorisée du corps de requête (1 Mo).
     */
    private const MAX_BYTES = 1024 * 1024; // 1 Mo

    /**
     * Taille maximale autorisée pour l'envoi d'une photo de profil (3 Mo).
     */
    private const MAX_UPLOAD_BYTES = 3 * 1024 * 1024; // 3 Mo

    /**
     * @param  Request  $request  Requête entrante.
     * @param  Closure  $next     Suite de la chaîne de middleware.
     */
    public function handle(Request $request, Closure $next): mixed
    {
        $contentLength = (int) $request->server('CONTENT_LENGTH', 0);

        // Content-Length absent ou nul : on mesure le contenu réel.
        if ($contentLength === 0) {
            $contentLength = strlen($request->getContent());
        }

        $maxBytes = $request->is('api/me/photo')
            ? self::MAX_UPLOAD_BYTES
            : self::MAX_BYTES;

        if ($contentLength > $maxBytes) {
            return response()->json([
                'message' => $request->is('api/me/photo')
                    ? 'La photo est trop volumineuse (2 Mo maximum).'
                    : 'La requête est trop volumineuse.',
                'success' => false,
            ], 413);
        }

        return $next($request);
    }
}
