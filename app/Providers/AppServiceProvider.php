<?php

namespace App\Providers;

use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\Ecole;
use App\Models\Eleve;
use App\Models\Facture;
use App\Models\FraisScolaire;
use App\Models\Paiement;
use App\Models\User;
use App\Services\DashboardCacheService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

/**
 * Fournisseur de services applicatif.
 *
 * Rôle unique ici : déclarer les limiteurs de débit (« rate limiters »)
 * nommés, consommés par le middleware « throttle:nom » dans les routes.
 *
 * Deux familles de clés de limitation coexistent :
 *  - par utilisateur authentifié (getKey) lorsqu'un token est présent ;
 *  - par adresse IP pour les routes publiques (connexion, inscription,
 *    réinitialisation, vérification de reçu, webhooks prestataire).
 *
 * Les routes sensibles combinent souvent deux limites : une fenêtre courte
 * (anti-rafale) et une fenêtre longue (anti-abus persistant).
 */
class AppServiceProvider extends ServiceProvider
{
    /**
     * Enregistrement des services dans le conteneur.
     *
     * Aucun binding personnalisé : les dépendances sont résolues par
     * l'auto-injection de Laravel.
     */
    public function register(): void
    {
        //
    }

    /**
     * Amorçage : définition des limiteurs de débit nommés.
     */
    public function boot(): void
    {
        $this->registerDashboardCacheInvalidation();

        /*
         * Connexion.
         * Double clé : « email + IP » (5/min) pour freiner une attaque ciblée
         * sur un compte, et « IP » (30/min) pour freiner le balayage de
         * plusieurs comptes depuis un même poste. L'email est normalisé
         * (minuscules, 255 caractères max) pour éviter les contournements
         * par casse ou par chaîne géante.
         */
        RateLimiter::for('login', function (Request $request) {
            $email = $request->input('email');
            $email = is_string($email) ? Str::substr(Str::lower($email), 0, 255) : '';
            $ip = (string) $request->ip();

            return [
                Limit::perMinute(5)->by($email.'|'.$ip),
                Limit::perMinute(30)->by($ip),
            ];
        });

        /*
         * Inscription.
         * Limitation uniquement par IP : un visiteur crée au plus 5 comptes
         * par minute et 60 par heure, ce qui bloque les créations en série.
         */
        RateLimiter::for('register', function (Request $request) {
            $ip = (string) $request->ip();

            return [
                Limit::perMinute(5)->by($ip),
                Limit::perHour(60)->by($ip),
            ];
        });

        /*
         * Demande d'email de réinitialisation de mot de passe.
         * Volontairement plus strict que la connexion : 3 demandes/min par
         * couple email+IP et 10/heure par IP, pour éviter le spam d'emails.
         */
        RateLimiter::for('password-email', function (Request $request) {
            $email = $request->input('email');
            $email = is_string($email) ? Str::substr(Str::lower($email), 0, 255) : '';
            $ip = (string) $request->ip();

            return [
                Limit::perMinute(3)->by('password-email|'.$email.'|'.$ip),
                Limit::perHour(10)->by('password-email-ip|'.$ip),
            ];
        });

        /*
         * Soumission du nouveau mot de passe.
         * 5 tentatives/minute par email+IP et 20/minute par IP : le jeton
         * signé reste le contrôle principal, la limite protège des essais
         * répétés de jetons invalides.
         */
        RateLimiter::for('password-reset', function (Request $request) {
            $email = $request->input('email');
            $email = is_string($email) ? Str::substr(Str::lower($email), 0, 255) : '';
            $ip = (string) $request->ip();

            return [
                Limit::perMinute(5)->by('password-reset|'.$email.'|'.$ip),
                Limit::perMinute(20)->by('password-reset-ip|'.$ip),
            ];
        });

        /*
         * Renvoi de l'email de vérification d'adresse.
         * Clé = identifiant utilisateur si connecté, sinon IP.
         * 3/minute et 10/heure pour éviter d'inonder une boîte mail.
         */
        RateLimiter::for('email-verification', function (Request $request) {
            $key = $request->user()?->getKey() ?: (string) $request->ip();

            return [
                Limit::perMinute(3)->by('email-verification|'.$key),
                Limit::perHour(10)->by('email-verification-hour|'.$key),
            ];
        });

        /*
         * Limite globale de l'API authentifiée : 120 requêtes/minute par
         * utilisateur (ou par IP pour les appels anonymes autorisés).
         */
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(120)->by(
                $request->user()?->getKey() ?: (string) $request->ip()
            );
        });

        /*
         * Initiation de paiement : 10/minute par utilisateur/IP.
         * Protège le prestataire externe et limite les créations de
         * transactions en série.
         */
        RateLimiter::for('payments', function (Request $request) {
            return Limit::perMinute(10)->by(
                $request->user()?->getKey() ?: (string) $request->ip()
            );
        });

        /*
         * Mise à jour du profil : 10/minute, suffisant pour un usage normal
         * tout en freinant les scripts de modification en boucle.
         */
        RateLimiter::for('profile', function (Request $request) {
            return Limit::perMinute(10)->by(
                $request->user()?->getKey() ?: (string) $request->ip()
            );
        });

        /*
         * Envoi d'un code OTP par SMS (coût réel chez le fournisseur).
         * 3/minute et 10/heure par utilisateur/IP. Une seconde protection
         * (cooldown applicatif, OtpCooldownException) s'ajoute côté service.
         */
        RateLimiter::for('otp-send', function (Request $request) {
            $key = $request->user()?->getKey() ?: (string) $request->ip();

            return [
                Limit::perMinute(3)->by('otp-send|'.$key),
                Limit::perHour(10)->by('otp-send-hour|'.$key),
            ];
        });

        /*
         * Vérification d'un code OTP.
         * Plus permissif que l'envoi (10/minute, 60/heure) car l'utilisateur
         * peut se tromper, tout en limitant la force brute. Le compteur de
         * tentatives du modèle OtpTelephone ajoute une seconde barrière.
         */
        RateLimiter::for('otp-verify', function (Request $request) {
            $key = $request->user()?->getKey() ?: (string) $request->ip();

            return [
                Limit::perMinute(10)->by('otp-verify|'.$key),
                Limit::perHour(60)->by('otp-verify-hour|'.$key),
            ];
        });

        /*
         * Consultation des rapports : 30/minute (lecture fréquente mais
         * coûteuse en agrégations SQL).
         */
        RateLimiter::for('reports', function (Request $request) {
            return Limit::perMinute(30)->by(
                $request->user()?->getKey() ?: (string) $request->ip()
            );
        });

        /*
         * Export de rapports : 5/minute. Les exports génèrent des fichiers
         * volumineux ; la limite protège la mémoire et le disque.
         */
        RateLimiter::for('report-exports', function (Request $request) {
            return Limit::perMinute(5)->by(
                $request->user()?->getKey() ?: (string) $request->ip()
            );
        });

        /*
         * Consultation du journal d'audit : 30/minute par administrateur.
         */
        RateLimiter::for('journal-audit', function (Request $request) {
            return Limit::perMinute(30)->by(
                $request->user()?->getKey() ?: (string) $request->ip()
            );
        });

        /*
         * Campagnes de relances : 5/minute. Chaque campagne peut envoyer
         * des dizaines d'emails/SMS ; la limite évite les envois massifs
         * accidentels ou malveillants.
         */
        RateLimiter::for('relances', function (Request $request) {
            return Limit::perMinute(5)->by(
                $request->user()?->getKey() ?: (string) $request->ip()
            );
        });

        /*
         * Liste et téléchargement des reçus : 10/minute par utilisateur.
         */
        RateLimiter::for('receipts', function (Request $request) {
            return Limit::perMinute(10)->by(
                $request->user()?->getKey() ?: (string) $request->ip()
            );
        });

        /*
         * Vérification publique d'un reçu (page accessible sans compte).
         * Clé = IP uniquement : 30/minute et 300/heure, assez large pour un
         * établissement qui scanne des QR codes en série, mais borné.
         */
        RateLimiter::for('receipt-verification', function (Request $request) {
            $ip = (string) $request->ip();

            return [
                Limit::perMinute(30)->by('receipt-verification|'.$ip),
                Limit::perHour(300)->by('receipt-verification-hour|'.$ip),
            ];
        });

        /*
         * Lecture de la configuration de paiement (clé publique, moyens
         * disponibles) : 30/minute par IP.
         */
        RateLimiter::for('paiement-configuration', function (Request $request) {
            return Limit::perMinute(30)->by('paiement-configuration|'.(string) $request->ip());
        });

        /*
         * Retour utilisateur depuis la page du prestataire : 30/minute par IP.
         */
        RateLimiter::for('paiement-retour', function (Request $request) {
            return Limit::perMinute(30)->by('paiement-retour|'.(string) $request->ip());
        });

        /*
         * Webhooks prestataire : 120/minute et 1200/heure par IP.
         * Volontairement élevé (les prestataires peuvent regrouper les
         * notifications) mais borné pour absorber un pic anormal.
         * L'authenticité est vérifiée séparément par signature.
         */
        RateLimiter::for('paiement-webhook', function (Request $request) {
            $ip = (string) $request->ip();

            return [
                Limit::perMinute(120)->by('paiement-webhook|'.$ip),
                Limit::perHour(1200)->by('paiement-webhook-hour|'.$ip),
            ];
        });

        /*
         * Simulation de paiement (environnement de démonstration) :
         * 20/minute par IP.
         */
        RateLimiter::for('paiement-simulation', function (Request $request) {
            return Limit::perMinute(20)->by('paiement-simulation|'.(string) $request->ip());
        });

        /*
         * Consultation du statut d'un paiement par son auteur :
         * 30/minute et 300/heure, car le frontend interroge régulièrement
         * pendant l'attente de confirmation.
         */
        RateLimiter::for('paiement-statut', function (Request $request) {
            $key = $request->user()?->getKey() ?: (string) $request->ip();

            return [
                Limit::perMinute(30)->by('paiement-statut|'.$key),
                Limit::perHour(300)->by('paiement-statut-hour|'.$key),
            ];
        });
    }

    /**
     * Invalide le cache de lecture dès qu'une donnée affichée change.
     *
     * Les indicateurs du tableau de bord et les listes de référence sont mis
     * en cache (voir DashboardCacheService). Plutôt que d'appeler une méthode
     * d'invalidation dans chaque contrôleur, on écoute les événements des
     * modèles concernés : toute création, modification ou suppression rend
     * le cache obsolète, quel que soit le point d'entrée (superadmin, parent,
     * paiement, facture, reçu).
     */
    private function registerDashboardCacheInvalidation(): void
    {
        $flush = static function (): void {
            app(DashboardCacheService::class)->forget();
        };

        $models = [
            AnneeScolaire::class,
            Classe::class,
            Ecole::class,
            Eleve::class,
            Facture::class,
            FraisScolaire::class,
            Paiement::class,
            User::class,
        ];

        foreach ($models as $model) {
            $model::saved($flush);
            $model::deleted($flush);
        }
    }
}
