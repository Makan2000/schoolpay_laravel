<?php

namespace App\Http\Controllers;

use App\Models\AnneeScolaire;
use App\Models\AppNotification;
use App\Models\Classe;
use App\Models\Eleve;
use App\Models\Facture;
use App\Services\FactureService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Contrôleur de gestion des factures (espace super admin).
 *
 * Actions :
 *  - getFactures     : liste filtrable, avec soldes et statuts calculés ;
 *  - getFacture      : fiche détaillée d'une facture ;
 *  - genererFactures : création en masse pour un périmètre donné ;
 *  - deleteFacture   : suppression, interdite si des paiements existent.
 *
 * Particularité de la liste : les statuts (`impayee`, `partielle`, `payee`)
 * et l'état des échéances dépendent des paiements, pas d'une colonne en base.
 * Le filtrage est donc effectué en mémoire après sérialisation, d'où la
 * pagination manuelle via LengthAwarePaginator.
 */
class SuperAdminFactureController extends Controller
{
    /**
     * @param  FactureService  $factureService  Calcul des soldes et sérialisation.
     */
    public function __construct(private FactureService $factureService) {}

    /**
     * Liste paginée des factures d'une année scolaire.
     *
     * L'année est celle demandée ; à défaut, l'année active, sinon la plus
     * récente. Sans aucune année en base, une réponse paginée vide est
     * renvoyée plutôt qu'une erreur, pour que l'interface reste utilisable.
     *
     * Les filtres `statut` et `echeance` sont appliqués après calcul des
     * soldes : ils ne peuvent pas être traduits en SQL simples.
     */
    public function getFactures(Request $request)
    {
        $validated = $request->validate([
            'annee_scolaire_id' => ['nullable', 'integer', 'exists:annees_scolaires,id'],
            'ecole_id' => ['nullable', 'integer', 'exists:ecoles,id'],
            'classe_id' => ['nullable', 'integer', 'exists:classes,id'],
            'statut' => ['nullable', Rule::in(['impayee', 'partielle', 'payee'])],
            'echeance' => ['nullable', Rule::in(['en_retard', 'proche', 'a_venir', 'sans_echeance', 'soldee'])],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:10', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $this->ensureClasseBelongsToEcole($validated);

        $annees = AnneeScolaire::query()
            ->orderByDesc('date_debut')
            ->orderByDesc('id')
            ->get();

        $annee = null;

        if (! empty($validated['annee_scolaire_id'])) {
            $annee = $annees->firstWhere('id', (int) $validated['annee_scolaire_id']);
        }

        // Repli : année active, sinon la plus récente.
        $annee ??= $annees->firstWhere('active', true) ?? $annees->first();

        if (! $annee) {
            return response()->json($this->emptyResponse($annees));
        }

        $query = Facture::query()
            ->where('annee_scolaire_id', $annee->id)
            ->with([
                'anneeScolaire:id,nom,date_debut,date_fin,active',
                'parent:id,nom,email',
                'eleve:id,nom,prenom',
                'ecole:id,nom',
                'classe:id,nom,ecole_id',
                'lignes',
            ])
            ->orderByDesc('date_emission')
            ->orderByDesc('id');

        if (! empty($validated['ecole_id'])) {
            $query->where('ecole_id', $validated['ecole_id']);
        }

        if (! empty($validated['classe_id'])) {
            $query->where('classe_id', $validated['classe_id']);
        }

        // Recherche sur la référence et sur les libellés des relations.
        if (! empty($validated['search'])) {
            $search = $this->likePattern($validated['search']);

            $query->where(function (Builder $factureQuery) use ($search) {
                $factureQuery->where('reference', 'like', $search)
                    ->orWhereHas('eleve', function (Builder $eleveQuery) use ($search) {
                        $eleveQuery->where('nom', 'like', $search)
                            ->orWhere('prenom', 'like', $search);
                    })
                    ->orWhereHas('parent', function (Builder $parentQuery) use ($search) {
                        $parentQuery->where('nom', 'like', $search)
                            ->orWhere('email', 'like', $search);
                    })
                    ->orWhereHas('ecole', function (Builder $ecoleQuery) use ($search) {
                        $ecoleQuery->where('nom', 'like', $search);
                    })
                    ->orWhereHas('classe', function (Builder $classeQuery) use ($search) {
                        $classeQuery->where('nom', 'like', $search);
                    });
            });
        }

        $factures = $query->get();

        // Un seul calcul agrégé des paiements pour toute la page, indexé par élève.
        $montantsPayes = $this->factureService->montantsPayesPourAnnee(
            $annee,
            $factures->pluck('eleve_id')->unique()
        );

        $serialisees = $factures
            ->map(fn (Facture $facture) => $this->factureService->serialiserFacture(
                $facture,
                (float) $montantsPayes->get($facture->eleve_id, 0)
            ))
            ->values();

        // Filtrage en mémoire : les statuts sont dérivés des montants payés.
        if (! empty($validated['statut'])) {
            $serialisees = $serialisees
                ->filter(fn (array $facture) => $facture['resume']['statut'] === $validated['statut'])
                ->values();
        }

        if (! empty($validated['echeance'])) {
            $serialisees = $serialisees
                ->filter(fn (array $facture) => $facture['resume']['statut_echeance'] === $validated['echeance'])
                ->values();
        }

        $resume = $this->factureService->resumeGlobal($serialisees);
        $perPage = (int) ($validated['per_page'] ?? 25);
        $page = max(1, (int) ($validated['page'] ?? 1));
        $total = $serialisees->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        // Une page hors bornes est ramenée à la dernière disponible.
        $page = min($page, $lastPage);

        // Pagination manuelle sur la collection déjà filtrée.
        $paginator = new LengthAwarePaginator(
            $serialisees->forPage($page, $perPage)->values()->all(),
            $total,
            $perPage,
            $page,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        );

        $payload = $paginator->toArray();
        $payload['annees'] = $annees;
        $payload['annee_selectionnee'] = $annee;
        $payload['resume'] = $resume;

        return response()->json($payload);
    }

    /**
     * Fiche d'une facture avec ses lignes et son solde.
     *
     * Le service recalcule le montant payé, la fiche reste donc exacte même
     * si elle est consultée après un nouveau paiement.
     */
    public function getFacture($id)
    {
        $facture = Facture::query()->findOrFail($id);

        return response()->json(
            $this->factureService->serialiserFacture($facture)
        );
    }

    /**
     * Génère les factures manquantes pour un périmètre.
     *
     * Périmètre : année obligatoire, puis école et/ou classe et/ou élève.
     * Les combinaisons incohérentes (classe hors école, élève hors
     * école/classe) sont refusées avant toute écriture.
     *
     * Le service est idempotent : une facture déjà existante n'est pas
     * dupliquée, d'où le message « Aucune nouvelle facture à générer ».
     */
    public function genererFactures(Request $request)
    {
        $validated = $request->validate([
            'annee_scolaire_id' => ['required', 'integer', 'exists:annees_scolaires,id'],
            'ecole_id' => ['nullable', 'integer', 'exists:ecoles,id'],
            'classe_id' => ['nullable', 'integer', 'exists:classes,id'],
            'eleve_id' => ['nullable', 'integer', 'exists:eleves,id'],
        ]);

        $this->ensureClasseBelongsToEcole($validated);
        $this->ensureEleveMatchesScope($validated);

        $annee = AnneeScolaire::findOrFail($validated['annee_scolaire_id']);
        $resultat = $this->factureService->genererFactures(
            $annee,
            isset($validated['ecole_id']) ? (int) $validated['ecole_id'] : null,
            isset($validated['classe_id']) ? (int) $validated['classe_id'] : null,
            isset($validated['eleve_id']) ? (int) $validated['eleve_id'] : null
        );

        // Notification in-app pour l'administrateur.
        if ($request->user()) {
            AppNotification::create([
                'user_id' => $request->user()->id,
                'type' => 'invoices_generated',
                'title' => 'Factures g�n�r�es',
                'message' => $resultat['factures_creees'].' nouvelle(s) facture(s) g�n�r�e(s).',
                'data' => ['resultat' => $resultat],
            ]);
        }


        return response()->json([
            'message' => $resultat['factures_creees'] > 0
                ? 'Factures générées avec succès.'
                : 'Aucune nouvelle facture à générer.',
            'resultat' => $resultat,
        ]);
    }

    /**
     * Supprime une facture sans encaissement.
     *
     * Le seuil de 0,009 absorbe les erreurs d'arrondi flottant : un montant
     * résiduel de l'ordre du centime est traité comme nul. Les lignes de
     * facture sont supprimées en cascade par la clé étrangère.
     */
    public function deleteFacture($id)
    {
        $facture = Facture::query()->findOrFail($id);
        $montantPaye = $this->factureService->montantPaye($facture);

        if ($montantPaye > 0.009) {
            return response()->json([
                'message' => 'Impossible de supprimer cette facture : des paiements y sont déjà rattachés.',
            ], 409);
        }

        $facture->delete();

        return response()->json(['message' => 'Facture supprimée avec succès.']);
    }

    /**
     * Réponse paginée vide, de structure identique à une réponse réelle.
     *
     * Permet au frontend de traiter le cas « aucune année scolaire » sans
     * branchement spécifique.
     */
    private function emptyResponse($annees)
    {
        return [
            'current_page' => 1,
            'data' => [],
            'first_page_url' => null,
            'from' => null,
            'last_page' => 1,
            'last_page_url' => null,
            'links' => [],
            'next_page_url' => null,
            'path' => request()->url(),
            'per_page' => 25,
            'prev_page_url' => null,
            'to' => null,
            'total' => 0,
            'annees' => $annees,
            'annee_selectionnee' => null,
            'resume' => [
                'nombre_factures' => 0,
                'total_facture' => 0,
                'total_paye' => 0,
                'solde_total' => 0,
                'trop_percu_total' => 0,
                'nombre_impayees' => 0,
                'nombre_partielles' => 0,
                'nombre_payees' => 0,
                'nombre_en_retard' => 0,
            ],
        ];
    }

    /**
     * Vérifie que la classe appartient à l'école, lorsque les deux sont fournies.
     *
     * @throws ValidationException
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
     * Vérifie que l'élève sélectionné entre dans le périmètre demandé.
     *
     * Sans cette vérification, un identifiant d'élève pourrait être combiné à
     * une école ou une classe d'un autre établissement, produisant une
     * facture incohérente.
     *
     * @throws ValidationException
     */
    private function ensureEleveMatchesScope(array $validated): void
    {
        if (empty($validated['eleve_id'])) {
            return;
        }

        $eleve = Eleve::query()->find($validated['eleve_id']);

        // La règle `exists` a déjà validé la présence ; on reste défensif.
        if (! $eleve) {
            return;
        }

        if (! empty($validated['ecole_id']) && (int) $eleve->ecole_id !== (int) $validated['ecole_id']) {
            throw ValidationException::withMessages([
                'eleve_id' => ['L’élève sélectionné n’appartient pas à cette école.'],
            ]);
        }

        if (! empty($validated['classe_id']) && (int) $eleve->classe_id !== (int) $validated['classe_id']) {
            throw ValidationException::withMessages([
                'eleve_id' => ['L’élève sélectionné n’appartient pas à cette classe.'],
            ]);
        }
    }

    /**
     * Construit un motif LIKE en échappant les jokers saisis par l'utilisateur.
     */
    private function likePattern(string $value): string
    {
        return '%'.addcslashes($value, '%_\\').'%';
    }
}
