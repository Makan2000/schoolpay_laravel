<?php

namespace App\Services;

use App\Models\AnneeScolaire;
use App\Models\Eleve;
use App\Models\Facture;
use App\Models\FraisScolaire;
use App\Models\Paiement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Service FactureService — génération et lecture des factures scolaires.
 *
 * Deux responsabilités distinctes :
 *  1. Génération : transformer les barèmes de frais d'une année en factures
 *     individuelles, une par élève, en figeant les montants (instantané).
 *  2. Lecture : calculer le solde, le statut de paiement et le statut
 *     d'échéance, puis produire une représentation prête pour l'API.
 *
 * Les montants sont toujours arrondis à deux décimales et comparés avec une
 * tolérance de 0,009 pour absorber les erreurs d'arrondi flottant.
 */
class FactureService
{
    /**
     * Crée une facture snapshot pour chaque élève disposant de barèmes sur l'année.
     * La génération est idempotente : une facture existante n'est jamais modifiée.
     *
     * Le filtrage est cumulatif : école, puis classe, puis élève. Sans filtre,
     * tous les élèves de toutes les écoles sont examinés.
     *
     * Barème applicable : les frais sont regroupés par couple
     * « école:classe ». Un élève reçoit les barèmes de son école et de sa
     * classe. Un barème dont classe_id est null n'est PAS appliqué ici
     * (le regroupement produit la clé « école:null », distincte de celle
     * d'un élève rattaché à une classe).
     *
     * @param  AnneeScolaire  $annee      Année dont on facture les frais.
     * @param  int|null       $ecoleId    Restriction facultative à une école.
     * @param  int|null       $classeId   Restriction facultative à une classe.
     * @param  int|null       $eleveId    Restriction facultative à un élève.
     * @return array{eleves_examines:int,factures_creees:int,ignorees_existantes:int,ignorees_sans_frais:int}
     *         Compteurs utilisés par l'interface d'administration.
     */
    public function genererFactures(
        AnneeScolaire $annee,
        ?int $ecoleId = null,
        ?int $classeId = null,
        ?int $eleveId = null
    ): array {
        // Barèmes de l'année, indexés par contexte école:classe.
        // L'ordre libellé puis id garantit un ordre stable des lignes.
        $fraisParContexte = FraisScolaire::query()
            ->where('annee_scolaire_id', $annee->id)
            ->when($ecoleId, fn (Builder $query) => $query->where('ecole_id', $ecoleId))
            ->when($classeId, fn (Builder $query) => $query->where('classe_id', $classeId))
            ->orderBy('libelle')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (FraisScolaire $frais) => $frais->ecole_id.':'.$frais->classe_id);

        // Élèves candidats : uniquement les colonnes nécessaires.
        $eleves = Eleve::query()
            ->when($ecoleId, fn (Builder $query) => $query->where('ecole_id', $ecoleId))
            ->when($classeId, fn (Builder $query) => $query->where('classe_id', $classeId))
            ->when($eleveId, fn (Builder $query) => $query->whereKey($eleveId))
            ->orderBy('id')
            ->get(['id', 'nom', 'prenom', 'parent_id', 'ecole_id', 'classe_id']);

        // Ensemble des élèves déjà facturés pour cette année : évite les
        // doublons et rend l'opération rejouable sans effet de bord.
        $existantes = Facture::query()
            ->where('annee_scolaire_id', $annee->id)
            ->whereIn('eleve_id', $eleves->pluck('id'))
            ->pluck('eleve_id')
            ->flip();

        $resultat = [
            'eleves_examines' => $eleves->count(),
            'factures_creees' => 0,
            'ignorees_existantes' => 0,
            'ignorees_sans_frais' => 0,
        ];

