<?php

namespace App\Services;

use App\Exceptions\OtpCooldownException;
use App\Exceptions\SmsEnvoiException;
use App\Models\OtpTelephone;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Service OtpTelephoneService — vérification d'un numéro par code SMS.
 *
 * Cycle de vie :
 *  1. envoi : validation du numéro, contrôle de disponibilité, contrôle du
 *     délai de refroidissement, création d'un code haché, envoi du SMS ;
 *  2. vérification : recherche du dernier code actif, contrôle d'expiration
 *     et du nombre de tentatives, comparaison du hachage, marquage du
 *     numéro comme vérifié.
 *
 * Règles de sécurité :
 *  - seul le hachage du code est stocké (Hash::make / Hash::check) ;
 *  - un nouveau code invalide immédiatement les précédents ;
 *  - un code expiré, bloqué ou déjà consommé ne peut plus servir ;
 *  - un numéro ne peut être vérifié que par un seul compte ;
 *  - les opérations critiques sont transactionnelles avec verrou de ligne.
 */
class OtpTelephoneService
{
    /**
     * @param  TelephoneService  $telephoneService  Normalisation et masquage.
     * @param  SmsService        $smsService        Envoi effectif du SMS.
     */
    public function __construct(
        private TelephoneService $telephoneService,
        private SmsService $smsService,
    ) {}

    /**
     * Retourne l'état de vérification du téléphone pour l'interface.
     *
     * Expose aussi la configuration active (longueur du code, validité,
     * cooldown, tentatives, mode SMS) afin que le frontend adapte ses
     * messages et ses compteurs sans dupliquer les règles.
     *
     * @return array<string, mixed>
     */
    public function statut(User $user): array
    {
        $normalise = $this->normaliserSansErreur($user->telephone);

        return [
            'telephone' => $user->telephone,
            'telephone_normalise' => $normalise,
            'telephone_masque' => $normalise ? $this->telephoneService->masquer($normalise) : null,
            'verifie' => $user->telephone_verified_at !== null,
            'verifie_le' => $user->telephone_verified_at?->toIso8601String(),
            'indicatif' => $this->telephoneService->indicatif(),
            'longueur_min' => $this->telephoneService->longueurLocaleMinimale(),
            'longueur_max' => $this->telephoneService->longueurLocaleMaximale(),
            'code_length' => $this->longueurCode(),
            'validite_minutes' => $this->validiteMinutes(),
            'renvoi_cooldown_secondes' => $this->cooldownSecondes(),
            'tentatives_max' => $this->maxTentatives(),
            'mode_sms' => $this->smsService->driver(),
            'code_test_disponible' => $this->codeTestDisponible(),
        ];
    }

    /**
     * Génère et envoie un nouveau code de vérification.
     *
     * Étapes :
     *  - normalisation du numéro fourni (peut lever ValidationException) ;
     *  - refus si le numéro est déjà vérifié (sur ce compte ou un autre) ;
     *  - refus si le délai de refroidissement n'est pas écoulé ;
     *  - création du code et invalidation des anciens, en transaction ;
     *  - envoi du SMS ; en cas d'échec, le code est supprimé pour ne pas
     *    laisser un code actif que l'utilisateur n'a jamais reçu.
     *
     * @return array<string, mixed> Informations d'affichage (numéro masqué,
     *         expiration, cooldown, code de test en environnement local).
     */
    public function envoyerCode(User $user, ?string $telephone, ?string $ip): array
    {
        $normalise = $this->telephoneService->normaliser($telephone);

        $this->verifierNumeroDisponible($user, $normalise);
        $this->verifierCooldown($user);

        $code = $this->genererCode();
        $expireLe = now()->addMinutes($this->validiteMinutes());

        // Transaction avec 5 tentatives : deux envois concurrents ne peuvent
        // pas laisser deux codes actifs simultanément.
        $otp = DB::transaction(function () use ($user, $normalise, $code, $ip, $expireLe) {
            // Un nouveau code invalide immédiatement tous les codes encore actifs.
            OtpTelephone::query()
                ->where('user_id', $user->getKey())
                ->whereNull('consomme_le')
                ->update(['consomme_le' => now()]);

            return OtpTelephone::create([
                'user_id' => $user->getKey(),
                'telephone' => $normalise,
                'code_hash' => Hash::make($code),
                'tentatives' => 0,
                'expires_at' => $expireLe,
                'ip_address' => $ip,
            ]);
        }, 5);

        try {
            $this->smsService->envoyer($normalise, $this->message($code));
        } catch (Throwable $exception) {
            // Le code n'a jamais été reçu : on le retire pour que l'état
            // corresponde à la réalité et pour ne pas bloquer le cooldown.
            $otp->delete();

            report($exception);

            throw new SmsEnvoiException(
                'L’envoi du SMS de vérification a échoué.',
                0,
                $exception
            );
        }

        return [
            'telephone' => $normalise,
            'telephone_masque' => $this->telephoneService->masquer($normalise),
            'expire_le' => $expireLe->toIso8601String(),
            'cooldown_secondes' => $this->cooldownSecondes(),
            'code_test' => $this->codeTest($code),
        ];
    }

