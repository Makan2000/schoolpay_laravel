<?php

namespace App\Services;

use App\Models\Paiement;
use App\Models\RecuPaiement;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Service RecuPaiementService — émission idempotente des reçus.
 *
 * Un paiement validé possède au plus un reçu. La génération est donc
 * idempotente : si un reçu existe déjà, il est retourné tel quel ; sinon il
 * est créé à partir d'un instantané des données du paiement.
 *
 * L'idempotence est garantie à deux niveaux :
 *  1. vérification préalable par paiement_id ;
 *  2. contrainte d'unicité en base sur paiement_id, gérée en cas de course
 *     entre deux requêtes simultanées.
 */
class RecuPaiementService
{
    /**
     * Génère le reçu d'un paiement validé ou retourne le reçu déjà émis.
     * La contrainte unique sur paiement_id garantit l'idempotence même en cas
     * de requêtes simultanées.
     *
     * Un reçu n'est jamais modifié après émission : les noms et montants
     * sont recopiés (snapshot) pour rester lisibles si les données source
     * changent.
     *
     * @throws ValidationException Si le paiement n'est pas au statut « valide ».
     * @throws RuntimeException    Si la création échoue pour une autre raison.
     */
    public function generer(Paiement $paiement): RecuPaiement
    {
        // Cas nominal : reçu déjà émis (vérification rapide, sans écriture).
        $existant = RecuPaiement::query()
            ->where('paiement_id', $paiement->getKey())
            ->first();

        if ($existant) {
            return $existant->loadMissing('paiement');
        }

        // Un reçu atteste d'un encaissement définitif : jamais avant validation.
        if ($paiement->statut !== 'valide') {
            throw ValidationException::withMessages([
                'paiement' => ['Un reçu ne peut être généré que pour un paiement validé.'],
            ]);
        }

        // Relations nécessaires au snapshot (une seule requête par relation).
        $paiement->loadMissing(['parent', 'eleve', 'ecole', 'classe', 'anneeScolaire']);

        // Instantané figé : les libellés de repli évitent un reçu vide si une
        // relation a été supprimée.
        $snapshot = [
            'paiement_id' => $paiement->getKey(),
            'reference_transaction' => $paiement->reference_transaction,
            'parent_nom' => $this->nomParent($paiement),
            'eleve_nom' => $this->nomEleve($paiement),
            'ecole_nom' => $paiement->ecole?->nom ?: 'École',
            'classe_nom' => $paiement->classe?->nom ?: 'Classe',
            'annee_scolaire' => $paiement->anneeScolaire?->nom,
            'montant' => $paiement->montant,
            'mode_paiement' => $paiement->mode_paiement ?: 'mobile_money',
            'date_paiement' => $paiement->date_paiement ?? $paiement->created_at ?? now(),
            'emis_le' => now(),
        ];

        // Trois tentatives : couvre une collision de code ou une course sur
        // la contrainte unique paiement_id.
        for ($attempt = 0; $attempt < 3; $attempt++) {
            try {
                return RecuPaiement::create($snapshot + [
                    'code' => RecuPaiement::generateCode(),
                ]);
            } catch (UniqueConstraintViolationException $exception) {
                // Course gagnée par une autre requête : on récupère son reçu.
                $existant = RecuPaiement::query()
                    ->where('paiement_id', $paiement->getKey())
                    ->first();

                if ($existant) {
                    return $existant->loadMissing('paiement');
                }
                // Sinon, collision sur le code : la boucle retente.
            } catch (Throwable $exception) {
                // Erreur non récupérable : journalisation et sortie de boucle.
                report($exception);

                break;
            }
        }

        throw new RuntimeException('Impossible de générer le reçu du paiement.');
    }

    /**
     * Nom du parent pour le reçu, avec repli « Parent ».
     */
    private function nomParent(Paiement $paiement): string
    {
        $nom = trim((string) $paiement->parent?->nom);

        return $nom !== '' ? $nom : 'Parent';
    }

    /**
     * Nom complet de l'élève (« nom prénom »), avec repli « Élève ».
     */
    private function nomEleve(Paiement $paiement): string
    {
        $nom = trim(($paiement->eleve?->nom ?? '').' '.($paiement->eleve?->prenom ?? ''));

        return $nom !== '' ? $nom : 'Élève';
    }
}
