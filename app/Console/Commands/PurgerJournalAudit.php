<?php

namespace App\Console\Commands;

use App\Models\JournalAudit;
use Illuminate\Console\Command;

/**
 * Commande de purge du journal d'audit.
 *
 * Utilisation :
 *   php artisan schoolpay:purger-journal-audit
 *   php artisan schoolpay:purger-journal-audit --jours=90 --dry-run
 *
 * La rétention par défaut vient de `schoolpay.audit.retention_jours` (365
 * jours). Un plancher de 30 jours est imposé : une purge trop agressive
 * détruirait la valeur probante du journal, c'est pourquoi une valeur
 * inférieure est refusée plutôt que silencieusement corrigée.
 *
 * L'option `--dry-run` permet de vérifier le volume avant suppression.
 * La commande est planifiée chaque nuit à 03:15.
 */
class PurgerJournalAudit extends Command
{
    /**
     * Nom et options de la commande.
     *
     * @var string
     */
    protected $signature = 'schoolpay:purger-journal-audit
        {--jours= : Nombre de jours à conserver (minimum 30)}
        {--dry-run : Compter les entrées à supprimer sans les effacer}';

    /**
     * @var string
     */
    protected $description = 'Purge les entrées du journal d’audit au-delà de la période de rétention.';

    /**
     * Exécute la commande.
     *
     * La limite est placée au début de journée : toutes les entrées antérieures
     * à cette date sont supprimées, ce qui rend le découpage prévisible.
     *
     * @return int Code de sortie.
     */
    public function handle(): int
    {
        $jours = $this->resoudreJours();

        if ($jours === null) {
            return self::FAILURE;
        }

        $limite = now()->subDays($jours)->startOfDay();
        $query = JournalAudit::query()->where('created_at', '<', $limite);

        // Comptage préalable : sert au mode simulation et au message final.
        $nombre = (clone $query)->count();

        if ((bool) $this->option('dry-run')) {
            $this->info("{$nombre} entrée(s) seraient supprimées avant le {$limite->format('d/m/Y à H:i')}.");

            return self::SUCCESS;
        }

        if ($nombre === 0) {
            $this->info('Aucune entrée à purger dans le journal d’audit.');

            return self::SUCCESS;
        }

        // Suppression en une requête, sans charger les modèles en mémoire.
        $supprimees = $query->delete();

        $this->info("{$supprimees} entrée(s) du journal d’audit supprimée(s) avant le {$limite->format('d/m/Y à H:i')}.");

        return self::SUCCESS;
    }

    /**
     * Détermine la durée de rétention à appliquer.
     *
     * Une valeur non numérique est ramenée à -1 pour déclencher le refus,
     * plutôt que d'être interprétée comme 0.
     */
    private function resoudreJours(): ?int
    {
        $option = $this->option('jours');
        $jours = $option === null || $option === ''
            ? (int) config('schoolpay.audit.retention_jours', 365)
            : (ctype_digit((string) $option) ? (int) $option : -1);

        if ($jours < 30) {
            $this->error('La rétention du journal d’audit doit être d’au moins 30 jours.');

            return null;
        }

        return $jours;
    }
}
