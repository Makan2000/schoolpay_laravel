<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Service SmsService — abstraction d'envoi de SMS.
 *
 * Trois pilotes sont supportés, choisis par schoolpay.sms.driver :
 *  - log      : simulation, écrit le message dans les logs (dev/test) ;
 *  - textbelt : API HTTP Textbelt (clé gratuite limitée) ;
 *  - twilio   : API HTTP Twilio (compte d'essai avec destinataires vérifiés).
 *
 * Le pilote « log » est interdit en production : sans cette garde, une
 * configuration oubliée ferait croire à un envoi réussi alors qu'aucun SMS
 * ne partirait.
 *
 * Les erreurs sont levées sous forme de RuntimeException ; c'est
 * OtpTelephoneService qui les transforme en SmsEnvoiException et qui
 * supprime le code OTP non reçu.
 */
class SmsService
{
    /**
     * Envoie un SMS avec le pilote configuré.
     *
     * Pilotes disponibles :
     * - log      : écrit le message dans les logs, réservé au développement ;
     * - textbelt : API Textbelt, clé gratuite limitée à un SMS par jour ;
     * - twilio   : API Twilio, compte d'essai avec destinataires vérifiés.
     *
     * @param  string  $telephone  Numéro au format international.
     * @param  string  $message    Texte du message (sans accents de préférence).
     * @return string|null Identifiant fournisseur, ou null si non fourni.
     *
     * @throws RuntimeException Si le pilote est interdit, inconnu ou en échec.
     */
    public function envoyer(string $telephone, string $message): ?string
    {
        $driver = $this->driver();

        // Garde-fou de production : « log » ne doit jamais y être utilisé.
        if (app()->environment('production') && $driver === 'log') {
            throw new RuntimeException(
                'Le pilote SMS "log" est interdit en production. Configurez SMS_DRIVER et un fournisseur réel.'
            );
        }

        return match ($driver) {
            'log' => $this->envoyerViaLog($telephone, $message),
            'textbelt' => $this->envoyerViaTextbelt($telephone, $message),
            'twilio' => $this->envoyerViaTwilio($telephone, $message),
            default => throw new RuntimeException(
                "Pilote SMS inconnu : {$driver}. Utilisez log, textbelt ou twilio."
            ),
        };
    }

    /**
     * Nom du pilote actif, normalisé (minuscules, sans espaces).
     * Retourne « log » si la configuration est vide.
     */
    public function driver(): string
    {
        $driver = strtolower(trim((string) config('schoolpay.sms.driver', 'log')));

        return $driver !== '' ? $driver : 'log';
    }

    /**
     * Indique si le pilote se contente de journaliser (aucun envoi réel).
     * Utilisé pour n'exposer le code OTP de test qu'en simulation.
     */
    public function estJournalise(): bool
    {
        return $this->driver() === 'log';
    }

    /**
     * Pilote « log » : journalise le message et retourne « log ».
     */
    private function envoyerViaLog(string $telephone, string $message): string
    {
        Log::info('SMS simulé avec le pilote log.', [
            'telephone' => $telephone,
            'message' => $message,
        ]);

        return 'log';
    }

    /**
     * Pilote Textbelt : POST de formulaire vers l'API.
     *
     * Textbelt répond toujours en 200 avec un champ « success » : il faut
     * donc vérifier explicitement ce champ, pas seulement le statut HTTP.
     *
     * @throws RuntimeException Configuration incomplète, statut HTTP en
     *         erreur, ou refus explicite du fournisseur.
     */
    private function envoyerViaTextbelt(string $telephone, string $message): ?string
    {
        $key = trim((string) config('schoolpay.sms.textbelt.key', 'textbelt'));
        $url = trim((string) config('schoolpay.sms.textbelt.url', 'https://textbelt.com/text'));

        if ($key === '' || $url === '') {
            throw new RuntimeException('La configuration Textbelt est incomplète.');
        }

        $response = Http::asForm()
            ->acceptJson()
            ->timeout($this->timeout())
            ->post($url, [
                'phone' => $telephone,
                'message' => $message,
                'key' => $key,
            ]);

        if (! $response->successful()) {
            throw new RuntimeException(
                'Textbelt a répondu avec le statut HTTP '.$response->status().'.'
            );
        }

        $donnees = $response->json();

        // Succès applicatif obligatoire, même avec un HTTP 200.
        if (! is_array($donnees) || ! ($donnees['success'] ?? false)) {
            $erreur = is_array($donnees) && isset($donnees['error'])
                ? (string) $donnees['error']
                : 'échec inconnu';

            throw new RuntimeException('Textbelt a refusé l’envoi : '.$erreur.'.');
        }

        return isset($donnees['textId']) ? (string) $donnees['textId'] : null;
    }

    /**
     * Pilote Twilio : authentification Basic (SID + token).
     *
     * @throws RuntimeException Configuration incomplète ou réponse en erreur.
     */
    private function envoyerViaTwilio(string $telephone, string $message): ?string
    {
        $sid = trim((string) config('schoolpay.sms.twilio.sid'));
        $token = trim((string) config('schoolpay.sms.twilio.token'));
        $from = trim((string) config('schoolpay.sms.twilio.from'));

        if ($sid === '' || $token === '' || $from === '') {
            throw new RuntimeException('La configuration Twilio est incomplète.');
        }

        $response = Http::withBasicAuth($sid, $token)
            ->asForm()
            ->acceptJson()
            ->timeout($this->timeout())
            ->post(
                'https://api.twilio.com/2010-04-01/Accounts/'.rawurlencode($sid).'/Messages.json',
                [
                    'To' => $telephone,
                    'From' => $from,
                    'Body' => $message,
                ]
            );

        if (! $response->successful()) {
            // Twilio renvoie un champ « message » explicatif : on l'ajoute
            // au message d'exception pour faciliter le diagnostic.
            $erreur = $response->json('message');
            $details = is_string($erreur) && $erreur !== ''
                ? ' : '.$erreur
                : '.';

            throw new RuntimeException(
                'Twilio a répondu avec le statut HTTP '.$response->status().$details
            );
        }

        $identifiant = $response->json('sid');

        return is_string($identifiant) && $identifiant !== '' ? $identifiant : null;
    }

    /**
     * Délai d'attente HTTP en secondes (minimum 1, défaut : 10).
     */
    private function timeout(): int
    {
        return max(1, (int) config('schoolpay.sms.timeout', 10));
    }
}
