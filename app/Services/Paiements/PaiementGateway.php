<?php

namespace App\Services\Paiements;

use App\Exceptions\PaiementConfigurationException;
use App\Exceptions\PaiementException;
use App\Models\Paiement;

/**
 * Contrat commun à tous les prestataires de paiement.
 *
 * Le reste de l'application ne connaît que cette interface : changer de
 * prestataire (CinetPay, simulation, futur opérateur) ne demande qu'une
 * nouvelle implémentation et une entrée dans PaiementGatewayFactory.
 *
 * Toute implémentation doit respecter deux principes :
 *  - ne jamais considérer un paramètre navigateur comme une preuve de
 *    paiement ; seul l'appel serveur à verifier() fait foi ;
 *  - lever PaiementConfigurationException si sa configuration est
 *    incomplète, avant toute tentative réseau.
 */
interface PaiementGateway
{
    /**
     * Identifiant technique conservé sur le paiement (colonne prestataire).
     */
    public function nom(): string;

    /**
     * Vérifie que le pilote possède toute la configuration nécessaire.
     *
     * Appelée avant l'initiation et avant la vérification : une clé
     * manquante doit produire une erreur claire côté administration plutôt
     * qu'un échec obscur au moment du paiement.
     *
     * @throws PaiementConfigurationException
     */
    public function verifierConfiguration(): void;

    /**
     * Crée une intention de paiement et retourne l'URL de redirection.
     *
     * @throws PaiementException
     */
    public function initier(Paiement $paiement): InitialisationPaiement;

    /**
     * Interroge le prestataire pour connaître le statut réel du paiement.
     * Cette méthode ne doit jamais se fier à un webhook ou à un paramètre
     * envoyé par le navigateur.
     *
     * @throws PaiementException
     */
    public function verifier(Paiement $paiement): VerificationPaiement;
}
