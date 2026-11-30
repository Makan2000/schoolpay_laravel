<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

/**
 * Service TelephoneService — normalisation et masquage des numéros.
 *
 * Tous les numéros sont stockés et comparés au format international E.164
 * (« + » suivi de 8 à 15 chiffres, premier chiffre non nul). Ce format
 * unique évite les doublons du type « 069000000 » / « +22369000000 » et
 * garantit que le numéro transmis au prestataire SMS ou Mobile Money est
 * directement exploitable.
 *
 * Les règles de longueur locale et l'indicatif par défaut sont configurables
 * (schoolpay.telephone.*), ce qui permet d'adapter l'application à un autre
 * pays sans changer le code.
 */
class TelephoneService
{
    /**
     * Normalise un numéro local ou international au format E.164.
     *
     * Exemples avec l'indicatif par défaut +223 :
     * - 69 00 00 00      -> +22369000000
     * - 069000000        -> +22369000000
     * - 0022369000000    -> +22369000000
     * - +229 69 00 00 00 -> +22969000000
     *
     * Algorithme :
     *  1. refus des chaînes vides ou contenant des caractères interdits ;
     *  2. extraction des chiffres ;
     *  3. selon le préfixe : « + » international, « 00 » international,
     *     indicatif déjà présent, sinon numéro local complété ;
     *  4. validation finale par une expression E.164 stricte.
     *
     * @throws ValidationException Si le numéro est vide, mal formé ou hors
     *         des longueurs autorisées.
     */
    public function normaliser(?string $telephone): string
    {
        $brut = trim((string) $telephone);

        if ($brut === '') {
            $this->rejeter('Le numéro de téléphone est obligatoire.');
        }

        // Seuls les chiffres et les séparateurs usuels sont admis : cela
        // bloque immédiatement les lettres et les injections.
        if (! preg_match('/^\+?[0-9\s().\-\/]+$/u', $brut)) {
            $this->rejeter('Le numéro de téléphone contient des caractères non valides.');
        }

        $prefixePlus = str_starts_with($brut, '+');
        $chiffres = preg_replace('/\D/', '', $brut) ?? '';

        if ($chiffres === '') {
            $this->rejeter('Le numéro de téléphone est invalide.');
        }

        $indicatif = $this->indicatifChiffres();
        $minimum = $this->longueurLocaleMinimale();
        $maximum = $this->longueurLocaleMaximale();

        if ($prefixePlus) {
            // Déjà au format international.
            $normalise = '+'.$chiffres;
        } elseif (str_starts_with($chiffres, '00')) {
            // Préfixe international de composition.
            $normalise = '+'.substr($chiffres, 2);
        } elseif (str_starts_with($chiffres, $indicatif)
            && strlen($chiffres) >= strlen($indicatif) + $minimum) {
            // Indicatif présent sans « + » : on l'accepte tel quel.
            $normalise = '+'.$chiffres;
        } else {
            // Numéro local : on retire le ou les zéros de tête puis on
            // préfixe avec l'indicatif du pays.
            $local = ltrim($chiffres, '0');
            $longueur = strlen($local);

            if ($longueur < $minimum || $longueur > $maximum) {
                $this->rejeter(
                    "Le numéro local doit contenir entre {$minimum} et {$maximum} chiffres, "
                    .'ou utiliser le format international ('.$this->indicatif().'...).'
                );
            }

            $normalise = $this->indicatif().$local;
        }

        // Contrôle final E.164 : « + », premier chiffre 1-9, 8 à 15 chiffres.
        if (! preg_match('/^\+[1-9]\d{7,14}$/', $normalise)) {
            $this->rejeter('Le numéro de téléphone n’est pas au format international valide.');
        }

        return $normalise;
    }

    /**
     * Indicatif téléphonique par défaut, avec le signe « + ».
     */
    public function indicatif(): string
    {
        return '+'.$this->indicatifChiffres();
    }

    /**
     * Longueur locale minimale (minimum 4, défaut : 8).
     */
    public function longueurLocaleMinimale(): int
    {
        return max(4, (int) config('schoolpay.telephone.longueur_locale_min', 8));
    }

    /**
     * Longueur locale maximale (jamais inférieure à la minimale, défaut : 9).
     */
    public function longueurLocaleMaximale(): int
    {
        return max(
            $this->longueurLocaleMinimale(),
            (int) config('schoolpay.telephone.longueur_locale_max', 9)
        );
    }

    /**
     * Masque un numéro pour les messages de confirmation.
     *
     * Conserve les 4 premiers et les 2 derniers caractères, remplace le
     * milieu par des puces (au moins 2). Les numéros de 6 caractères ou
     * moins sont renvoyés tels quels : les masquer les rendrait illisibles
     * sans réel gain de confidentialité.
     */
    public function masquer(string $telephone): string
    {
        $longueur = strlen($telephone);

        if ($longueur <= 6) {
            return $telephone;
        }

        return substr($telephone, 0, 4)
            .str_repeat('•', max(2, $longueur - 6))
            .substr($telephone, -2);
    }

    /**
     * Indicatif réduit aux chiffres (sans « + »), avec repli « 223 ».
     */
    private function indicatifChiffres(): string
    {
        $indicatif = preg_replace('/\D/', '', (string) config('schoolpay.telephone.indicatif', '+223')) ?? '';

        return $indicatif !== '' ? $indicatif : '223';
    }

    /**
     * Lève une erreur de validation sur le champ « telephone ».
     *
     * @return never
     */
    private function rejeter(string $message): never
    {
        throw ValidationException::withMessages([
            'telephone' => [$message],
        ]);
    }
}
