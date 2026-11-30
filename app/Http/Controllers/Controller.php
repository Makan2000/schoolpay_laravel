<?php

namespace App\Http\Controllers;

/**
 * Contrôleur de base de l'application.
 *
 * Tous les contrôleurs HTTP en héritent. Il ne contient aucune logique :
 * il sert de point d'ancrage commun pour les futurs middlewares de
 * contrôleur, autorisations ou helpers partagés.
 *
 * Les traits d'autorisation (AuthorizesRequests) ne sont pas inclus :
 * la séparation des rôles est assurée par les middlewares dédiés
 * (superadmin, parent), pas par des policies.
 */
abstract class Controller
{
    //
}
