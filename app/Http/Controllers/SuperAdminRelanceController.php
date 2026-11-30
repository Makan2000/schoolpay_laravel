<?php

namespace App\Http\Controllers;

use App\Models\AnneeScolaire;
use App\Models\AppNotification;
use App\Models\Classe;
use App\Models\RelanceEcheance;
use App\Services\RelanceEcheanceService;
use App\Services\ParametreService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Contrôleur des relances d'échéances (espace super admin).
 *
 * Une relance est un message envoyé aux parents dont la facture comporte des
 * échéances proches ou dépassées. Chaque envoi est journalisé dans
 * `relances_echeances`, ce qui permet de reconstituer l'historique et
 * d'éviter les doublons grâce au service.
 *
 * Deux actions :
 *  - getRelances       : historique paginé et filtrable ;
 *  - envoyerRelances   : déclenchement manuel d'une campagne.
 *
 * Le déclenchement est également effectué automatiquement par une commande
 * artisan planifiée ; les deux chemins partagent le même service, donc les
 * mêmes règles de cooldown.
 */
class SuperAdminRelanceController extends Controller
{
    /**
     * @param  RelanceEcheanceService  $relanceService  Sélection des factures et envoi.
     */
    public function __construct(
        private RelanceEcheanceService $relanceService,
        private ParametreService $parametreService,
    ) {}

