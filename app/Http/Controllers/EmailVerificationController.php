<?php

namespace App\Http\Controllers;

use App\Models\AppNotification;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Contrôleur de vérification d'adresse email.
 *
 * Le lien envoyé par email est une URL signée temporaire contenant
 * l'identifiant de l'utilisateur et un hachage SHA-1 de son adresse.
 * La signature empêche la falsification ; le hachage garantit que le lien
 * correspond bien à l'adresse courante du compte.
 *
 * Les deux actions redirigent vers le frontend (page EmailVerified) plutôt
 * que de renvoyer du JSON : le lien est ouvert depuis un client mail.
 */
class EmailVerificationController extends Controller
{
    /**
     * Confirme une adresse email depuis un lien signé.
     *
     * Trois cas d'échec, tous redirigés vers « status=invalid » :
     *  - signature absente, altérée ou expirée ;
     *  - utilisateur introuvable ;
     *  - hachage qui ne correspond pas à l'adresse actuelle.
     *
     * Le marquage est idempotent : un email déjà vérifié n'est pas modifié.
     */
    public function verify(Request $request, int $id, string $hash)
    {
        $frontendUrl = rtrim((string) config('app.frontend_url', config('app.url')), '/');
        $invalidUrl = $frontendUrl.'/email-verified?status=invalid';

        if (! $request->hasValidSignature()) {
            return redirect($invalidUrl);
        }

        $user = User::find($id);

        // hash_equals : comparaison à temps constant, insensible au timing.
        if (! $user || ! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            return redirect($invalidUrl);
        }

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();

            AppNotification::create([
                'user_id' => $user->id,
                'type' => 'email_verified',
                'title' => 'Email vérifié',
                'message' => 'Votre adresse email est maintenant vérifiée.',
                'data' => ['email' => $user->email],
            ]);
        }

        return redirect($frontendUrl.'/email-verified?status=success');
    }

    /**
     * Renvoie un nouvel email de vérification à l'utilisateur connecté.
     *
     * Si l'adresse est déjà vérifiée, aucun email n'est envoyé et la réponse
     * l'indique (`verified: true`), ce qui permet au frontend de masquer le
     * bouton de renvoi.
     */
    public function resend(Request $request)
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return response()->json([
                'message' => 'Votre adresse email est déjà vérifiée.',
                'verified' => true,
            ]);
        }

        $user->sendEmailVerificationNotification();

        return response()->json([
            'message' => 'Un nouvel email de vérification a été envoyé.',
            'verified' => false,
        ]);
    }
}
