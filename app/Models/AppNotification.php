<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Modèle AppNotification — notification interne affichée dans l'application.
 *
 * Contrairement aux notifications Laravel (email/SMS), ces messages sont
 * persistés en base pour être listés par l'interface : un parent est averti
 * lorsqu'un paiement est confirmé, une facture émise ou une relance reçue.
 *
 * Le champ « data » transporte des métadonnées libres (identifiants, liens),
 * et « read_at » sert de marqueur de lecture (null = non lue).
 */
class AppNotification extends Model
{
    /**
     * Table « notifications » : nom imposé par convention métier, distinct
     * de la table standard « notifications » de Laravel gérée par le canal
     * database (qui utilise une structure différente).
     */
    protected $table = 'notifications';

    /**
     * Champs modifiables.
     *
     * @var list<string>
     */
    protected $fillable = [
        'user_id', 'type', 'title', 'message', 'data', 'read_at',
    ];

    /**
     * Conversions automatiques : métadonnées en tableau, date de lecture
     * en objet Carbon.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'data' => 'array',
        'read_at' => 'datetime',
    ];

    /**
     * Utilisateur destinataire de la notification.
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Indique si la notification a été lue.
     */
    public function isRead(): bool
    {
        return $this->read_at !== null;
    }
}
