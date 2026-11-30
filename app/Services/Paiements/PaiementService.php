<?php

namespace App\Services\Paiements;

use App\Exceptions\PaiementConfigurationException;
use App\Exceptions\PaiementException;
use App\Exceptions\PaiementSecuriteException;
use App\Models\AnneeScolaire;
use App\Models\AppNotification;
use App\Models\Eleve;
use App\Models\Paiement;
use App\Models\User;
use App\Services\TelephoneService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Service PaiementService — orchestration du paiement en ligne.
 *
 * Trois opérations :
 *  1. creerEtInitier : valide la demande, enregistre le paiement local
 *     (statut « en_attente ») puis demande une intention au prestataire ;
 *  2. verifierEtSynchroniser : interroge le prestataire et fait converger
 *     le statut local, avec contrôles de cohérence ;
 *  3. confirmerSimulation : clôture manuelle d'un paiement simulé.
 *
 * Principe de sécurité central : le statut vient TOUJOURS d'un appel serveur
 * au prestataire. Ni le webhook ni les paramètres de retour navigateur ne
 * sont considérés comme une preuve de paiement ; ils servent seulement de
 * déclencheur pour lancer la vérification.
 *
 * Les mises à jour de statut sont transactionnelles et verrouillent la ligne
 * (lockForUpdate) pour éviter les doubles confirmations concurrentes.
 */
class PaiementService
{
    /**
     * @param  PaiementGatewayFactory  $gateways            Choix du pilote.
     * @param  TelephoneService        $telephoneService    Normalisation E.164.
     */
    public function __construct(
        private PaiementGatewayFactory $gateways,
        private TelephoneService $telephoneService,
    ) {}

    /**
     * Enregistre l'intention de paiement avant de contacter le prestataire,
     * conformément à la recommandation CinetPay.
     *
     * Contrôles préalables :
     *  - configuration du pilote complète ;
     *  - email ET téléphone du parent vérifiés ;
     *  - montant dans les bornes configurées ;
     *  - montant entier (XOF n'accepte pas de centimes).
     *
     * En cas d'échec de l'initiation, le paiement local est marqué « echoue »
     * avec le message d'erreur, puis l'exception est propagée.
     *
     * @param  array<string, mixed>  $donnees  Données du formulaire (montant,
     *         mode_paiement).
     * @throws ValidationException|PaiementException
     */
    public function creerEtInitier(
        User $parent,
        Eleve $eleve,
        array $donnees,
        ?AnneeScolaire $anneeScolaire
    ): Paiement {
        $gateway = $this->gateways->make();
        $gateway->verifierConfiguration();

        // Double vérification (le middleware le fait aussi) : défense en
        // profondeur pour les appels internes.
        if (! $parent->hasVerifiedEmail() || ! $parent->hasVerifiedTelephone()) {
            throw ValidationException::withMessages([
                'paiement' => ['Votre email et votre téléphone doivent être vérifiés avant tout paiement.'],
            ]);
        }

        $montant = round((float) ($donnees['montant'] ?? 0), 2);
        $minimum = max(100, (int) config('schoolpay.paiement.montant_min', 1000));
        $maximum = max($minimum, (int) config('schoolpay.paiement.montant_max', 2500000));

        if ($montant < $minimum || $montant > $maximum) {
            throw ValidationException::withMessages([
                'montant' => [
                    "Le montant doit être compris entre {$minimum} et {$maximum} FCFA.",
                ],
            ]);
        }

        // La devise XOF n'accepte pas de centimes : le montant envoyé au
        // prestataire doit être strictement identique à celui enregistré.
        if (abs($montant - round($montant)) > 0.0001) {
            throw ValidationException::withMessages([
                'montant' => ['Le montant doit être un nombre entier de francs CFA.'],
            ]);
        }

        // Si le numéro est invalide, on laisse null : le téléphone vérifié
        // reste disponible côté utilisateur pour le support.
        $telephone = $this->telephonePourPaiement($parent);

        // Écriture locale AVANT l'appel réseau : même si le prestataire ne
        // répond pas, on conserve une trace de la tentative.
        $paiement = Paiement::create([
            'parent_id' => $parent->getKey(),
            'eleve_id' => $eleve->getKey(),
            'ecole_id' => $eleve->ecole_id,
            'classe_id' => $eleve->classe_id,
            'annee_scolaire_id' => $anneeScolaire?->getKey(),
            'montant' => $montant,
            'devise' => (string) config('schoolpay.paiement.devise', 'XOF'),
            'statut' => 'en_attente',
            'reference_transaction' => $this->referenceUnique(),
            'mode_paiement' => (string) ($donnees['mode_paiement'] ?? 'mobile_money'),
            'prestataire' => $gateway->nom(),
            'telephone_paiement' => $telephone,
            'date_paiement' => null,
        ]);

        try {
            $initialisation = $gateway->initier($paiement);

            // Les métadonnées d'initialisation (dont l'URL) sont internes et
            // masquées côté API ; elles servent au support et au diagnostic.
            $paiement->forceFill([
                'prestataire_transaction_id' => $initialisation->transactionId,
                'initie_le' => now(),
                'prestataire_meta' => array_merge(
                    (array) $paiement->prestataire_meta,
                    $initialisation->meta,
                    ['initiation_url' => $initialisation->url]
                ),
                'derniere_erreur' => null,
            ])->save();
        } catch (PaiementException $exception) {
            // Erreur métier déjà explicite : on la conserve telle quelle.
            $this->marquerEchecInitialisation($paiement, $exception->getMessage());

            throw $exception;
        } catch (Throwable $exception) {
            // Erreur inattendue : détails journalisés, message générique.
            report($exception);

            $this->marquerEchecInitialisation(
                $paiement,
                'Erreur inattendue lors de l’initialisation du paiement.'
            );

            throw new PaiementException(
                'Impossible d’initialiser le paiement pour le moment.',
                0,
                $exception
            );
        }

        return $paiement->fresh()->load(['eleve', 'ecole', 'classe']);
    }

