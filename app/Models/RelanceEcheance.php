<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Modèle RelanceEcheance — trace d'une relance envoyée pour une facture.
 *
 * Une relance est un rappel adressé au parent lorsqu'une échéance approche
 * ou est dépassée. L'enregistrement conserve un instantané des données
 * utiles (référence de facture, nom de l'élève, solde, liste des échéances)
 * afin que l'historique reste compréhensible même si la facture évolue.
 *
 * Deux canaux sont possibles (email, SMS) et trois statuts : en attente,
 * envoyée, en échec.
 */
class RelanceEcheance extends Model
{
    /**
     * Nom de table explicite.
     */
    protected $table = 'relances_echeances';

    /**
     * Champs modifiables.
     *
     * @var list<string>
     */
    protected $fillable = [
        'facture_id',
        'facture_reference',
        'annee_scolaire_id',
        'annee_nom',
        'parent_id',
        'eleve_id',
        'eleve_nom',
        'destinataire',
        'type',
        'canal',
        'statut',
        'echeances',
        'montant_solde',
        'jour',
        'envoye_le',
        'erreur',
    ];

    /**
     * Conversions automatiques.
     *
     * - echeances     : tableau JSON des échéances concernées ;
     * - montant_solde : montant décimal ;
     * - jour          : date de référence de la relance ;
     * - envoye_le     : horodatage d'envoi effectif.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'echeances' => 'array',
        'montant_solde' => 'decimal:2',
        'jour' => 'date',
        'envoye_le' => 'datetime',
    ];

    /**
     * Facture concernée par la relance.
     */
    public function facture()
    {
        return $this->belongsTo(Facture::class);
    }

    /**
     * Année scolaire de la facture.
     */
    public function anneeScolaire()
    {
        return $this->belongsTo(AnneeScolaire::class);
    }

    /**
     * Parent destinataire de la relance.
     */
    public function parent()
    {
        return $this->belongsTo(User::class, 'parent_id');
    }

    /**
     * Élève concerné par la relance.
     */
    public function eleve()
    {
        return $this->belongsTo(Eleve::class);
    }

    /**
     * Scope : relances effectivement envoyées.
     */
    public function scopeEnvoyees(Builder $query): Builder
    {
        return $query->where('statut', 'envoyee');
    }

    /**
     * Scope : relances dont l'envoi a échoué.
     */
    public function scopeEchouees(Builder $query): Builder
    {
        return $query->where('statut', 'echec');
    }
}
