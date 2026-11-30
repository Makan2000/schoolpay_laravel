<?php

namespace App\Exceptions;

/**
 * Le prestataire n'a pas pu confirmer le statut de la transaction.
 *
 * Il s'agit d'une erreur transitoire : le réseau, le prestataire ou la
 * réponse ont échoué. Une nouvelle tentative (webhook, retour utilisateur
 * ou consultation manuelle) peut aboutir. Le paiement reste donc en attente
 * plutôt que d'être marqué en échec.
 */
class PaiementVerificationException extends PaiementException {}
