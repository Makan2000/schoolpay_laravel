<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Console Routes
|--------------------------------------------------------------------------
|
| Définition des commandes artisan fermées (closures) et de la planification.
| Les tâches planifiées sont exécutées par le cron du serveur via
| `php artisan schedule:run` (une fois par minute).
|
| Trois purges et un envoi :
|  - tokens Sanctum expirés ;
|  - relances d'échéances (heure configurable) ;
|  - journal d'audit au-delà de la rétention ;
|  - codes OTP anciens.
|
| `withoutOverlapping` évite qu'une exécution lente se superpose à la
| suivante ; c'est indispensable pour les relances, qui envoient des emails.
|
*/

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

// Nettoie les tokens Sanctum expirés une fois par jour.
Schedule::command('sanctum:prune-expired --hours=24')->daily();

// Envoie quotidiennement les relances d'échéances aux parents concernés.
Schedule::command('schoolpay:relancer-echeances')
    ->dailyAt((string) config('schoolpay.relances.heure', '08:00'))
    ->withoutOverlapping();

// Purge les entrées du journal d'audit au-delà de la durée de rétention.
// Heure décalée pour ne pas concurrencer les relances.
Schedule::command('schoolpay:purger-journal-audit')
    ->dailyAt('03:15')
    ->withoutOverlapping();

// Purge les codes OTP téléphone anciens et les adresses IP associées.
Schedule::command('schoolpay:purger-otp-telephone')
    ->dailyAt('03:30')
    ->withoutOverlapping();
