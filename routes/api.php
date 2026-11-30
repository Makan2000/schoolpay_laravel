<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\EmailVerificationController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ParametreController;
use App\Http\Controllers\ParentController;
use App\Http\Controllers\PaiementController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProfilePhotoController;
use App\Http\Controllers\RecuPaiementController;
use App\Http\Controllers\SuperAdminAuditController;
use App\Http\Controllers\SuperAdminController;
use App\Http\Controllers\TwoFactorController;
use App\Http\Controllers\SuperAdminFactureController;
use App\Http\Controllers\SuperAdminRelanceController;
use App\Http\Controllers\SuperAdminScolariteController;
use App\Http\Controllers\TelephoneVerificationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Toutes les routes de l'application sont déclarées ici et préfixées par
| /api (voir bootstrap/app.php). Aucune route ne rend de vue : les réponses
| sont du JSON, sauf le guichet de simulation et les redirections de retour
| de paiement.
|
| Organisation du fichier, dans l'ordre :
|  1. routes publiques (authentification, vérification de reçu, paiements) ;
|  2. groupe authentifié commun (profil, notifications, référentiels) ;
|  3. groupe super admin (préfixe /superadmin, middlewares superadmin + audit) ;
|  4. groupe parent (préfixe /parent, middleware parent) ;
|  5. fallback JSON pour toute route inconnue.
|
| Les restrictions de format (`->where(...)`) empêchent qu'une référence ou
| un code arbitraire atteigne le contrôleur, et les limiteurs de débit
| (`throttle:...`) sont nommés dans AppServiceProvider.
|
*/

// Routes publiques (non authentifiées)
Route::post('/login', [AuthController::class, 'login'])
    ->middleware('throttle:login')
    ->name('api.login');
Route::post('/login/2fa', [AuthController::class, 'loginTwoFactor'])
    ->middleware('throttle:login')
    ->name('api.login.2fa');
Route::post('/register', [AuthController::class, 'register'])
    ->middleware('throttle:register')
    ->name('api.register');
Route::post('/forgot-password', [PasswordResetController::class, 'sendResetLink'])
    ->middleware('throttle:password-email')
    ->name('api.password.email');
Route::post('/reset-password', [PasswordResetController::class, 'reset'])
    ->middleware('throttle:password-reset')
    ->name('api.password.reset');

// Vérification publique d'un reçu : le code fait office de preuve.
// Le format est contraint pour éviter de faire porter au contrôleur des
// chaînes arbitraires ; le débit est limité pour empêcher l'énumération.
Route::get('/recus/{code}', [RecuPaiementController::class, 'verifier'])
    ->where('code', '[A-Za-z0-9\-]{6,40}')
    ->middleware('throttle:receipt-verification')
    ->name('api.recus.verifier');

// Paiements en ligne : configuration publique, retour navigateur et webhook.
// La configuration n'expose ni clé ni secret, seulement les capacités.
Route::get('/paiements/configuration', [PaiementController::class, 'configuration'])
    ->middleware('throttle:paiement-configuration')
    ->name('api.paiements.configuration');

// Retour navigateur : accepté en GET et POST, car les prestataires varient.
Route::match(['get', 'post'], '/paiements/retour', [PaiementController::class, 'retour'])
    ->middleware('throttle:paiement-retour')
    ->name('api.paiements.retour');

// Webhook serveur : simple signal, le statut est toujours revérifié par l'API.
Route::match(['get', 'post'], '/paiements/webhook/cinetpay', [PaiementController::class, 'webhook'])
    ->middleware('throttle:paiement-webhook')
    ->name('api.paiements.webhook');

// Guichet de simulation local, protégé par une URL signée et expirante.
// La signature empêche de forger une confirmation de paiement.
Route::get('/paiements/simulation/{reference}', [PaiementController::class, 'simulationPage'])
    ->where('reference', '[A-Za-z0-9\-]{10,40}')
    ->middleware(['signed', 'throttle:paiement-simulation'])
    ->name('paiements.simulation.page');

