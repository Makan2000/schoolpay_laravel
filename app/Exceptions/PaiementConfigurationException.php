<?php

namespace App\Exceptions;

/**
 * Configuration de paiement absente, invalide ou incompatible avec
 * l'environnement courant.
 *
 * Exemples : clé d'API manquante, mode « live » demandé sans secret,
 * URL de retour absente. Cette erreur est destinée aux administrateurs :
 * le message détaillé est journalisé, pas renvoyé tel quel au parent.
 */
class PaiementConfigurationException extends PaiementException {}
