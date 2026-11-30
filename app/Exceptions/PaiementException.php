<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Erreur métier ou technique lors d'un paiement en ligne.
 *
 * Classe de base de la hiérarchie des erreurs de paiement. Elle permet aux
 * contrôleurs d'attraper un seul type pour transformer l'erreur en réponse
 * HTTP appropriée (422, 502, 503…) sans laisser fuiter de détails
 * techniques vers le client.
 */
class PaiementException extends RuntimeException {}
