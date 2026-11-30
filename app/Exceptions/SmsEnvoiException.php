<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Erreur d'envoi d'un SMS (fournisseur injoignable, quota atteint, réponse
 * invalide…).
 *
 * Le message porté par l'exception est destiné au contrôleur et à la
 * journalisation : il ne doit pas être renvoyé tel quel à l'utilisateur
 * final, afin de ne pas exposer les détails du fournisseur. L'API répond
 * généralement par un message générique accompagné d'un code 502.
 */
class SmsEnvoiException extends RuntimeException {}
