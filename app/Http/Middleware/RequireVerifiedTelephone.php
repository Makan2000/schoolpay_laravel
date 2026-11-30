<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Middleware RequireVerifiedTelephone — exige un numéro de téléphone
 * vérifié par OTP avant d'initier un paiement réel.
 *
 * Justification métier : le prestataire Mobile Money associe la transaction
 * au numéro utilisé. Payer avec un numéro non vérifié rendrait le
 * rapprochement et le support impossibles.
 *
 * Le contrôle est aussi répété dans le service de paiement (défense en
 * profondeur) : ce middleware protège les routes HTTP, le service protège
 * les appels internes (webhooks, commandes).
 */
class RequireVerifiedTelephone
{
    /**
     * Un paiement réel ne peut être initié qu'avec un numéro vérifié.
     * Le contrôle est aussi répété dans le service de paiement.
     *
     * @param  Request  $request  Requête entrante.
     * @param  Closure  $next     Suite de la chaîne de middleware.
     */
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['message' => 'Authentification requise.'], 401);
        }

        if (! $user->hasVerifiedTelephone()) {
            return response()->json([
                'message' => 'Veuillez vérifier votre numéro de téléphone avant d’effectuer un paiement.',
                'code' => 'telephone_not_verified',
            ], 403);
        }

        return $next($request);
    }
}
