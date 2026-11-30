<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Modèle Eleve — enfant rattaché à un compte parent.
 *
 * Un élève appartient à un parent, une école et une classe. Il peut avoir
 * plusieurs paiements et factures. La suppression est protégée dès qu'un
 * historique de paiement ou une facture existe (voir contrôleurs/tests).
 */
class Eleve extends Model
{
    use HasFactory;

    /**
     * Nom de table explicite (pluriel irrégulier en français).
     */
    protected $table = 'eleves';

    /**
     * Champs modifiables via les formulaires parent/administration.
     *
     * @var list<string>
     */
    protected $fillable = ['nom', 'prenom', 'date_naissance', 'parent_id', 'ecole_id', 'classe_id'];

    /**
     * La date de naissance est exposée comme objet date (formatage côté API).
     *
     * @var array<string, string>
     */
    protected $casts = [
        'date_naissance' => 'date',
    ];

    /**
     * Parent propriétaire de l'élève.
     */
    public function parent()
    {
        return $this->belongsTo(User::class, 'parent_id');
    }

    /**
     * École de scolarisation.
     */
    public function ecole()
    {
        return $this->belongsTo(Ecole::class);
    }

    /**
     * Classe de scolarisation.
     */
    public function classe()
    {
        return $this->belongsTo(Classe::class);
    }

    /**
     * Paiements effectués pour cet élève.
     */
    public function paiements()
    {
        return $this->hasMany(Paiement::class);
    }

    /**
     * Factures émises pour cet élève.
     */
    public function factures()
    {
        return $this->hasMany(Facture::class);
    }
}
