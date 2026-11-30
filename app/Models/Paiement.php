<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Modèle Paiement — transaction de paiement des frais scolaires.
 *
 * Un paiement traverse plusieurs états (en attente, initié, confirmé,
 * échoué…) matérialisés par « statut ». Pour les paiements en ligne, le
 * modèle conserve aussi la trace du prestataire (nom, identifiant de
 * transaction, métadonnées brutes, dernière erreur) afin de permettre la
 * réconciliation et le support.
 *
 * Les champs techniques du prestataire sont masqués côté API : un parent
 * ne doit voir ni les réponses brutes ni les messages d'erreur internes.
 */
class Paiement extends Model
{
    use HasFactory;

    /**
     * Nom de table explicite.
     */
    protected $table = 'paiements';

    /**
     * Champs modifiables.
     *
     * @var list<string>
     */
    protected $fillable = [
        'parent_id', 'eleve_id', 'ecole_id', 'classe_id', 'annee_scolaire_id',
        'montant', 'devise', 'statut', 'reference_transaction',
        'mode_paiement', 'prestataire', 'prestataire_transaction_id',
        'telephone_paiement', 'date_paiement', 'initie_le', 'confirme_le',
        'derniere_verification_le', 'prestataire_meta', 'derniere_erreur',
    ];

    /**
     * Les réponses brutes du prestataire et les erreurs techniques restent
     * internes : elles ne doivent jamais être renvoyées à un parent.
     *
     * @var list<string>
     */
    protected $hidden = [
        'prestataire_meta',
        'derniere_erreur',
        'derniere_verification_le',
    ];

    /**
     * Conversions automatiques.
     *
     * - dates du cycle de vie : Carbon ;
     * - montant : décimal à deux chiffres ;
     * - prestataire_meta : JSON désérialisé en tableau.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'date_paiement' => 'datetime',
        'initie_le' => 'datetime',
        'confirme_le' => 'datetime',
        'derniere_verification_le' => 'datetime',
        'montant' => 'decimal:2',
        'prestataire_meta' => 'array',
    ];

    /**
     * Parent ayant effectué le paiement.
     */
    public function parent()
    {
        return $this->belongsTo(User::class, 'parent_id');
    }

    /**
     * Élève concerné par le paiement.
     */
    public function eleve()
    {
        return $this->belongsTo(Eleve::class);
    }

    /**
     * École de l'élève au moment du paiement.
     */
    public function ecole()
    {
        return $this->belongsTo(Ecole::class);
    }

    /**
     * Classe de l'élève au moment du paiement.
     */
    public function classe()
    {
        return $this->belongsTo(Classe::class);
    }

    /**
     * Année scolaire imputée.
     */
    public function anneeScolaire()
    {
        return $this->belongsTo(AnneeScolaire::class);
    }

    /**
     * Reçu généré pour ce paiement (relation 1-1, présent uniquement après
     * validation définitive).
     */
    public function recu()
    {
        return $this->hasOne(RecuPaiement::class);
    }
}
