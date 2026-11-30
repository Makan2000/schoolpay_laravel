<?php

namespace App\Http\Controllers;

use App\Models\AppNotification;
use App\Models\Paiement;
use App\Models\RecuPaiement;
use App\Services\RecuPaiementService;
use Illuminate\Database\Eloquent\Builder;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Contrôleur des reçus de paiement.
 *
 * Il expose trois familles d'actions, systématiquement déclinées en variante
 * « parent » et « super admin » :
 *  - génération (ou récupération) du reçu d'un paiement ;
 *  - consultation et export PDF d'un reçu existant ;
 *  - liste paginée avec recherche et filtres.
 *
 * Plus une action publique : la vérification d'authenticité par code, qui ne
 * révèle aucune donnée personnelle du parent.
 *
 * Principe de cloisonnement : les variantes « parent » ajoutent toujours un
 * filtre sur `paiements.parent_id = Auth::id()`. Un parent ne peut donc ni
 * générer, ni consulter, ni exporter le reçu d'un autre, même en devinant un
 * identifiant ou un code.
 *
 * Les codes de reçu sont normalisés avant toute recherche : l'utilisateur
 * peut saisir un code avec espaces, tirets ou minuscules.
 */
class RecuPaiementController extends Controller
{
    /**
     * @param  RecuPaiementService  $recuPaiementService  Création et hydratation des reçus.
     */
    public function __construct(private RecuPaiementService $recuPaiementService) {}

    /**
     * Génère ou récupère le reçu d'un paiement appartenant au parent connecté.
     *
     * findOrFail après filtrage sur le parent : 404 si le paiement appartient
     * à quelqu'un d'autre.
     */
    public function genererPourParent(int $paiement): JsonResponse
    {
        $paiement = Paiement::query()
            ->where('parent_id', Auth::id())
            ->findOrFail($paiement);

        return $this->generer($paiement);
    }

    /**
     * Génère ou récupère le reçu d'un paiement depuis l'espace administrateur.
     *
     * Aucun filtre sur le parent : l'administrateur agit sur l'ensemble du
     * périmètre, le contrôle d'accès étant assuré par le middleware.
     */
    public function genererPourSuperAdmin(int $paiement): JsonResponse
    {
        return $this->generer(Paiement::query()->findOrFail($paiement));
    }

    /**
     * Vérification publique d'un reçu via son code. Aucune donnée de contact
     * du parent n'est exposée et la validité suit le statut actuel du paiement.
     *
     * La validité n'est donc pas figée à l'émission : si un paiement est
     * ultérieurement annulé ou échoue, le reçu devient automatiquement
     * « non valide » lors de la vérification.
     *
     * Cache-Control no-store : un reçu ne doit jamais être mis en cache par un
     * proxy ou un navigateur partagé.
     */
    public function verifier(string $code): JsonResponse
    {
        $code = RecuPaiement::normaliserCode($code);

        // Chargement partiel : seul le statut du paiement est nécessaire.
        $recu = RecuPaiement::query()
            ->where('code', $code)
            ->with('paiement:id,statut')
            ->first();

        if (! $recu) {
            return response()->json([
                'message' => 'Aucun reçu ne correspond à ce code.',
            ], 404);
        }

        // Le reçu n'est valide que si le paiement associé l'est encore.
        $valide = $recu->paiement?->statut === 'valide';

        return response()->json([
            'valide' => $valide,
            'message' => $valide
                ? 'Reçu authentique : le paiement est validé.'
                : 'Ce reçu n’est plus valide : le paiement associé n’est pas validé.',
            // $prive = false : ni le nom du parent ni les données de contact.
            'recu' => $this->payload($recu, false),
        ])->header('Cache-Control', 'no-store, private');
    }

    /**
     * Liste paginée des reçus du parent connecté.
     */
    public function indexPourParent(Request $request): JsonResponse
    {
        $validated = $this->validateListe($request, false);

        $query = $this->recusQuery()
            ->where('paiements.parent_id', Auth::id());

        return $this->liste($query, $validated);
    }

