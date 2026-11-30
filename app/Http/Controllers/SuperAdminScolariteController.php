<?php

namespace App\Http\Controllers;

use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\FraisScolaire;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Contrôleur de la scolarité (espace super admin).
 *
 * Deux référentiels sont gérés ici :
 *  - les années scolaires : création, modification, activation, suppression ;
 *  - les barèmes de frais : montants dus par école et par classe pour une
 *    année donnée.
 *
 * Les deux listes acceptent un paramètre `all` (ou l'absence de `per_page`)
 * qui renvoie l'intégralité des résultats sans pagination : utile pour
 * alimenter les listes déroulantes du frontend.
 *
 * Les suppressions sont protégées par des contrôles d'intégrité : une année
 * ou un frais encore référencé ne peut pas être supprimé, afin de ne jamais
 * casser l'historique financier.
 */
class SuperAdminScolariteController extends Controller
{
    // Gestion des années scolaires

    /**
     * Liste des années scolaires, paginée par défaut.
     *
     * Tri : année active d'abord, puis période la plus récente. Les compteurs
     * `frais_scolaires_count` et `factures_count` permettent au frontend de
     * désactiver la suppression d'une année encore utilisée.
     */
    public function getAnneesScolaires(Request $request)
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'all' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:10', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = AnneeScolaire::query()
            ->withCount(['fraisScolaires', 'factures'])
            ->orderByDesc('active')
            ->orderByDesc('date_debut')
            ->orderByDesc('id');

        if (! empty($validated['search'])) {
            $query->where('nom', 'like', $this->likePattern($validated['search']));
        }

        // Mode « toutes les années » : pas de pagination.
        if ($request->boolean('all') || empty($validated['per_page'])) {
            return response()->json($query->get());
        }

        return response()->json(
            $query->paginate((int) $validated['per_page'])->withQueryString()
        );
    }

    /**
     * Crée une année scolaire.
     *
     * Une seule année peut être active à la fois : activer la nouvelle
     * désactive l'ancienne dans la même transaction. La toute première année
     * créée devient active d'office, même sans case cochée, afin que
     * l'application dispose toujours d'une année courante.
     */
    public function storeAnneeScolaire(Request $request)
    {
        $validated = $this->validateAnneeScolaire($request);

        $annee = DB::transaction(function () use ($validated, $request) {
            // La première année créée devient automatiquement l'année active.
            $active = $request->boolean('active') || ! AnneeScolaire::query()->exists();

            if ($active) {
                AnneeScolaire::query()
                    ->where('active', true)
                    ->update(['active' => false]);
            }

            return AnneeScolaire::create([
                'nom' => $validated['nom'],
                'date_debut' => $validated['date_debut'],
                'date_fin' => $validated['date_fin'],
                'active' => $active,
            ]);
        });

        return response()->json($annee->loadCount(['fraisScolaires', 'factures']), 201);
    }

    /**
     * Modifie une année scolaire.
     *
     * Deux verrous métier :
     *  - aucune échéance de frais ne doit sortir de la nouvelle période ;
     *  - la période ne peut plus changer dès qu'une facture a été émise,
     *    car les factures et leurs échéances y sont rattachées.
     *
     * Le nom reste modifiable dans tous les cas.
     */
    public function updateAnneeScolaire(Request $request, $id)
    {
        $annee = AnneeScolaire::findOrFail($id);
        $validated = $this->validateAnneeScolaire($request, $annee);

        // Une échéance hors période rendrait le barème incohérent.
        $echeanceHorsPeriode = $annee->fraisScolaires()
            ->whereNotNull('date_echeance')
            ->where(function (Builder $query) use ($validated) {
                $query->whereDate('date_echeance', '<', $validated['date_debut'])
                    ->orWhereDate('date_echeance', '>', $validated['date_fin']);
            })
            ->exists();

        if ($echeanceHorsPeriode) {
            return response()->json([
                'message' => 'Impossible de modifier cette période : une ou plusieurs échéances de frais se situent en dehors.',
            ], 409);
        }

        $periodeModifiee = $annee->date_debut->toDateString() !== $validated['date_debut']
            || $annee->date_fin->toDateString() !== $validated['date_fin'];

        if ($periodeModifiee && $annee->factures()->exists()) {
            return response()->json([
                'message' => 'Impossible de modifier la période de cette année : des factures ont déjà été émises.',
            ], 409);
        }

        $annee->update([
            'nom' => $validated['nom'],
            'date_debut' => $validated['date_debut'],
            'date_fin' => $validated['date_fin'],
        ]);

        return response()->json($annee->fresh()->loadCount(['fraisScolaires', 'factures']));
    }

    /**
     * Active une année scolaire.
     *
     * La désactivation des autres années est prise en charge par le modèle
     * (`activate()`), qui garantit l'unicité de l'année active.
     */
    public function activerAnneeScolaire($id)
    {
        $annee = AnneeScolaire::findOrFail($id);
        $annee->activate();

        return response()->json([
            'message' => 'Année scolaire activée avec succès.',
            'annee_scolaire' => $annee->fresh()->loadCount(['fraisScolaires', 'factures']),
        ]);
    }

    /**
     * Supprime une année scolaire.
     *
     * Quatre contrôles successifs, du plus spécifique au plus général :
     * frais associés, factures, paiements, puis année active. Chaque refus
     * renvoie 409 avec un message expliquant précisément le blocage.
     */
    public function deleteAnneeScolaire($id)
    {
        $annee = AnneeScolaire::findOrFail($id);

        if ($annee->fraisScolaires()->exists()) {
            return response()->json([
                'message' => 'Impossible de supprimer cette année scolaire : des frais y sont associés.',
            ], 409);
        }

        if ($annee->factures()->exists()) {
            return response()->json([
                'message' => 'Impossible de supprimer cette année scolaire : des factures y sont associées.',
            ], 409);
        }

        if ($annee->paiements()->exists()) {
            return response()->json([
                'message' => 'Impossible de supprimer cette année scolaire : des paiements y sont rattachés.',
            ], 409);
        }

        // L'unicité est conservée : la dernière année peut être supprimée,
        // mais pas une année active s'il en existe d'autres.
        if ($annee->active && AnneeScolaire::query()->whereKeyNot($annee->id)->exists()) {
            return response()->json([
                'message' => 'Impossible de supprimer l’année scolaire active. Activez une autre année avant de la supprimer.',
            ], 409);
        }

        $annee->delete();

        return response()->json(['message' => 'Année scolaire supprimée avec succès.']);
    }

    /**
     * Valide les données d'une année scolaire.
     *
     * Trois règles au-delà des types :
     *  - nom unique (en ignorant l'année courante lors d'une modification) ;
     *  - date de fin strictement postérieure au début ;
     *  - aucune intersection avec une autre année existante, ce qui évite
     *    deux périodes qui se chevauchent.
     *
     * @throws ValidationException
     */
    private function validateAnneeScolaire(Request $request, ?AnneeScolaire $annee = null): array
    {
        $uniqueName = Rule::unique('annees_scolaires', 'nom');

        if ($annee) {
            $uniqueName->ignore($annee->id);
        }

        $validated = $request->validate([
            'nom' => ['required', 'string', 'max:50', $uniqueName],
            'date_debut' => ['required', 'date_format:Y-m-d'],
            'date_fin' => ['required', 'date_format:Y-m-d', 'after:date_debut'],
        ], [
            'date_fin.after' => 'La date de fin doit être postérieure à la date de début.',
        ]);

        // Chevauchement : début <= nouvelle fin ET fin >= nouveau début.
        $chevauchement = AnneeScolaire::query()
            ->when($annee, fn (Builder $query) => $query->whereKeyNot($annee->id))
            ->whereDate('date_debut', '<=', $validated['date_fin'])
            ->whereDate('date_fin', '>=', $validated['date_debut'])
            ->exists();

        if ($chevauchement) {
            throw ValidationException::withMessages([
                'date_debut' => ['Cette période chevauche une autre année scolaire.'],
            ]);
        }

        return $validated;
    }

    // Gestion des barèmes de frais scolaires

    /**
     * Liste des barèmes de frais.
     *
     * Filtres : année, école, classe et recherche libre (libellé, année,
     * école, classe). L'école et la classe fournies ensemble doivent être
     * cohérentes.
     *
     * En mode paginé, la réponse inclut un résumé (nombre de barèmes et
     * montant cumulé) calculé sur l'ensemble des résultats filtrés.
     */
    public function getFraisScolaires(Request $request)
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'annee_scolaire_id' => ['nullable', 'integer', 'exists:annees_scolaires,id'],
            'ecole_id' => ['nullable', 'integer', 'exists:ecoles,id'],
            'classe_id' => ['nullable', 'integer', 'exists:classes,id'],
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

        $query = FraisScolaire::query()
            ->with([
                'anneeScolaire:id,nom,date_debut,date_fin,active',
                'ecole:id,nom',
                'classe:id,nom,ecole_id',
            ])
            ->orderByDesc('annee_scolaire_id')
            ->orderBy('ecole_id')
            ->orderBy('classe_id')
            ->orderBy('libelle');

        if (! empty($validated['search'])) {
            $search = $this->likePattern($validated['search']);

            $query->where(function (Builder $fraisQuery) use ($search) {
                $fraisQuery->where('libelle', 'like', $search)
                    ->orWhereHas('anneeScolaire', function (Builder $anneeQuery) use ($search) {
                        $anneeQuery->where('nom', 'like', $search);
                    })
                    ->orWhereHas('ecole', function (Builder $ecoleQuery) use ($search) {
                        $ecoleQuery->where('nom', 'like', $search);
                    })
                    ->orWhereHas('classe', function (Builder $classeQuery) use ($search) {
                        $classeQuery->where('nom', 'like', $search);
                    });
            });
        }

        if (! empty($validated['annee_scolaire_id'])) {
            $query->where('annee_scolaire_id', $validated['annee_scolaire_id']);
        }

        if (! empty($validated['ecole_id'])) {
            $query->where('ecole_id', $validated['ecole_id']);
        }

        if (! empty($validated['classe_id'])) {
            $query->where('classe_id', $validated['classe_id']);
        }

        // Mode « tous les barèmes » : liste brute, sans résumé ni pagination.
        if ($request->boolean('all') || empty($validated['per_page'])) {
            return response()->json($query->get());
        }

        // Clones : les agrégats précèdent la pagination.
        $resume = [
            'nombre_frais' => (clone $query)->count(),
            'montant_total' => (float) (clone $query)->sum('montant'),
        ];

        $paginator = $query->paginate((int) $validated['per_page'])->withQueryString();
        $payload = $paginator->toArray();
        $payload['resume'] = $resume;

        return response()->json($payload);
    }

    /**
     * Crée un barème de frais.
     */
    public function storeFraisScolaire(Request $request)
    {
        $validated = $this->validateFraisScolaire($request);

        $frais = FraisScolaire::create($validated);

        return response()->json($this->loadFraisRelations($frais), 201);
    }

    /**
     * Modifie un barème de frais existant.
     */
    public function updateFraisScolaire(Request $request, $id)
    {
        $frais = FraisScolaire::findOrFail($id);
        $validated = $this->validateFraisScolaire($request, $frais);

        $frais->update($validated);

        return response()->json($this->loadFraisRelations($frais));
    }

    /**
     * Supprime un barème de frais.
     *
     * Les factures déjà émises conservent leurs propres lignes : la
     * suppression d'un barème n'altère donc pas l'historique.
     */
    public function deleteFraisScolaire($id)
    {
        $frais = FraisScolaire::findOrFail($id);
        $frais->delete();

        return response()->json(['message' => 'Frais scolaire supprimé avec succès.']);
    }

    /**
     * Valide les données d'un barème de frais.
     *
     * Règles métier :
     *  - libellé unique pour un triplet année/école/classe (unicité
     *    composite, l'année courante étant ignorée en modification) ;
     *  - montant entre 100 et 100 000 000 ;
     *  - la classe doit appartenir à l'école ;
     *  - l'échéance, si fournie, doit rester dans la période de l'année.
     *
     * @throws ValidationException
     */
    private function validateFraisScolaire(Request $request, ?FraisScolaire $frais = null): array
    {
        $uniqueLabel = Rule::unique('frais_scolaires', 'libelle')
            ->where(fn ($query) => $query
                ->where('annee_scolaire_id', $request->input('annee_scolaire_id'))
                ->where('ecole_id', $request->input('ecole_id'))
                ->where('classe_id', $request->input('classe_id')));

        if ($frais) {
            $uniqueLabel->ignore($frais->id);
        }

        $validated = $request->validate([
            'annee_scolaire_id' => ['required', 'integer', 'exists:annees_scolaires,id'],
            'ecole_id' => ['required', 'integer', 'exists:ecoles,id'],
            'classe_id' => ['required', 'integer', 'exists:classes,id'],
            'libelle' => ['required', 'string', 'max:255', $uniqueLabel],
            'montant' => ['required', 'numeric', 'min:100', 'max:100000000'],
            'date_echeance' => ['nullable', 'date_format:Y-m-d'],
        ], [
            'libelle.unique' => 'Un frais portant ce libellé existe déjà pour cette année, cette école et cette classe.',
        ]);

        $classeExiste = Classe::whereKey($validated['classe_id'])
            ->where('ecole_id', $validated['ecole_id'])
            ->exists();

        if (! $classeExiste) {
            throw ValidationException::withMessages([
                'classe_id' => ['La classe sélectionnée n’appartient pas à cette école.'],
            ]);
        }

        $annee = AnneeScolaire::findOrFail($validated['annee_scolaire_id']);
        $dateDebut = $annee->date_debut->toDateString();
        $dateFin = $annee->date_fin->toDateString();

        // Comparaison lexicographique valide car les dates sont au format ISO.
        if (! empty($validated['date_echeance'])
            && ($validated['date_echeance'] < $dateDebut
                || $validated['date_echeance'] > $dateFin)) {
            throw ValidationException::withMessages([
                'date_echeance' => ['L’échéance doit se situer dans la période de l’année scolaire sélectionnée.'],
            ]);
        }

        return $validated;
    }

    /**
     * Recharge les relations affichées par le frontend après une écriture,
     * avec une sélection de colonnes minimale.
     */
    private function loadFraisRelations(FraisScolaire $frais): FraisScolaire
    {
        return $frais->load([
            'anneeScolaire:id,nom,date_debut,date_fin,active',
            'ecole:id,nom',
            'classe:id,nom,ecole_id',
        ]);
    }

    /**
     * Construit un motif LIKE en échappant les jokers saisis par l'utilisateur.
     */
    private function likePattern(string $value): string
    {
        return '%'.addcslashes($value, '%_\\').'%';
    }
}
