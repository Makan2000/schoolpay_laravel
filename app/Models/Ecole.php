<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Modèle Ecole — établissement scolaire.
 *
 * Une école regroupe des classes, des élèves, des barèmes de frais,
 * des factures et des paiements. Chaque école possède un code d'invitation
 * unique, généré automatiquement, que les parents doivent fournir pour
 * rattacher un élève à l'établissement.
 */
class Ecole extends Model
{
    use HasFactory;

    /**
     * Champs modifiables via l'API d'administration.
     *
     * @var list<string>
     */
    protected $fillable = ['nom', 'email', 'telephone', 'adresse'];

    /**
     * Le code d'invitation est un secret métier : il n'est jamais exposé
     * dans les réponses JSON destinées aux parents.
     *
     * @var list<string>
     */
    protected $hidden = ['code_invitation'];

    /**
     * Hook Eloquent exécuté avant toute création d'école.
     * Garantit qu'un code d'invitation est toujours présent.
     */
    protected static function booted(): void
    {
        static::creating(function (Ecole $ecole) {
            if (blank($ecole->code_invitation)) {
                $ecole->code_invitation = static::generateCodeInvitation();
            }
        });
    }

    /**
     * Génère un code d'invitation aléatoire de 10 caractères.
     *
     * L'alphabet exclut les caractères ambigus (I, O, 0, 1) pour faciliter
     * la saisie manuelle. La boucle garantit l'unicité en base.
     *
     * @return string Code de 10 caractères, unique.
     */
    public static function generateCodeInvitation(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

        do {
            $code = '';

            for ($i = 0; $i < 10; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (static::query()->where('code_invitation', $code)->exists());

        return $code;
    }

    /**
     * Régénère le code d'invitation de l'école courante.
     * L'ancien code devient immédiatement invalide.
     */
    public function regenerateCodeInvitation(): void
    {
        $this->forceFill([
            'code_invitation' => static::generateCodeInvitation(),
        ])->save();
    }

    /**
     * Classes appartenant à l'école.
     */
    public function classes()
    {
        return $this->hasMany(Classe::class);
    }

    /**
     * Élèves inscrits dans l'école.
     */
    public function eleves()
    {
        return $this->hasMany(Eleve::class);
    }

    /**
     * Paiements rattachés à l'école.
     */
    public function paiements()
    {
        return $this->hasMany(Paiement::class);
    }

    /**
     * Barèmes de frais définis pour l'école.
     */
    public function fraisScolaires()
    {
        return $this->hasMany(FraisScolaire::class);
    }

    /**
     * Factures émises pour l'école.
     */
    public function factures()
    {
        return $this->hasMany(Facture::class);
    }
}
