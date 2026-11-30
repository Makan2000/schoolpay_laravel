<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Modèle OtpTelephone — code à usage unique envoyé par SMS.
 *
 * Lorsqu'un parent souhaite vérifier son numéro de téléphone, un code à
 * 6 chiffres est envoyé par SMS. Seul le hachage du code est stocké : même
 * en cas de fuite de la base, le code réel n'est pas lisible.
 *
 * Un code est valable pendant une durée limitée, ne peut être utilisé
 * qu'une fois (consomme_le) et possède un compteur de tentatives pour
 * limiter les essais par force brute.
 */
class OtpTelephone extends Model
{
    use HasFactory;

    /**
     * Nom de table explicite.
     */
    protected $table = 'otp_telephones';

    /**
     * Champs modifiables.
     *
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'telephone',
        'code_hash',
        'tentatives',
        'expires_at',
        'consomme_le',
        'ip_address',
    ];

    /**
     * Le hachage du code ne doit jamais être sérialisé vers le client.
     *
     * @var list<string>
     */
    protected $hidden = [
        'code_hash',
    ];

    /**
     * Conversions automatiques.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'tentatives' => 'integer',
        'expires_at' => 'datetime',
        'consomme_le' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Utilisateur propriétaire du code.
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Indique si le code peut encore être utilisé.
     *
     * Trois conditions : non consommé, date d'expiration connue et
     * strictement postérieure à l'instant présent.
     */
    public function estActif(): bool
    {
        return $this->consomme_le === null
            && $this->expires_at instanceof Carbon
            && $this->expires_at->isFuture();
    }
}