Route::post('/paiements/simulation/{reference}', [PaiementController::class, 'simulationTerminer'])
    ->where('reference', '[A-Za-z0-9\-]{10,40}')
    ->middleware(['signed', 'throttle:paiement-simulation'])
    ->name('paiements.simulation.terminer');

// Routes protégées (nécessitent une authentification)
// auth:sanctum valide le token Bearer ; throttle:api s'applique globalement.
Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {

    // Routes d'authentification
    Route::post('/logout', [AuthController::class, 'logout'])->name('api.logout');
    Route::get('/me', [AuthController::class, 'me'])->name('api.me');
    // Renvoi de l'email de vérification, limité pour ne pas servir de relais.
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])
        ->middleware('throttle:email-verification')
        ->name('api.email.verification.send');

    // Photo de profil (parents et administrateurs)
    Route::post('/me/photo', [ProfilePhotoController::class, 'store'])->name('api.me.photo.store');
    Route::delete('/me/photo', [ProfilePhotoController::class, 'destroy'])->name('api.me.photo.destroy');

    // Profil partagé (parents et administrateurs) : nom, téléphone, mot de passe.
    Route::put('/me/profil', [ProfileController::class, 'update'])
        ->middleware('throttle:profile')
        ->name('api.me.profile.update');

    // Sessions actives de l'utilisateur connecté.
    Route::get('/me/sessions', [ProfileController::class, 'sessions'])
        ->name('api.me.sessions');
    Route::delete('/me/sessions/{id}', [ProfileController::class, 'revokeSession'])
        ->whereNumber('id')
        ->name('api.me.sessions.revoke');

    // Double authentification (TOTP).
    Route::prefix('me/2fa')->name('api.me.2fa.')->group(function () {
        Route::post('/setup', [TwoFactorController::class, 'setup'])->name('setup');
        Route::post('/confirm', [TwoFactorController::class, 'confirm'])->name('confirm');
        Route::delete('/', [TwoFactorController::class, 'disable'])->name('disable');
    });

    // Routes communes (accessibles aux deux rôles)
    // Référentiel nécessaire aux formulaires d'ajout d'élève côté parent.
    Route::get('/ecoles', [ParentController::class, 'getAllEcoles'])->name('api.ecoles');
    Route::get('/classes-by-ecole/{ecole_id}', [ParentController::class, 'getClassesByEcole'])->name('api.classes.by.ecole');
    // Homonyme de la route admin, réservé ici au super administrateur.
    Route::get('/all-classes', [SuperAdminController::class, 'getClasses'])
        ->middleware('superadmin')
        ->name('api.all.classes');

    // Notifications in-app
    // Les noms sont préfixés « notifications. » (ex. notifications.index).
    Route::prefix('notifications')->name('notifications.')->group(function () {
        Route::get('/', [NotificationController::class, 'index'])->name('index');
        Route::post('/{id}/read', [NotificationController::class, 'markRead'])->name('read');
        Route::post('/read-all', [NotificationController::class, 'markAllRead'])->name('read-all');
    });

    // ==================== ROUTES ADMINISTRATEUR ====================
    // Double middleware : « superadmin » contrôle le rôle, « audit » journalise
    // toute requête mutante dans le journal d'audit.
    Route::middleware(['superadmin', 'audit'])->prefix('superadmin')->name('superadmin.')->group(function () {

        // Dashboard
        Route::get('/dashboard', [SuperAdminController::class, 'dashboard'])->name('dashboard');

        // Gestion des écoles
        Route::prefix('ecoles')->name('ecoles.')->group(function () {
            Route::get('/', [SuperAdminController::class, 'getEcoles'])->name('index');
            Route::post('/', [SuperAdminController::class, 'storeEcole'])->name('store');
            Route::put('/{id}', [SuperAdminController::class, 'updateEcole'])->name('update');
            // Révocation de l'ancien code d'invitation.
            Route::post('/{id}/regenerate-code', [SuperAdminController::class, 'regenerateEcoleCode'])
                ->name('regenerate.code');
            Route::delete('/{id}', [SuperAdminController::class, 'deleteEcole'])->name('delete');
        });

        // Gestion des classes
        Route::prefix('classes')->name('classes.')->group(function () {
            Route::get('/', [SuperAdminController::class, 'getClasses'])->name('index');
            Route::post('/', [SuperAdminController::class, 'storeClasse'])->name('store');
            Route::put('/{id}', [SuperAdminController::class, 'updateClasse'])->name('update');
            Route::delete('/{id}', [SuperAdminController::class, 'deleteClasse'])->name('delete');
        });

        // Gestion des élèves
        Route::prefix('eleves')->name('eleves.')->group(function () {
            Route::get('/', [SuperAdminController::class, 'getEleves'])->name('index');
            Route::post('/', [SuperAdminController::class, 'storeEleve'])->name('store');
            Route::put('/{id}', [SuperAdminController::class, 'updateEleve'])->name('update');
            Route::delete('/{id}', [SuperAdminController::class, 'deleteEleve'])->name('delete');
        });

        // Liste allégée des parents pour les listes déroulantes.
        Route::get('/parents', [SuperAdminController::class, 'getParents'])->name('parents.index');

        // Référentiels regroupés (écoles + classes + parents) : un seul appel
        // au chargement du tableau de bord au lieu de trois.
        Route::get('/options', [SuperAdminController::class, 'getOptions'])->name('options.index');

        // Données de démarrage du tableau de bord : une seule réponse au lieu
        // de sept allers-retours HTTP.
        Route::get('/bootstrap', [SuperAdminController::class, 'bootstrap'])->name('bootstrap.index');

        // Gestion des utilisateurs
        Route::prefix('users')->name('users.')->group(function () {
            Route::get('/', [SuperAdminController::class, 'getUsers'])->name('index');
            Route::post('/', [SuperAdminController::class, 'storeUser'])->name('store');
            Route::put('/{id}', [SuperAdminController::class, 'updateUser'])->name('update');
            Route::delete('/{id}', [SuperAdminController::class, 'deleteUser'])->name('delete');
        });

        // Années scolaires et barèmes de frais
        Route::prefix('annees-scolaires')->name('annees-scolaires.')->group(function () {
            Route::get('/', [SuperAdminScolariteController::class, 'getAnneesScolaires'])->name('index');
            Route::post('/', [SuperAdminScolariteController::class, 'storeAnneeScolaire'])->name('store');
            Route::put('/{id}', [SuperAdminScolariteController::class, 'updateAnneeScolaire'])->name('update');
            // Activation : désactive implicitement l'année précédente.
            Route::post('/{id}/activer', [SuperAdminScolariteController::class, 'activerAnneeScolaire'])->name('activate');
            Route::delete('/{id}', [SuperAdminScolariteController::class, 'deleteAnneeScolaire'])->name('delete');
        });

        Route::prefix('frais-scolaires')->name('frais-scolaires.')->group(function () {
            Route::get('/', [SuperAdminScolariteController::class, 'getFraisScolaires'])->name('index');
            Route::post('/', [SuperAdminScolariteController::class, 'storeFraisScolaire'])->name('store');
            Route::put('/{id}', [SuperAdminScolariteController::class, 'updateFraisScolaire'])->name('update');
            Route::delete('/{id}', [SuperAdminScolariteController::class, 'deleteFraisScolaire'])->name('delete');
        });

        // Factures et soldes par élève
        // « generer » est déclarée avant /{id} pour ne pas être capturée comme
        // un identifiant.
        Route::prefix('factures')->name('factures.')->group(function () {
            Route::get('/', [SuperAdminFactureController::class, 'getFactures'])->name('index');
            Route::post('/generer', [SuperAdminFactureController::class, 'genererFactures'])->name('generer');
            Route::get('/{id}', [SuperAdminFactureController::class, 'getFacture'])->name('show');
            Route::delete('/{id}', [SuperAdminFactureController::class, 'deleteFacture'])->name('delete');
        });

        // Relances d'échéances par email
        Route::prefix('relances-echeances')->name('relances-echeances.')->group(function () {
            Route::get('/', [SuperAdminRelanceController::class, 'getRelances'])->name('index');
            // Limiteur dédié : une campagne envoie des emails en masse.
            Route::post('/envoyer', [SuperAdminRelanceController::class, 'envoyerRelances'])
                ->middleware('throttle:relances')
                ->name('envoyer');
        });

        // Reçus de paiement
        Route::prefix('recus')->name('recus.')->group(function () {
            Route::get('/', [RecuPaiementController::class, 'indexPourSuperAdmin'])->name('index');
            Route::get('/{code}', [RecuPaiementController::class, 'showPourSuperAdmin'])
                ->where('code', '[A-Za-z0-9\-]{6,40}')
                ->name('show');
            Route::get('/{code}/pdf', [RecuPaiementController::class, 'exporterPdfPourSuperAdmin'])
                ->where('code', '[A-Za-z0-9\-]{6,40}')
                ->middleware('throttle:receipts')
                ->name('pdf');
        });

        // Gestion des paiements
        Route::prefix('paiements')->name('paiements.')->group(function () {
            Route::get('/', [SuperAdminController::class, 'getPaiements'])->name('index');
            // Modification manuelle réservée aux paiements hors ligne.
            Route::put('/{id}/statut', [SuperAdminController::class, 'updatePaiementStatut'])->name('update.statut');
            Route::post('/{id}/recu', [RecuPaiementController::class, 'genererPourSuperAdmin'])
                ->middleware('throttle:receipts')
                ->name('recu');
        });

        // Rapports de paiement (lecture seule)
        Route::prefix('rapports')->name('rapports.')->group(function () {
            Route::get('/paiements', [SuperAdminController::class, 'paiementsReport'])
                ->middleware('throttle:reports')
                ->name('paiements');
            // Export CSV : limiteur plus strict, l'opération est coûteuse.
            Route::get('/paiements/export', [SuperAdminController::class, 'exportPaiementsReport'])
                ->middleware('throttle:report-exports')
                ->name('paiements.export');
        });

        // Journal d'audit des actions administratives
        Route::prefix('journal')->name('journal.')->group(function () {
            Route::get('/', [SuperAdminAuditController::class, 'index'])
                ->middleware('throttle:journal-audit')
                ->name('index');
            // `whereNumber` évite qu'un chemin arbitraire soit interprété comme
            // un identifiant d'événement.
            Route::get('/{id}', [SuperAdminAuditController::class, 'show'])
                ->whereNumber('id')
                ->middleware('throttle:journal-audit')
                ->name('show');
        });

        // Paramètres de la plateforme et préférences de notification
        Route::prefix('parametres')->name('parametres.')->group(function () {
            Route::get('/', [ParametreController::class, 'index'])->name('index');
            Route::put('/', [ParametreController::class, 'update'])->name('update');
            Route::put('/preferences', [ParametreController::class, 'updatePreferences'])->name('preferences');
        });
    });

    // ==================== ROUTES PARENT ====================
    // Middleware « parent » : refuse les comptes administrateurs.
    Route::middleware(['parent'])->prefix('parent')->name('parent.')->group(function () {

        // Profil du parent
        // Limiteur dédié : la route manipule le mot de passe.
        Route::put('/profil', [ParentController::class, 'updateProfil'])
            ->middleware('throttle:profile')
            ->name('profil.update');

        // Vérification du téléphone par code OTP
        Route::prefix('telephone')->name('telephone.')->group(function () {
            Route::get('/statut', [TelephoneVerificationController::class, 'statut'])
                ->name('statut');
            // Envoi et vérification ont chacun leur limiteur : l'envoi coûte
            // un SMS, la vérification protège contre le brute force.
            Route::post('/envoyer-code', [TelephoneVerificationController::class, 'envoyer'])
                ->middleware('throttle:otp-send')
                ->name('envoyer');
            Route::post('/verifier-code', [TelephoneVerificationController::class, 'verifier'])
                ->middleware('throttle:otp-verify')
                ->name('verifier');
        });

        // Données de démarrage du tableau de bord : profil, référentiel,
        // élèves, historique et statut du téléphone en une seule réponse.
        Route::get('/bootstrap', [ParentController::class, 'bootstrap'])->name('bootstrap');

        // Gestion des élèves
        // Les écritures exigent un email vérifié ; la lecture reste ouverte.
        Route::prefix('eleves')->name('eleves.')->group(function () {            Route::get('/', [ParentController::class, 'getMesEleves'])->name('index');
            Route::post('/', [ParentController::class, 'addEleve'])
                ->middleware('email.verified')
                ->name('store');
            Route::put('/{id}', [ParentController::class, 'updateEleve'])
                ->middleware('email.verified')
                ->name('update');
            Route::delete('/{id}', [ParentController::class, 'deleteEleve'])
                ->middleware('email.verified')
                ->name('delete');
        });

        // Gestion des paiements
        Route::prefix('paiements')->name('paiements.')->group(function () {
            // Payer : le limiteur dédié s'applique toujours. Les middlewares
            // email.verified / telephone.verified sont retirés pour permettre
            // les paiements en simulation (développement local) sans vérification
            // préalable. Le contrôleur garde un contrôle de sécurité conditionnel
            // selon le pilote actif.
            Route::post('/payer', [PaiementController::class, 'initier'])
                ->middleware('throttle:payments')
                ->name('make');
            Route::get('/historique', [ParentController::class, 'mesPaiements'])->name('history');
            Route::get('/{reference}/statut', [PaiementController::class, 'statut'])
                ->where('reference', '[A-Za-z0-9_\-]{10,40}')
                ->middleware('throttle:paiement-statut')
                ->name('statut');
            Route::post('/{id}/recu', [RecuPaiementController::class, 'genererPourParent'])
                ->middleware('throttle:receipts')
                ->name('recu');
        });

        // Reçus de paiement du parent
        Route::prefix('recus')->name('recus.')->group(function () {
            Route::get('/', [RecuPaiementController::class, 'indexPourParent'])->name('index');
            Route::get('/{code}', [RecuPaiementController::class, 'showPourParent'])
                ->where('code', '[A-Za-z0-9\-]{6,40}')
                ->name('show');
            Route::get('/{code}/pdf', [RecuPaiementController::class, 'exporterPdfPourParent'])
                ->where('code', '[A-Za-z0-9\-]{6,40}')
                ->middleware('throttle:receipts')
                ->name('pdf');
        });

        // Barèmes de frais applicables aux enfants du parent (lecture seule)
        Route::get('/frais-scolaires', [ParentController::class, 'mesFraisScolaires'])
            ->name('frais-scolaires.index');

        // Route pour la vérification du token parent
        // Utilisée par le frontend au démarrage pour valider la session.
        Route::get('/verify', function () {
            return response()->json(['message' => 'Token parent valide']);
        })->name('verify');

        // Préférences de notification du parent.
        Route::put('/preferences', [ParentController::class, 'updatePreferences'])
            ->name('preferences.update');

        // Export des données personnelles du parent.
        Route::get('/export', [ParentController::class, 'export'])
            ->name('export');
    });

});

// Fallback pour les routes non trouvées
// Réponse JSON (et non HTML) pour que le frontend traite uniformément les
// erreurs de routage.
Route::fallback(function () {
    return response()->json([
        'message' => 'Route non trouvée',
        'success' => false,
    ], 404);
});
