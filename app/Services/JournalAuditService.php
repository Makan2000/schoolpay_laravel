<?php

namespace App\Services;

use App\Models\JournalAudit;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Throwable;

/**
 * Service JournalAuditService — prépare et écrit les entrées d'audit.
 *
 * Appelé par JournalAuditMiddleware, il décide :
 *  - si une requête doit être tracée (utilisateur connecté + méthode
 *    modifiante) ;
 *  - quel libellé d'action associer à la route ;
 *  - comment expurger et tronquer le payload avant stockage.
 *
 * Objectifs de sécurité :
 *  - ne jamais stocker un mot de passe, un token, un OTP ou un secret ;
 *  - borner la taille du payload (nombre de clés, profondeur, longueur) ;
 *  - ne jamais faire échouer l'action métier à cause du journal.
 */
class JournalAuditService
{
    /**
     * Correspondance entre les routes administratives et les actions du journal.
     *
     * Une route absente de cette table reste journalisée, mais avec un
     * libellé de repli dérivé de son nom (voir actionDepuisRoute).
     *
     * @var array<string, string>
     */
    private const ACTIONS_PAR_ROUTE = [
        'superadmin.ecoles.store' => 'ecole.creation',
        'superadmin.ecoles.update' => 'ecole.modification',
        'superadmin.ecoles.regenerate.code' => 'ecole.code_invitation',
        'superadmin.ecoles.delete' => 'ecole.suppression',
        'superadmin.classes.store' => 'classe.creation',
        'superadmin.classes.update' => 'classe.modification',
        'superadmin.classes.delete' => 'classe.suppression',
        'superadmin.eleves.store' => 'eleve.creation',
        'superadmin.eleves.update' => 'eleve.modification',
        'superadmin.eleves.delete' => 'eleve.suppression',
        'superadmin.users.store' => 'utilisateur.creation',
        'superadmin.users.update' => 'utilisateur.modification',
        'superadmin.users.delete' => 'utilisateur.suppression',
        'superadmin.annees-scolaires.store' => 'annee_scolaire.creation',
        'superadmin.annees-scolaires.update' => 'annee_scolaire.modification',
        'superadmin.annees-scolaires.activate' => 'annee_scolaire.activation',
        'superadmin.annees-scolaires.delete' => 'annee_scolaire.suppression',
        'superadmin.frais-scolaires.store' => 'frais_scolaire.creation',
        'superadmin.frais-scolaires.update' => 'frais_scolaire.modification',
        'superadmin.frais-scolaires.delete' => 'frais_scolaire.suppression',
        'superadmin.factures.generer' => 'facture.generation',
        'superadmin.factures.delete' => 'facture.suppression',
        'superadmin.relances-echeances.envoyer' => 'relance.campagne',
        'superadmin.paiements.update.statut' => 'paiement.statut',
        'superadmin.paiements.recu' => 'paiement.recu',
    ];

    /**
     * Clés dont la valeur ne doit jamais être conservée dans le journal.
     *
     * La comparaison est faite sur une clé normalisée (minuscules, sans
     * séparateurs), et par inclusion : « current_password » contient
     * « password », « access_token » contient « token », etc.
     *
     * @var array<int, string>
     */
    private const CLES_SENSIBLES = [
        'password', 'motdepasse', 'currentpassword', 'token', 'accesstoken',
        'refreshtoken', 'secret', 'apikey', 'authorization', 'otp', 'pin',
        'codeinvitation',
    ];

    /**
     * Méthodes HTTP considérées comme modificatrices.
     * Les lectures (GET/HEAD/OPTIONS) ne sont pas auditées.
     */
    private const METHODES_AUDITEES = ['POST', 'PUT', 'PATCH', 'DELETE'];

    /**
     * Indique si la requête doit produire une entrée d'audit.
     *
     * Condition : un utilisateur authentifié ET une méthode modificatrice.
     * Le contrôle est fait avant l'exécution pour éviter tout travail inutile.
     */
    public function doitJournaliser(Request $request): bool
    {
        return $request->user() !== null
            && in_array(strtoupper($request->method()), self::METHODES_AUDITEES, true);
    }

    /**
     * Écrit une entrée d'audit pour la requête et son statut HTTP.
     *
     * Toutes les chaînes sont tronquées à la taille de colonne correspondante
     * (voir limiter) pour éviter une erreur SQL sur un en-tête géant.
     *
     * @param  Request  $request    Requête auditée.
     * @param  int      $statutHttp Code HTTP final (réponse ou exception).
     * @param  array{id: int|string, nom: string|null, email: string|null}|null  $acteur
     *         Instantané de l'utilisateur, ou null si non authentifié.
     */
    public function enregistrer(Request $request, int $statutHttp, ?array $acteur): JournalAudit
    {
        $routeNom = $request->route()?->getName();

        return JournalAudit::create([
            'user_id' => $acteur['id'] ?? null,
            'user_nom' => $this->limiter($acteur['nom'] ?? null, 255),
            'user_email' => $this->limiter($acteur['email'] ?? null, 255),
            'action' => $this->actionDepuisRoute($routeNom, $request->method()),
            'methode' => Str::upper($request->method()),
            'chemin' => $this->limiter('/'.ltrim($request->path(), '/'), 255),
            'route_nom' => $this->limiter($routeNom, 150),
            'statut_http' => $statutHttp,
            'ip_address' => $this->limiter($request->ip(), 45),
            'user_agent' => $this->limiter($request->userAgent(), 512),
            'payload' => $this->payloadExpurge($request),
        ]);
    }

