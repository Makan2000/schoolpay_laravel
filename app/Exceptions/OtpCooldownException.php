<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Exception levée lorsqu'un nouveau code OTP est demandé trop tôt.
 *
 * Le service OTP impose un délai de refroidissement (« cooldown ») entre
 * deux envois pour un même utilisateur. L'exception transporte le nombre
 * de secondes restantes afin que le contrôleur puisse répondre avec un
 * message précis (et, si besoin, un en-tête « Retry-After »).
 */
class OtpCooldownException extends RuntimeException
{
    /**
     * @param  int  $secondesRestantes  Délai restant avant un nouvel envoi.
     */
    public function __construct(public readonly int $secondesRestantes)
    {
        parent::__construct(
            "Veuillez patienter {$secondesRestantes} seconde(s) avant de demander un nouveau code."
        );
    }
}
