<?php

namespace App\Http\Controllers;

use App\Exceptions\OtpCooldownException;
use App\Exceptions\SmsEnvoiException;
use App\Models\AppNotification;
use App\Services\OtpTelephoneService;
use Illuminate\Http\Request;

/**
 * Contrôleur de vérification du numéro de téléphone par OTP.
 *
 * Toute la logique métier (génération, hachage, cooldown, tentatives,
 * unicité du numéro) est déléguée à OtpTelephoneService. Ce contrôleur se
 * limite à :
 *  - valider les entrées ;
 *  - traduire les exceptions du service en codes HTTP adaptés ;
 *  - renvoyer des messages en français.
 *
 * Codes d'erreur spécifiques :
 *  - 429 + en-tête Retry-After : cooldown d'envoi non écoulé ;
 *  - 502 : fournisseur SMS en échec ;
 *  - 422 : code invalide, expiré ou trop de tentatives.
 */
class TelephoneVerificationController extends Controller
{
    /**
     * @param  OtpTelephoneService  $otpService  Service OTP injecté.
     */
    public function __construct(private OtpTelephoneService $otpService) {}

    /**
     * Retourne l'état de vérification du téléphone de l'utilisateur.
     *
     * Inclut la configuration active (longueur du code, validité, cooldown,
     * nombre de tentatives) pour que le frontend adapte son interface.
     */
    public function statut(Request $request)
    {
        return response()->json(
            $this->otpService->statut($request->user())
        );
    }

    /**
     * Envoie un code de vérification par SMS.
     *
     * Le numéro fourni est facultatif : à défaut, le numéro déjà enregistré
     * sur le compte est utilisé.
     */
    public function envoyer(Request $request)
    {
        $validated = $request->validate([
            'telephone' => ['nullable', 'string', 'max:20'],
        ], [
            'telephone.max' => 'Le numéro de téléphone ne peut pas dépasser 20 caractères.',
        ]);

        $telephone = $validated['telephone'] ?? $request->user()->telephone;

        try {
            $resultat = $this->otpService->envoyerCode(
                $request->user(),
                $telephone,
                $request->ip()
            );
        } catch (OtpCooldownException $exception) {
            // 429 : le client sait quand réessayer grâce à Retry-After.
            return response()->json([
                'message' => $exception->getMessage(),
                'retry_after' => $exception->secondesRestantes,
            ], 429)->header('Retry-After', (string) $exception->secondesRestantes);
        } catch (SmsEnvoiException) {
            // Le détail du fournisseur n'est jamais exposé.
            return response()->json([
                'message' => 'Impossible d’envoyer le SMS pour le moment. Réessayez plus tard.',
            ], 502);
        }

        return response()->json(array_merge([
            'message' => 'Un code de vérification a été envoyé par SMS.',
        ], $resultat));
    }

    /**
     * Vérifie le code saisi et marque le numéro comme vérifié.
     *
     * La longueur attendue vient de la configuration : le message d'erreur
     * reste cohérent si la longueur change.
     */
    public function verifier(Request $request)
    {
        $longueur = max(4, min(8, (int) config('schoolpay.otp.longueur', 6)));

        $validated = $request->validate([
            'code' => ['required', 'string', 'digits:'.$longueur],
        ], [
            'code.required' => 'Saisissez le code reçu par SMS.',
            'code.digits' => "Le code doit contenir {$longueur} chiffres.",
        ]);

        $user = $this->otpService->verifierCode($request->user(), $validated['code']);

        AppNotification::create([
            'user_id' => $user->id,
            'type' => 'phone_verified',
            'title' => 'Téléphone vérifié',
            'message' => 'Votre numéro de téléphone est maintenant vérifié.',
            'data' => ['telephone' => $user->telephone],
        ]);

        return response()->json([
            'message' => 'Votre numéro de téléphone est vérifié.',
            'user' => $user,
        ]);
    }
}
