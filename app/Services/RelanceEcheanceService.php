<?php

namespace App\Services;

use App\Models\AnneeScolaire;
use App\Models\AppNotification;
use App\Models\Facture;
use App\Models\RelanceEcheance;
use App\Services\ParametreService;
use App\Notifications\RelanceEcheanceNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Service RelanceEcheanceService — campagnes de rappels par email.
 *
 * Une campagne parcourt les factures d'une année et envoie un email aux
 * parents dont la facture n'est pas soldée et qui ont au moins une échéance
 * en retard ou proche. Chaque envoi est journalisé dans relances_echeances,
 * qu'il réussisse (statut « envoyee ») ou échoue (statut « echec »).
 *
 * Garde-fous :
 *  - verrou de cache par année : une seule campagne simultanée ;
 *  - anti-doublon : une relance déjà envoyée dans la fenêtre de cooldown,
 *    ou déjà tentée le jour même, est ignorée ;
 *  - seules les factures avec un email parent valide sont traitées.
 */
class RelanceEcheanceService
{
    /**
     * @param  FactureService  $factureService  Calcul des soldes et résumés.
     */
    public function __construct(
        private FactureService $factureService,
        private ?ParametreService $parametreService = null,
    ) {
        $this->parametreService ??= app(ParametreService::class);
    }

    /**
     * Envoie les relances des factures non soldées de l'année.
     * Le verrou évite deux campagnes simultanées pour la même année.
     *
     * Le verrou est libéré dans un bloc finally, même en cas d'exception.
     * Si le verrou est déjà pris, le résultat est renvoyé avec
     * « verrouillee » à true : l'appelant peut informer l'administrateur
     * qu'une campagne est déjà en cours.
     *
     * @return array<string, mixed> Compteurs de la campagne.
     */
    public function envoyer(AnneeScolaire $annee, ?int $ecoleId = null, ?int $classeId = null): array
    {
        $lock = Cache::lock('schoolpay:relances:'.$annee->id, 300);

        if (! $lock->get()) {
            return array_merge($this->resultatVide(), ['verrouillee' => true]);
        }

        try {
            return $this->envoyerSansVerrou($annee, $ecoleId, $classeId);
        } finally {
            $lock->release();
        }
    }

    /**
     * Cœur de la campagne, exécuté sous verrou.
     *
     * Ordre des contrôles par facture :
     *  1. email parent valide ;
     *  2. solde strictement positif ;
     *  3. au moins une échéance en retard ou dans la fenêtre « jours_avant » ;
     *  4. aucune relance récente ni déjà tentée aujourd'hui.
     *
     * @return array<string, mixed>
     */
    private function envoyerSansVerrou(
        AnneeScolaire $annee,
        ?int $ecoleId,
        ?int $classeId
    ): array {
        $factures = $this->facturesCandidates($annee, $ecoleId, $classeId);
        $resultat = $this->resultatVide();
        $resultat['factures_examinees'] = $factures->count();

        if ($factures->isEmpty()) {
            return $resultat;
        }

        // Montants payés de l'année, indexés par élève : une seule requête
        // agrégée pour toutes les factures du lot.
        $montantsPayes = $this->factureService->montantsPayesPourAnnee(
            $annee,
            $factures->pluck('eleve_id')->unique()
        );

        $joursAvant = max(0, (int) $this->parametreService->get('relances.jours_avant', config('schoolpay.relances.jours_avant', 7)));
        $cooldownJours = max(1, (int) $this->parametreService->get('relances.cooldown_jours', config('schoolpay.relances.cooldown_jours', 7)));
        $today = now()->startOfDay();
        $limite = $today->copy()->addDays($joursAvant);

        $factureIds = $factures->pluck('id');

        // Factures relancées avec succès dans la fenêtre de cooldown.
        $relancesRejetees = RelanceEcheance::query()
            ->whereIn('facture_id', $factureIds)
            ->where('statut', 'envoyee')
            ->where('envoye_le', '>=', now()->subDays($cooldownJours)->startOfDay())
            ->pluck('facture_id')
            ->flip();

        // Factures déjà traitées aujourd'hui, quel que soit le statut :
        // évite de renvoyer plusieurs fois dans la même journée.
        $relancesDuJour = RelanceEcheance::query()
            ->whereIn('facture_id', $factureIds)
            ->whereDate('jour', $today->toDateString())
            ->pluck('facture_id')
            ->flip();

        foreach ($factures as $facture) {
            $parent = $facture->parent;

            // Destinataire absent ou email invalide : aucun envoi possible.
            if (! $parent || ! filter_var((string) $parent->email, FILTER_VALIDATE_EMAIL)) {
                $resultat['ignorees_sans_destinataire']++;

                continue;
            }

            $montantPaye = (float) $montantsPayes->get($facture->eleve_id, 0);
            $resume = $this->factureService->resumeFacture($facture, $montantPaye);

            // Facture soldée : rien à réclamer.
            if ($resume['solde'] <= 0.009) {
                $resultat['ignorees_soldees']++;

                continue;
            }

            $lignes = $facture->lignes
                ->filter(fn ($ligne) => $ligne->date_echeance !== null);

            // Échéances dépassées.
            $enRetard = $lignes->filter(
                fn ($ligne) => Carbon::parse($ligne->date_echeance)->startOfDay()->lt($today)
            );

            // Échéances à venir dans la fenêtre de préavis.
            $aVenir = $lignes->filter(function ($ligne) use ($today, $limite) {
                $date = Carbon::parse($ligne->date_echeance)->startOfDay();

                return $date->gte($today) && $date->lte($limite);
            });

            // Ni retard ni échéance proche : relance inutile pour l'instant.
            if ($enRetard->isEmpty() && $aVenir->isEmpty()) {
                $resultat['ignorees_sans_echeance']++;

                continue;
            }

            // Anti-doublon : déjà relancée récemment ou déjà tentée ce jour.
            if ($relancesDuJour->has($facture->id) || $relancesRejetees->has($facture->id)) {
                $resultat['ignorees_recentes']++;

                continue;
            }

            // Le type sert au libellé de l'email et aux statistiques.
            $type = $enRetard->isNotEmpty() ? 'retard' : 'prochaine';

            // Le retard est présenté en premier, puis les échéances proches,
            // le tout trié par date.
            $echeances = $enRetard
                ->merge($aVenir)
                ->sortBy(fn ($ligne) => $ligne->date_echeance?->toDateString() ?? '')
                ->map(fn ($ligne) => [
                    'id' => $ligne->id,
                    'libelle' => $ligne->libelle,
                    'montant' => round((float) $ligne->montant, 2),
                    'date_echeance' => $ligne->date_echeance?->toDateString(),
                ])
                ->values()
                ->all();

            $notification = new RelanceEcheanceNotification(
                $facture,
                $parent,
                $echeances,
                $type,
                $resume
            );

            // Données communes aux deux issues (succès et échec).
            $journal = [
                'facture_id' => $facture->id,
                'facture_reference' => $facture->reference,
                'annee_scolaire_id' => $annee->id,
                'annee_nom' => $annee->nom,
                'parent_id' => $parent->id,
                'eleve_id' => $facture->eleve_id,
                'eleve_nom' => $this->nomEleve($facture),
                'destinataire' => $parent->email,
                'type' => $type,
                'canal' => 'email',
                'echeances' => $echeances,
                'montant_solde' => $resume['solde'],
                'jour' => $today->toDateString(),
            ];

            try {
                // Envoi à la volée : le parent n'est pas authentifié et n'a
                // pas besoin de compte Notifiable pour recevoir l'email.
                Notification::route('mail', $parent->email)->notify($notification);

                // Notification in-app pour le parent concerné.
                AppNotification::create([
                    'user_id' => $parent->id,
                    'type' => 'relance',
                    'title' => 'Relance d\'échéance',
                    'message' => 'Une relance concernant la facture '.$facture->reference.' vous a été envoyée.',
                    'data' => ['facture_id' => $facture->id, 'facture_reference' => $facture->reference],
                ]);

                RelanceEcheance::create($journal + [
                    'statut' => 'envoyee',
                    'envoye_le' => now(),
                ]);

                $resultat['relances_envoyees']++;
                $resultat['montant_relance'] += $resume['solde'];

                if ($type === 'retard') {
                    $resultat['relances_retard']++;
                } else {
                    $resultat['relances_prochaines']++;
                }
            } catch (Throwable $exception) {
                // L'échec est journalisé puis compté : la campagne continue
                // avec les factures suivantes.
                $this->journaliserEchec($journal, $exception);
                $resultat['echecs']++;
            }
        }

        $resultat['montant_relance'] = round($resultat['montant_relance'], 2);

        return $resultat;
    }

