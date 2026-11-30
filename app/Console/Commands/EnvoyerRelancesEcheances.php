<?php

namespace App\Console\Commands;

use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\Ecole;
use App\Services\RelanceEcheanceService;
use Illuminate\Console\Command;

/**
 * Commande d'envoi des relances d'échéances.
 *
 * Utilisation :
 *   php artisan schoolpay:relancer-echeances
 *   php artisan schoolpay:relancer-echeances --annee=3 --ecole=2 --classe=7
 *
 * Sans option `--annee`, l'année active est utilisée. Les options `--ecole`
 * et `--classe` restreignent le périmètre et doivent être cohérentes entre
 * elles.
 *
 * La commande ne contient aucune logique métier : la sélection des factures,
 * le cooldown et l'envoi sont délégués à RelanceEcheanceService, partagé avec
 * l'action manuelle du contrôleur super admin. Cela garantit les mêmes règles
 * quel que soit le point de déclenchement.
 *
 * Elle est planifiée quotidiennement (routes/console.php) avec
 * `withoutOverlapping`.
 */
class EnvoyerRelancesEcheances extends Command
{
    /**
     * Nom et options de la commande.
     *
     * @var string
     */
    protected $signature = 'schoolpay:relancer-echeances
        {--annee= : ID de l’année scolaire (année active par défaut)}
        {--ecole= : ID de l’école}
        {--classe= : ID de la classe}';

    /**
     * @var string
     */
    protected $description = 'Envoie les relances d’échéances aux parents des factures non soldées.';

    /**
     * Exécute la commande.
     *
     * Toute erreur de saisie (identifiant non numérique, entité inexistante,
     * classe hors école) interrompt l'exécution avant le moindre envoi.
     *
     * @param  RelanceEcheanceService  $service  Service injecté par le conteneur.
     * @return int Code de sortie.
     */
    public function handle(RelanceEcheanceService $service): int
    {
        $annee = $this->resoudreAnnee();

        if (! $annee) {
            return self::FAILURE;
        }

        $ecoleId = $this->optionEntier('ecole');
        $classeId = $this->optionEntier('classe');

        // Une option fournie mais non convertible en entier est une erreur,
        // pas un « filtre absent ».
        if ($this->option('ecole') !== null && $ecoleId === null) {
            $this->error('L’option --ecole doit être un identifiant numérique valide.');

            return self::FAILURE;
        }

        if ($this->option('classe') !== null && $classeId === null) {
            $this->error('L’option --classe doit être un identifiant numérique valide.');

            return self::FAILURE;
        }

        if ($ecoleId !== null && ! Ecole::whereKey($ecoleId)->exists()) {
            $this->error("L’école #{$ecoleId} n’existe pas.");

            return self::FAILURE;
        }

        if ($classeId !== null) {
            $classe = Classe::find($classeId);

            if (! $classe) {
                $this->error("La classe #{$classeId} n’existe pas.");

                return self::FAILURE;
            }

            // Cohérence du périmètre : évite d'envoyer à une classe d'une
            // autre école que celle demandée.
            if ($ecoleId !== null && (int) $classe->ecole_id !== $ecoleId) {
                $this->error('La classe sélectionnée n’appartient pas à cette école.');

                return self::FAILURE;
            }
        }

        $resultat = $service->envoyer($annee, $ecoleId, $classeId);

        // Un verrou actif indique qu'une campagne concurrente tourne déjà.
        if ($resultat['verrouillee']) {
            $this->warn('Une autre campagne de relances est déjà en cours pour cette année.');

            return self::FAILURE;
        }

        $this->info("Année {$annee->nom} : {$resultat['factures_examinees']} facture(s) examinée(s).");
        $this->line(
            "Relances envoyées : {$resultat['relances_envoyees']} "
            ."({$resultat['relances_retard']} en retard, {$resultat['relances_prochaines']} à venir)."
        );
        // Détail des motifs d'exclusion : utile pour vérifier le cooldown.
        $this->line(
            "Factures ignorées : {$resultat['ignorees_recentes']} déjà relancée(s) récemment, "
            ."{$resultat['ignorees_soldees']} soldée(s), "
            ."{$resultat['ignorees_sans_echeance']} sans échéance dans la fenêtre, "
            ."{$resultat['ignorees_sans_destinataire']} sans destinataire."
        );
        $this->line('Montant concerné par les relances : '.number_format((float) $resultat['montant_relance'], 0, ',', ' ').' FCFA.');

        if ($resultat['echecs'] > 0) {
            $this->warn("{$resultat['echecs']} relance(s) ont échoué et ont été journalisées.");
        }

        // Échec global uniquement si aucune relance n'a pu partir : un succès
        // partiel reste un succès, les échecs étant déjà journalisés.
        if ($resultat['echecs'] > 0 && $resultat['relances_envoyees'] === 0) {
            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * Détermine l'année scolaire cible.
     *
     * Priorité à l'option `--annee`, sinon l'année marquée active. Un
     * identifiant non numérique ou inexistant produit un message et null.
     */
    private function resoudreAnnee(): ?AnneeScolaire
    {
        $anneeOption = $this->option('annee');

        if ($anneeOption !== null && $anneeOption !== '') {
            if (! ctype_digit((string) $anneeOption)) {
                $this->error('L’option --annee doit être un identifiant numérique valide.');

                return null;
            }

            $annee = AnneeScolaire::find((int) $anneeOption);

            if (! $annee) {
                $this->error("L’année scolaire #{$anneeOption} n’existe pas.");

                return null;
            }

            return $annee;
        }

        $annee = AnneeScolaire::where('active', true)->first();

        if (! $annee) {
            $this->error('Aucune année scolaire active. Précisez une année avec --annee.');

            return null;
        }

        return $annee;
    }

    /**
     * Convertit une option en entier positif, ou null si absente/invalide.
     *
     * `ctype_digit` rejette les signes et les décimales, ce qui évite des
     * conversions surprenantes comme « 3abc » → 3.
     */
    private function optionEntier(string $nom): ?int
    {
        $valeur = $this->option($nom);

        if ($valeur === null || $valeur === '') {
            return null;
        }

        return ctype_digit((string) $valeur) ? (int) $valeur : null;
    }
}