        // Transaction unique : soit toutes les factures du lot sont créées,
        // soit aucune. Évite un état partiel en cas d'erreur en cours de lot.
        DB::transaction(function () use ($annee, $eleves, $fraisParContexte, $existantes, &$resultat) {
            foreach ($eleves as $eleve) {
                // Déjà facturé : on ne touche pas à la facture existante.
                if ($existantes->has($eleve->id)) {
                    $resultat['ignorees_existantes']++;

                    continue;
                }

                $frais = $fraisParContexte->get($eleve->ecole_id.':'.$eleve->classe_id, collect());

                // Aucun barème pour ce contexte : rien à facturer.
                if ($frais->isEmpty()) {
                    $resultat['ignorees_sans_frais']++;

                    continue;
                }

                // Instantané des lignes : libellé, montant et échéance sont
                // recopiés pour figer l'historique.
                $lignes = $frais->map(fn (FraisScolaire $fraisScolaire) => [
                    'frais_scolaire_id' => $fraisScolaire->id,
                    'libelle' => $fraisScolaire->libelle,
                    'montant' => round((float) $fraisScolaire->montant, 2),
                    'date_echeance' => $fraisScolaire->date_echeance?->toDateString(),
                ])->values();

                // La facture porte la première échéance rencontrée (la plus
                // proche), utilisée comme repère principal dans les listes.
                $premiereEcheance = $frais
                    ->pluck('date_echeance')
                    ->filter()
                    ->sort()
                    ->first();

                $facture = Facture::create([
                    'reference' => $this->genererReference($annee, $eleve),
                    'annee_scolaire_id' => $annee->id,
                    'parent_id' => $eleve->parent_id,
                    'eleve_id' => $eleve->id,
                    'ecole_id' => $eleve->ecole_id,
                    'classe_id' => $eleve->classe_id,
                    'total' => round((float) $lignes->sum('montant'), 2),
                    'date_emission' => now()->toDateString(),
                    'date_echeance' => $premiereEcheance?->toDateString(),
                ]);

                $facture->lignes()->createMany($lignes->all());
                $resultat['factures_creees']++;
            }
        });