    /**
     * Historique paginé des relances.
     *
     * Filtres : année scolaire, statut d'envoi, type (prochaine échéance ou
     * retard) et recherche libre sur la référence de facture, le destinataire
     * ou le nom de l'élève.
     *
     * La réponse inclut la liste des années (pour le sélecteur), un résumé
     * chiffré et la configuration active (délai avant échéance, cooldown,
     * heure d'envoi automatique).
     */
    public function getRelances(Request $request)
    {
        $validated = $request->validate([
            'annee_scolaire_id' => ['nullable', 'integer', 'exists:annees_scolaires,id'],
            'statut' => ['nullable', Rule::in(['envoyee', 'echec'])],
            'type' => ['nullable', Rule::in(['prochaine', 'retard'])],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:10', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        // Années triées de la plus récente à la plus ancienne.
        $annees = AnneeScolaire::query()
            ->orderByDesc('date_debut')
            ->orderByDesc('id')
            ->get(['id', 'nom', 'date_debut', 'date_fin', 'active']);

        $query = RelanceEcheance::query()
            ->when(
                ! empty($validated['annee_scolaire_id']),
                fn (Builder $builder) => $builder->where('annee_scolaire_id', $validated['annee_scolaire_id'])
            )
            ->when(
                ! empty($validated['statut']),
                fn (Builder $builder) => $builder->where('statut', $validated['statut'])
            )
            ->when(
                ! empty($validated['type']),
                fn (Builder $builder) => $builder->where('type', $validated['type'])
            );

        if (! empty($validated['search'])) {
            // Échappement des jokers SQL contenus dans la saisie.
            $search = '%'.addcslashes($validated['search'], '%_\\').'%';

            $query->where(function (Builder $relanceQuery) use ($search) {
                $relanceQuery->where('facture_reference', 'like', $search)
                    ->orWhere('destinataire', 'like', $search)
                    ->orWhere('eleve_nom', 'like', $search);
            });
        }

        // Clones : les agrégats ne doivent pas hériter les uns des autres.
        $resume = [
            'nombre_total' => (clone $query)->count(),
            'nombre_envoyees' => (clone $query)->where('statut', 'envoyee')->count(),
            'nombre_echecs' => (clone $query)->where('statut', 'echec')->count(),
            // Seuls les envois réussis portent un montant réellement relancé.
            'montant_relance' => round((float) (clone $query)
                ->where('statut', 'envoyee')
                ->sum('montant_solde'), 2),
            'derniere_relance' => $this->derniereRelance($query),
        ];

        $perPage = (int) ($validated['per_page'] ?? 25);

        $relances = $query
            ->orderByDesc('envoye_le')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        $relances->through(fn (RelanceEcheance $relance) => $this->serialiser($relance));

        $payload = $relances->toArray();
        $payload['annees'] = $annees;
        $payload['resume'] = $resume;
        $payload['configuration'] = [
            'jours_avant' => max(0, (int) $this->parametreService->get('relances.jours_avant', config('schoolpay.relances.jours_avant', 7))),
            // Cooldown d'au moins un jour pour éviter les envois en rafale.
            'cooldown_jours' => max(1, (int) $this->parametreService->get('relances.cooldown_jours', config('schoolpay.relances.cooldown_jours', 7))),
            'heure' => (string) $this->parametreService->get('relances.heure', config('schoolpay.relances.heure', '08:00')),
        ];

        return response()->json($payload);
    }

    /**
     * Déclenche une campagne de relances.
     *
     * Le périmètre est défini par l'année (obligatoire), puis éventuellement
     * restreint à une école et/ou une classe. Si l'école et la classe sont
     * fournies ensemble, leur cohérence est vérifiée.
     *
     * Le service applique le cooldown et l'unicité par facture : relancer deux
     * fois de suite ne produit donc aucun doublon.
     *
     * Réponse 409 si une campagne est déjà en cours pour cette année : un
     * verrou protège contre les doubles clics et les exécutions concurrentes.
     */
    public function envoyerRelances(Request $request)
    {
        $validated = $request->validate([
            'annee_scolaire_id' => ['required', 'integer', 'exists:annees_scolaires,id'],
            'ecole_id' => ['nullable', 'integer', 'exists:ecoles,id'],
            'classe_id' => ['nullable', 'integer', 'exists:classes,id'],
        ]);

        $this->ensureClasseBelongsToEcole($validated);

        $annee = AnneeScolaire::findOrFail($validated['annee_scolaire_id']);
        $resultat = $this->relanceService->envoyer(
            $annee,
            isset($validated['ecole_id']) ? (int) $validated['ecole_id'] : null,
            isset($validated['classe_id']) ? (int) $validated['classe_id'] : null
        );

        if ($resultat['verrouillee']) {
            return response()->json([
                'message' => 'Une autre campagne de relances est déjà en cours pour cette année. Réessayez dans quelques instants.',
            ], 409);
        }

        // Message accordé au singulier ou au pluriel selon le volume.
        $nombre = (int) $resultat['relances_envoyees'];
        $message = $nombre > 0
            ? $nombre.' '.($nombre > 1 ? 'relances envoyées' : 'relance envoyée').'.'
            : 'Aucune nouvelle relance à envoyer.';

        if ((int) $resultat['echecs'] > 0) {
            $message .= ' '.$resultat['echecs'].' échec(s) journalisé(s).';
        }

        // Notification in-app pour l'administrateur.
        if ($request->user() && ! $resultat['verrouillee']) {
            AppNotification::create([
                'user_id' => $request->user()->id,
                'type' => 'relances_sent',
                'title' => 'Relances envoy�es',
                'message' => $nombre.' '.($nombre > 1 ? 'relances envoy�es' : 'relance envoy�e').'.',
                'data' => ['resultat' => $resultat],
            ]);
        }


        return response()->json([
            'message' => $message,
            'resultat' => $resultat,
        ]);
    }

    /**
     * Vérifie que la classe appartient bien à l'école demandée.
     *
     * Le contrôle n'a lieu que si les deux identifiants sont fournis : une
     * classe seule reste valide (le filtre école est alors absent).
     *
     * @throws ValidationException
     * @param  array<string, mixed>  $validated
     */
    private function ensureClasseBelongsToEcole(array $validated): void
    {
        if (! empty($validated['ecole_id']) && ! empty($validated['classe_id'])
            && ! Classe::whereKey($validated['classe_id'])
                ->where('ecole_id', $validated['ecole_id'])
                ->exists()) {
            throw ValidationException::withMessages([
                'classe_id' => ['La classe sélectionnée n’appartient pas à cette école.'],
            ]);
        }
    }

    /**
     * Date de la dernière relance effectivement envoyée, ou null.
     *
     * Seuls les statuts « envoyee » sont pris en compte : un échec ne doit pas
     * faire croire à un envoi récent.
     */
    private function derniereRelance(Builder $query): ?string
    {
        $date = (clone $query)
            ->where('statut', 'envoyee')
            ->max('envoye_le');

        return $date ? Carbon::parse($date)->toIso8601String() : null;
    }

    /**
     * Représentation d'une relance pour le tableau de l'administration.
     *
     * Les libellés (nom d'année, nom d'élève) sont dénormalisés dans la table
     * des relances : l'historique reste lisible même si l'élève ou l'année
     * est ensuite modifié.
     *
     * @return array<string, mixed>
     */
    private function serialiser(RelanceEcheance $relance): array
    {
        return [
            'id' => $relance->id,
            'facture_id' => $relance->facture_id,
            'facture_reference' => $relance->facture_reference,
            'annee' => $relance->annee_scolaire_id ? [
                'id' => $relance->annee_scolaire_id,
                'nom' => $relance->annee_nom,
            ] : null,
            'annee_nom' => $relance->annee_nom,
            'parent_id' => $relance->parent_id,
            'eleve' => [
                'id' => $relance->eleve_id,
                'nom' => $relance->eleve_nom,
            ],
            'destinataire' => $relance->destinataire,
            'type' => $relance->type,
            'canal' => $relance->canal,
            'statut' => $relance->statut,
            'montant_solde' => round((float) $relance->montant_solde, 2),
            // Détail des échéances relancées, tel qu'enregistré à l'envoi.
            'echeances' => $relance->echeances ?? [],
            'jour' => $relance->jour?->toDateString(),
            'envoye_le' => $relance->envoye_le?->toIso8601String(),
            // Repli sur la date de création pour les tentatives en échec.
            'date_operation' => ($relance->envoye_le ?? $relance->created_at)?->toIso8601String(),
            'erreur' => $relance->erreur,
        ];
    }
}
