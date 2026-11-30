<?php

namespace App\Services\Paiements;

use App\Exceptions\PaiementConfigurationException;

/**
 * Fabrique des pilotes de paiement.
 *
 * Résout l'implémentation à utiliser à partir de schoolpay.paiement.driver.
 * Les classes sont résolues par le conteneur (app), ce qui permet
 * l'injection de dépendances et le remplacement en test.
 *
 * Un pilote inconnu lève PaiementConfigurationException : c'est une erreur
 * de configuration, pas une erreur utilisateur.
 */
class PaiementGatewayFactory
{
    /**
     * @param  string|null  $driver  Pilote explicite, sinon celui de la config.
     * @throws PaiementConfigurationException Si le pilote n'existe pas.
     */
    public function make(?string $driver = null): PaiementGateway
    {
        $driver = $driver ?: (string) config('schoolpay.paiement.driver', 'simulation');

        return match ($driver) {
            'simulation' => app(SimulationGateway::class),
            'cinetpay' => app(CinetPayGateway::class),
            default => throw new PaiementConfigurationException(
                "Le pilote de paiement \"{$driver}\" n'est pas pris en charge."
            ),
        };
    }
}
