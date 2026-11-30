<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Paramètre applicatif persistant (clé/valeur typée).
 *
 * Sert de source de vérité pour les réglages modifiables depuis l'interface
 * d'administration (relances, audit, préférences de plateforme). En l'absence
 * d'une ligne pour une clé, le service `ParametreService` retombe sur la valeur
 * de `config/schoolpay.php`, ce qui garde l'application fonctionnelle même
 * sans paramétrage.
 */
class Parametre extends Model
{
    protected $fillable = [
        'cle', 'valeur', 'type', 'groupe', 'modifie_par',
    ];

    protected $casts = [
        'valeur' => 'string',
    ];

    public function modifiePar()
    {
        return $this->belongsTo(User::class, 'modifie_par');
    }
}
