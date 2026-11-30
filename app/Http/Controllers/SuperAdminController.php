<?php

namespace App\Http\Controllers;

use App\Models\AnneeScolaire;
use App\Models\AppNotification;
use App\Models\Classe;
use App\Models\Ecole;
use App\Models\Eleve;
use App\Models\Facture;
use App\Models\FraisScolaire;
use App\Models\Paiement;
use App\Models\User;
use App\Services\DashboardCacheService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Contrôleur principal de l'administration.
 *
 * Il regroupe le tableau de bord et la gestion des référentiels de base :
 * écoles, classes, utilisateurs, élèves et paiements. Les objets financiers
 * plus spécialisés (années, barèmes, factures, relances, audit, reçus) sont
 * traités par des contrôleurs dédiés.
 *
 * Conventions communes à toutes les listes :
 *  - paramètre `all` (ou absence de `per_page`) : renvoie la collection
 *    complète, sans pagination, pour alimenter les listes déroulantes ;
 *  - paramètre `per_page` borné entre 10 et 100 ;
 *  - recherche libre via LIKE, avec échappement des jokers saisis.
 *
 * Conventions communes aux suppressions : un objet encore référencé n'est
 * jamais supprimé, la réponse 409 expliquant le motif précis.
 */
class SuperAdminController extends Controller
{
    /**
     * @param  DashboardCacheService  $cache  Cache des indicateurs et des listes de référence.
     */
    public function __construct(private DashboardCacheService $cache) {}

    // Dashboard

    /**
     * Indicateurs globaux de la plateforme.
     *
     * Le montant total ne somme que les paiements validés : les paiements en
     * attente ou échoués ne représentent pas une recette réelle.
     *
     * La réponse inclut aussi les cinq derniers paiements, les cinq dernières
     * écoles et l'évolution des recettes sur six mois (mois courant inclus).
     *
     * Le calcul complet (une vingtaine de requêtes) est mis en cache 60 s :
     * le tableau de bord est rechargé souvent mais ses chiffres n'ont pas
     * besoin d'être exacts à la seconde. Toute écriture sur une donnée
     * concernée invalide immédiatement ce cache (AppServiceProvider).
     */
    public function dashboard()
    {
        $payload = $this->cache->stats(fn () => [
            'total_ecoles' => Ecole::count(),
            'total_classes' => Classe::count(),
            'total_eleves' => Eleve::count(),
            'total_parents' => User::where('role', 'parent')->count(),
            'total_paiements' => Paiement::count(),
            'montant_total' => Paiement::where('statut', 'valide')->sum('montant'),
            'total_annees_scolaires' => AnneeScolaire::count(),
            'total_frais_scolaires' => FraisScolaire::count(),
            'total_factures' => Facture::count(),
            'annee_scolaire_active' => AnneeScolaire::query()
                ->where('active', true)
                ->first(['id', 'nom', 'date_debut', 'date_fin'])?->toArray(),
            'recent_paiements' => Paiement::with(['parent', 'eleve', 'ecole'])
                ->latest()
                ->take(5)
                ->get()
                ->toArray(),
            'recent_ecoles' => Ecole::latest()->take(5)->get()->toArray(),
            'stats_par_mois' => $this->getMonthlyStats(),
        ]);

        return response()->json($payload);
    }

    /**
     * Recettes validées des six derniers mois, du plus ancien au mois courant.
     *
     * Une agrégation par mois est faite en PHP (une requête par mois) : le
     * volume reste faible et cela évite du SQL dépendant du SGBD.
     *
     * @return array<int, array{mois: string, montant: int|float|string}>
     */
    private function getMonthlyStats()
    {
        $stats = [];
        for ($i = 5; $i >= 0; $i--) {
            $month = now()->subMonths($i);
            $stats[] = [
                'mois' => $month->format('M Y'),
                'montant' => Paiement::where('statut', 'valide')
                    ->whereYear('created_at', $month->year)
                    ->whereMonth('created_at', $month->month)
                    ->sum('montant'),
            ];
        }

        return $stats;
    }

    // Gestion des écoles

    /**
     * Liste des écoles avec le nombre de classes.
     *
     * Le code d'invitation est masqué par défaut dans le modèle (il sert de
     * secret d'accès) ; il est explicitement rendu visible ici, puisque cette
     * route est réservée à l'administration. C'est le seul endroit où il est
     * exposé en liste.
     */
    public function getEcoles(Request $request)
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'all' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:10', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = Ecole::query()
            ->withCount('classes')
            ->orderBy('nom')
            ->orderBy('id');

        if (! empty($validated['search'])) {
            $search = $this->likePattern($validated['search']);

            $query->where(function (Builder $ecoleQuery) use ($search) {
                $ecoleQuery->where('nom', 'like', $search)
                    ->orWhere('email', 'like', $search)
                    ->orWhere('telephone', 'like', $search)
                    ->orWhere('adresse', 'like', $search)
                    ->orWhere('code_invitation', 'like', $search);
            });
        }

        // Mode complet : le code reste visible sur chaque école.
        // La liste est mise en cache car elle alimente les menus déroulants et
        // ne change qu'à la création/modification d'une école. Une recherche
        // reste exécutée en direct.
        if ($request->boolean('all') || empty($validated['per_page'])) {
            $fetch = fn () => $query->get()->makeVisible('code_invitation')->toArray();

            return response()->json(
                empty($validated['search'])
                    ? $this->cache->ecolesOptions($fetch)
                    : $fetch()
            );
        }

        $paginator = $query->paginate((int) $validated['per_page'])->withQueryString();
        $paginator->through(fn (Ecole $ecole) => $ecole->makeVisible('code_invitation'));

