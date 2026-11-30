<?php

namespace App\Http\Controllers;

use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\Ecole;
use App\Models\Eleve;
use App\Models\Facture;
use App\Models\FraisScolaire;
use App\Models\Paiement;
use App\Services\DashboardCacheService;
use App\Services\FactureService;
use App\Services\OtpTelephoneService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Contrôleur de l'espace parent.
 *
 * Couvre :
 *  - les élèves du parent (liste, ajout, modification, suppression) ;
 *  - la mise à jour du profil et du mot de passe ;
 *  - l'historique des paiements ;
 *  - la synthèse des frais et factures par année ;
 *  - le référentiel écoles/classes utilisé par les formulaires.
 *
 * Isolation des données : chaque requête sur un élève filtre sur
 * parent_id = Auth::id(). Un parent ne peut donc jamais lire ou modifier
 * l'élève d'un autre, même en connaissant son identifiant.
 */
class ParentController extends Controller
{
    /**
     * @param  FactureService  $factureService  Calcul des soldes et statuts.
     * @param  DashboardCacheService  $cache  Cache du référentiel écoles/classes.
     */
    public function __construct(
        private FactureService $factureService,
        private DashboardCacheService $cache,
    ) {}

    /**
     * Liste les élèves du parent connecté.
     *
     * withCount fournit paiements_count et factures_count : le frontend
     * s'en sert pour désactiver la suppression lorsqu'un historique existe.
     */
    public function getMesEleves()
    {
        $eleves = Eleve::where('parent_id', Auth::id())
            ->with(['ecole', 'classe'])
            ->withCount(['paiements', 'factures'])
            ->get();

        return response()->json($eleves);
    }

    /**
     * Données de démarrage du tableau de bord parent.
     *
     * Regroupe en une seule réponse ce que le frontend demandait en quatre
     * allers-retours (profil, référentiel écoles/classes, élèves, historique
     * des paiements, statut du téléphone). Chaque requête HTTP paie le
     * démarrage de PHP : les regrouper raccourcit nettement l'affichage.
     *
     * Les routes individuelles restent disponibles (rafraîchissements ciblés).
     */
    public function bootstrap(Request $request)
    {
        $user = $request->user();

        return response()->json([
            'user' => $user,
            'referentiel' => $this->cache->ecolesReferentiel(
                fn () => Ecole::with('classes')->get()->toArray()
            ),
            'eleves' => Eleve::where('parent_id', $user->id)
                ->with(['ecole', 'classe'])
                ->withCount(['paiements', 'factures'])
                ->get()
                ->toArray(),
            'paiements' => Paiement::where('parent_id', $user->id)
                ->with(['eleve', 'ecole', 'classe'])
                ->latest()
                ->get()
                ->toArray(),
            'telephone' => app(OtpTelephoneService::class)->statut($user),
        ]);
    }

    /**
     * Ajoute un élève au compte du parent.
     *
     * Deux contrôles d'intégrité :
     *  - la classe doit appartenir à l'école choisie ;
     *  - le code d'invitation doit correspondre à celui de l'école.
     *
     * Le code d'invitation n'est pas stocké sur l'élève : il est retiré des
     * données validées avant la création.
     */
    public function addEleve(Request $request)
    {
        $validated = $request->validate([
            'nom' => 'required|string|max:255',
            'prenom' => 'nullable|string|max:255',
            'date_naissance' => 'nullable|date',
            'ecole_id' => 'required|exists:ecoles,id',
            'classe_id' => 'required|exists:classes,id',
            'code_invitation' => 'required|string|max:20',
        ], [
            'code_invitation.required' => 'Le code d’invitation de l’école est requis.',
        ]);

        $this->ensureClasseBelongsToEcole($validated);
        $this->ensureCodeInvitationMatches($validated);

        // Le code est un secret de l'école, jamais une colonne de l'élève.
        unset($validated['code_invitation']);

        $validated['parent_id'] = Auth::id();

        $eleve = Eleve::create($validated);

        return response()->json($eleve, 201);
    }

