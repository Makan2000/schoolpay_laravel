<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Modèle Classe — division pédagogique d'une école (ex. « 6ème », « Tle »).
 *
 * Une classe appartient à une seule école et regroupe des élèves.
 * Les barèmes de frais, factures et paiements peuvent être filtrés par classe.
 */
class Classe extends Model
{
    use HasFactory;

    /**
     * Champs modifiables : nom de la classe et école de rattachement.
     *
     * @var list<string>
     */
    protected $fillable = ['nom', 'ecole_id'];

    /**
     * École propriétaire de la classe.
     */
    public function ecole()
    {
        return $this->belongsTo(Ecole::class);
    }

    /**
     * Élèves inscrits dans cette classe.
     */
    public function eleves()
    {
        return $this->hasMany(Eleve::class);
    }

    /**
     * Paiements associés à cette classe.
     */
    public function paiements()
    {
        return $this->hasMany(Paiement::class);
    }

    /**
     * Barèmes de frais propres à cette classe.
     */
    public function fraisScolaires()
    {
        return $this->hasMany(FraisScolaire::class);
    }

    /**
     * Factures émises pour cette classe.
     */
    public function factures()
    {
        return $this->hasMany(Facture::class);
    }
}
