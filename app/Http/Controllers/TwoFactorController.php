<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use PragmaRX\Google2FA\Google2FA;

/**
 * Double authentification TOTP (Google Authenticator compatible).
 *
 * Le secret est stocké en clair côté serveur (colonne chiffrée possible, mais
 * la protection repose sur l'accès base). L'activation exige la vérification
 * d'un premier code. Des codes de récupération à usage unique sont générés à
 * l'activation.
 */
class TwoFactorController extends Controller
{
    private Google2FA $google2fa;

    public function __construct()
    {
        $this->google2fa = new Google2FA();
    }

    /**
     * Démarre l'activation : génère un secret et renvoie le QR code.
     */
    public function setup(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->hasTwoFactorEnabled()) {
            return response()->json(['message' => 'La double authentification est déjà activée.'], 409);
        }

        $secret = $this->google2fa->generateSecretKey();

        $user->two_factor_secret = $secret;
        $user->two_factor_confirmed_at = null;
        $user->two_factor_recovery_codes = null;
        $user->save();

        $qrCode = null;

        return response()->json([
            'secret' => $secret,
            'qr_code' => $qrCode,
            'otpauth_url' => $this->google2fa->getQRCodeUrl(
                config('app.name', 'SchoolPay'),
                $user->email,
                $secret
            ),
        ]);
    }

    /**
     * Confirme l'activation en vérifiant un premier code.
     */
    public function confirm(Request $request): JsonResponse
    {
        $request->validate([
            'code' => ['required', 'string', 'size:6'],
        ]);

        $user = $request->user();

        if (! $user->two_factor_secret) {
            return response()->json(['message' => 'Aucune configuration en attente.'], 409);
        }

        if (! $this->google2fa->verifyKey($user->two_factor_secret, $request->code)) {
            throw ValidationException::withMessages([
                'code' => ['Code incorrect.'],
            ]);
        }

        // Codes de récupération à usage unique (hachés).
        $plainCodes = [];
        $hashed = [];
        for ($i = 0; $i < 8; $i++) {
            $code = strtoupper(bin2hex(random_bytes(4)));
            $plainCodes[] = $code;
            $hashed[] = Hash::make($code);
        }

        $user->two_factor_recovery_codes = $hashed;
        $user->two_factor_confirmed_at = now();
        $user->save();

        return response()->json([
            'message' => 'Double authentification activée.',
            'recovery_codes' => $plainCodes,
        ]);
    }

    /**
     * Désactive la double authentification (mot de passe requis).
     */
    public function disable(Request $request): JsonResponse
    {
        $request->validate([
            'password' => ['required', 'string'],
        ]);

        $user = $request->user();

        if (! Hash::check($request->password, $user->password)) {
            throw ValidationException::withMessages([
                'password' => ['Mot de passe actuel incorrect.'],
            ]);
        }

        $user->two_factor_secret = null;
        $user->two_factor_recovery_codes = null;
        $user->two_factor_confirmed_at = null;
        $user->save();

        return response()->json(['message' => 'Double authentification désactivée.']);
    }

    /**
     * Vérifie un code TOTP ou de récupération lors de la connexion.
     */
    public static function verifyLoginCode(User $user, string $code): bool
    {
        if (! $user->hasTwoFactorEnabled()) {
            return true;
        }

        $google2fa = new Google2FA();

        // Code TOTP standard.
        if (strlen($code) === 6 && ctype_digit($code)) {
            return $google2fa->verifyKey($user->two_factor_secret, $code);
        }

        // Code de récupération à usage unique.
        $codes = $user->two_factor_recovery_codes ?? [];
        foreach ($codes as $index => $hashed) {
            if (Hash::check(strtoupper($code), $hashed)) {
                unset($codes[$index]);
                $user->two_factor_recovery_codes = array_values($codes);
                $user->save();
                return true;
            }
        }

        return false;
    }
}