    /**
     * Met à jour un élève appartenant au parent.
     *
     * Si l'école change, un code d'invitation de la nouvelle école est exigé
     * et vérifié : on ne peut pas rattacher un élève à un établissement sans
     * en posséder le code.
     */
    public function updateEleve(Request $request, $id)
    {
        // findOrFail après filtrage : 404 si l'élève n'est pas au parent.
        $eleve = Eleve::where('parent_id', Auth::id())->findOrFail($id);

        $validated = $request->validate([
            'nom' => 'required|string|max:255',
            'prenom' => 'nullable|string|max:255',
            'date_naissance' => 'nullable|date',
            'ecole_id' => 'required|exists:ecoles,id',
            'classe_id' => 'required|exists:classes,id',
        ]);

        $this->ensureClasseBelongsToEcole($validated);

        $schoolChanged = (int) $validated['ecole_id'] !== (int) $eleve->ecole_id;

        if ($schoolChanged) {
            $request->validate([
                'code_invitation' => 'required|string|max:20',
            ], [
                'code_invitation.required' => 'Le code d’invitation de la nouvelle école est requis.',
            ]);

            $validated['code_invitation'] = $request->input('code_invitation');
            $this->ensureCodeInvitationMatches($validated);
        }

        unset($validated['code_invitation']);

        $eleve->update($validated);

        return response()->json($eleve);
    }

    /**
     * Supprime un élève sans historique financier.
     *
     * Un élève ayant des paiements ou des factures ne peut pas être
     * supprimé : la réponse 409 explique précisément le motif, afin que le
     * parent comprenne l'impossibilité sans contacter le support.
     */
    public function deleteEleve($id)
    {
        $eleve = Eleve::where('parent_id', Auth::id())->findOrFail($id);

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
     * Met à jour le profil du parent connecté.
     *
     * Règles :
     *  - nom et téléphone obligatoires ; le téléphone est normalisé E.164 ;
     *  - changement de mot de passe facultatif, mais alors le mot de passe
     *    actuel doit être fourni et correct ;
     *  - un numéro modifié repasse en « non vérifié » et les OTP en cours
     *    sont invalidés ;
     *  - un changement de mot de passe révoque tous les tokens et en émet
     *    un nouveau, retourné au client pour ne pas le déconnecter.
     */
    public function updateProfil(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'nom' => 'required|string|max:255',
            'telephone' => 'required|string|max:20',
            'current_password' => 'nullable|string',
            'password' => [
                'nullable',
                'string',
                'max:255',
                'confirmed',
                Password::min(8)->letters()->numbers(),
            ],
        ]);

        $passwordChanged = ! empty($validated['password']);

