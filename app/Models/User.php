<?php

namespace App\Models;

use App\Notifications\ResetPasswordNotification;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Modèle User — compte authentifiable de l'application.
 *
 * Deux rôles coexistent :
 *  - « parent »     : propriétaire d'élèves, paie les frais et consulte ses reçus ;
 *  - « superadmin » : gère les écoles, classes, élèves, utilisateurs, frais,
 *                     factures, relances et le journal d'audit.
 *
 * L'authentification API repose sur Sanctum (tokens Bearer). Le modèle
 * implémente MustVerifyEmail : l'adresse email doit être confirmée avant
 * certaines actions sensibles (ajout d'élève, paiement, etc.).
 */
class User extends Authenticatable implements MustVerifyEmail
{
    // HasApiTokens : émission/révocation des tokens Sanctum.
    // HasFactory   : fabriques de test.
    // Notifiable   : envoi des notifications (email de vérification, reset...).
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Champs affectables en masse.
     * Le rôle et le mot de passe ne sont modifiables que par les contrôleurs
     * qui appliquent les règles de sécurité correspondantes.
     *
     * @var list<string>
     */
    protected $fillable = [
        'nom', 'email', 'password', 'role', 'telephone', 'photo_profil', 'preferences_notifications', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at',
    ];

    /**
     * Champs jamais sérialisés vers le client (API / JSON).
     *
     * @var list<string>
     */
    protected $hidden = [
        'password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes',
    ];

    /**
     * Conversions automatiques de types.
     * Les dates de vérification deviennent des instances Carbon.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'telephone_verified_at' => 'datetime',
        'preferences_notifications' => 'array',
        'two_factor_confirmed_at' => 'datetime',
        'two_factor_recovery_codes' => 'array',
    ];

    /**
     * Élèves rattachés à ce parent.
     * La clé étrangère est « parent_id » (et non « user_id »).
     */
    public function eleves()
    {
        return $this->hasMany(Eleve::class, 'parent_id');
    }

    /**
     * Codes OTP envoyés par SMS pour vérifier le numéro de téléphone.
     */
    public function otpTelephones()
    {
        return $this->hasMany(OtpTelephone::class);
    }

    /**
     * Paiements initiés par ce parent.
     */
    public function paiements()
    {
        return $this->hasMany(Paiement::class, 'parent_id');
    }

    /**
     * Factures émises au nom de ce parent.
     */
    public function factures()
    {
        return $this->hasMany(Facture::class, 'parent_id');
    }

    /**
     * Indique si le compte possède le rôle administrateur.
     */
    public function isSuperAdmin()
    {
        return $this->role === 'superadmin';
    }

    /**
     * Indique si le compte possède le rôle parent.
     */
    public function isParent()
    {
        return $this->role === 'parent';
    }

    /**
     * Indique si la double authentification est activée.
     */
    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_confirmed_at !== null && ! empty($this->two_factor_secret);
    }

    /**
     * Indique si le numéro de téléphone a été vérifié par OTP.
     * Cette vérification conditionne l'initiation d'un paiement en ligne.
     */
    public function hasVerifiedTelephone(): bool
    {
        return $this->telephone_verified_at !== null;
    }

    /**
     * Remplace la notification Laravel par défaut par notre email
     * de réinitialisation (lien frontend signé).
     *
     * @param  string  $token  Jeton de réinitialisation généré par Laravel.
     */
    public function sendPasswordResetNotification($token)
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    /**
     * Remplace la notification Laravel par défaut par notre email
     * de vérification d'adresse.
     */
    public function sendEmailVerificationNotification()
    {
        $this->notify(new VerifyEmailNotification);
    }
}
