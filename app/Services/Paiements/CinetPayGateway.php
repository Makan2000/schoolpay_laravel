<?php

namespace App\Services\Paiements;

use App\Exceptions\PaiementConfigurationException;
use App\Exceptions\PaiementException;
use App\Exceptions\PaiementSecuriteException;
use App\Exceptions\PaiementVerificationException;
use App\Models\Paiement;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Intégration de l'API REST CinetPay v1.
 *
 * Le montant et la référence sont toujours ceux enregistrés localement.
 * Le webhook n'est qu'un signal : le statut définitif provient uniquement
 * de GET /v1/payment/{merchant_transaction_id}.
 *
 * Points clés :
 *  - authentification OAuth avec mise en cache du jeton ;
 *  - configuration strictement validée (clé live/test cohérente avec
 *    l'environnement, HTTPS, pays ML, devise XOF, URLs absolues) ;
 *  - toute divergence de référence, de transaction, de montant ou de devise
 *    lève une PaiementSecuriteException et bloque la validation.
 */
class CinetPayGateway implements PaiementGateway
{
    /**
     * Identifiant technique du pilote.
     */
    public function nom(): string
    {
        return 'cinetpay';
    }

    /**
     * Valide l'ensemble de la configuration CinetPay avant tout appel.
     *
     * Contrôles :
     *  - clé et mot de passe API présents ;
     *  - environnement sandbox/production reconnu ;
     *  - cohérence clé (sk_live_ / sk_test_) et environnement ;
     *  - URL de base HTTPS valide ;
     *  - pays ML et devise XOF (paramétrage du compte SchoolPay) ;
     *  - canal éventuel parmi PUSH, OTP, QRCODE ;
     *  - URLs de retour et de webhook absolues, HTTPS en production,
     *    et webhook limité à 120 caractères (contrainte CinetPay).
     *
     * @throws PaiementConfigurationException Au premier contrôle échoué.
     */
    public function verifierConfiguration(): void
    {
        $apiKey = trim((string) config('schoolpay.paiement.cinetpay.api_key'));
        $apiPassword = trim((string) config('schoolpay.paiement.cinetpay.api_password'));

        if ($apiKey === '' || $apiPassword === '') {
            throw new PaiementConfigurationException(
                'CinetPay n’est pas configuré. Renseignez CINETPAY_API_KEY et CINETPAY_API_PASSWORD.'
            );
        }

        $environnement = (string) config('schoolpay.paiement.cinetpay.environnement', 'sandbox');

        if (! in_array($environnement, ['sandbox', 'production'], true)) {
            throw new PaiementConfigurationException(
                'CINETPAY_ENVIRONNEMENT doit valoir "sandbox" ou "production".'
            );
        }

        // Une clé de production en sandbox (ou l'inverse) produirait des
        // erreurs d'authentification difficiles à diagnostiquer.
        if (str_starts_with($apiKey, 'sk_live_') && $environnement !== 'production') {
            throw new PaiementConfigurationException(
                'Une clé de production CinetPay ne peut pas être utilisée en sandbox.'
            );
        }

        if (str_starts_with($apiKey, 'sk_test_') && $environnement === 'production') {
            throw new PaiementConfigurationException(
                'Une clé sandbox CinetPay ne peut pas être utilisée en production.'
            );
        }

        $baseUrl = $this->baseUrl();
        $scheme = parse_url($baseUrl, PHP_URL_SCHEME);

        // Aucun appel ne doit partir en clair : HTTPS obligatoire.
        if (filter_var($baseUrl, FILTER_VALIDATE_URL) === false || $scheme !== 'https') {
            throw new PaiementConfigurationException(
                'L’URL de base CinetPay doit être une URL HTTPS valide.'
            );
        }

        // Le compte est paramétré pour le Mali (Mobile Money local).
        if ((string) config('schoolpay.paiement.cinetpay.pays', 'ML') !== 'ML'
            || (string) config('schoolpay.paiement.cinetpay.devise', 'XOF') !== 'XOF') {
            throw new PaiementConfigurationException(
                'Ce compte SchoolPay est configuré pour le Mali : pays ML et devise XOF.'
            );
        }

        $canal = trim((string) config('schoolpay.paiement.cinetpay.canal'));

        if ($canal !== '' && ! in_array(strtoupper($canal), ['PUSH', 'OTP', 'QRCODE'], true)) {
            throw new PaiementConfigurationException(
                'CINETPAY_CANAL doit valoir PUSH, OTP ou QRCODE.'
            );
        }

        // Contrainte imposée par l'API CinetPay sur notify_url.
        if (mb_strlen((string) config('schoolpay.paiement.webhook_url')) > 120) {
            throw new PaiementConfigurationException(
                'L’URL de notification CinetPay ne peut pas dépasser 120 caractères.'
            );
        }

        foreach (['retour_url', 'webhook_url'] as $cle) {
            $url = trim((string) config('schoolpay.paiement.'.$cle));

            if ($url === '' || filter_var($url, FILTER_VALIDATE_URL) === false) {
                throw new PaiementConfigurationException(
                    'Les URL de retour et de notification CinetPay doivent être des URL absolues.'
                );
            }

            if (app()->environment('production')
                && parse_url($url, PHP_URL_SCHEME) !== 'https') {
                throw new PaiementConfigurationException(
                    'Les URL de retour et de notification CinetPay doivent utiliser HTTPS en production.'
                );
            }
        }
    }

    /**
     * Crée une intention de paiement (POST /v1/payment).
     *
     * Vérifications à la réponse :
     *  - payment_url présente, absolue et en HTTPS ;
     *  - transaction_id présent ;
     *  - merchant_transaction_id identique à notre référence (hash_equals).
     *
     * @throws PaiementException|PaiementVerificationException|PaiementSecuriteException
     */
    public function initier(Paiement $paiement): InitialisationPaiement
    {
        $this->verifierConfiguration();

        $paiement->loadMissing(['parent', 'eleve', 'ecole']);

        // CinetPay exige un email client valide.
        $email = trim((string) $paiement->parent?->email);

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new PaiementException(
                'Une adresse email valide est requise pour initier le paiement CinetPay.'
            );
        }

        [$prenom, $nom] = $this->separerNom((string) $paiement->parent?->nom);
        $retour = $this->urlRetour($paiement);
        $notification = (string) config('schoolpay.paiement.webhook_url');

        // success_url et failed_url sont limitées à 120 caractères par l'API.
        if (mb_strlen($retour) > 120) {
            throw new PaiementConfigurationException(
                'L’URL de retour CinetPay ne peut pas dépasser 120 caractères.'
            );
        }

        $charge = [
            'currency' => (string) config('schoolpay.paiement.cinetpay.devise', 'XOF'),
            'merchant_transaction_id' => $paiement->reference_transaction,
            // XOF n'a pas de décimales : conversion explicite en entier.
            'amount' => (int) round((float) $paiement->montant),
            'lang' => 'fr',
            'designation' => $this->designation($paiement),
            'client_email' => $email,
            'client_first_name' => $prenom,
            'client_last_name' => $nom,
            'success_url' => $retour,
            'failed_url' => $retour,
            'notify_url' => $notification,
        ];

        // Canal Mobile Money optionnel (PUSH, OTP, QRCODE).
        $canal = strtoupper(trim((string) config('schoolpay.paiement.cinetpay.canal')));

        if ($canal !== '') {
            $charge['channel'] = $canal;
        }

        // Le numéro n'est envoyé que s'il est au format E.164 strict.
        if (is_string($paiement->telephone_paiement)
            && preg_match('/^\+\d{8,15}$/', $paiement->telephone_paiement) === 1) {
            $charge['client_phone_number'] = $paiement->telephone_paiement;
        }

        $donnees = $this->requete('POST', '/v1/payment', $charge);
        $url = $donnees['payment_url'] ?? null;
        $transactionId = $donnees['transaction_id'] ?? null;
        $reference = $donnees['merchant_transaction_id'] ?? null;

        // Lien de paiement absent ou non HTTPS : réponse inexploitable.
        if (! is_string($url) || filter_var($url, FILTER_VALIDATE_URL) === false
            || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            $this->journaliserErreur('initialisation', $donnees);

            throw new PaiementVerificationException(
                'CinetPay n’a pas retourné de lien de paiement valide.'
            );
        }

        if (! is_string($transactionId) || $transactionId === '') {
            $this->journaliserErreur('initialisation', $donnees);

            throw new PaiementVerificationException(
                'CinetPay n’a pas retourné d’identifiant de transaction.'
            );
        }

        // La référence renvoyée doit être exactement la nôtre.
        if (is_string($reference) && $reference !== ''
            && ! hash_equals($paiement->reference_transaction, $reference)) {
            throw new PaiementSecuriteException(
                'La référence retournée par CinetPay ne correspond pas au paiement.'
            );
        }

        return new InitialisationPaiement(
            url: $url,
            transactionId: $transactionId,
            meta: [
                'initiation' => [
                    'code' => $donnees['code'] ?? null,
                    'statut' => $donnees['status'] ?? null,
                    'transaction_id' => $transactionId,
                    'payment_token' => $donnees['payment_token'] ?? null,
                    'notify_token' => $donnees['notify_token'] ?? null,
                    'details' => $donnees['details'] ?? null,
                    'initie_le' => now()->toIso8601String(),
                ],
            ]
        );
    }

    /**
     * Interroge le statut réel (GET /v1/payment/{référence}).
     *
     * Contrôles de sécurité avant toute traduction de statut :
     *  - la référence renvoyée doit être identique à la nôtre ;
     *  - l'identifiant de transaction ne doit pas changer ;
     *  - un SUCCESS doit contenir référence ET transaction.
     *
     * Traduction des statuts CinetPay :
     *  - SUCCESS → valide ;
     *  - FAILED, EXPIRED, INSUFFICIENT_BALANCE, NOT_ALLOWED, OTP_ERROR,
     *    OTP_EXPIRED, USER_NOT_FOUND, USER_IS_BLOCKED → echoue ;
     *  - tout le reste → en_attente.
     *
     * @throws PaiementSecuriteException En cas de divergence.
     */
    public function verifier(Paiement $paiement): VerificationPaiement
    {
        $this->verifierConfiguration();

        $donnees = $this->requete(
            'GET',
            '/v1/payment/'.rawurlencode((string) $paiement->reference_transaction)
        );

        $statutBrut = strtoupper((string) ($donnees['status'] ?? ''));
        $reference = $donnees['merchant_transaction_id'] ?? null;
        $transactionId = $donnees['transaction_id'] ?? null;

        if (is_string($reference) && $reference !== ''
            && ! hash_equals((string) $paiement->reference_transaction, $reference)) {
            throw new PaiementSecuriteException(
                'CinetPay a confirmé une référence de transaction différente.'
            );
        }

        if (is_string($transactionId) && $transactionId !== ''
            && $paiement->prestataire_transaction_id
            && ! hash_equals((string) $paiement->prestataire_transaction_id, $transactionId)) {
            throw new PaiementSecuriteException(
                'CinetPay a confirmé un identifiant de transaction différent.'
            );
        }

        // Un succès sans identifiants ne peut pas être rattaché au paiement.
        if ($statutBrut === 'SUCCESS'
            && (! is_string($reference) || $reference === ''
                || ! is_string($transactionId) || $transactionId === '')) {
            throw new PaiementSecuriteException(
                'La confirmation CinetPay ne contient pas les identifiants attendus.'
            );
        }

        $montant = is_numeric($donnees['amount'] ?? null)
            ? (float) $donnees['amount']
            : null;
        $devise = is_string($donnees['currency'] ?? null)
            ? strtoupper($donnees['currency'])
            : null;

        $statut = match ($statutBrut) {
            'SUCCESS' => VerificationPaiement::VALIDE,
            'FAILED', 'EXPIRED', 'INSUFFICIENT_BALANCE', 'NOT_ALLOWED',
            'OTP_ERROR', 'OTP_EXPIRED', 'USER_NOT_FOUND', 'USER_IS_BLOCKED' => VerificationPaiement::ECHOUE,
            default => VerificationPaiement::EN_ATTENTE,
        };

        $message = $donnees['message'] ?? $donnees['description'] ?? null;

        return new VerificationPaiement(
            statut: $statut,
            montant: $montant,
            devise: $devise,
            transactionId: is_string($transactionId) ? $transactionId : null,
            meta: [
                'verification' => [
                    'code' => $donnees['code'] ?? null,
                    'statut' => $statutBrut,
                    'transaction_id' => $transactionId,
                    'merchant_transaction_id' => $reference,
                    'verifie_le' => now()->toIso8601String(),
                ],
            ],
            message: is_string($message) ? mb_substr($message, 0, 255) : null
        );
    }

    /**
     * Sépare un nom complet en prénom + nom.
     *
     * Le premier mot devient le prénom, le reste le nom. Les valeurs trop
     * courtes (moins de 2 caractères) sont remplacées par des replis, et le
     * tout est borné à 255 caractères pour respecter l'API.
     *
     * @return array{0: string, 1: string} [prénom, nom]
     */
    private function separerNom(string $nomComplet): array
    {
        $parties = preg_split('/\s+/u', trim($nomComplet)) ?: [];
        $prenom = $parties[0] ?? 'Parent';
        $nom = count($parties) > 1 ? implode(' ', array_slice($parties, 1)) : $prenom;

        if (mb_strlen($prenom) < 2) {
            $prenom = 'Parent';
        }

        if (mb_strlen($nom) < 2) {
            $nom = 'SchoolPay';
        }

        return [mb_substr($prenom, 0, 255), mb_substr($nom, 0, 255)];
    }

    /**
     * Construit le libellé affiché sur la page de paiement.
     *
     * Format : « Frais de scolarite - Élève - École », sans accents
     * (compatibilité avec l'affichage du prestataire), borné à 255.
     */
    private function designation(Paiement $paiement): string
    {
        $eleve = trim(($paiement->eleve?->nom ?? '').' '.($paiement->eleve?->prenom ?? ''));
        $ecole = trim((string) $paiement->ecole?->nom);

        $designation = 'Frais de scolarite';

        if ($eleve !== '') {
            $designation .= ' - '.$eleve;
        }

        if ($ecole !== '') {
            $designation .= ' - '.$ecole;
        }

        return mb_substr($designation, 0, 255);
    }

    /**
     * Ajoute la référence du paiement à l'URL de retour configurée.
     *
     * Le séparateur est choisi selon la présence d'un « ? » existant.
     */
    private function urlRetour(Paiement $paiement): string
    {
        $base = (string) config('schoolpay.paiement.retour_url');
        $separateur = str_contains($base, '?') ? '&' : '?';

        return $base.$separateur.http_build_query([
            'reference' => $paiement->reference_transaction,
        ]);
    }

    /**
     * Exécute une requête authentifiée vers l'API.
     *
     * Gère :
     *  - les erreurs réseau (ConnectionException) ;
     *  - le renouvellement du jeton sur 401 / INVALID_TOKEN / EXPIRED_TOKEN,
     *    avec une seule nouvelle tentative (pas de boucle) ;
     *  - la journalisation des refus ;
     *  - la traduction en exceptions métier.
     *
     * @param  array<string, mixed>  $charge  Corps JSON éventuel.
     * @return array<string, mixed> Réponse décodée.
     * @throws PaiementConfigurationException|PaiementVerificationException
     */
    private function requete(string $methode, string $chemin, array $charge = [], bool $reessayer = true): array
    {
        $url = $this->baseUrl().$chemin;
        $requete = Http::timeout((int) config('schoolpay.paiement.cinetpay.timeout', 15))
            ->connectTimeout((int) config('schoolpay.paiement.cinetpay.connect_timeout', 5))
            ->acceptJson()
            ->asJson()
            ->withToken($this->token());

        try {
            $reponse = $methode === 'GET'
                ? $requete->get($url)
                : $requete->post($url, $charge);
        } catch (ConnectionException $exception) {
            Log::warning('CinetPay : échec réseau', [
                'operation' => $chemin,
                'message' => $exception->getMessage(),
            ]);

            throw new PaiementVerificationException(
                'CinetPay est momentanément injoignable. Réessayez dans quelques instants.'
            );
        }

        $donnees = $this->decoder($reponse, $chemin);
        $statut = strtoupper((string) ($donnees['status'] ?? ''));

        // Jeton expiré : on purge le cache et on rejoue UNE seule fois.
        if ($reessayer && ($reponse->status() === 401
            || in_array($statut, ['INVALID_TOKEN', 'EXPIRED_TOKEN'], true))) {
            Cache::forget($this->tokenCacheKey());

            return $this->requete($methode, $chemin, $charge, false);
        }

        if (! $reponse->successful()) {
            $this->journaliserErreur($chemin, $donnees);

            if ($reponse->status() === 401) {
                throw new PaiementConfigurationException(
                    'CinetPay a refusé les identifiants configurés.'
                );
            }

            throw new PaiementVerificationException(
                'CinetPay a refusé la requête. Consultez les logs pour le détail.'
            );
        }

        return $donnees;
    }

    /**
     * Décode la réponse JSON et vérifie qu'il s'agit bien d'un tableau.
     *
     * @return array<string, mixed>
     * @throws PaiementVerificationException Si la réponse est illisible.
     */
    private function decoder(Response $reponse, string $operation): array
    {
        $donnees = $reponse->json();

        if (! is_array($donnees)) {
            Log::warning('CinetPay : réponse JSON invalide', [
                'operation' => $operation,
                'http' => $reponse->status(),
            ]);

            throw new PaiementVerificationException(
                'CinetPay a retourné une réponse illisible.'
            );
        }

        return $donnees;
    }

    /**
     * Retourne un jeton OAuth valide, depuis le cache si possible.
     *
     * Le cache est indexé par un hachage de la clé API et de l'URL de base :
     * changer de compte ou d'environnement invalide automatiquement l'entrée.
     * La durée de vie est réduite de 30 secondes pour éviter d'utiliser un
     * jeton qui expirerait pendant la requête.
     *
     * @throws PaiementConfigurationException|PaiementVerificationException
     */
    private function token(): string
    {
        $cle = $this->tokenCacheKey();
        $enCache = Cache::get($cle);

        if (is_string($enCache) && $enCache !== '') {
            return $enCache;
        }

        $requete = Http::timeout((int) config('schoolpay.paiement.cinetpay.timeout', 15))
            ->connectTimeout((int) config('schoolpay.paiement.cinetpay.connect_timeout', 5))
            ->acceptJson()
            ->asJson();

        try {
            $reponse = $requete->post($this->baseUrl().'/v1/oauth/login', [
                'api_key' => (string) config('schoolpay.paiement.cinetpay.api_key'),
                'api_password' => (string) config('schoolpay.paiement.cinetpay.api_password'),
            ]);
        } catch (ConnectionException $exception) {
            Log::warning('CinetPay : authentification injoignable', [
                'message' => $exception->getMessage(),
            ]);

            throw new PaiementVerificationException(
                'CinetPay est momentanément injoignable. Réessayez dans quelques instants.'
            );
        }

        $donnees = $this->decoder($reponse, '/v1/oauth/login');

        if (! $reponse->successful()) {
            Log::warning('CinetPay : authentification refusée', [
                'http' => $reponse->status(),
                'code' => $donnees['code'] ?? null,
                'statut' => $donnees['status'] ?? null,
            ]);

            throw new PaiementConfigurationException(
                'CinetPay a refusé les identifiants configurés.'
            );
        }

        // L'API a évolué entre versions : on accepte plusieurs emplacements.
        $token = $donnees['access_token']
            ?? $donnees['data']['access_token']
            ?? $donnees['data']['token']
            ?? $donnees['token']
            ?? null;

        if (! is_string($token) || $token === '') {
            Log::warning('CinetPay : jeton absent de la réponse', [
                'code' => $donnees['code'] ?? null,
                'statut' => $donnees['status'] ?? null,
            ]);

            throw new PaiementConfigurationException(
                'CinetPay n’a pas retourné de jeton d’authentification.'
            );
        }

        $expiration = (int) ($donnees['expires_in']
            ?? $donnees['data']['expires_in']
            ?? 300);

        // Marge de 30 s, avec un plancher de 60 s.
        Cache::put($cle, $token, max(60, $expiration - 30));

        return $token;
    }

    /**
     * Clé de cache du jeton, dépendante de la clé API et de l'URL de base.
     */
    private function tokenCacheKey(): string
    {
        return 'cinetpay:token:'.hash('sha256', implode('|', [
            (string) config('schoolpay.paiement.cinetpay.api_key'),
            $this->baseUrl(),
        ]));
    }

    /**
     * URL de base de l'API : personnalisée si fournie, sinon selon
     * l'environnement (production : api.cinetpay.co, sinon api.cinetpay.net).
     */
    private function baseUrl(): string
    {
        $personnalisee = trim((string) config('schoolpay.paiement.cinetpay.base_url'));

        if ($personnalisee !== '') {
            return rtrim($personnalisee, '/');
        }

        return (string) config('schoolpay.paiement.cinetpay.environnement', 'sandbox') === 'production'
            ? 'https://api.cinetpay.co'
            : 'https://api.cinetpay.net';
    }

    /**
     * Journalise un refus de l'API sans exposer de données sensibles.
     *
     * @param  array<string, mixed>  $donnees
     */
    private function journaliserErreur(string $operation, array $donnees): void
    {
        Log::warning('CinetPay : requête refusée', [
            'operation' => $operation,
            'code' => $donnees['code'] ?? null,
            'statut' => $donnees['status'] ?? null,
            'message' => $donnees['message'] ?? $donnees['description'] ?? null,
        ]);
    }
}