        // Le mot de passe actuel n'est exigé que pour un changement.
        if ($passwordChanged && ! Hash::check($validated['current_password'] ?? '', $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['Le mot de passe actuel est incorrect.'],
            ]);
        }

        $newToken = null;

        DB::transaction(function () use ($user, $validated, $passwordChanged, &$newToken) {
            $telephoneService = app(\App\Services\TelephoneService::class);
            $telephoneNormalise = $telephoneService->normaliser($validated['telephone']);

            $telephoneModifie = (string) $user->telephone !== $telephoneNormalise;

            $user->nom = $validated['nom'];
            $user->telephone = $telephoneNormalise;

            if ($telephoneModifie) {
                // Un numéro modifié doit être confirmé à nouveau par SMS.
                $user->telephone_verified_at = null;
                $user->otpTelephones()
                    ->whereNull('consomme_le')
                    ->update(['consomme_le' => now()]);
            }

            if ($passwordChanged) {
                $user->password = Hash::make($validated['password']);
            }

            $user->save();

            if ($passwordChanged) {
                // Toutes les anciennes sessions sont invalidées après un changement de mot de passe.
                $user->tokens()->delete();
                $expiration = (int) config('sanctum.expiration', 10080);
                $newToken = $user->createToken(
                    'auth_token',
                    ['*'],
                    now()->addMinutes($expiration)
                )->plainTextToken;
            }
        });

        return response()->json([
            'message' => 'Profil mis à jour avec succès.',
            'user' => $user->fresh(),
            'token' => $newToken,
        ]);
    }

    /**
     * Met à jour les préférences de notification du parent.
     */
    public function updatePreferences(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'relances' => ['boolean'],
            'recus' => ['boolean'],
            'annonces' => ['boolean'],
            'canal_email' => ['boolean'],
            'canal_in_app' => ['boolean'],
        ]);

        $user = $request->user();
        $preferences = array_merge(
            $user->preferences_notifications ?? [],
            $validated
        );
        $user->preferences_notifications = $preferences;
        $user->save();

        return response()->json([
            'message' => 'Préférences mises à jour.',
            'preferences' => $user->fresh()->preferences_notifications,
        ]);
    }

    /**
     * Exporte les données personnelles du parent (profil, enfants, paiements).
     */
    public function export(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'profil' => $user->only([
                'nom', 'email', 'telephone', 'telephone_verified_at',
                'email_verified_at', 'created_at', 'photo_profil',
            ]),
            'enfants' => $user->eleves()->get(),
            'paiements' => $user->paiements()->with('facture')->latest()->get(),
        ]);
    }

    /**
     * Historique complet des paiements du parent, du plus récent au plus ancien.
     */
    public function mesPaiements()
    {
        $paiements = Paiement::where('parent_id', Auth::id())
            ->with(['eleve', 'ecole', 'classe'])
            ->latest()
            ->get();

        return response()->json($paiements);
    }

    /**
     * Synthèse des frais et factures pour une année scolaire.
     *
     * Étapes :
     *  1. charger les élèves du parent (filtrés éventuellement par eleve_id) ;
     *  2. déterminer l'année : celle demandée, sinon l'année active, sinon
     *     la plus récente ;
     *  3. charger les barèmes correspondant à chaque couple école/classe et
     *     les factures des élèves ;
     *  4. calculer pour chaque enfant le total des barèmes, le montant payé,
     *     le solde et le statut de facture ;
     *  5. agréger les totaux généraux.
     *
     * Un eleve_id fourni mais n'appartenant pas au parent produit un 404 :
     * aucune fuite d'information sur l'existence de l'élève.
     */
    public function mesFraisScolaires(Request $request)
    {
        $validated = $request->validate([
            'annee_scolaire_id' => ['nullable', 'integer', 'exists:annees_scolaires,id'],
            'eleve_id' => ['nullable', 'integer', 'exists:eleves,id'],
        ]);

        $eleves = Eleve::where('parent_id', Auth::id())
            ->with(['ecole:id,nom', 'classe:id,nom,ecole_id'])
            ->when(! empty($validated['eleve_id']), fn (Builder $query) => $query->whereKey($validated['eleve_id']))
            ->orderBy('nom')
            ->orderBy('prenom')
            ->get();

        if (! empty($validated['eleve_id']) && $eleves->isEmpty()) {
            abort(404);
        }

        $annees = AnneeScolaire::query()
            ->orderByDesc('date_debut')
            ->orderByDesc('id')
            ->get();

        $anneeSelectionnee = null;

        if (! empty($validated['annee_scolaire_id'])) {
            $anneeSelectionnee = $annees->firstWhere('id', (int) $validated['annee_scolaire_id']);
        }

        // Repli : année active, sinon la plus récente.
        $anneeSelectionnee ??= $annees->firstWhere('active', true) ?? $annees->first();

        // Aucune année ou aucun élève : réponse vide mais structurée.
        if (! $anneeSelectionnee || $eleves->isEmpty()) {
            return response()->json([
                'annees' => $annees,
                'annee_selectionnee' => $anneeSelectionnee,
                'enfants' => [],
                'total_general' => 0,
                'total_facture' => 0,
                'total_paye' => 0,
                'solde_general' => 0,
            ]);
        }

        // Barèmes de l'année limités aux couples école/classe des enfants.
        $frais = FraisScolaire::query()
            ->where('annee_scolaire_id', $anneeSelectionnee->id)
            ->with(['ecole:id,nom', 'classe:id,nom,ecole_id'])
            ->where(function (Builder $query) use ($eleves) {
                foreach ($eleves as $eleve) {
                    $query->orWhere(function (Builder $pair) use ($eleve) {
                        $pair->where('ecole_id', $eleve->ecole_id)
                            ->where('classe_id', $eleve->classe_id);
                    });
                }
            })
            ->orderBy('libelle')
            ->get();

        // Une facture par élève et par année : indexation par eleve_id.
        $factures = Facture::query()
            ->where('annee_scolaire_id', $anneeSelectionnee->id)
            ->whereIn('eleve_id', $eleves->pluck('id'))
            ->with('lignes')
            ->get()
            ->keyBy('eleve_id');

        $montantsPayes = $this->factureService->montantsPayesPourAnnee(
            $anneeSelectionnee,
            $eleves->pluck('id')
        );

        $enfants = $eleves->map(function (Eleve $eleve) use ($frais, $factures, $montantsPayes) {
            $fraisEleve = $frais
                ->filter(fn (FraisScolaire $fraisScolaire) => (int) $fraisScolaire->ecole_id === (int) $eleve->ecole_id
                    && (int) $fraisScolaire->classe_id === (int) $eleve->classe_id)
                ->values();

            $montantPaye = round((float) $montantsPayes->get($eleve->id, 0), 2);
            $facture = $factures->get($eleve->id);
            $facturePayload = $facture
                ? $this->factureService->serialiserFacture($facture, $montantPaye)
                : null;
            $resume = $facturePayload['resume'] ?? null;

            return [
                'eleve' => [
                    'id' => $eleve->id,
                    'nom' => $eleve->nom,
                    'prenom' => $eleve->prenom,
                    'ecole' => $eleve->ecole,
                    'classe' => $eleve->classe,
                ],
                'frais' => $fraisEleve,
                'total' => (float) $fraisEleve->sum(fn (FraisScolaire $fraisScolaire) => (float) $fraisScolaire->montant),
                'facture' => $facturePayload,
                'montant_paye' => $montantPaye,
                'solde' => $resume['solde'] ?? null,
                // Un élève sans facture est explicitement « non_facturee ».
                'statut_facture' => $resume['statut'] ?? 'non_facturee',
            ];
        })->values();

        return response()->json([
            'annees' => $annees,
            'annee_selectionnee' => $anneeSelectionnee,
            'enfants' => $enfants,
            'total_general' => (float) $enfants->sum('total'),
            'total_facture' => (float) $enfants->sum(fn (array $enfant) => $enfant['facture']['total'] ?? 0),
            'total_paye' => (float) $enfants->sum('montant_paye'),
            'solde_general' => (float) $enfants->sum(fn (array $enfant) => $enfant['solde'] ?? 0),
        ]);
    }

    /**
     * Référentiel des écoles avec leurs classes.
     *
     * Utilisé par les formulaires d'ajout/modification d'élève. Le code
     * d'invitation de l'école reste masqué par le modèle Ecole.
     */
    public function getAllEcoles()
    {
        $ecoles = $this->cache->ecolesReferentiel(
            fn () => Ecole::with('classes')->get()->toArray()
        );

        return response()->json($ecoles);
    }

    /**
     * Classes d'une école donnée.
     *
     * Référentiel très demandé (formulaires parent) et rarement modifié : mis
     * en cache jusqu'à la prochaine création/modification d'une classe.
     */
    public function getClassesByEcole($ecole_id)
    {
        $classes = $this->cache->classesByEcole(
            (int) $ecole_id,
            fn () => Classe::where('ecole_id', $ecole_id)->get()->toArray()
        );

        return response()->json($classes);
    }

    /**
     * Vérifie que la classe appartient bien à l'école demandée.
     *
     * Empêche un rattachement incohérent (classe d'une autre école) qui
     * fausserait les barèmes et les factures.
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
     * Vérifie le code d'invitation de l'école.
     *
     * La comparaison est faite à temps constant (hash_equals) sur un code
     * normalisé (majuscules, sans séparateurs). Un code vide ou absent est
     * refusé.
     *
     * @throws ValidationException
     */
    private function ensureCodeInvitationMatches(array $validated): void
    {
        $ecole = Ecole::find($validated['ecole_id']);
        $code = $this->normalizeCodeInvitation($validated['code_invitation'] ?? null);

        if (! $ecole
            || blank($ecole->code_invitation)
            || ! hash_equals((string) $ecole->code_invitation, $code)) {
            throw ValidationException::withMessages([
                'code_invitation' => ['Le code d’invitation de l’école est incorrect.'],
            ]);
        }
    }

    /**
     * Normalise un code d'invitation saisi manuellement.
     * Supprime tout caractère non alphanumérique et passe en majuscules.
     */
    private function normalizeCodeInvitation(?string $code): string
    {
        return preg_replace('/[^A-Z0-9]/', '', strtoupper(trim((string) $code)));
    }
}