    /**
     * Détermine la clé d'action à enregistrer.
     *
     * Trois niveaux de repli :
     *  1. route connue de la table ACTIONS_PAR_ROUTE ;
     *  2. route nommée mais inconnue : nom débarrassé du préfixe
     *     « superadmin. » (ex. « factures.export ») ;
     *  3. route anonyme : « post.requete », « delete.requete », etc.
     *
     * @param  string|null  $routeNom  Nom de route Laravel éventuel.
     * @param  string       $methode   Méthode HTTP.
     */
    public function actionDepuisRoute(?string $routeNom, string $methode): string
    {
        if ($routeNom !== null && isset(self::ACTIONS_PAR_ROUTE[$routeNom])) {
            return self::ACTIONS_PAR_ROUTE[$routeNom];
        }

        if ($routeNom !== null && $routeNom !== '') {
            $action = Str::after($routeNom, 'superadmin.');

            return $this->limiter($action !== '' ? $action : $routeNom, 100) ?? 'requete.modification';
        }

        return Str::lower($methode).'.requete';
    }

    /**
     * Extrait, expurge et borne le payload de la requête.
     *
     * Retourne null si la requête ne porte aucune donnée. Si le JSON expurgé
     * dépasse la limite configurée (schoolpay.audit.payload_max_octets,
     * 8 Ko par défaut, minimum 1 Ko), on ne conserve qu'un marqueur
     * « _tronque » avec la taille et les 30 premières clés : suffisant pour
     * comprendre l'intention sans stocker un contenu volumineux.
     *
     * @return array<string, mixed>|null
     */
    public function payloadExpurge(Request $request): ?array
    {
        $donnees = $request->all();

        if ($donnees === []) {
            return null;
        }

        $nettoye = $this->nettoyer($donnees, 0);
        $json = json_encode($nettoye, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $maximum = max(1024, (int) config('schoolpay.audit.payload_max_octets', 8192));

        if ($json === false || strlen($json) > $maximum) {
            return [
                '_tronque' => true,
                'taille_octets' => $json === false ? null : strlen($json),
                'cles' => array_slice(array_keys($donnees), 0, 30),
            ];
        }

        return $nettoye;
    }

    /**
     * Ré-applique l'expurgation à un payload déjà stocké.
     *
     * Utile à la lecture du journal : protège les anciennes entrées créées
     * avant l'ajout d'une clé sensible à la liste noire.
     *
     * @param  array<string, mixed>|null  $donnees
     * @return array<string, mixed>|null
     */
    public function expurgerPayload(?array $donnees): ?array
    {
        return $donnees === null ? null : $this->nettoyer($donnees, 0);
    }

    /**
     * Nettoie récursivement un tableau.
     *
     * Limites volontaires : profondeur 5, 50 clés par niveau. Au-delà, un
     * marqueur « _tronque » est ajouté pour signaler la coupe.
     *
     * @param  array<array-key, mixed>  $donnees
     * @return array<array-key, mixed>
     */
    private function nettoyer(array $donnees, int $profondeur): array
    {
        if ($profondeur > 5) {
            return ['_tronque' => 'profondeur maximale atteinte'];
        }

        $nettoye = [];
        $nombre = 0;

        foreach ($donnees as $cle => $valeur) {
            if ($nombre >= 50) {
                $nettoye['_tronque'] = 'nombre de clés limité';
                break;
            }

            $nombre++;

            // Clé sensible : la valeur est remplacée, jamais conservée.
            if (is_string($cle) && $this->estCleSensible($cle)) {
                $nettoye[$cle] = '[expurgé]';

                continue;
            }

            $nettoye[$cle] = $this->nettoyerValeur($valeur, $profondeur);
        }

        return $nettoye;
    }

    /**
     * Nettoie une valeur isolée selon son type.
     *
     * - tableau     : récursion ;
     * - fichier     : nom et taille uniquement (pas de contenu binaire) ;
     * - chaîne      : tronquée à 1 000 caractères ;
     * - scalaire    : conservé tel quel ;
     * - objet       : remplacé par un marqueur.
     */
    private function nettoyerValeur(mixed $valeur, int $profondeur): mixed
    {
        if (is_array($valeur)) {
            return $this->nettoyer($valeur, $profondeur + 1);
        }

        if ($valeur instanceof UploadedFile) {
            return [
                'fichier' => $this->limiter($valeur->getClientOriginalName(), 255),
                'taille_octets' => $valeur->getSize(),
            ];
        }

        if (is_string($valeur)) {
            return $this->limiter($valeur, 1000);
        }

        if (is_scalar($valeur) || $valeur === null) {
            return $valeur;
        }

        return '[valeur non sérialisable]';
    }

    /**
     * Détecte une clé sensible par inclusion, après normalisation.
     *
     * Exemple : « current_password » → « currentpassword », qui contient
     * « password ». « X-Api-Key » → « xapikey », qui contient « apikey ».
     */
    private function estCleSensible(string $cle): bool
    {
        $normalisee = preg_replace('/[^a-z0-9]/', '', Str::lower($cle)) ?? '';

        foreach (self::CLES_SENSIBLES as $motif) {
            if (str_contains($normalisee, $motif)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Convertit une valeur en chaîne bornée.
     *
     * Les valeurs vides deviennent null. Une chaîne trop longue est coupée
     * et suffixée par une ellipsis. Toute erreur de conversion (objet sans
     * __toString par exemple) est absorbée et renvoie null : le journal ne
     * doit jamais lever d'exception.
     */
    private function limiter(mixed $valeur, int $longueur): ?string
    {
        if ($valeur === null || $valeur === '') {
            return null;
        }

        try {
            $texte = (string) $valeur;

            if (Str::length($texte) <= $longueur) {
                return $texte;
            }

            return Str::substr($texte, 0, max(0, $longueur - 1)).'…';
        } catch (Throwable) {
            return null;
        }
    }
}