    /**
     * Le statut provient toujours de l'API du prestataire, jamais du webhook.
     *
     * Sorties anticipées :
     *  - paiement déjà validé : définitif, rien à faire ;
     *  - paiement sans prestataire (saisie manuelle) : non concerné ;
     *  - paiement échoué : définitif sauf si $forcer est vrai ;
     *  - vérification trop récente : cooldown configurable (10 s par défaut).
     *
     * Contrôles de cohérence (verifierCorrespondance) :
     *  - identifiant de transaction identique (comparaison à temps constant) ;
     *  - montant identique à 0,009 près ;
     *  - devise identique, insensible à la casse.
     *
     * Toute incohérence lève PaiementSecuriteException et laisse le paiement
     * en attente pour investigation : jamais de validation sur un doute.
     *
     * @param  bool  $forcer  Ignore le cooldown et le statut « echoue ».
     * @throws PaiementSecuriteException Si les données prestataire divergent.
     */
    public function verifierEtSynchroniser(Paiement $paiement, bool $forcer = false): Paiement
    {
        if ($paiement->statut === 'valide' || blank($paiement->prestataire)) {
            return $paiement;
        }

        if ($paiement->statut === 'echoue' && ! $forcer) {
            return $paiement;
        }

        $cooldown = max(0, (int) config('schoolpay.paiement.cooldown_verification_secondes', 10));

        if (! $forcer
            && $paiement->derniere_verification_le
            && $paiement->derniere_verification_le->gt(now()->subSeconds($cooldown))) {
            return $paiement;
        }

        // Le pilote est relu depuis le paiement : un paiement reste rattaché
        // au prestataire qui l'a initié, même après un changement de config.
        $gateway = $this->gateways->make((string) $paiement->prestataire);
        $gateway->verifierConfiguration();

        $verification = $gateway->verifier($paiement);
        $erreurSecurite = null;

        $paiement = DB::transaction(function () use ($paiement, $verification, &$erreurSecurite) {
            // Verrou pessimiste : deux vérifications simultanées ne peuvent
            // pas produire deux transitions contradictoires.
            $verrou = Paiement::query()
                ->whereKey($paiement->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $verrou->derniere_verification_le = now();
            $verrou->prestataire_meta = array_merge(
                (array) $verrou->prestataire_meta,
                $verification->meta
            );

            // L'identifiant de transaction ne doit jamais changer une fois
            // connu : hash_equals évite une comparaison sensible au timing.
            if ($verification->transactionId) {
                if ($verrou->prestataire_transaction_id
                    && ! hash_equals(
                        (string) $verrou->prestataire_transaction_id,
                        $verification->transactionId
                    )) {
                    $erreurSecurite = 'L’identifiant de transaction CinetPay ne correspond pas.';
                } else {
                    $verrou->prestataire_transaction_id = $verification->transactionId;
                }
            }

            if ($erreurSecurite === null) {
                $erreurSecurite = $this->verifierCorrespondance($verrou, $verification);
            }

            // Incohérence : on enregistre l'erreur sans changer le statut.
            if ($erreurSecurite !== null) {
                $verrou->derniere_erreur = mb_substr($erreurSecurite, 0, 500);
                $verrou->save();

                return $verrou;
            }

            if ($verification->statut === VerificationPaiement::VALIDE) {
                // Un paiement confirmé ne redescend jamais vers un statut d'échec.
                if ($verrou->statut !== 'valide') {
                    $verrou->statut = 'valide';
                    $verrou->date_paiement ??= now();
                    $verrou->confirme_le = now();
                }

                $verrou->derniere_erreur = null;
            } elseif ($verification->statut === VerificationPaiement::ECHOUE
                && $verrou->statut !== 'valide') {
                $verrou->statut = 'echoue';
                $verrou->confirme_le = now();
                $verrou->derniere_erreur = mb_substr(
                    $verification->message ?: 'Paiement refusé par le prestataire.',
                    0,
                    500
                );
            }
            // Statut « en_attente » : aucun changement, on retentera plus tard.

            $verrou->save();

            return $verrou;
        }, 5);

        if ($erreurSecurite !== null) {
            throw new PaiementSecuriteException($erreurSecurite);
        }

        return $paiement->fresh()->load(['eleve', 'ecole', 'classe']);
    }

    /**
     * Confirme ou refuse un paiement simulé.
     *
     * Accessible uniquement si le pilote actif ET le paiement sont en
     * simulation. Un paiement déjà sorti de « en_attente » est retourné
     * inchangé : un lien simulé ne peut pas être rejoué pour changer un
     * résultat déjà établi.
     *
     * @throws PaiementConfigurationException Hors mode simulation.
     */
    public function confirmerSimulation(Paiement $paiement, bool $succes): Paiement
    {
        if ((string) config('schoolpay.paiement.driver') !== 'simulation'
            || $paiement->prestataire !== 'simulation') {
            throw new PaiementConfigurationException(
                'La confirmation simulée n’est pas disponible.'
            );
        }

        return DB::transaction(function () use ($paiement, $succes) {
            $verrou = Paiement::query()
                ->whereKey($paiement->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            // Un résultat simulé est définitif : on ne rejoue pas un lien
            // déjà confirmé pour le faire changer d'état.
            if ($verrou->statut !== 'en_attente') {
                return $verrou;
            }

            $verrou->prestataire_meta = array_merge(
                (array) $verrou->prestataire_meta,
                [
                    'simulation' => [
                        'resultat' => $succes ? 'succes' : 'echec',
                        'confirme_le' => now()->toIso8601String(),
                    ],
                ]
            );

            if ($succes) {
                $verrou->statut = 'valide';
                $verrou->date_paiement ??= now();
                $verrou->confirme_le = now();
                $verrou->derniere_erreur = null;
            } else {
                $verrou->statut = 'echoue';
                $verrou->confirme_le = now();
                $verrou->derniere_erreur = 'Paiement simulé comme refusé.';
            }

            $verrou->save();

            // Notification in-app pour le parent : paiement validé ou échoué.
            if ($verrou->parent_id) {
                AppNotification::create([
                    'user_id' => $verrou->parent_id,
                    'type' => $succes ? 'payment_success' : 'payment_failed',
                    'title' => $succes ? 'Paiement confirmé' : 'Paiement échoué',
                    'message' => $succes
                        ? 'Votre paiement de '.number_format((float) $verrou->montant, 0, ',', ' ').' FCFA a été confirmé.'
                        : 'Votre paiement de '.number_format((float) $verrou->montant, 0, ',', ' ').' FCFA a échoué.',
                    'data' => [
                        'reference' => $verrou->reference_transaction,
                        'statut' => $verrou->statut,
                    ],
                ]);
            }

            return $verrou;
        }, 5);
    }

    /**
     * Marque un paiement comme échoué après un échec d'initialisation.
     * Le message est tronqué à 500 caractères (taille de colonne).
     */
    private function marquerEchecInitialisation(Paiement $paiement, string $message): void
    {
        $paiement->forceFill([
            'statut' => 'echoue',
            'derniere_erreur' => mb_substr($message, 0, 500),
        ])->save();
    }

    /**
     * Compare les données confirmées par le prestataire au paiement local.
     *
     * @return string|null Message d'incohérence, ou null si tout correspond.
     */
    private function verifierCorrespondance(
        Paiement $paiement,
        VerificationPaiement $verification
    ): ?string {
        // Tolérance de 0,009 pour les arrondis flottants.
        if ($verification->montant !== null
            && abs($verification->montant - (float) $paiement->montant) > 0.009) {
            return 'Le montant confirmé par CinetPay ne correspond pas au montant enregistré.';
        }

        if ($verification->devise !== null
            && strtoupper($verification->devise) !== strtoupper((string) $paiement->devise)) {
            return 'La devise confirmée par CinetPay ne correspond pas à celle du paiement.';
        }

        return null;
    }

    /**
     * Numéro du parent normalisé, ou null s'il est absent/invalide.
     */
    private function telephonePourPaiement(User $parent): ?string
    {
        try {
            return $this->telephoneService->normaliser($parent->telephone);
        } catch (ValidationException) {
            return null;
        }
    }

    /**
     * Génère une référence de transaction unique.
     *
     * Format : SP- suivi d'un ULID en majuscules (triable dans le temps).
     * La boucle protège contre une collision, improbable mais possible.
     */
    private function referenceUnique(): string
    {
        do {
            $reference = 'SP-'.Str::upper((string) Str::ulid());
        } while (Paiement::query()->where('reference_transaction', $reference)->exists());

        return $reference;
    }
}
