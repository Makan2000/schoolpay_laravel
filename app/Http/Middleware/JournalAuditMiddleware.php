<?php

namespace App\Http\Middleware;

use App\Services\JournalAuditService;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Middleware JournalAuditMiddleware — enregistre les actions sensibles.
 *
 * Principe : la requête est laissée passer normalement, puis une entrée
 * d'audit est écrite dans le bloc « finally ». Cela garantit une trace
 * même lorsque le contrôleur lève une exception (validation, autorisation,
 * ressource absente, erreur serveur).
 *
 * Le service JournalAuditService décide quelles routes méritent une trace
 * (doitJournaliser). Une panne du journal ne doit jamais empêcher l'action
 * métier : l'écriture est protégée par un try/catch et l'erreur est
 * simplement remontée au gestionnaire de logs via report().
 */
class JournalAuditMiddleware
{
    /**
     * @param  JournalAuditService  $journal  Service d'écriture du journal.
     */
    public function __construct(private JournalAuditService $journal) {}

    /**
     * Exécute la requête puis journalise l'issue.
     *
     * @param  Request  $request  Requête entrante.
     * @param  Closure  $next     Suite de la chaîne de middleware.
     */
    public function handle(Request $request, Closure $next)
    {
        // Routes non concernées (lectures publiques, assets…) : aucun audit.
        if (! $this->journal->doitJournaliser($request)) {
            return $next($request);
        }

        // Instantané de l'acteur : conservé même si le compte est modifié
        // ou supprimé plus tard.
        $utilisateur = $request->user();
        $acteur = $utilisateur ? [
            'id' => $utilisateur->getKey(),
            'nom' => $utilisateur->nom,
            'email' => $utilisateur->email,
        ] : null;

        try {
            $response = $next($request);
            $statut = $response->getStatusCode();

            return $response;
        } catch (Throwable $exception) {
            // L'exception est traduite en code HTTP pour le journal, puis
            // relancée intacte : le rendu d'erreur reste inchangé.
            $statut = $this->statutDepuisException($exception);

            throw $exception;
        } finally {
            try {
                $this->journal->enregistrer($request, $statut, $acteur);
            } catch (Throwable $exception) {
                // Une panne du journal ne doit jamais empêcher l'action métier.
                report($exception);
            }
        }
    }

    /**
     * Déduit le code HTTP qu'aurait produit le gestionnaire d'exceptions.
     *
     * Permet de journaliser un statut cohérent avec la réponse finale,
     * sans attendre le rendu de l'exception par Laravel.
     *
     * @param  Throwable  $exception  Exception interceptée.
     */
    private function statutDepuisException(Throwable $exception): int
    {
        return match (true) {
            $exception instanceof ValidationException => 422,
            $exception instanceof AuthenticationException => 401,
            $exception instanceof AuthorizationException,
            $exception instanceof AccessDeniedHttpException => 403,
            $exception instanceof ModelNotFoundException,
            $exception instanceof NotFoundHttpException => 404,
            $exception instanceof HttpResponseException => $exception->getResponse()->getStatusCode(),
            $exception instanceof HttpExceptionInterface => $exception->getStatusCode(),
            default => 500,
        };
    }
}
