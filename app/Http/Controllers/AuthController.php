<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Contrôleur d'authentification API.
 *
 * Quatre actions :
 *  - login    : vérifie les identifiants et émet un token Sanctum ;
 *  - register : crée un compte parent et émet un token ;
 *  - logout   : révoque uniquement le token utilisé pour la requête ;
 *  - me       : retourne l'utilisateur authentifié.
 *
 * Les comptes créés ici sont toujours des parents. Les comptes
 * administrateurs sont créés par la commande artisan dédiée.
 */
class AuthController extends Controller
{
    /**
     * Authentifie un utilisateur et retourne un token Bearer.
     *
     * Le token expire après sanctum.expiration minutes (7 jours par défaut).
     * La réponse contient aussi l'utilisateur et son rôle, ce qui évite au
     * frontend un second appel à /api/me juste après la connexion.
     *
     * @throws ValidationException Si les identifiants sont incorrects.
     */
    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        // Auth::attempt applique le hachage et la comparaison sécurisée.
        if (! Auth::attempt($request->only('email', 'password'))) {
            throw ValidationException::withMessages([
                'email' => ['Les identifiants sont incorrects.'],
            ]);
        }

        $user = User::where('email', $request->email)->first();

        // Si la double authentification est activée, on ne délivre pas encore
        // de token : un code TOTP (ou de récupération) est exigé.
        if ($user->hasTwoFactorEnabled()) {
            $payload = Crypt::encryptString(json_encode([
                'user_id' => $user->id,
                'expires' => now()->addMinutes(5)->timestamp,
            ]));

            return response()->json([
                'requires_2fa' => true,
                'two_factor_token' => $payload,
            ]);
        }

        $expiration = (int) config('sanctum.expiration', 10080);

        return response()->json([
            'token' => $user->createToken(
                'auth_token',
                ['*'],
                now()->addMinutes($expiration)
            )->plainTextToken,
            'user' => $user,
            'role' => $user->role,
        ]);
    }

    /**
     * Finalise la connexion lorsqu'une double authentification est requise.
     */
    public function loginTwoFactor(Request $request)
    {
        $request->validate([
            'two_factor_token' => 'required|string',
            'code' => 'required|string',
        ]);

        try {
            $data = json_decode(Crypt::decryptString($request->two_factor_token), true);
        } catch (\Throwable $e) {
            throw ValidationException::withMessages([
                'code' => ['Jeton invalide ou expiré.'],
            ]);
        }

        if (! is_array($data) || empty($data['user_id']) || empty($data['expires']) || now()->timestamp > $data['expires']) {
            throw ValidationException::withMessages([
                'code' => ['Jeton invalide ou expiré.'],
            ]);
        }

        $user = User::find($data['user_id']);

        if (! $user || ! $user->hasTwoFactorEnabled()) {
            throw ValidationException::withMessages([
                'code' => ['Compte introuvable.'],
            ]);
        }

        if (! TwoFactorController::verifyLoginCode($user, $request->code)) {
            throw ValidationException::withMessages([
                'code' => ['Code incorrect.'],
            ]);
        }

        $expiration = (int) config('sanctum.expiration', 10080);

        return response()->json([
            'token' => $user->createToken(
                'auth_token',
                ['*'],
                now()->addMinutes($expiration)
            )->plainTextToken,
            'user' => $user,
            'role' => $user->role,
        ]);
    }
    /**
     * Cr�e un compte parent.
     * Règles :
     *  - email unique ;
     *  - mot de passe d'au moins 8 caractères avec lettres et chiffres ;
     *  - téléphone normalisé au format E.164 avant stockage.
     *
     * L'email de vérification est envoyé après la création. Un échec
     * d'envoi est journalisé mais n'empêche pas l'inscription : l'utilisateur
     * pourra demander un nouveau lien depuis son profil.
     */
    public function register(Request $request)
    {
        $request->validate([
            'nom' => 'required|string|max:255',
            'email' => 'required|email|unique:users',
            'password' => [
                'required',
                'string',
                'max:255',
                Password::min(8)->letters()->numbers(),
            ],
            'telephone' => 'required|string|max:20',
        ]);

        $telephoneService = app(\App\Services\TelephoneService::class);

        $user = User::create([
            'nom' => $request->nom,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'role' => 'parent',
            'telephone' => $telephoneService->normaliser($request->telephone),
        ]);

        try {
            $user->sendEmailVerificationNotification();
        } catch (\Throwable $exception) {
            // L'inscription reste valide même si l'email ne part pas.
            report($exception);
        }

        $expiration = (int) config('sanctum.expiration', 10080);

        return response()->json([
            'token' => $user->createToken(
                'auth_token',
                ['*'],
                now()->addMinutes($expiration)
            )->plainTextToken,
            'user' => $user,
            'role' => 'parent',
        ], 201);
    }

    /**
     * Révoque le token de la requête courante.
     *
     * Les autres sessions (autres appareils) restent actives : une
     * déconnexion n'est pas une révocation globale.
     */
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Déconnecté avec succès',
        ]);
    }

    /**
     * Retourne l'utilisateur authentifié (sans mot de passe, grâce à $hidden).
     */
    public function me(Request $request)
    {
        return response()->json($request->user());
    }
}
