<?php

namespace App\Http\Controllers;

use App\Models\JournalAudit;
use App\Models\User;
use App\Services\JournalAuditService;
use App\Services\ParametreService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Contrôleur de consultation du journal d'audit.
 *
 * Le journal est alimenté par le middleware d'audit à chaque requête mutante
 * (POST, PUT, PATCH, DELETE). Ce contrôleur est en lecture seule : il ne
 * permet ni modification ni suppression, afin de préserver la valeur probante
 * des traces.
 *
 * Deux actions :
 *  - index : liste paginée, filtrable et accompagnée d'un résumé ;
 *  - show  : détail d'un événement, payload expurgé des secrets.
 */
class SuperAdminAuditController extends Controller
{
    /**
     * @param  JournalAuditService  $journalService  Expurgation des payloads.
     */
    public function __construct(
        private JournalAuditService $journalService,
        private ParametreService $parametreService,
    ) {}

    /**
     * Liste paginée des événements d'audit.
     *
     * Filtres disponibles : utilisateur, action, méthode HTTP, code de
     * statut, catégorie de résultat, plage de dates et recherche libre
     * (nom, email, action, méthode, chemin, route, IP, user-agent).
     *
     * La réponse contient, en plus de la page courante :
     *  - `resume` : compteurs globaux sur les résultats filtrés ;
     *  - `options` : actions et utilisateurs distincts pour alimenter les
     *    listes déroulantes du frontend ;
     *  - `configuration` : durée de rétention appliquée.
     */
    public function index(Request $request)
    {
        // Harmonisation de la casse avant validation (ex. « post » → « POST »).
        $this->normaliserFiltres($request);

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'user_id' => ['nullable', 'integer', 'min:1'],
            'action' => ['nullable', 'string', 'max:100'],
            'methode' => ['nullable', Rule::in(['POST', 'PUT', 'PATCH', 'DELETE'])],
            'statut' => ['nullable', 'integer', 'between:100,599'],
            'resultat' => ['nullable', Rule::in(['succes', 'refuse', 'erreur', 'autre'])],
            'du' => ['nullable', 'date_format:Y-m-d'],
            'au' => ['nullable', 'date_format:Y-m-d'],
            'per_page' => ['nullable', 'integer', 'min:10', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        // Comparaison de dates après parsing, indépendante du format de saisie.
        if (! empty($validated['du']) && ! empty($validated['au'])
            && Carbon::parse($validated['au'])->lt(Carbon::parse($validated['du']))) {
            throw ValidationException::withMessages([
                'au' => ['La date de fin doit être postérieure ou égale à la date de début.'],
            ]);
        }

        $query = $this->requeteFiltree($validated);

        // Clones successifs : chaque agrégat part de la même requête de base.
        $resume = [
            'total' => (clone $query)->count(),
            'succes' => (clone $query)->whereBetween('statut_http', [200, 299])->count(),
            'refuses' => (clone $query)->whereBetween('statut_http', [400, 499])->count(),
            'erreurs' => (clone $query)->where('statut_http', '>=', 500)->count(),
            'dernier_evenement' => $this->dernierEvenement($query),
        ];

        $perPage = (int) ($validated['per_page'] ?? 25);

        $journal = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        // Projection allégée : le payload n'est pas inclus dans la liste.
        $journal->through(fn (JournalAudit $audit) => $this->serialiser($audit));

        $payload = $journal->toArray();
        $payload['resume'] = $resume;
        $payload['options'] = $this->options();
        $payload['configuration'] = [
            // Plancher à 30 jours pour éviter une purge accidentellement agressive.
            'retention_jours' => max(30, (int) $this->parametreService->get('audit.retention_jours', config('schoolpay.audit.retention_jours', 365))),
        ];

        return response()->json($payload);
    }

    /**
     * Détail d'un événement, payload inclus mais expurgé.
     *
     * findOrFail renvoie 404 pour un identifiant inconnu ; aucune restriction
     * supplémentaire n'est nécessaire, la route étant réservée au super admin.
     */
    public function show($id)
    {
        $audit = JournalAudit::findOrFail($id);

        return response()->json([
            'data' => $this->serialiser($audit, true),
        ]);
    }

    /**
     * Construit la requête en appliquant les filtres validés.
     *
     * Les catégories de résultat sont traduites en plages de codes HTTP :
     * 2xx = succès, 4xx = refus, 5xx = erreur, le reste (1xx, 3xx) = autre.
     *
     * @param  array<string, mixed>  $validated
     */
    private function requeteFiltree(array $validated): Builder
    {
        $query = JournalAudit::query();

        if (! empty($validated['user_id'])) {
            $query->where('user_id', $validated['user_id']);
        }

        if (! empty($validated['action'])) {
            $query->where('action', $validated['action']);
        }

        if (! empty($validated['methode'])) {
            $query->where('methode', $validated['methode']);
        }

        if (! empty($validated['statut'])) {
            $query->where('statut_http', $validated['statut']);
        }

        if (! empty($validated['resultat'])) {
            match ($validated['resultat']) {
                'succes' => $query->whereBetween('statut_http', [200, 299]),
                'refuse' => $query->whereBetween('statut_http', [400, 499]),
                'erreur' => $query->where('statut_http', '>=', 500),
                'autre' => $query->where(function (Builder $sousRequete) {
                    $sousRequete->where('statut_http', '<', 200)
                        ->orWhereBetween('statut_http', [300, 399]);
                }),
            };
        }

        // Bornes inclusives : du jour à 00:00:00 jusqu'au jour à 23:59:59.
        if (! empty($validated['du'])) {
            $query->where('created_at', '>=', Carbon::parse($validated['du'])->startOfDay());
        }

        if (! empty($validated['au'])) {
            $query->where('created_at', '<=', Carbon::parse($validated['au'])->endOfDay());
        }

        // Recherche libre : les jokers SQL saisis sont neutralisés.
        if (! empty($validated['search'])) {
            $search = '%'.addcslashes($validated['search'], '%_\\').'%';

            $query->where(function (Builder $recherche) use ($search) {
                $recherche->where('user_nom', 'like', $search)
                    ->orWhere('user_email', 'like', $search)
                    ->orWhere('action', 'like', $search)
                    ->orWhere('methode', 'like', $search)
                    ->orWhere('chemin', 'like', $search)
                    ->orWhere('route_nom', 'like', $search)
                    ->orWhere('ip_address', 'like', $search)
                    ->orWhere('user_agent', 'like', $search);
            });
        }

        return $query;
    }

    /**
     * Uniformise la casse des filtres avant validation.
     *
     * Sans cela, « post » ou « SUCCES » seraient rejetés par les règles `in:`
     * alors que l'intention de l'utilisateur est légitime.
     */
    private function normaliserFiltres(Request $request): void
    {
        if ($request->filled('methode')) {
            $request->merge(['methode' => Str::upper((string) $request->input('methode'))]);
        }

        if ($request->filled('resultat')) {
            $request->merge(['resultat' => Str::lower((string) $request->input('resultat'))]);
        }
    }

    /**
     * Date du dernier événement correspondant aux filtres, ou null si aucun.
     */
    private function dernierEvenement(Builder $query): ?string
    {
        $date = (clone $query)->max('created_at');

        return $date ? Carbon::parse($date)->toIso8601String() : null;
    }

    /**
     * Valeurs distinctes alimentant les filtres de l'interface.
     *
     * Les utilisateurs sont limités à 200 entrées : au-delà, la liste
     * déroulante deviendrait inutilisable et la requête coûteuse.
     *
     * @return array{actions: array<int, array{valeur: string, libelle: string}>, utilisateurs: array<int, array{id: int, nom: string|null, email: string|null}>}
     */
    private function options(): array
    {
        $actions = JournalAudit::query()
            ->select('action')
            ->distinct()
            ->orderBy('action')
            ->pluck('action')
            ->map(fn (string $action) => [
                'valeur' => $action,
                'libelle' => JournalAudit::libellePour($action),
            ])
            ->values()
            ->all();

        // Seuls les identifiants réellement présents dans le journal sont utiles.
        $identifiants = JournalAudit::query()
            ->whereNotNull('user_id')
            ->select('user_id')
            ->distinct()
            ->pluck('user_id');

        $utilisateurs = User::query()
            ->whereIn('id', $identifiants)
            ->orderBy('nom')
            ->limit(200)
            ->get(['id', 'nom', 'email'])
            ->map(fn (User $utilisateur) => [
                'id' => $utilisateur->id,
                'nom' => $utilisateur->nom,
                'email' => $utilisateur->email,
            ])
            ->values()
            ->all();

        return [
            'actions' => $actions,
            'utilisateurs' => $utilisateurs,
        ];
    }

    /**
     * Prépare un événement pour la réponse JSON.
     *
     * Le payload (corps de requête) n'est inclus que sur la fiche détaillée et
     * passe systématiquement par `expurgerPayload`, qui masque mots de passe,
     * jetons et autres secrets avant exposition.
     *
     * @return array<string, mixed>
     */
    private function serialiser(JournalAudit $audit, bool $avecPayload = false): array
    {
        $donnees = [
            'id' => $audit->id,
            // Bloc utilisateur nul lorsque l'action est anonyme (ex. login raté).
            'utilisateur' => $audit->user_id ? [
                'id' => $audit->user_id,
                'nom' => $audit->user_nom,
                'email' => $audit->user_email,
            ] : null,
            'utilisateur_nom' => $audit->user_nom,
            'utilisateur_email' => $audit->user_email,
            'action' => $audit->action,
            'action_libelle' => $audit->libelleAction(),
            'methode' => $audit->methode,
            'chemin' => $audit->chemin,
            'route_nom' => $audit->route_nom,
            'statut_http' => $audit->statut_http,
            'resultat' => $audit->resultat(),
            'ip_address' => $audit->ip_address,
            'user_agent' => $audit->user_agent,
            'cree_le' => $audit->created_at?->toIso8601String(),
        ];

        if ($avecPayload) {
            $donnees['payload'] = $this->journalService->expurgerPayload($audit->payload);
        }

        return $donnees;
    }
}
