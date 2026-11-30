<?php

namespace App\Console\Commands;

use App\Models\OtpTelephone;
use Illuminate\Console\Command;

/**
 * Commande de purge des codes OTP téléphone.
 *
 * Utilisation :
 *   php artisan schoolpay:purger-otp-telephone
 *   php artisan schoolpay:purger-otp-telephone --jours=3 --dry-run
 *
 * Les codes OTP sont à durée de vie courte et contiennent, avec les adresses
 * IP associées, des données à caractère personnel. Les conserver au-delà du
 * nécessaire n'apporte rien et augmente la surface de risque.
 *
 * La rétention par défaut vient de `schoolpay.otp.purge_jours` (7 jours), avec
 * un plancher de 1 jour. La commande est planifiée chaque nuit à 03:30.
 */
class PurgerOtpTelephone extends Command
{
    /**
     * Nom et options de la commande.
     *
     * @var string
     */
    protected $signature = 'schoolpay:purger-otp-telephone
        {--jours= : Nombre de jours à conserver (minimum 1)}
        {--dry-run : Compter les entrées à supprimer sans les effacer}';

    /**
     * @var string
     */
    protected $description = 'Purge les codes OTP téléphone anciens et leurs adresses IP.';

    /**
     * Exécute la commande.
     *
     * Contrairement au journal d'audit, la limite n'est pas ramenée au début
     * de journée : on conserve exactement N×24 heures d'historique.
     *
     * @return int Code de sortie.
     */
    public function handle(): int
    {
        $jours = $this->resoudreJours();

        if ($jours === null) {
            return self::FAILURE;
        }

        $limite = now()->subDays($jours);
        $query = OtpTelephone::query()->where('created_at', '<', $limite);
        $nombre = (clone $query)->count();

        if ((bool) $this->option('dry-run')) {
            $this->info(
                "{$nombre} code(s) OTP seraient supprimés avant le "
                .$limite->format('d/m/Y à H:i').'.'
            );

            return self::SUCCESS;
        }

        if ($nombre === 0) {
            $this->info('Aucun code OTP à purger.');

            return self::SUCCESS;
        }

        // Suppression en masse, sans hydratation des modèles.
        $supprimes = $query->delete();

        $this->info(
            "{$supprimes} code(s) OTP supprimé(s) avant le "
            .$limite->format('d/m/Y à H:i').'.'
        );

        return self::SUCCESS;
    }

    /**
     * Détermine la durée de rétention à appliquer.
     *
     * L'option explicite doit être un entier d'au moins 1 ; la configuration,
     * elle, est simplement plancherée à 1 pour rester exploitable.
     */
    private function resoudreJours(): ?int
    {
        $option = $this->option('jours');

        if ($option === null || $option === '') {
            return max(1, (int) config('schoolpay.otp.purge_jours', 7));
        }

        if (! ctype_digit((string) $option) || (int) $option < 1) {
            $this->error('La durée de purge des codes OTP doit être d’au moins 1 jour.');

            return null;
        }

        return (int) $option;
    }
}