    /**
     * Liste paginée de tous les reçus pour l'administration.
     *
     * Le filtre par école est facultatif : sans lui, la liste couvre
     * l'ensemble des établissements.
     */
    public function indexPourSuperAdmin(Request $request): JsonResponse
    {
        $validated = $this->validateListe($request, true);

        $query = $this->recusQuery();

        if (! empty($validated['ecole_id'])) {
            $query->where('paiements.ecole_id', $validated['ecole_id']);
        }

        return $this->liste($query, $validated);
    }

    /**
     * Fiche d'un reçu appartenant au parent connecté.
     */
    public function showPourParent(string $code): JsonResponse
    {
        $recu = $this->recusQuery()
            ->where('paiements.parent_id', Auth::id())
            ->where('recus_paiements.code', RecuPaiement::normaliserCode($code))
            ->first();

        return $this->show($recu);
    }

    /**
     * Fiche d'un reçu consultable par l'administration.
     */
    public function showPourSuperAdmin(string $code): JsonResponse
    {
        $recu = $this->recusQuery()
            ->where('recus_paiements.code', RecuPaiement::normaliserCode($code))
            ->first();

        return $this->show($recu);
    }

    /**
     * Valide les paramètres communs de liste.
     *
     * Les bornes de pagination (10 à 100, 25 par défaut) protègent la base
     * contre une demande à `per_page=100000`. Le filtre `ecole_id` n'est
     * ajouté aux règles que pour l'administration, afin qu'un parent ne
     * puisse pas sonder les reçus d'une autre école.
     *
     * La cohérence de la plage de dates est vérifiée ici plutôt que par une
     * règle `after_or_equal`, pour produire un message en français.
     *
     * @return array<string, mixed>
     */
    private function validateListe(Request $request, bool $admin): array
    {
        $rules = [
            'search' => ['nullable', 'string', 'max:100'],
            'statut' => ['nullable', Rule::in(['en_attente', 'valide', 'echoue'])],
            'date_debut' => ['nullable', 'date_format:Y-m-d'],
            'date_fin' => ['nullable', 'date_format:Y-m-d'],
            'per_page' => ['nullable', 'integer', 'min:10', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];

        if ($admin) {
            $rules['ecole_id'] = ['nullable', 'integer', 'exists:ecoles,id'];
        }

        $validated = $request->validate($rules);

        if (! empty($validated['date_debut']) && ! empty($validated['date_fin'])
            && $validated['date_fin'] < $validated['date_debut']) {
            throw ValidationException::withMessages([
                'date_fin' => ['La date de fin doit être postérieure ou égale à la date de début.'],
            ]);
        }

        return $validated;
    }

    /**
     * Exporte un reçu au format PDF pour le parent connecté.
     */
    public function exporterPdfPourParent(string $code): Response
    {
        $recu = $this->recusQuery()
            ->where('paiements.parent_id', Auth::id())
            ->where('recus_paiements.code', RecuPaiement::normaliserCode($code))
            ->firstOrFail();

        return $this->exporterPdf($recu);
    }

    /**
     * Exporte un reçu au format PDF pour l'administration.
     */
    public function exporterPdfPourSuperAdmin(string $code): Response
    {
        $recu = $this->recusQuery()
            ->where('recus_paiements.code', RecuPaiement::normaliserCode($code))
            ->firstOrFail();

        return $this->exporterPdf($recu);
    }

    /**
     * Rend la vue `recus.pdf` et la renvoie en téléchargement.
     *
     * Le nom du fichier reprend le code du reçu, ce qui facilite le classement
     * côté parent. L'indicateur de validité est transmis à la vue pour y
     * apposer une mention en cas de paiement non validé.
     */
    private function exporterPdf(RecuPaiement $recu): Response
    {
        $valide = $recu->paiement?->statut === 'valide';

        return Pdf::loadView('recus.pdf', [
            'recu' => $recu,
            'valide' => $valide,
        ])->download('recu-'.$recu->code.'.pdf');
    }

    /**
     * Réponse commune aux deux actions « show ».
     *
     * Un reçu absent et un reçu appartenant à un autre parent produisent la
     * même réponse 404 : l'existence d'un code n'est pas divulguée.
     */
    private function show(?RecuPaiement $recu): JsonResponse
    {
        if (! $recu) {
            return response()->json([
                'message' => 'Aucun reçu ne correspond à ce code.',
            ], 404);
        }

        $valide = $recu->paiement?->statut === 'valide';

        return response()->json([
            'valide' => $valide,
            'message' => $valide
                ? 'Reçu authentique : le paiement est validé.'
                : 'Ce reçu n’est plus valide : le paiement associé n’est pas validé.',
            // $prive = true : le nom du parent est inclus.
            'recu' => $this->payload($recu, true),
        ])->header('Cache-Control', 'no-store, private');
    }

    /**
     * Base de requête commune aux listes et aux fiches.
     *
     * La jointure sur `paiements` permet de filtrer sur le parent, l'école ou
     * le statut du paiement, informations absentes de la table des reçus.
     * `select('recus_paiements.*')` évite que les colonnes du paiement
     * n'écrasent celles du reçu dans l'hydratation du modèle.
     */
    private function recusQuery(): Builder
    {
        return RecuPaiement::query()
            ->join('paiements', 'paiements.id', '=', 'recus_paiements.paiement_id')
            ->select('recus_paiements.*')
            ->with('paiement:id,statut');
    }

    /**
     * Applique les filtres, calcule la synthèse et paginer.
     *
     * La recherche libre porte sur le code, la référence de transaction et
     * les libellés dénormalisés (parent, élève, école, classe), ce qui évite
     * des jointures supplémentaires. Les caractères `%` et `_` saisis par
     * l'utilisateur sont échappés pour ne pas élargir le motif LIKE.
     * Une seconde variante du code normalisé est testée, afin qu'une saisie
     * « REC-2026-001 » retrouve un code stocké « REC2026001 ».
     *
     * La synthèse est calculée sur une copie de la requête avant pagination,
     * pour porter sur l'ensemble des résultats filtrés et non sur la page.
     *
     * @param  array<string, mixed>  $filters
     */
    private function liste(Builder $query, array $filters): JsonResponse
    {
        $search = trim((string) ($filters['search'] ?? ''));

        if ($search !== '') {
            // addcslashes protège les jokers SQL présents dans la saisie.
            $pattern = '%'.addcslashes($search, '%_\\').'%';
            $normalized = RecuPaiement::normaliserCode($search);

            $query->where(function (Builder $recuQuery) use ($pattern, $normalized) {
                $recuQuery->where('recus_paiements.code', 'like', $pattern)
                    ->orWhere('recus_paiements.reference_transaction', 'like', $pattern)
                    ->orWhere('recus_paiements.parent_nom', 'like', $pattern)
                    ->orWhere('recus_paiements.eleve_nom', 'like', $pattern)
                    ->orWhere('recus_paiements.ecole_nom', 'like', $pattern)
                    ->orWhere('recus_paiements.classe_nom', 'like', $pattern);

                if ($normalized !== '') {
                    $recuQuery->orWhere('recus_paiements.code', 'like', '%'.$normalized.'%');
                }
            });
        }

        // Le statut filtré est celui du paiement, seule source de vérité.
        if (! empty($filters['statut'])) {
            $query->where('paiements.statut', $filters['statut']);
        }

        // Filtres sur la date d'émission du reçu, pas sur la date de paiement.
        if (! empty($filters['date_debut'])) {
            $query->whereDate('recus_paiements.emis_le', '>=', $filters['date_debut']);
        }

        if (! empty($filters['date_fin'])) {
            $query->whereDate('recus_paiements.emis_le', '<=', $filters['date_fin']);
        }

        // Clone : la synthèse ne doit pas subir la pagination ni les tris.
        $summary = $this->summary(clone $query);

        $paginator = $query
            ->orderByDesc('recus_paiements.emis_le')
            ->orderByDesc('recus_paiements.id')
            ->paginate((int) ($filters['per_page'] ?? 25))
            ->withQueryString();

        // Résumé allégé par ligne, plutôt que le modèle complet.
        $paginator->through(fn (RecuPaiement $recu) => $this->resume($recu));

        $payload = $paginator->toArray();
        $payload['summary'] = $summary;

        return response()->json($payload);
    }

    /**
     * Synthèse des reçus filtrés.
     *
     * Chaque agrégat part d'un clone : les requêtes de comptage ne doivent pas
     * s'accumuler les unes aux autres.
     *
     * @return array<string, int|float>
     */
    private function summary(Builder $query): array
    {
        return [
            'total' => (clone $query)->count(),
            'montant_total' => (float) (clone $query)->sum('recus_paiements.montant'),
            'valides' => (clone $query)->where('paiements.statut', 'valide')->count(),
            'en_attente' => (clone $query)->where('paiements.statut', 'en_attente')->count(),
            'echoues' => (clone $query)->where('paiements.statut', 'echoue')->count(),
        ];
    }

    /**
     * Représentation d'un reçu dans une liste : colonnes utiles au tableau,
     * sans les champs lourds ni le détail du paiement.
     *
     * @return array<string, mixed>
     */
    private function resume(RecuPaiement $recu): array
    {
        return [
            'id' => $recu->id,
            'code' => $recu->code,
            'code_formate' => $recu->codeFormate(),
            'reference_transaction' => $recu->reference_transaction,
            'parent_nom' => $recu->parent_nom,
            'eleve_nom' => $recu->eleve_nom,
            'ecole_nom' => $recu->ecole_nom,
            'classe_nom' => $recu->classe_nom,
            'annee_scolaire' => $recu->annee_scolaire,
            'montant' => (float) $recu->montant,
            'mode_paiement' => $recu->mode_paiement,
            'date_paiement' => $recu->date_paiement?->toIso8601String(),
            'emis_le' => $recu->emis_le?->toIso8601String(),
            // Un reçu orphelin (paiement supprimé) est signalé « inconnu ».
            'statut_paiement' => $recu->paiement?->statut ?? 'inconnu',
        ];
    }

    /**
     * Génération idempotente du reçu.
     *
     * Règles :
     *  - un reçu neuf n'est créé que pour un paiement validé ; un reçu déjà
     *    existant reste consultable même si le paiement a changé de statut ;
     *  - le service renvoie le reçu existant le cas échéant, d'où le code 200
     *    au lieu de 201 ;
     *  - une notification est créée uniquement lors de la première génération,
     *    pour ne pas spammer le parent à chaque consultation.
     */
    private function generer(Paiement $paiement): JsonResponse
    {
        $existant = RecuPaiement::query()
            ->where('paiement_id', $paiement->getKey())
            ->exists();

        if (! $existant && $paiement->statut !== 'valide') {
            return response()->json([
                'message' => 'Un reçu ne peut être généré que pour un paiement validé.',
            ], 409);
        }

        $recu = $this->recuPaiementService->generer($paiement);
        $recent = $recu->wasRecentlyCreated;

        if ($recent && $paiement->parent_id) {
            AppNotification::create([
                'user_id' => $paiement->parent_id,
                'type' => 'receipt',
                'title' => 'Reçu disponible',
                'message' => 'Le reçu de votre paiement est disponible.',
                'data' => ['code' => $recu->code],
            ]);
        }

        return response()->json([
            'message' => $recent ? 'Reçu généré avec succès.' : 'Reçu déjà généré.',
            'valide' => $recu->paiement?->statut === 'valide',
            'recu' => $this->payload($recu, true),
        ], $recent ? 201 : 200);
    }

    /**
     * Construit la fiche détaillée d'un reçu.
     *
     * @param  bool  $prive  true pour inclure le nom du parent (espaces privés) ;
     *                       false pour la vérification publique.
     * @return array<string, mixed>
     */
    private function payload(RecuPaiement $recu, bool $prive): array
    {
        // La relation peut déjà être chargée par recusQuery().
        $recu->loadMissing('paiement:id,statut');

        $payload = [
            'code' => $recu->code,
            'code_formate' => $recu->codeFormate(),
            'reference_transaction' => $recu->reference_transaction,
            'eleve_nom' => $recu->eleve_nom,
            'ecole_nom' => $recu->ecole_nom,
            'classe_nom' => $recu->classe_nom,
            'annee_scolaire' => $recu->annee_scolaire,
            'montant' => (float) $recu->montant,
            'mode_paiement' => $recu->mode_paiement,
            'date_paiement' => $recu->date_paiement?->toIso8601String(),
            'emis_le' => $recu->emis_le?->toIso8601String(),
            'statut_paiement' => $recu->paiement?->statut ?? 'inconnu',
        ];

        if ($prive) {
            $payload['parent_nom'] = $recu->parent_nom;
        }

        return $payload;
    }
}