        return $resultat;
    }

    /**
     * Somme les paiements validés d'une année, en rattachant les anciens
     * paiements sans année à partir de leur date de paiement.
     *
     * Seuls les paiements au statut « valide » comptent. Le résultat est une
     * collection indexée par eleve_id, pratique pour éviter une requête par
     * élève dans les listes.
     *
     * @param  AnneeScolaire  $annee     Année de référence.
     * @param  Collection     $eleveIds  Identifiants des élèves à couvrir.
     * @return Collection<int, float> Montant payé par identifiant d'élève.
     */
    public function montantsPayesPourAnnee(AnneeScolaire $annee, Collection $eleveIds): Collection
    {
        // Aucun élève : on évite une requête inutile (et un IN vide).
        if ($eleveIds->isEmpty()) {
            return collect();
        }

        [$debut, $fin] = $this->bornesAnnee($annee);

        return Paiement::query()
            ->whereIn('eleve_id', $eleveIds)
            ->where('statut', 'valide')
            ->where(fn (Builder $query) => $this->contrainteAnnee($query, $annee, $debut, $fin))
            ->selectRaw('eleve_id, SUM(montant) as total_paye')
            ->groupBy('eleve_id')
            ->pluck('total_paye', 'eleve_id')
            ->map(fn ($montant) => round((float) $montant, 2));
    }

    /**
     * Montant total payé pour une facture donnée.
     *
     * Une facture est liée à un élève et une année ; le montant payé est donc
     * le cumul des paiements validés de cet élève sur cette année.
     */
    public function montantPaye(Facture $facture): float
    {
        $facture->loadMissing('anneeScolaire');

        return (float) $this->montantsPayesPourAnnee(
            $facture->anneeScolaire,
            collect([$facture->eleve_id])
        )->get($facture->eleve_id, 0);
    }

    /**
     * Calcule le résumé financier d'une facture.
     *
     * - total        : montant facturé ;
     * - montant_paye : cumul validé ;
     * - solde        : reste dû, jamais négatif ;
     * - trop_percu   : excédent éventuel, jamais négatif ;
     * - statut       : impayee / partielle / payee ;
     * - statut_echeance : soldee / en_retard / proche / a_venir / sans_echeance ;
     * - prochaine_echeance : première date à venir, sinon la plus ancienne.
     *
     * Les comparaisons utilisent un seuil de 0,009 pour neutraliser les
     * imprécisions des nombres flottants.
     *
     * @param  Facture     $facture      Facture à analyser.
     * @param  float|null  $montantPaye  Montant déjà connu (évite un calcul).
     * @return array<string, mixed>
     */
    public function resumeFacture(Facture $facture, ?float $montantPaye = null): array
    {
        $montantPaye ??= $this->montantPaye($facture);
        $total = round((float) $facture->total, 2);
        $paye = round($montantPaye, 2);
        $solde = max(round($total - $paye, 2), 0);
        $tropPercu = max(round($paye - $total, 2), 0);

        // Statut financier principal.
        if ($paye <= 0.009) {
            $statut = 'impayee';
        } elseif ($solde <= 0.009) {
            $statut = 'payee';
        } else {
            $statut = 'partielle';
        }

        // Échéances des lignes, normalisées au début de journée pour que la
        // comparaison « aujourd'hui » soit inclusive.
        $lignes = $facture->relationLoaded('lignes') ? $facture->lignes : $facture->lignes()->get();
        $today = now()->startOfDay();
        $dates = $lignes
            ->pluck('date_echeance')
            ->filter()
            ->map(fn ($date) => Carbon::parse($date)->startOfDay())
            ->sort()
            ->values();

        $prochaineEcheance = $dates->first(fn (Carbon $date) => $date->gte($today)) ?? $dates->first();

        // Statut d'échéance : une facture soldée prime sur tout retard.
        if ($solde <= 0.009) {
            $statutEcheance = 'soldee';
        } elseif ($dates->contains(fn (Carbon $date) => $date->lt($today))) {
            $statutEcheance = 'en_retard';
        } elseif ($dates->contains(fn (Carbon $date) => $date->lte($today->copy()->addDays(7)))) {
            $statutEcheance = 'proche';
        } elseif ($dates->isNotEmpty()) {
            $statutEcheance = 'a_venir';
        } else {
            $statutEcheance = 'sans_echeance';
        }

        return [
            'total' => $total,
            'montant_paye' => $paye,
            'solde' => $solde,
            'trop_percu' => $tropPercu,
            'statut' => $statut,
            'statut_echeance' => $statutEcheance,
            'prochaine_echeance' => $prochaineEcheance?->toDateString(),
        ];
    }

    /**
     * Produit la représentation API d'une facture.
     *
     * Les relations sont chargées avec des colonnes restreintes pour limiter
     * le volume de la requête. Les identifiants et libellés sont exposés
     * sous forme de sous-objets nullables : le frontend peut afficher un
     * repli si une donnée source a été supprimée.
     *
     * @param  Facture     $facture      Facture à sérialiser.
     * @param  float|null  $montantPaye  Montant déjà calculé, facultatif.
     * @return array<string, mixed>
     */
    public function serialiserFacture(Facture $facture, ?float $montantPaye = null): array
    {
        $facture->loadMissing([
            'anneeScolaire:id,nom,date_debut,date_fin,active',
            'parent:id,nom,email',
            'eleve:id,nom,prenom',
            'ecole:id,nom',
            'classe:id,nom,ecole_id',
            'lignes',
        ]);

        $resume = $this->resumeFacture($facture, $montantPaye);

        return [
            'id' => $facture->id,
            'reference' => $facture->reference,
            'annee_scolaire' => $facture->anneeScolaire ? [
                'id' => $facture->anneeScolaire->id,
                'nom' => $facture->anneeScolaire->nom,
                'active' => $facture->anneeScolaire->active,
            ] : null,
            'parent' => $facture->parent ? [
                'id' => $facture->parent->id,
                'nom' => $facture->parent->nom,
                'email' => $facture->parent->email,
            ] : null,
            'eleve' => $facture->eleve ? [
                'id' => $facture->eleve->id,
                'nom' => $facture->eleve->nom,
                'prenom' => $facture->eleve->prenom,
            ] : null,
            'ecole' => $facture->ecole ? [
                'id' => $facture->ecole->id,
                'nom' => $facture->ecole->nom,
            ] : null,
            'classe' => $facture->classe ? [
                'id' => $facture->classe->id,
                'nom' => $facture->classe->nom,
            ] : null,
            'total' => round((float) $facture->total, 2),
            'date_emission' => $facture->date_emission?->toDateString(),
            'date_echeance' => $facture->date_echeance?->toDateString(),
            'lignes' => $facture->lignes->map(fn ($ligne) => [
                'id' => $ligne->id,
                'libelle' => $ligne->libelle,
                'montant' => round((float) $ligne->montant, 2),
                'date_echeance' => $ligne->date_echeance?->toDateString(),
            ])->values(),
            'resume' => $resume,
        ];
    }

    /**
     * Agrège les résumés d'une liste de factures déjà sérialisées.
     *
     * Attend des tableaux contenant une clé « resume » (sortie de
     * serialiserFacture). Les montants sont arrondis en fin de calcul pour
     * éviter l'accumulation d'erreurs d'arrondi.
     *
     * @param  Collection  $factures  Factures sérialisées.
     * @return array<string, mixed> Totaux et compteurs par statut.
     */
    public function resumeGlobal(Collection $factures): array
    {
        $resume = [
            'nombre_factures' => $factures->count(),
            'total_facture' => 0.0,
            'total_paye' => 0.0,
            'solde_total' => 0.0,
            'trop_percu_total' => 0.0,
            'nombre_impayees' => 0,
            'nombre_partielles' => 0,
            'nombre_payees' => 0,
            'nombre_en_retard' => 0,
        ];

        foreach ($factures as $facture) {
            $resumeFacture = $facture['resume'];
            $resume['total_facture'] += $resumeFacture['total'];
            $resume['total_paye'] += $resumeFacture['montant_paye'];
            $resume['solde_total'] += $resumeFacture['solde'];
            $resume['trop_percu_total'] += $resumeFacture['trop_percu'];

            if ($resumeFacture['statut'] === 'impayee') {
                $resume['nombre_impayees']++;
            } elseif ($resumeFacture['statut'] === 'partielle') {
                $resume['nombre_partielles']++;
            } else {
                $resume['nombre_payees']++;
            }

            // Le retard est compté indépendamment du statut financier.
            if ($resumeFacture['statut_echeance'] === 'en_retard') {
                $resume['nombre_en_retard']++;
            }
        }

        foreach (['total_facture', 'total_paye', 'solde_total', 'trop_percu_total'] as $montant) {
            $resume[$montant] = round($resume[$montant], 2);
        }

        return $resume;
    }

    /**
     * Construit la référence lisible d'une facture.
     *
     * Format : FAC-{anneeId}-{eleveId sur 6 chiffres}.
     * L'identifiant d'élève est complété à gauche par des zéros pour garder
     * un tri alphabétique cohérent avec le tri numérique.
     */
    private function genererReference(AnneeScolaire $annee, Eleve $eleve): string
    {
        return 'FAC-'.$annee->id.'-'.str_pad((string) $eleve->id, 6, '0', STR_PAD_LEFT);
    }

    /**
     * Bornes temporelles d'une année scolaire, au jour près.
     *
     * @return array{0: Carbon, 1: Carbon} Début et fin inclusifs.
     */
    private function bornesAnnee(AnneeScolaire $annee): array
    {
        return [
            $annee->date_debut->copy()->startOfDay(),
            $annee->date_fin->copy()->endOfDay(),
        ];
    }

    /**
     * Applique la contrainte d'appartenance à une année scolaire.
     *
     * Deux cas sont acceptés :
     *  - paiement explicitement rattaché à l'année (annee_scolaire_id) ;
     *  - paiement historique sans année, rattaché par sa date de paiement,
     *    ou à défaut par sa date de création s'il n'a pas de date de paiement.
     *
     * Ce second cas assure la compatibilité avec les données antérieures à
     * l'introduction du champ annee_scolaire_id.
     *
     * La méthode modifie la requête reçue (pas de retour).
     */
    private function contrainteAnnee(
        Builder $query,
        AnneeScolaire $annee,
        Carbon $debut,
        Carbon $fin
    ): void {
        $query->where('annee_scolaire_id', $annee->id)
            ->orWhere(function (Builder $legacy) use ($debut, $fin) {
                $legacy->whereNull('annee_scolaire_id')
                    ->where(function (Builder $dates) use ($debut, $fin) {
                        $dates->whereBetween('date_paiement', [$debut, $fin])
                            ->orWhere(function (Builder $sansDate) use ($debut, $fin) {
                                $sansDate->whereNull('date_paiement')
                                    ->whereBetween('created_at', [$debut, $fin]);
                            });
                    });
            });
    }
}
