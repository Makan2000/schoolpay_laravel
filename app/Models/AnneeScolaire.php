<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Modèle AnneeScolaire — période scolaire (ex. « 2026-2027 »).
 *
 * Une seule année peut être active à la fois. L'année active sert de
 * périmètre par défaut pour les frais, factures, relances et paiements.
 * Les changements d'état sont protégés par des transactions et des hooks.
 */
class AnneeScolaire extends Model
{
    use HasFactory;

    /**
     * Nom de table explicite.
     */
    protected $table = 'annees_scolaires';

    /**
     * Champs modifiables.
     *
     * @var list<string>
     */
    protected $fillable = ['nom', 'date_debut', 'date_fin', 'active'];

    /**
     * Conversions : dates en objets Carbon, « active » en booléen.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'date_debut' => 'date',
        'date_fin' => 'date',
        'active' => 'boolean',
    ];

    /**
     * Hook Eloquent exécuté avant chaque sauvegarde.
     *
     * Règle métier : lorsqu'une année passe à « active », toutes les autres
     * sont désactivées atomiquement pour conserver l'unicité de l'année active.
     */
    protected static function booted(): void
    {
        static::saving(function (AnneeScolaire $annee) {
            if ($annee->active && $annee->isDirty('active')) {
                static::query()
                    ->whereKeyNot($annee->getKey() ?? 0)
                    ->where('active', true)
                    ->update(['active' => false]);
            }
        });
    }

    /**
     * Barèmes de frais définis pour cette année.
     */
    public function fraisScolaires()
    {
        return $this->hasMany(FraisScolaire::class);
    }

    /**
     * Factures émises pour cette année.
     */
    public function factures()
    {
        return $this->hasMany(Facture::class);
    }

    /**
     * Paiements rattachés à cette année.
     */
    public function paiements()
    {
        return $this->hasMany(Paiement::class);
    }

    /**
     * Scope : restreint la requête à l'année active.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    /**
     * Retourne l'année scolaire active, ou null si aucune n'est définie.
     */
    public static function anneeActive(): ?self
    {
        return static::query()->active()->first();
    }

    /**
     * Active cette année de façon atomique.
     *
     * Une transaction garantit qu'il n'y a jamais deux années actives,
     * même en cas d'appels concurrents.
     */
    public function activate(): void
    {
        DB::transaction(function () {
            static::query()
                ->whereKeyNot($this->getKey())
                ->where('active', true)
                ->update(['active' => false]);

            $this->forceFill(['active' => true])->save();
        });
    }
}