        return response()->json($paginator);
    }

    /**
     * Crée une école.
     *
     * Le code d'invitation n'est pas fourni par le client : il est généré par
     * le modèle et renvoyé une fois, pour transmission aux familles.
     */
    public function storeEcole(Request $request)
    {
        $validated = $request->validate([
            'nom' => 'required|string|max:255',
            'email' => 'required|email|unique:ecoles',
            'telephone' => 'nullable|string|max:20',
            'adresse' => 'nullable|string',
        ]);

        $ecole = Ecole::create($validated);

        if ($request->user()) {
            AppNotification::create([
                'user_id' => $request->user()->id,
                'type' => 'ecole_created',
                'title' => 'École créée',
                'message' => 'L\'école « '.$ecole->nom.' » a été créée.',
                'data' => ['ecole_id' => $ecole->id],
            ]);
        }

        return response()->json($ecole->makeVisible('code_invitation'), 201);
    }

    /**
     * Met à jour une école.
     *
     * L'unicité de l'email ignore l'école courante, sinon l'enregistrement
     * sans changement d'adresse serait refusé.
     */
    public function updateEcole(Request $request, $id)
    {
        $ecole = Ecole::findOrFail($id);

        $validated = $request->validate([
            'nom' => 'required|string|max:255',
            'email' => ['required', 'email', Rule::unique('ecoles')->ignore($id)],
            'telephone' => 'nullable|string|max:20',
            'adresse' => ['nullable', 'string'],
        ]);

        $ecole->update($validated);

        return response()->json($ecole->makeVisible('code_invitation'));
    }

    /**
     * Génère un nouveau code d'invitation pour une école.
     *
     * L'ancien code cesse immédiatement de fonctionner : c'est le mécanisme
     * de révocation à utiliser si un code a circulé hors du cercle prévu.
     */
    public function regenerateEcoleCode($id)
    {
        $ecole = Ecole::findOrFail($id);
        $ecole->regenerateCodeInvitation();

        return response()->json([
            'message' => 'Code d’invitation régénéré avec succès. L’ancien code ne fonctionne plus.',
            'code_invitation' => $ecole->code_invitation,
        ]);
    }

    /**
     * Supprime une école dépourvue de toute dépendance.
     *
     * Le contrôle est volontairement large (classes, élèves, paiements,
     * frais, factures) : supprimer une école utilisée casserait l'historique
     * financier des familles.
     */
    public function deleteEcole($id)
    {
        $ecole = Ecole::findOrFail($id);

        if ($ecole->classes()->exists()
            || $ecole->eleves()->exists()
            || $ecole->paiements()->exists()
            || $ecole->fraisScolaires()->exists()
            || $ecole->factures()->exists()) {
            return response()->json([
                'message' => 'Impossible de supprimer cette école : des classes, des élèves, des frais, des factures ou des paiements y sont associés.',
            ], 409);
        }

        $ecole->delete();

        return response()->json(['message' => 'École supprimée avec succès']);
    }

    // Gestion des classes

    /**
     * Liste des classes, avec leur école et leur effectif.
     *
     * La recherche porte sur le nom de la classe mais aussi sur le nom ou
     * l'email de l'école, ce qui permet de retrouver « CM2 » sans connaître
     * l'établissement.
     */
    public function getClasses(Request $request)
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'ecole_id' => ['nullable', 'integer', 'exists:ecoles,id'],
            'all' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:10', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = Classe::query()
            ->with('ecole')
            ->withCount('eleves')
            ->orderBy('nom')
            ->orderBy('id');

        if (! empty($validated['search'])) {
            $search = $this->likePattern($validated['search']);

            $query->where(function (Builder $classeQuery) use ($search) {
                $classeQuery->where('nom', 'like', $search)
                    ->orWhereHas('ecole', function (Builder $ecoleQuery) use ($search) {
                        $ecoleQuery->where('nom', 'like', $search)
                            ->orWhere('email', 'like', $search);
                    });
            });
        }

        if (! empty($validated['ecole_id'])) {
            $query->where('ecole_id', $validated['ecole_id']);
        }

        if ($request->boolean('all') || empty($validated['per_page'])) {
            // Même logique que les écoles : cache uniquement la liste nue,
            // sans recherche ni filtre par école.
            $fetch = fn () => $query->get()->toArray();

            return response()->json(
                empty($validated['search']) && empty($validated['ecole_id'])
                    ? $this->cache->classesOptions($fetch)
                    : $fetch()
            );
        }

        return response()->json(
            $query->paginate((int) $validated['per_page'])->withQueryString()
        );
    }

    /**
     * Crée une classe rattachée à une école existante.
     */
    public function storeClasse(Request $request)
    {
        $validated = $request->validate([
            'nom' => 'required|string|max:255',
            'ecole_id' => 'required|exists:ecoles,id',
        ]);

        $classe = Classe::create($validated);

        if ($request->user()) {
            AppNotification::create([
                'user_id' => $request->user()->id,
                'type' => 'classe_created',
                'title' => 'Classe créée',
                'message' => 'La classe « '.$classe->nom.' » a été créée.',
                'data' => ['classe_id' => $classe->id, 'ecole_id' => $classe->ecole_id],
            ]);
        }

        return response()->json($classe, 201);
    }

    /**
     * Met à jour une classe.
     *
     * Un changement d'école est refusé dès qu'un élève, un paiement, un
     * barème ou une facture y est associé : le déplacement rendrait toutes
     * ces données incohérentes. Un simple renommage reste possible.
     */
    public function updateClasse(Request $request, $id)
    {
        $classe = Classe::findOrFail($id);

        $validated = $request->validate([
            'nom' => 'required|string|max:255',
            'ecole_id' => 'required|exists:ecoles,id',
        ]);

        if ((int) $classe->ecole_id !== (int) $validated['ecole_id']
            && ($classe->eleves()->exists()
                || $classe->paiements()->exists()
                || $classe->fraisScolaires()->exists()
                || $classe->factures()->exists())) {
            return response()->json([
                'message' => 'Impossible de déplacer cette classe : des élèves, des frais, des factures ou des paiements y sont associés.',
            ], 409);
        }

        $classe->update($validated);

        return response()->json($classe);
    }

    /**
     * Supprime une classe sans dépendance.
     */
    public function deleteClasse($id)
    {
        $classe = Classe::findOrFail($id);

        if ($classe->eleves()->exists()
            || $classe->paiements()->exists()
            || $classe->fraisScolaires()->exists()
            || $classe->factures()->exists()) {
            return response()->json([
                'message' => 'Impossible de supprimer cette classe : des élèves, des frais, des factures ou des paiements y sont associés.',
            ], 409);
        }

        $classe->delete();

        return response()->json(['message' => 'Classe supprimée avec succès']);
    }

    // Gestion des utilisateurs

    /**
     * Liste des utilisateurs, avec le nombre d'élèves rattachés.
     *
     * Filtre par rôle (superadmin ou parent) et recherche sur nom, email ou
     * téléphone.
     */
    public function getUsers(Request $request)
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', Rule::in(['superadmin', 'parent'])],
            'all' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:10', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = User::query()
            ->withCount('eleves')
            ->orderBy('nom')
            ->orderBy('id');

        if (! empty($validated['search'])) {
            $search = $this->likePattern($validated['search']);

            $query->where(function (Builder $userQuery) use ($search) {
                $userQuery->where('nom', 'like', $search)
                    ->orWhere('email', 'like', $search)
                    ->orWhere('telephone', 'like', $search);
            });
        }

        if (! empty($validated['role'])) {
            $query->where('role', $validated['role']);
        }

        if ($request->boolean('all') || empty($validated['per_page'])) {
            return response()->json($query->get());
        }

        return response()->json(
            $query->paginate((int) $validated['per_page'])->withQueryString()
        );
    }

    /**
     * Crée un utilisateur.
     *
     * Politique de mot de passe renforcée (12 caractères, mixte, chiffres et
     * symboles) : elle s'applique à tous les comptes créés par un
     * administrateur, y compris les parents.
     *
     * Le téléphone est normalisé au format E.164 s'il est fourni. Un parent
     * reçoit un email de vérification ; un échec d'envoi est journalisé mais
     * n'empêche pas la création.
     */
    public function storeUser(Request $request)
    {
        $validated = $request->validate([
            'nom' => 'required|string|max:255',
            'email' => 'required|email|unique:users',
            'password' => [
                'required',
                'string',
                'max:255',
                Password::min(12)->letters()->mixedCase()->numbers()->symbols(),
            ],
            'role' => 'required|in:superadmin,parent',
            'telephone' => 'nullable|string|max:20',
        ]);

        $telephoneService = app(\App\Services\TelephoneService::class);

        $user = User::create([
            'nom' => $validated['nom'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => $validated['role'],
            'telephone' => ($validated['telephone'] ?? null) !== null
                ? $telephoneService->normaliser($validated['telephone'])
                : null,
        ]);

        if ($user->role === 'parent') {
            try {
                $user->sendEmailVerificationNotification();
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        AppNotification::create([
            'user_id' => $user->id,
            'type' => 'account_created',
            'title' => 'Compte créé',
            'message' => 'Votre compte SchoolPay a été créé. Bienvenue !',
            'data' => ['role' => $user->role],
        ]);

        if ($request->user() && $request->user()->id !== $user->id) {
            AppNotification::create([
                'user_id' => $request->user()->id,
                'type' => 'user_created',
                'title' => 'Utilisateur créé',
                'message' => 'Le compte de « '.$user->nom.' » a été créé.',
                'data' => ['user_id' => $user->id, 'role' => $user->role],
            ]);
        }

        return response()->json($user, 201);
    }

    /**
     * Met à jour un utilisateur.
     *
     * Garde-fous sur les rôles :
     *  - un administrateur ne peut pas retirer son propre rôle ;
     *  - le dernier super administrateur ne peut pas être rétrogradé, sinon
     *    l'application resterait sans personne habilitée.
     *
     * Sécurité des sessions : un changement de mot de passe ou de rôle
     * révoque les tokens, sauf celui de la requête courante (pour ne pas
     * déconnecter l'administrateur qui effectue l'action).
     *
     * Un email ou un téléphone modifié doit être vérifié à nouveau ; les OTP
     * en cours sont invalidés.
     */
    public function updateUser(Request $request, $id)
    {
        $user = User::findOrFail($id);

        $validated = $request->validate([
            'nom' => 'required|string|max:255',
            'email' => ['required', 'email', Rule::unique('users')->ignore($id)],
            'password' => [
                'nullable',
                'string',
                'max:255',
                Password::min(12)->letters()->mixedCase()->numbers()->symbols(),
            ],
            'role' => 'required|in:superadmin,parent',
            'telephone' => ['nullable', 'string', 'max:20'],
        ]);

        $currentUser = $request->user();
        $wasSuperadmin = $user->role === 'superadmin';
        $willBeSuperadmin = $validated['role'] === 'superadmin';
        $revokeTokens = false;

        if ($wasSuperadmin && ! $willBeSuperadmin) {
            // Auto-rétrogradation interdite : évite de perdre l'accès par erreur.
            if ($currentUser && $user->is($currentUser)) {
                return response()->json([
                    'message' => 'Vous ne pouvez pas retirer votre propre rôle de super administrateur.',
                ], 403);
            }

            if (User::where('role', 'superadmin')->count() <= 1) {
                return response()->json([
                    'message' => 'Impossible de retirer le dernier super administrateur.',
                ], 403);
            }
        }

        if (! empty($validated['password'])) {
            $validated['password'] = Hash::make($validated['password']);
            $revokeTokens = true;
        } else {
            // Champ vide ou absent : le mot de passe actuel est conservé.
            unset($validated['password']);
        }

        if ($wasSuperadmin !== $willBeSuperadmin) {
            $revokeTokens = true;
        }

        $telephoneService = app(\App\Services\TelephoneService::class);

        if (array_key_exists('telephone', $validated) && $validated['telephone'] !== null) {
            $validated['telephone'] = $telephoneService->normaliser($validated['telephone']);
        }

        // Détection avant fill : les valeurs d'origine sont encore disponibles.
        $emailChanged = $user->email !== $validated['email'];
        $telephoneChanged = array_key_exists('telephone', $validated)
            && (string) $user->telephone !== (string) ($validated['telephone'] ?? '');

        $user->fill($validated);

        if ($emailChanged) {
            // Toute nouvelle adresse doit être confirmée, quel que soit le rôle.
            $user->email_verified_at = null;
        }

        if ($telephoneChanged) {
            // La modification d'un numéro par un administrateur impose une nouvelle vérification.
            $user->telephone_verified_at = null;
            $user->otpTelephones()
                ->whereNull('consomme_le')
                ->update(['consomme_le' => now()]);
        }

        $user->save();

        if ($emailChanged) {
            try {
                $user->sendEmailVerificationNotification();
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        if ($revokeTokens) {
            $currentToken = $currentUser?->currentAccessToken();
            $currentTokenId = $currentToken instanceof \Laravel\Sanctum\PersonalAccessToken
                ? $currentToken->getKey()
                : null;

            if ($currentTokenId !== null) {
                // Conserver la session courante, invalider les autres appareils.
                $user->tokens()->whereKeyNot($currentTokenId)->delete();
            } else {
                $user->tokens()->delete();
            }
        }

        return response()->json($user);
    }

    /**
     * Supprime un utilisateur.
     *
     * Deux refus : les comptes administrateurs ne sont jamais supprimables par
     * cette route, et un parent rattaché à des élèves, factures ou paiements
     * doit être conservé pour préserver l'historique.
     */
    public function deleteUser($id)
    {
        $user = User::findOrFail($id);

        if ($user->role === 'superadmin') {
            return response()->json(['message' => 'Impossible de supprimer un administrateur'], 403);
        }

        if ($user->eleves()->exists() || $user->paiements()->exists() || $user->factures()->exists()) {
            return response()->json([
                'message' => 'Impossible de supprimer cet utilisateur : des élèves, des factures ou des paiements y sont associés.',
            ], 409);
        }

        $user->delete();

        return response()->json(['message' => 'Utilisateur supprimé avec succès']);
    }

    // Gestion des élèves

    /**
     * Liste paginée des élèves.
     *
     * Filtres : école, classe, parent, recherche libre (élève, parent, école,
     * classe). Les champs de contact du parent sont limités à l'essentiel.
     * École et classe fournies ensemble doivent être cohérentes.
     */
    public function getEleves(Request $request)
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'ecole_id' => ['nullable', 'integer', 'exists:ecoles,id'],
            'classe_id' => ['nullable', 'integer', 'exists:classes,id'],
            'parent_id' => ['nullable', 'integer', 'exists:users,id'],
            'per_page' => ['nullable', 'integer', 'min:10', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        if (! empty($validated['ecole_id']) && ! empty($validated['classe_id'])
            && ! Classe::whereKey($validated['classe_id'])
                ->where('ecole_id', $validated['ecole_id'])
                ->exists()) {
            throw ValidationException::withMessages([
                'classe_id' => ['La classe sélectionnée n’appartient pas à cette école.'],
            ]);
        }

        $query = Eleve::query()
            ->with([
                'parent:id,nom,email,telephone',
                'ecole:id,nom',
                'classe:id,nom,ecole_id',
            ])
            ->withCount(['paiements', 'factures'])
            ->orderBy('nom')
            ->orderBy('prenom');

        if (! empty($validated['search'])) {
            $search = '%'.addcslashes($validated['search'], '%_\\').'%';

            $query->where(function (Builder $eleveQuery) use ($search) {
                $eleveQuery->where('nom', 'like', $search)
                    ->orWhere('prenom', 'like', $search)
                    ->orWhereHas('parent', function (Builder $parentQuery) use ($search) {
                        $parentQuery->where('nom', 'like', $search)
                            ->orWhere('email', 'like', $search)
                            ->orWhere('telephone', 'like', $search);
                    })
                    ->orWhereHas('ecole', function (Builder $ecoleQuery) use ($search) {
                        $ecoleQuery->where('nom', 'like', $search);
                    })
                    ->orWhereHas('classe', function (Builder $classeQuery) use ($search) {
                        $classeQuery->where('nom', 'like', $search);
                    });
            });
        }

        if (! empty($validated['ecole_id'])) {
            $query->where('ecole_id', $validated['ecole_id']);
        }

        if (! empty($validated['classe_id'])) {
            $query->where('classe_id', $validated['classe_id']);
        }

        if (! empty($validated['parent_id'])) {
            $query->where('parent_id', $validated['parent_id']);
        }

        $perPage = (int) ($validated['per_page'] ?? 25);

        return response()->json($query->paginate($perPage)->withQueryString());
    }

    /**
     * Liste allégée des parents, destinée aux listes déroulantes.
     *
     * Aucune pagination : la sélection d'un parent exige de pouvoir le
     * retrouver dans une liste complète.
     */
    public function getParents()
    {
        $parents = $this->cache->parentsOptions(
            fn () => User::where('role', 'parent')
                ->select('id', 'nom', 'email', 'telephone')
                ->orderBy('nom')
                ->get()
                ->toArray()
        );

        return response()->json($parents);
    }

    /**
     * Référentiels des formulaires en une seule requête.
     *
     * Le tableau de bord a besoin des trois listes (écoles, classes, parents)
     * pour ses menus déroulants. Les regrouper évite trois allers-retours HTTP
     * au chargement, chacun facturé plein tarif par le serveur PHP.
     *
     * Les listes restent servies individuellement par leurs routes d'origine,
     * et partagent le même cache : aucune donnée n'est dupliquée en mémoire.
     */
    public function getOptions()
    {
        $options = [
            'ecoles' => $this->cache->ecolesOptions(
                fn () => Ecole::query()
                    ->withCount('classes')
                    ->orderBy('nom')
                    ->orderBy('id')
                    ->get()
                    ->makeVisible('code_invitation')
                    ->toArray()
            ),
            'classes' => $this->cache->classesOptions(
                fn () => Classe::query()
                    ->with('ecole')
                    ->withCount('eleves')
                    ->orderBy('nom')
                    ->orderBy('id')
                    ->get()
                    ->toArray()
            ),
            'parents' => $this->cache->parentsOptions(
                fn () => User::where('role', 'parent')
                    ->select('id', 'nom', 'email', 'telephone')
                    ->orderBy('nom')
                    ->get()
                    ->toArray()
            ),
        ];

        return response()->json($options);
    }

    /**
     * Données de démarrage du tableau de bord superadmin.
     *
     * Regroupe en une seule réponse ce que le frontend demandait en sept
     * allers-retours (tableau de bord, élèves, écoles, classes, utilisateurs,
     * paiements, référentiels). Chaque requête HTTP paie le démarrage de PHP :
     * les regrouper raccourcit nettement l'affichage sur un serveur mono-processus.
     *
     * Les méthodes individuelles sont réutilisées telles quelles : aucune
     * logique de requête n'est dupliquée, la réponse reste strictement identique
     * à celle des routes d'origine.
     */
    public function bootstrap(Request $request)
    {
        $synthetic = function (array $query) use ($request) {
            $syntheticRequest = Request::create('/api/superadmin/bootstrap', 'GET', $query);
            $syntheticRequest->setUserResolver(fn () => $request->user());

            return $syntheticRequest;
        };

        return response()->json([
            'dashboard' => $this->dashboard()->getData(true),
            'eleves' => $this->getEleves($synthetic(['per_page' => 100]))->getData(true),
            'ecoles' => $this->getEcoles($synthetic(['per_page' => 25]))->getData(true),
            'classes' => $this->getClasses($synthetic(['per_page' => 25]))->getData(true),
            'users' => $this->getUsers($synthetic(['per_page' => 25]))->getData(true),
            'paiements' => $this->getPaiements($synthetic(['per_page' => 25]))->getData(true),
            'options' => $this->getOptions()->getData(true),
        ]);
    }

    /**
     * Crée un élève rattaché à un parent et à une classe.
     */
    public function storeEleve(Request $request)
    {
        $validated = $request->validate($this->eleveRules(), $this->eleveValidationMessages());

        $this->ensureClasseBelongsToEcole($validated);

        $eleve = Eleve::create($validated);

        if ($request->user()) {
            AppNotification::create([
                'user_id' => $request->user()->id,
                'type' => 'eleve_created',
                'title' => 'Élève créé',
                'message' => 'L\'élève « '.$eleve->prenom.' '.$eleve->nom.' » a été créé.',
                'data' => ['eleve_id' => $eleve->id],
            ]);
        }

        return response()->json($this->loadEleveRelations($eleve), 201);
    }

    /**
     * Met à jour un élève.
     *
     * Le changement de parent est bloqué dès qu'un paiement ou une facture
     * existe : ces documents portent le parent d'origine et l'historique
     * deviendrait mensonger.
     */
    public function updateEleve(Request $request, $id)
    {
        $eleve = Eleve::findOrFail($id);

        $validated = $request->validate($this->eleveRules(), $this->eleveValidationMessages());

        $this->ensureClasseBelongsToEcole($validated);

        if ((int) $eleve->parent_id !== (int) $validated['parent_id']) {
            $aDesPaiements = $eleve->paiements()->exists();
            $aUneFacture = $eleve->factures()->exists();

            if ($aDesPaiements || $aUneFacture) {
                // Message adapté au motif réel du blocage.
                $message = match (true) {
                    $aDesPaiements && $aUneFacture => 'Impossible de changer le parent de cet élève : des paiements et une facture y sont associés.',
                    $aDesPaiements => 'Impossible de changer le parent de cet élève : un historique de paiements y est associé.',
                    default => 'Impossible de changer le parent de cet élève : une facture y est associée.',
                };

                return response()->json(['message' => $message], 409);
            }
        }

        $eleve->update($validated);

        return response()->json($this->loadEleveRelations($eleve));
    }

    /**
     * Supprime un élève sans historique financier.
     *
     * Même logique et mêmes messages que la suppression côté parent.
     */
    public function deleteEleve($id)
    {
        $eleve = Eleve::findOrFail($id);

        $aDesPaiements = $eleve->paiements()->exists();
        $aUneFacture = $eleve->factures()->exists();

        if ($aDesPaiements || $aUneFacture) {
            $message = match (true) {
                $aDesPaiements && $aUneFacture => 'Impossible de supprimer cet élève : des paiements et une facture y sont associés.',
                $aDesPaiements => 'Impossible de supprimer cet élève : un historique de paiements y est associé.',
                default => 'Impossible de supprimer cet élève : une facture y est associée.',
            };

            return response()->json(['message' => $message], 409);
        }

        $eleve->delete();

        return response()->json(['message' => 'Élève supprimé avec succès']);
    }

    /**
     * Règles de validation communes à la création et à la modification d'un élève.
     *
     * Points notables :
     *  - la date de naissance ne peut pas être dans le futur ;
     *  - le parent doit exister **et** avoir le rôle `parent` (contrainte
     *    appliquée directement dans la règle `exists`).
     *
     * @return array<string, mixed>
     */
    private function eleveRules(): array
    {
        return [
            'nom' => ['required', 'string', 'max:255'],
            'prenom' => ['nullable', 'string', 'max:255'],
            'date_naissance' => ['nullable', 'date', 'before_or_equal:today'],
            'parent_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')->where(fn ($query) => $query->where('role', 'parent')),
            ],
            'ecole_id' => ['required', 'integer', 'exists:ecoles,id'],
            'classe_id' => ['required', 'integer', 'exists:classes,id'],
        ];
    }

    /**
     * Messages français pour les règles de l'élève.
     *
     * @return array<string, string>
     */
    private function eleveValidationMessages(): array
    {
        return [
            'parent_id.exists' => 'Le parent sélectionné est invalide.',
            'date_naissance.before_or_equal' => 'La date de naissance ne peut pas être dans le futur.',
        ];
    }

    /**
     * Vérifie la cohérence école/classe d'un élève.
     *
     * @throws ValidationException
     */
    private function ensureClasseBelongsToEcole(array $validated): void
    {
        $classeExists = Classe::whereKey($validated['classe_id'])
            ->where('ecole_id', $validated['ecole_id'])
            ->exists();

        if (! $classeExists) {
            throw ValidationException::withMessages([
                'classe_id' => ['La classe sélectionnée n’appartient pas à cette école.'],
            ]);
        }
    }

    /**
     * Recharge les relations et compteurs attendus par le frontend après une
     * écriture sur un élève.
     */
    private function loadEleveRelations(Eleve $eleve): Eleve
    {
        return $eleve->load([
            'parent:id,nom,email,telephone',
            'ecole:id,nom',
            'classe:id,nom,ecole_id',
        ])->loadCount(['paiements', 'factures']);
    }

    // Gestion des paiements

    /**
     * Liste des paiements.
     *
     * Filtres : statut, école, classe, parent, recherche libre (référence,
     * mode de paiement, parent, élève, école, classe). Le tri est du plus
     * récent au plus ancien.
     */
    public function getPaiements(Request $request)
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'statut' => ['nullable', Rule::in(['en_attente', 'valide', 'echoue'])],
            'ecole_id' => ['nullable', 'integer', 'exists:ecoles,id'],
            'classe_id' => ['nullable', 'integer', 'exists:classes,id'],
            'parent_id' => ['nullable', 'integer', 'exists:users,id'],
            'all' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:10', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        if (! empty($validated['ecole_id']) && ! empty($validated['classe_id'])
            && ! Classe::whereKey($validated['classe_id'])
                ->where('ecole_id', $validated['ecole_id'])
                ->exists()) {
            throw ValidationException::withMessages([
                'classe_id' => ['La classe sélectionnée n’appartient pas à cette école.'],
            ]);
        }

        $query = Paiement::query()
            ->with([
                'parent:id,nom,email',
                'eleve:id,nom,prenom',
                'ecole:id,nom',
                'classe:id,nom,ecole_id',
            ])
            ->latest('created_at')
            ->latest('id');

        if (! empty($validated['search'])) {
            $search = $this->likePattern($validated['search']);

            $query->where(function (Builder $paiementQuery) use ($search) {
                $paiementQuery->where('reference_transaction', 'like', $search)
                    ->orWhere('mode_paiement', 'like', $search)
                    ->orWhereHas('parent', function (Builder $parentQuery) use ($search) {
                        $parentQuery->where('nom', 'like', $search)
                            ->orWhere('email', 'like', $search)
                            ->orWhere('telephone', 'like', $search);
                    })
                    ->orWhereHas('eleve', function (Builder $eleveQuery) use ($search) {
                        $eleveQuery->where('nom', 'like', $search)
                            ->orWhere('prenom', 'like', $search);
                    })
                    ->orWhereHas('ecole', function (Builder $ecoleQuery) use ($search) {
                        $ecoleQuery->where('nom', 'like', $search);
                    })
                    ->orWhereHas('classe', function (Builder $classeQuery) use ($search) {
                        $classeQuery->where('nom', 'like', $search);
                    });
            });
        }

        if (! empty($validated['statut'])) {
            $query->where('statut', $validated['statut']);
        }

        if (! empty($validated['ecole_id'])) {
            $query->where('ecole_id', $validated['ecole_id']);
        }

        if (! empty($validated['classe_id'])) {
            $query->where('classe_id', $validated['classe_id']);
        }

        if (! empty($validated['parent_id'])) {
            $query->where('parent_id', $validated['parent_id']);
        }

        if ($request->boolean('all') || empty($validated['per_page'])) {
            return response()->json($query->get());
        }

        return response()->json(
            $query->paginate((int) $validated['per_page'])->withQueryString()
        );
    }

    /**
     * Modifie manuellement le statut d'un paiement.
     *
     * Réservé aux paiements saisis hors ligne (espèces, chèque, virement) :
     * un paiement en ligne est verrouillé, car seul le prestataire fait
     * autorité. Le modifier à la main pourrait valider un débit inexistant,
     * invalider un reçu ou faire régresser un paiement confirmé.
     *
     * Lors du passage à « validé », la date de paiement est renseignée si elle
     * manquait, mais une date existante n'est jamais écrasée.
     */
    public function updatePaiementStatut(Request $request, $id)
    {
        $validated = $request->validate([
            'statut' => 'required|in:en_attente,valide,echoue',
        ]);

        $paiement = Paiement::findOrFail($id);

        // Un paiement en ligne suit le statut canonique du prestataire.
        // Une modification manuelle pourrait valider un débit inexistant,
        // invalider un reçu ou faire redescendre un paiement confirmé.
        if (filled($paiement->prestataire)) {
            return response()->json([
                'message' => 'Le statut d’un paiement en ligne est déterminé par le prestataire et ne peut pas être modifié manuellement.',
                'code' => 'paiement_statut_verrouille',
            ], 409);
        }

        $attributes = ['statut' => $validated['statut']];

        if ($validated['statut'] === 'valide' && $paiement->date_paiement === null) {
            $attributes['date_paiement'] = now();
        }

        $paiement->update($attributes);

        // Notification in-app (parent + administrateur).
        if ($paiement->parent_id) {
            AppNotification::create([
                'user_id' => $paiement->parent_id,
                'type' => 'payment_status_updated',
                'title' => 'Statut de paiement mis à jour',
                'message' => 'Le statut de votre paiement est maintenant « '.$validated['statut'].' ».',
                'data' => ['paiement_id' => $paiement->id, 'statut' => $validated['statut']],
            ]);
        }

        if ($request->user()) {
            AppNotification::create([
                'user_id' => $request->user()->id,
                'type' => 'payment_status_updated',
                'title' => 'Statut de paiement mis à jour',
                'message' => 'Le statut du paiement #'.$paiement->id.' est maintenant « '.$validated['statut'].' ».',
                'data' => ['paiement_id' => $paiement->id, 'statut' => $validated['statut']],
            ]);
        }

        return response()->json([
            'message' => 'Statut du paiement mis à jour avec succès',
        ]);
    }

    // Rapports de paiement

    /**
     * Rapport de paiements : totaux, ventilation par statut, par école et par
     * classe, plus la liste paginée des paiements correspondants.
     *
     * Les agrégats sont calculés sur des clones de la requête filtrée, donc
     * sur l'intégralité des résultats et non sur la page courante.
     */
    public function paiementsReport(Request $request)
    {
        $validated = $this->validateReportFilters($request);
        $perPage = (int) ($validated['per_page'] ?? 25);
        $query = $this->buildPaiementsReportQuery($validated);

        $resume = [
            'nombre_paiements' => (clone $query)->count(),
            'montant_total' => (float) (clone $query)->sum('paiements.montant'),
            'montant_valide' => (float) (clone $query)->where('paiements.statut', 'valide')->sum('paiements.montant'),
            'montant_en_attente' => (float) (clone $query)->where('paiements.statut', 'en_attente')->sum('paiements.montant'),
            'montant_echoue' => (float) (clone $query)->where('paiements.statut', 'echoue')->sum('paiements.montant'),
        ];

        // Ventilation par statut, sous forme de dictionnaire indexé par statut.
        $resume['par_statut'] = (clone $query)
            ->select('statut', DB::raw('COUNT(*) as nombre_paiements'), DB::raw('SUM(paiements.montant) as montant_total'))
            ->groupBy('statut')
            ->get()
            ->mapWithKeys(fn ($row) => [
                $row->statut => [
                    'nombre_paiements' => (int) $row->nombre_paiements,
                    'montant_total' => (float) $row->montant_total,
                ],
            ]);

        $parEcole = (clone $query)
            ->join('ecoles', 'paiements.ecole_id', '=', 'ecoles.id')
            ->select(
                'ecoles.id as ecole_id',
                'ecoles.nom as ecole',
                DB::raw('COUNT(*) as nombre_paiements'),
                DB::raw('SUM(paiements.montant) as montant_total')
            )
            ->groupBy('ecoles.id', 'ecoles.nom')
            ->orderByDesc('montant_total')
            ->get()
            ->map(fn ($row) => [
                'ecole_id' => (int) $row->ecole_id,
                'ecole' => $row->ecole,
                'nombre_paiements' => (int) $row->nombre_paiements,
                'montant_total' => (float) $row->montant_total,
            ]);

        // La classe est jointe avec son école pour rester lisible hors contexte.
        $parClasse = (clone $query)
            ->join('classes', 'paiements.classe_id', '=', 'classes.id')
            ->join('ecoles', 'classes.ecole_id', '=', 'ecoles.id')
            ->select(
                'classes.id as classe_id',
                'classes.nom as classe',
                'ecoles.nom as ecole',
                DB::raw('COUNT(*) as nombre_paiements'),
                DB::raw('SUM(paiements.montant) as montant_total')
            )
            ->groupBy('classes.id', 'classes.nom', 'ecoles.nom')
            ->orderByDesc('montant_total')
            ->get()
            ->map(fn ($row) => [
                'classe_id' => (int) $row->classe_id,
                'classe' => $row->classe,
                'ecole' => $row->ecole,
                'nombre_paiements' => (int) $row->nombre_paiements,
                'montant_total' => (float) $row->montant_total,
            ]);

        $paiements = $query
            ->with([
                'parent:id,nom',
                'eleve:id,nom,prenom',
                'ecole:id,nom',
                'classe:id,nom',
            ])
            ->latest('paiements.created_at')
            ->paginate($perPage)
            ->withQueryString();

        return response()->json([
            'resume' => $resume,
            'par_ecole' => $parEcole,
            'par_classe' => $parClasse,
            'paiements' => $paiements,
        ]);
    }

    /**
     * Export CSV du rapport de paiements.
     *
     * Le flux est écrit progressivement (`streamDownload`) et les paiements
     * sont parcourus par lots de 500 via `chunkById` : la mémoire reste
     * stable même sur un historique volumineux.
     *
     * Format : séparateur point-virgule et BOM UTF-8, pour une ouverture
     * correcte dans Excel en locale francophone.
     */
    public function exportPaiementsReport(Request $request)
    {
        $validated = $this->validateReportFilters($request);
        $query = $this->buildPaiementsReportQuery($validated);
        $filename = 'rapport-paiements-'.now()->format('Y-m-d-His').'.csv';

        return response()->streamDownload(function () use ($query) {
            $handle = fopen('php://output', 'w');

            if ($handle === false) {
                return;
            }

            // BOM UTF-8 : indispensable pour qu'Excel détecte l'encodage.
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, [
                'Référence',
                'Date',
                'Parent',
                'Élève',
                'École',
                'Classe',
                'Statut',
                'Mode de paiement',
                'Montant (XOF)',
            ], ';');

            $query->with([
                'parent:id,nom',
                'eleve:id,nom,prenom',
                'ecole:id,nom',
                'classe:id,nom',
            ])->chunkById(500, function ($paiements) use ($handle) {
                foreach ($paiements as $paiement) {
                    // Repli sur la date de création pour un paiement non daté.
                    $date = $paiement->date_paiement ?? $paiement->created_at;

                    fputcsv($handle, [
                        $this->csvText($paiement->reference_transaction),
                        $date?->format('d/m/Y H:i') ?? '',
                        $this->csvText($paiement->parent?->nom),
                        $this->csvText(trim(($paiement->eleve?->nom ?? '').' '.($paiement->eleve?->prenom ?? ''))),
                        $this->csvText($paiement->ecole?->nom),
                        $this->csvText($paiement->classe?->nom),
                        $this->csvText($paiement->statut),
                        $this->csvText($paiement->mode_paiement),
                        // Virgule décimale, sans séparateur de milliers.
                        number_format((float) $paiement->montant, 2, ',', ''),
                    ], ';');
                }
            });

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Construit un motif LIKE en échappant les jokers saisis par l'utilisateur.
     */
    private function likePattern(string $value): string
    {
        return '%'.addcslashes($value, '%_\\').'%';
    }

    /**
     * Valide les filtres du rapport de paiements.
     *
     * Vérifie la cohérence de la plage de dates et l'appartenance de la
     * classe à l'école. La pagination est bornée comme ailleurs.
     *
     * @throws ValidationException
     */
    private function validateReportFilters(Request $request): array
    {
        $validated = $request->validate([
            'ecole_id' => ['nullable', 'integer', 'exists:ecoles,id'],
            'classe_id' => ['nullable', 'integer', 'exists:classes,id'],
            'statut' => ['nullable', Rule::in(['en_attente', 'valide', 'echoue'])],
            'date_debut' => ['nullable', 'date_format:Y-m-d'],
            'date_fin' => ['nullable', 'date_format:Y-m-d'],
            'per_page' => ['nullable', 'integer', 'min:10', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        if (! empty($validated['date_debut']) && ! empty($validated['date_fin'])
            && $validated['date_fin'] < $validated['date_debut']) {
            throw ValidationException::withMessages([
                'date_fin' => ['La date de fin doit être postérieure ou égale à la date de début.'],
            ]);
        }

        if (! empty($validated['ecole_id']) && ! empty($validated['classe_id'])
            && ! Classe::whereKey($validated['classe_id'])
                ->where('ecole_id', $validated['ecole_id'])
                ->exists()) {
            throw ValidationException::withMessages([
                'classe_id' => ['La classe sélectionnée n’appartient pas à cette école.'],
            ]);
        }

        return $validated;
    }

    /**
     * Requête de base du rapport, filtres appliqués.
     *
     * Subtilité des filtres de dates : un paiement en attente n'a pas encore
     * de `date_paiement`. On retombe alors sur `created_at`, pour que la
     * période corresponde à la date de création de la tentative.
     */
    private function buildPaiementsReportQuery(array $validated): Builder
    {
        $query = Paiement::query();

        if (! empty($validated['ecole_id'])) {
            $query->where('paiements.ecole_id', $validated['ecole_id']);
        }

        if (! empty($validated['classe_id'])) {
            $query->where('paiements.classe_id', $validated['classe_id']);
        }

        if (! empty($validated['statut'])) {
            $query->where('paiements.statut', $validated['statut']);
        }

        if (! empty($validated['date_debut'])) {
            $debut = $validated['date_debut'].' 00:00:00';
            $query->where(function ($dateQuery) use ($debut) {
                $dateQuery->where('paiements.date_paiement', '>=', $debut)
                    ->orWhere(function ($pendingQuery) use ($debut) {
                        $pendingQuery->whereNull('paiements.date_paiement')
                            ->where('paiements.created_at', '>=', $debut);
                    });
            });
        }

        if (! empty($validated['date_fin'])) {
            $fin = $validated['date_fin'].' 23:59:59';
            $query->where(function ($dateQuery) use ($fin) {
                $dateQuery->where('paiements.date_paiement', '<=', $fin)
                    ->orWhere(function ($pendingQuery) use ($fin) {
                        $pendingQuery->whereNull('paiements.date_paiement')
                            ->where('paiements.created_at', '<=', $fin);
                    });
            });
        }

        return $query;
    }

    /**
     * Neutralise les formules dans une cellule CSV.
     *
     * Une valeur commençant par `=`, `+`, `-` ou `@` serait interprétée comme
     * une formule par Excel ou LibreOffice (injection de formule). On la
     * préfixe d'une apostrophe pour forcer le texte.
     */
    private function csvText(?string $value): string
    {
        $value = (string) $value;
        $trimmed = ltrim($value);
        $firstCharacter = $trimmed !== '' ? $trimmed[0] : '';

        if (in_array($firstCharacter, ['=', '+', '-', '@'], true)) {
            return "'".$value;
        }

        return $value;
    }
}
