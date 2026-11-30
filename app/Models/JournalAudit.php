<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Modèle JournalAudit — piste d'audit des actions sensibles.
 *
 * Chaque entrée conserve l'utilisateur, l'action métier, la requête HTTP
 * (méthode, chemin, route), le statut de réponse, l'adresse IP, l'agent
 * et un instantané du payload. Le journal est alimenté par le middleware
 * d'audit et purgé périodiquement par une commande dédiée.
 *
 * Il permet de répondre à la question « qui a fait quoi, quand et avec
 * quel résultat ? » sans dépendre des journaux techniques du serveur.
 */
class JournalAudit extends Model
{
    use HasFactory;

    /**
     * Nom de table explicite.
     */
    protected $table = 'journal_audits';

    /**
     * Catalogue des actions tracées et de leur libellé lisible.
     *
     * La clé est l'identifiant technique stocké en base ; la valeur est le
     * texte affiché dans l'interface d'administration. Toute nouvelle
     * action doit être ajoutée ici pour bénéficier d'un libellé traduit.
     *
     * @var array<string, string>
     */
    public const ACTIONS = [
        'ecole.creation' => 'Création d’une école',
        'ecole.modification' => 'Modification d’une école',
        'ecole.code_invitation' => 'Régénération d’un code d’invitation',
        'ecole.suppression' => 'Suppression d’une école',
        'classe.creation' => 'Création d’une classe',
        'classe.modification' => 'Modification d’une classe',
        'classe.suppression' => 'Suppression d’une classe',
        'eleve.creation' => 'Création d’un élève',
        'eleve.modification' => 'Modification d’un élève',
        'eleve.suppression' => 'Suppression d’un élève',
        'utilisateur.creation' => 'Création d’un utilisateur',
        'utilisateur.modification' => 'Modification d’un utilisateur',
        'utilisateur.suppression' => 'Suppression d’un utilisateur',
        'annee_scolaire.creation' => 'Création d’une année scolaire',
        'annee_scolaire.modification' => 'Modification d’une année scolaire',
        'annee_scolaire.activation' => 'Activation d’une année scolaire',
        'annee_scolaire.suppression' => 'Suppression d’une année scolaire',
        'frais_scolaire.creation' => 'Création d’un barème de frais',
        'frais_scolaire.modification' => 'Modification d’un barème de frais',
        'frais_scolaire.suppression' => 'Suppression d’un barème de frais',
        'facture.generation' => 'Génération de factures',
        'facture.suppression' => 'Suppression d’une facture',
        'relance.campagne' => 'Envoi d’une campagne de relances',
        'paiement.statut' => 'Changement de statut d’un paiement',
        'paiement.recu' => 'Génération d’un reçu de paiement',
    ];

    /**
     * Champs modifiables.
     *
     * @var list<string>
     */
    protected $fillable = [
        'user_id', 'user_nom', 'user_email', 'action', 'methode', 'chemin',
        'route_nom', 'statut_http', 'ip_address', 'user_agent', 'payload',
    ];

    /**
     * Conversions automatiques.
     *
     * - statut_http : entier (comparaisons numériques dans resultat()) ;
     * - payload     : données de la requête désérialisées en tableau ;
     * - dates       : instances Carbon.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'statut_http' => 'integer',
        'payload' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Utilisateur auteur de l'action (null si non authentifié ou supprimé).
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Libellé lisible de l'action enregistrée.
     */
    public function libelleAction(): string
    {
        return self::libellePour($this->action);
    }

    /**
     * Traduit une clé d'action en libellé.
     *
     * Si l'action n'est pas au catalogue, on construit un libellé de repli
     * à partir de la clé (« a.b_c » devient « A b c ») pour ne jamais
     * afficher une valeur brute à l'administrateur.
     *
     * @param  string|null  $action  Clé technique de l'action.
     */
    public static function libellePour(?string $action): string
    {
        return self::ACTIONS[$action]
            ?? Str::headline(str_replace(['.', '_'], ' ', (string) $action));
    }

    /**
     * Résultat synthétique déduit du code HTTP.
     *
     * - succes : 2xx ;
     * - refuse : 4xx (règle métier ou autorisation) ;
     * - erreur : 5xx (défaillance technique) ;
     * - autre  : codes non couverts (redirections, etc.).
     */
    public function resultat(): string
    {
        return match (true) {
            $this->statut_http >= 200 && $this->statut_http < 300 => 'succes',
            $this->statut_http >= 400 && $this->statut_http < 500 => 'refuse',
            $this->statut_http >= 500 => 'erreur',
            default => 'autre',
        };
    }
}