    /**
     * Vérifie un code saisi et marque le numéro comme vérifié.
     *
     * Toute la vérification est transactionnelle et verrouille la ligne OTP
     * (lockForUpdate) pour empêcher deux validations simultanées du même
     * code.
     *
     * Issues possibles :
     *  - absent       : aucun code actif ;
     *  - expire       : code périmé (consommé immédiatement) ;
     *  - bloque       : nombre maximal de tentatives atteint ;
     *  - incorrect    : mauvais code (compteur incrémenté) ;
     *  - indisponible : numéro vérifié entre-temps par un autre compte ;
     *  - ok           : numéro vérifié, utilisateur retourné à jour.
     *
     * @throws ValidationException Pour toutes les issues autres que « ok ».
     */
    public function verifierCode(User $user, string $code): User
    {
        $resultat = DB::transaction(function () use ($user, $code) {
            $otp = OtpTelephone::query()
                ->where('user_id', $user->getKey())
                ->whereNull('consomme_le')
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if (! $otp) {
                return ['statut' => 'absent'];
            }

            // Code périmé : on le consomme pour qu'il ne puisse plus servir.
            if ($otp->expires_at->isPast()) {
                $otp->consomme_le = now();
                $otp->save();

                return ['statut' => 'expire'];
            }

            // Code déjà bloqué (le compteur a atteint la limite lors d'un
            // essai précédent mais la ligne n'a pas encore été consommée).
            if ($otp->tentatives >= $this->maxTentatives()) {
                $otp->consomme_le = now();
                $otp->save();

                return ['statut' => 'bloque'];
            }

            // Mauvais code : on incrémente, et on consomme si la limite est
            // atteinte pour rendre le code inutilisable.
            if (! Hash::check($code, $otp->code_hash)) {
                $otp->tentatives++;

                if ($otp->tentatives >= $this->maxTentatives()) {
                    $otp->consomme_le = now();
                }

                $otp->save();

                return [
                    'statut' => 'incorrect',
                    'restantes' => max(0, $this->maxTentatives() - $otp->tentatives),
                ];
            }

            // Deux comptes peuvent demander le même numéro avant la première
            // validation : on revérifie l'unicité au moment de consommer le code.
            $dejaVerifie = $this->telephoneDejaVerifieParAutreCompte($user, (string) $otp->telephone);

            if ($dejaVerifie) {
                $otp->consomme_le = now();
                $otp->save();

                return ['statut' => 'indisponible'];
            }

            // Succès : consommer le code, puis marquer le numéro vérifié.
            $otp->consomme_le = now();
            $otp->save();

            $user->forceFill([
                'telephone' => $otp->telephone,
                'telephone_verified_at' => now(),
            ])->save();

            // Les autres codes encore actifs deviennent inutiles.
            OtpTelephone::query()
                ->where('user_id', $user->getKey())
                ->whereKeyNot($otp->getKey())
                ->whereNull('consomme_le')
                ->update(['consomme_le' => now()]);

            return [
                'statut' => 'ok',
                'user' => $user->fresh(),
            ];
        }, 5);

        if ($resultat['statut'] === 'ok') {
            return $resultat['user'];
        }

        // Message utilisateur adapté à chaque issue.
        $message = match ($resultat['statut']) {
            'expire' => 'Ce code a expiré. Demandez un nouveau code.',
            'bloque' => 'Trop de tentatives. Demandez un nouveau code.',
            'indisponible' => 'Ce numéro vient d’être vérifié par un autre compte. Utilisez un autre numéro.',
            'incorrect' => $resultat['restantes'] > 0
                ? "Code incorrect. Il vous reste {$resultat['restantes']} tentative(s)."
                : 'Code incorrect. Demandez un nouveau code.',
            default => 'Aucun code actif. Demandez un nouveau code.',
        };

        throw ValidationException::withMessages([
            'code' => [$message],
        ]);
    }

    /**
     * Supprime les codes plus anciens que N jours.
     *
     * Utilisé par la commande de purge planifiée. Le minimum est d'un jour
     * pour éviter une suppression accidentelle de codes récents.
     *
     * @return int Nombre de lignes supprimées.
     */
    public function purger(int $jours): int
    {
        return OtpTelephone::query()
            ->where('created_at', '<', now()->subDays(max(1, $jours)))
            ->delete();
    }

