<?php

namespace App\Exceptions;

/**
 * Le prestataire a confirmé une transaction qui ne correspond pas au
 * paiement enregistré (référence, transaction, montant ou devise).
 *
 * Le paiement reste volontairement en attente : il ne doit pas être validé
 * automatiquement sur une incohérence, car cela pourrait créditer un compte
 * avec un montant erroné. Une investigation manuelle est nécessaire et
 * l'incident est journalisé.
 */
class PaiementSecuriteException extends PaiementException {}
