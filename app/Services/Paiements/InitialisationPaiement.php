<?php

namespace App\Services\Paiements;

/**
 * Valeur de retour d'une initiation de paiement.
 *
 * Objet immuable (readonly) : une fois construite, l'URL de redirection et
 * les métadonnées ne peuvent plus être altérées par le code appelant.
 *
 * - url           : adresse vers laquelle rediriger le parent ;
 * - transactionId : identifiant de transaction chez le prestataire ;
 * - meta          : informations complémentaires (mode, expiration…),
 *                   stockées dans paiements.prestataire_meta et masquées
 *                   côté API.
 */
final readonly class InitialisationPaiement
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public string $url,
        public ?string $transactionId = null,
        public array $meta = [],
    ) {}
}
