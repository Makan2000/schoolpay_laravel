<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Modèle RecuPaiement — reçu officiel émis après un paiement validé.
 *
 * Le reçu est un document figé : il ne dépend plus des autres tables pour
 * l'affichage public. Les noms du parent, de l'élève, de l'école et de la
 * classe y sont recopiés afin qu'un reçu reste lisible même si une donnée
 * source est renommée ou supprimée.
 *
 * Chaque reçu possède un code public unique, non séquentiel, utilisé dans
 * l'URL de vérification (QR code / lien partagé).
 */
class RecuPaiement extends Model
{
    use HasFactory;

    /**
     * Nom de table explicite.
     */
    protected $table = 'recus_paiements';

    /**
     * Champs modifiables.
     *
     * @var list<string>
     */
    protected $fillable = [
        'paiement_id', 'code', 'reference_transaction', 'parent_nom',
        'eleve_nom', 'ecole_nom', 'classe_nom', 'annee_scolaire',
        'montant', 'mode_paiement', 'date_paiement', 'emis_le',
    ];

    /**
     * Dates typées et montant décimal.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'date_paiement' => 'datetime',
        'emis_le' => 'datetime',
        'montant' => 'decimal:2',
    ];

    /**
     * Génère un code public non séquentiel, sans caractères ambigus.
     *
     * Format : préfixe « SP » suivi de 14 caractères aléatoires.
     * L'alphabet exclut I, O, 0 et 1 pour éviter les confusions lors d'une
     * saisie manuelle. La boucle garantit l'unicité en base.
     *
     * @return string Code de 16 caractères, unique.
     */
    public static function generateCode(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

        do {
            $code = 'SP';

            for ($i = 0; $i < 14; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (static::query()->where('code', $code)->exists());

        return $code;
    }

    /**
     * Normalise un code saisi ou présent dans une URL publique.
     *
     * Supprime tout caractère non alphanumérique (espaces, tirets, etc.)
     * puis passe le résultat en majuscules. Cela permet d'accepter
     * « sp-abcd-efgh » comme « SPABCDEFGH ».
     *
     * @param  string|null  $code  Code brut fourni par l'utilisateur.
     * @return string Code normalisé, éventuellement vide.
     */
    public static function normaliserCode(?string $code): string
    {
        return preg_replace('/[^A-Z0-9]/', '', Str::upper((string) $code)) ?? '';
    }

    /**
     * Retourne le code lisible, groupé par blocs de 4 caractères.
     *
     * Exemple : « SPAB-CDEF-GHIJ-KLMN ». Utilisé à l'affichage uniquement :
     * la valeur stockée reste le code brut.
     */
    public function codeFormate(): string
    {
        return trim(chunk_split($this->code, 4, '-'), '-');
    }

    /**
     * Paiement à l'origine du reçu.
     */
    public function paiement()
    {
        return $this->belongsTo(Paiement::class);
    }
}