    /**
     * Refuse un numéro déjà vérifié.
     *
     * Deux cas distincts pour produire un message précis :
     *  - le numéro est celui déjà vérifié du compte courant ;
     *  - le numéro est vérifié par un autre compte.
     */
    private function verifierNumeroDisponible(User $user, string $normalise): void
    {
        if ($user->telephone_verified_at !== null
            && $this->normaliserSansErreur($user->telephone) === $normalise) {
            throw ValidationException::withMessages([
                'telephone' => ['Ce numéro est déjà vérifié sur votre compte.'],
            ]);
        }

        $dejaVerifie = $this->telephoneDejaVerifieParAutreCompte($user, $normalise);

        if ($dejaVerifie) {
            throw ValidationException::withMessages([
                'telephone' => ['Ce numéro est déjà vérifié par un autre compte.'],
            ]);
        }
    }

    /**
     * Applique le délai de refroidissement entre deux envois.
     *
     * Le délai se calcule à partir de la création du dernier code, qu'il ait
     * été consommé ou non. Une valeur de cooldown nulle désactive le contrôle.
     *
     * @throws OtpCooldownException Avec le nombre de secondes restantes.
     */
    private function verifierCooldown(User $user): void
    {
        $cooldown = $this->cooldownSecondes();

        if ($cooldown <= 0) {
            return;
        }

        $dernier = OtpTelephone::query()
            ->where('user_id', $user->getKey())
            ->latest('id')
            ->first();

        if (! $dernier) {
            return;
        }

        $disponibleLe = $dernier->created_at->copy()->addSeconds($cooldown);
        $secondesRestantes = (int) ceil($disponibleLe->getTimestamp() - now()->getTimestamp());

        if ($secondesRestantes > 0) {
            throw new OtpCooldownException($secondesRestantes);
        }
    }

    /**
     * Génère un code numérique aléatoire, complété par des zéros à gauche.
     *
     * La longueur est bornée entre 4 et 8 chiffres par la configuration.
     * random_int garantit une distribution cryptographiquement sûre.
     */
    private function genererCode(): string
    {
        $longueur = $this->longueurCode();
        $maximum = (10 ** $longueur) - 1;

        return str_pad(
            (string) random_int(0, $maximum),
            $longueur,
            '0',
            STR_PAD_LEFT
        );
    }

    /**
     * Construit le texte du SMS.
     *
     * Volontairement sans accents : certains fournisseurs facturent ou
     * tronquent les messages non ASCII. Le code et la durée suffisent.
     */
    private function message(string $code): string
    {
        return sprintf(
            'SchoolPay - code de verification : %s. Valable %d minutes. Ne le partagez jamais.',
            $code,
            $this->validiteMinutes()
        );
    }

    /**
     * Indique si le numéro est déjà vérifié par un autre compte.
     *
     * La normalisation peut échouer sur un ancien numéro mal formé : ce cas
     * est ignoré (retour false) pour ne pas bloquer la vérification.
     */
    private function telephoneDejaVerifieParAutreCompte(User $user, string $normalise): bool
    {
        return User::query()
            ->whereKeyNot($user->getKey())
            ->whereNotNull('telephone_verified_at')
            ->whereNotNull('telephone')
            ->get(['id', 'telephone'])
            ->contains(function (User $autre) use ($normalise) {
                try {
                    return $this->telephoneService->normaliser($autre->telephone) === $normalise;
                } catch (ValidationException) {
                    return false;
                }
            });
    }

    /**
     * Normalise un numéro sans lever d'exception.
     * Retourne null si le numéro est absent ou invalide.
     */
    private function normaliserSansErreur(?string $telephone): ?string
    {
        try {
            return $this->telephoneService->normaliser($telephone);
        } catch (ValidationException) {
            return null;
        }
    }

    /**
     * Retourne le code en clair uniquement en environnement de test local.
     */
    private function codeTest(string $code): ?string
    {
        return $this->codeTestDisponible() ? $code : null;
    }

    /**
     * Le code de test n'est exposé que si l'environnement est local/testing
     * ET que le SMS est seulement journalisé (aucun envoi réel).
     */
    private function codeTestDisponible(): bool
    {
        return app()->environment(['local', 'testing'])
            && $this->smsService->estJournalise();
    }

    /**
     * Longueur du code OTP, bornée entre 4 et 8 (défaut : 6).
     */
    private function longueurCode(): int
    {
        return max(4, min(8, (int) config('schoolpay.otp.longueur', 6)));
    }

    /**
     * Durée de validité du code en minutes (minimum 1, défaut : 10).
     */
    private function validiteMinutes(): int
    {
        return max(1, (int) config('schoolpay.otp.validite_minutes', 10));
    }

    /**
     * Nombre maximal de tentatives (minimum 1, défaut : 5).
     */
    private function maxTentatives(): int
    {
        return max(1, (int) config('schoolpay.otp.max_tentatives', 5));
    }

    /**
     * Délai de refroidissement en secondes (0 désactive, défaut : 60).
     */
    private function cooldownSecondes(): int
    {
        return max(0, (int) config('schoolpay.otp.cooldown_secondes', 60));
    }
}
