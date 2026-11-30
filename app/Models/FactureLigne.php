<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Modèle FactureLigne — ligne de détail d'une facture.
 *
 * Chaque ligne correspond à un barème de frais (FraisScolaire) appliqué au
 * moment de l'émission de la facture. Le libellé, le montant et l'échéance
 * sont volontairement recopiés : la ligne est un instantané historique.
 * Si le barème est modifié ou supprimé plus tard, la facture déjà émise
 * conserve ses montants d'origine.
 */
class FactureLigne extends Model
{
    use HasFactory;

    /**
     * Nom de table explicite (pluriel composé).
     */
    protected $table = 'facture_lignes';

    /**
     * Champs modifiables.
     *
     * - facture_id         : facture parente ;
     * - frais_scolaire_id  : barème d'origine (peut devenir null si le barème
     *                        est supprimé, d'où la copie des valeurs) ;
     * - libelle            : description figée de la ligne ;
     * - montant            : montant figé au moment de l'émission ;
     * - date_echeance      : échéance figée de la ligne.
     *
     * @var list<string>
     */
    protected $fillable = [
        'facture_id', 'frais_scolaire_id', 'libelle', 'montant', 'date_echeance',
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
     * Facture à laquelle appartient cette ligne.
     */
    public function facture()
    {
        return $this->belongsTo(Facture::class);
    }

    /**
     * Barème de frais à l'origine de la ligne (référence facultative).
     */
    public function fraisScolaire()
    {
        return $this->belongsTo(FraisScolaire::class);
    }
}
