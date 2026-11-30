<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Modèle Facture — document de facturation émis pour un élève.
 *
 * Une facture est générée à partir des barèmes de frais de l'année active.
 * Elle contient un total figé et des lignes (FactureLigne) qui constituent
 * un instantané des montants au moment de l'émission. Les paiements validés
 * viennent ensuite réduire son solde.
 */
class Facture extends Model
{
    use HasFactory;

    /**
     * Nom de table explicite.
     */
    protected $table = 'factures';

    /**
     * Champs modifiables.
     *
     * @var list<string>
     */
    protected $fillable = [
        'reference', 'annee_scolaire_id', 'parent_id', 'eleve_id',
        'ecole_id', 'classe_id', 'total', 'date_emission', 'date_echeance',
    ];

    /**
     * Total décimal et dates typées.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'total' => 'decimal:2',
        'date_emission' => 'date',
        'date_echeance' => 'date',
    ];

    /**
     * Année scolaire de la facture.
     */
    public function anneeScolaire()
    {
        return $this->belongsTo(AnneeScolaire::class);
    }

    /**
     * Parent destinataire de la facture.
     */
    public function parent()
    {
        return $this->belongsTo(User::class, 'parent_id');
    }

    /**
     * Élève facturé.
     */
    public function eleve()
    {
        return $this->belongsTo(Eleve::class);
    }

    /**
     * École de l'élève.
     */
    public function ecole()
    {
        return $this->belongsTo(Ecole::class);
    }

    /**
     * Classe de l'élève.
     */
    public function classe()
    {
        return $this->belongsTo(Classe::class);
    }

    /**
     * Lignes détaillées de la facture (instantané des barèmes).
     */
    public function lignes()
    {
        return $this->hasMany(FactureLigne::class);
    }
}
