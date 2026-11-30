<?php

namespace App\Notifications;

use App\Models\Facture;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/**
 * Notification email de relance d'échéance.
 *
 * Deux variantes, portées par la propriété `$type` :
 *  - `prochaine` : l'échéance approche, ton préventif ;
 *  - `retard`    : l'échéance est dépassée, demande de régularisation.
 *
 * La notification est envoyée uniquement par email (canal `mail`). Elle est
 * construite par RelanceEcheanceService, qui fournit la liste des échéances
 * concernées et le résumé financier déjà calculé.
 *
 * Aucun enregistrement n'est fait ici : la journalisation de la relance est
 * de la responsabilité du service, ce qui permet de tracer aussi les échecs
 * d'envoi.
 */
class RelanceEcheanceNotification extends Notification
{
    /**
     * @param  Facture  $facture   Facture concernée.
     * @param  User     $parent    Destinataire.
     * @param  array<int, array{libelle: string, montant: float, date_echeance: string|null}>  $echeances  Échéances à mentionner.
     * @param  string   $type      `prochaine` ou `retard`.
     * @param  array{total: float, montant_paye: float, solde: float}  $resume  Totaux de la facture.
     */
    public function __construct(
        public Facture $facture,
        public User $parent,
        public array $echeances,
        public string $type,
        public array $resume
    ) {}

    /**
     * Canaux de diffusion : email uniquement.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Construit le corps de l'email.
     *
     * Le lien d'action pointe vers l'espace parent du frontend, où les
     * factures et le paiement en ligne sont accessibles.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $enRetard = $this->type === 'retard';
        $frontendUrl = rtrim((string) config('app.frontend_url', config('app.url')), '/');
        // Nom complet de l'élève, ou chaîne vide si la relation n'est pas chargée.
        $eleve = trim(($this->facture->eleve?->nom ?? '').' '.($this->facture->eleve?->prenom ?? ''));

        $mail = (new MailMessage)
            ->subject(
                ($enRetard ? 'Échéance en retard' : 'Échéance proche')
                .' – Facture '.$this->facture->reference
            )
            ->greeting('Bonjour '.$this->parent->nom.' !')
            ->line(
                $enRetard
                    ? 'La facture de '.($eleve ?: 'votre enfant').' comporte au moins une échéance dépassée.'
                    : 'La facture de '.($eleve ?: 'votre enfant').' arrive à échéance prochainement.'
            )
            ->line($this->contexteScolaire());

        // Une ligne par échéance : libellé, montant et date.
        foreach ($this->echeances as $echeance) {
            $mail->line(
                '• '.$echeance['libelle'].' : '.$this->formatMontant($echeance['montant'])
                .' — échéance du '.$this->formatDate($echeance['date_echeance']).'.'
            );
        }

        $mail->action('Consulter mes factures', $frontendUrl.'/parent')
            ->line('Solde restant de la facture : '.$this->formatMontant($this->resume['solde']).'.')
            ->line(
                'Total facturé : '.$this->formatMontant($this->resume['total'])
                .' · Déjà payé : '.$this->formatMontant($this->resume['montant_paye']).'.'
            );

        // Conclusion adaptée au degré d'urgence.
        if ($enRetard) {
            $mail->line('Merci de régulariser votre situation dans les meilleurs délais.');
        } else {
            $mail->line('Nous vous rappelons cette échéance afin de vous permettre de vous organiser.');
        }

        return $mail
            ->line('Si vous avez déjà effectué un paiement, il peut mettre quelques instants à apparaître dans votre espace parent.')
            ->salutation('L’équipe SchoolPay');
    }

    /**
     * Représentation tableau, utile si un autre canal est ajouté plus tard.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'facture_id' => $this->facture->id,
            'facture_reference' => $this->facture->reference,
            'type' => $this->type,
            'solde' => $this->resume['solde'],
            'echeances' => $this->echeances,
        ];
    }

    /**
     * Ligne de contexte : école, classe et année, avec repli explicite si une
     * relation est absente, pour ne jamais produire « École : . ».
     */
    private function contexteScolaire(): string
    {
        $ecole = $this->facture->ecole?->nom ?: 'École non renseignée';
        $classe = $this->facture->classe?->nom ?: 'Classe non renseignée';
        $annee = $this->facture->anneeScolaire?->nom ?: 'Année non renseignée';

        return "École : {$ecole} · Classe : {$classe} · Année scolaire : {$annee}.";
    }

    /**
     * Formate un montant en FCFA, sans décimale et avec espace insécable
     * visuel comme séparateur de milliers.
     */
    private function formatMontant(float $montant): string
    {
        return number_format($montant, 0, ',', ' ').' FCFA';
    }

    /**
     * Formate une date ISO en jj/mm/aaaa, ou « non définie » si absente.
     */
    private function formatDate(?string $date): string
    {
        if (! $date) {
            return 'non définie';
        }

        return Carbon::parse($date)->format('d/m/Y');
    }
}
