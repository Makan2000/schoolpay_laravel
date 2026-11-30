<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Modèle FraisScolaire — barème de frais applicable à une année, une école
 * et éventuellement une classe.
 *
 * Exemple : « Frais de scolarité 2026-2027 — 6ème — 150 000 FCFA ».
 * Les barèmes servent de modèle lors de la génération des factures :
 * chaque ligne de facture est un instantané du barème au moment de l'émission.
 */
class FraisScolaire extends Model
{
    use HasFactory;

    /**
     * Nom de table explicite.
     */
    protected $table = 'frais_scolaires';

    /**
     * Champs modifiables.
     *
     * @var list<string>
     */
    protected $fillable = [
        'annee_scolaire_id', 'ecole_id', 'classe_id',
        'libelle', 'montant', 'date_echeance',
    ];

    /**
     * Montant décimal et échéance typée.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'montant' => 'decimal:2',
        'date_echeance' => 'date',
    ];

    /**
     * Année scolaire du barème.
     */
    public function anneeScolaire()
    {
        return $this->belongsTo(AnneeScolaire::class);
    }

    /**
     * École concernée par le barème.
     */
    public function ecole()
    {
        return $this->belongsTo(Ecole::class);
    }

    /**
     * Classe concernée (null = barème valable pour toute l'école).
     */
    public function classe()
    {
        return $this->belongsTo(Classe::class);
    }

    /**
     * Lignes de facture issues de ce barème.
     */
    public function factureLignes()
    {
        return $this->hasMany(FactureLigne::class);
    }
}
