<?php

use App\Http\Controllers\EmailVerificationController;
use App\Http\Controllers\LocalEmailVerificationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Routes Web
|--------------------------------------------------------------------------
|
| Deux routes seulement :
|  1. la vérification d'email, ouverte depuis un client mail — la signature
|     de l'URL sert d'authentification, aucun token Sanctum n'est requis ;
|  2. une route « attrape-tout » qui rend l'application Vue (SPA) pour toute
|     URL hors /api. Le routage interne est ensuite assuré par Vue Router.
|
| La regex du catch-all exclut explicitement /api : une route API inconnue
| doit renvoyer le fallback JSON de routes/api.php, pas la page HTML.
|
*/

Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
    ->name('verification.verify');

/* Routes de validation d'email en local uniquement (développement).
   Elles affichent une page avec un bouton par utilisateur non vérifié,
   afin d'éviter de devoir récupérer le lien dans les logs d'emails.
*/
Route::get('/email/verify-local', [LocalEmailVerificationController::class, 'index'])
    ->name('email.verify-local');
Route::post('/email/verify-local/{user}/verify', [LocalEmailVerificationController::class, 'verify'])
    ->name('email.verify-local.verify');

Route::get('/{any}', function () {
    return view('app');
})->where('any', '^(?!api(?:/|$)).*$');
