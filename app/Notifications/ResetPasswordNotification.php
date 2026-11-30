<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword as BaseResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Notification de réinitialisation de mot de passe.
 *
 * Étend la notification Laravel pour deux raisons :
 *  - texte entièrement en français, avec la durée de validité réelle du lien ;
 *  - le bouton pointe vers la page Vue `/reset-password` et non vers une route
 *    web Laravel, car l'application est une SPA servie par API.
 *
 * Le jeton lui-même reste géré par le broker Laravel : il est à usage unique
 * et son expiration suit `auth.passwords.<broker>.expire`.
 */
class ResetPasswordNotification extends BaseResetPassword
{
    /**
     * Construit l'email de réinitialisation avec un lien vers l'application Vue.
     */
    public function toMail($notifiable)
    {
        // Broker par défaut, pour récupérer la durée réellement configurée.
        $expiration = (int) config(
            'auth.passwords.'.config('auth.defaults.passwords').'.expire',
            60
        );

        return (new MailMessage)
            ->subject('Réinitialisation de votre mot de passe SchoolPay')
            ->greeting('Bonjour '.$notifiable->nom.' !')
            ->line('Nous avons reçu une demande de réinitialisation du mot de passe associé à votre compte SchoolPay.')
            ->action('Réinitialiser mon mot de passe', $this->resetUrl($notifiable))
            ->line("Ce lien est valable pendant {$expiration} minutes et ne peut être utilisé qu’une seule fois.")
            ->line('Si vous n’êtes pas à l’origine de cette demande, vous pouvez ignorer cet email : votre mot de passe restera inchangé.')
            ->salutation('L’équipe SchoolPay');
    }

    /**
     * Fait pointer le bouton vers le frontend plutôt qu'une route web Laravel.
     *
     * `PHP_QUERY_RFC3986` encode les espaces en %20 (et non en +), ce qui est
     * le format attendu par le routeur Vue pour les adresses email.
     */
    protected function resetUrl($notifiable)
    {
        $frontendUrl = rtrim((string) config('app.frontend_url', config('app.url')), '/');

        return $frontendUrl.'/reset-password?'.http_build_query([
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ], '', '&', PHP_QUERY_RFC3986);
    }
}