    /**
     * Charge les factures candidates avec toutes les relations utiles.
     *
     * Les colonnes sont restreintes pour limiter la mémoire : une campagne
     * peut traiter des centaines de factures.
     *
     * @return Collection<int, Facture>
     */
    private function facturesCandidates(
        AnneeScolaire $annee,
        ?int $ecoleId,
        ?int $classeId
    ): Collection {
        return Facture::query()
            ->where('annee_scolaire_id', $annee->id)
            ->when($ecoleId, fn (Builder $query) => $query->where('ecole_id', $ecoleId))
            ->when($classeId, fn (Builder $query) => $query->where('classe_id', $classeId))
            ->with([
                'anneeScolaire:id,nom,date_debut,date_fin,active',
                'parent:id,nom,email',
                'eleve:id,nom,prenom',
                'ecole:id,nom',
                'classe:id,nom,ecole_id',
                'lignes',
            ])
            ->orderBy('id')
            ->get();
    }

    /**
     * Enregistre une tentative en échec.
     *
     * Le message d'erreur est tronqué à 2 000 caractères pour tenir dans la
     * colonne. Si même cette écriture échoue, l'erreur est seulement
     * rapportée : la campagne ne doit pas s'interrompre pour un problème de
     * journalisation.
     *
     * @param  array<string, mixed>  $journal
     */
    private function journaliserEchec(array $journal, Throwable $exception): void
    {
        try {
            RelanceEcheance::create($journal + [
                'statut' => 'echec',
                'envoye_le' => null,
                'erreur' => mb_substr($exception->getMessage(), 0, 2000),
            ]);
        } catch (Throwable $journalException) {
            report($journalException);
        }
    }

    /**
     * Nom complet de l'élève avec repli « Élève ».
     */
    private function nomEleve(Facture $facture): string
    {
        $nom = trim(($facture->eleve?->nom ?? '').' '.($facture->eleve?->prenom ?? ''));

        return $nom !== '' ? $nom : 'Élève';
    }

    /**
     * Structure de résultat initiale (tous compteurs à zéro).
     *
     * Centralisée ici pour garantir que tous les retours de campagne
     * exposent exactement les mêmes clés, y compris en cas de verrou.
     *
     * @return array<string, mixed>
     */
    private function resultatVide(): array
    {
        return [
            'factures_examinees' => 0,
            'relances_envoyees' => 0,
            'relances_retard' => 0,
            'relances_prochaines' => 0,
            'ignorees_soldees' => 0,
            'ignorees_sans_echeance' => 0,
            'ignorees_recentes' => 0,
            'ignorees_sans_destinataire' => 0,
            'echecs' => 0,
            'montant_relance' => 0.0,
            'verrouillee' => false,
        ];
    }
}
