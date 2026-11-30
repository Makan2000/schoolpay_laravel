<?php

namespace App\Services\Paiements;

/**
 * Valeur de retour d'une vérification de paiement.
 *
 * Objet immuable représentant l'état réel constaté chez le prestataire :
 * - statut        : valide, echoue ou en_attente ;
 * - montant/devise : montants renvoyés par le prestataire (à confronter au
 *                   paiement local pour détecter une incohérence) ;
 * - transactionId : identifiant de transaction distant ;
 * - meta          : réponse normalisée du prestataire ;
 * - message       : explication lisible (utile en cas d'échec).
 */
final readonly class VerificationPaiement
{
    /** Paiement confirmé et encaissé. */
    public const VALIDE = 'valide';

    /** Paiement définitivement refusé ou annulé. */
    public const ECHOUE = 'echoue';

    /** Statut non final : une nouvelle vérification est possible. */
    public const EN_ATTENTE = 'en_attente';

    /**
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public string $statut,
        public ?float $montant = null,
        public ?string $devise = null,
        public ?string $transactionId = null,
        public array $meta = [],
        public ?string $message = null,
    ) {}

    /**
     * Indique si le statut ne changera plus (valide ou échoué).
     *
     * Utilisé pour décider s'il faut continuer à interroger le prestataire
     * ou clôturer le suivi côté frontend.
     */
    public function estFinal(): bool
    {
        return in_array($this->statut, [self::VALIDE, self::ECHOUE], true);
    }
}
