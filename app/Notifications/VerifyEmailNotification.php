<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail as BaseVerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Notification de vérification d'adresse email.
 *
 * Étend la notification Laravel en conservant sa mécanique de lien signé
 * (`verificationUrl`), mais avec un contenu français adapté au rôle :
 *  - un parent est informé que la vérification conditionne la gestion de ses
 *    élèves et le paiement en ligne ;
 *  - un super administrateur est informé qu'elle protège son espace et la
 *    réinitialisation de son mot de passe.
 *
 * La durée de validité affichée provient de `auth.verification.expire`.
 */
class VerifyEmailNotification extends BaseVerifyEmail
{
    /**
     * Construit l'email de vérification en français.
     */
    public function toMail($notifiable)
    {
        $expiration = (int) config('auth.verification.expire', 60);

        $message = (new MailMessage)
            ->subject('Vérifiez votre adresse email SchoolPay')
            ->greeting('Bonjour '.$notifiable->nom.' !')
            ->line('Merci de confirmer votre adresse email pour sécuriser votre compte SchoolPay.');

        // Le motif de la vérification diffère selon le rôle du destinataire.
        if ($notifiable->isSuperAdmin()) {
            $message->line('Cette vérification protège votre espace administrateur et la réinitialisation de votre mot de passe.');
        } else {
            $message->line('La vérification de votre email est nécessaire pour gérer vos élèves et pour effectuer un paiement.');
        }

        return $message
            ->action('Vérifier mon adresse email', $this->verificationUrl($notifiable))
            ->line("Ce lien est valable pendant {$expiration} minutes.")
            ->line('Si vous n’êtes pas à l’origine de cette demande, vous pouvez ignorer cet email : aucune action ne sera effectuée.')
            ->salutation('L’équipe SchoolPay');
    }
}
