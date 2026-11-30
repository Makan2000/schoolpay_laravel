<?php

namespace App\Services\Paiements;

use App\Exceptions\PaiementConfigurationException;
use App\Models\Paiement;
use Illuminate\Support\Facades\URL;

/**
 * Pilote local : aucune somme n'est débitée. Il permet de valider le
 * parcours de bout en bout (initiation, retour, webhook simulé, reçu)
 * avant l'ouverture d'un compte marchand CinetPay.
 *
 * Sécurités :
 *  - interdit en production ;
 *  - refuse de fonctionner si le pilote actif n'est pas « simulation » ;
 *  - l'URL de la page simulée est signée et expire après un délai
 *    configurable (60 minutes par défaut), ce qui empêche de rejouer un
 *    ancien lien.
 */
class SimulationGateway implements PaiementGateway
{
    /**
     * Identifiant technique du pilote.
     */
    public function nom(): string
    {
        return 'simulation';
    }

    /**
     * Vérifie que la simulation est autorisée dans le contexte courant.
     *
     * @throws PaiementConfigurationException En production ou si un autre
     *         pilote est configuré.
     */
    public function verifierConfiguration(): void
    {
        if (app()->environment('production')) {
            throw new PaiementConfigurationException(
                'Le mode simulation est interdit en production.'
            );
        }

        if ((string) config('schoolpay.paiement.driver') !== 'simulation') {
            throw new PaiementConfigurationException(
                'Le pilote simulation n’est pas le pilote de paiement actif.'
            );
        }
    }

    /**
     * Génère une URL signée vers la page de paiement simulée.
     *
     * La signature garantit que le parent ne peut pas modifier la référence
     * de transaction dans l'URL. La durée minimale est de 5 minutes.
     */
    public function initier(Paiement $paiement): InitialisationPaiement
    {
        $this->verifierConfiguration();

        $minutes = max(5, (int) config('schoolpay.paiement.simulation.duree_lien_minutes', 60));

        $url = URL::temporarySignedRoute(
            'paiements.simulation.page',
            now()->addMinutes($minutes),
            ['reference' => $paiement->reference_transaction]
        );

        return new InitialisationPaiement(
            url: $url,
            transactionId: 'SIM-'.$paiement->reference_transaction,
            meta: [
                'mode' => 'simulation',
                'expire_le' => now()->addMinutes($minutes)->toIso8601String(),
            ]
        );
    }

    /**
     * En simulation, le statut reste « en attente » : c'est l'utilisateur
     * qui, sur la page simulée, déclenche explicitement le succès ou l'échec.
     */
    public function verifier(Paiement $paiement): VerificationPaiement
    {
        $this->verifierConfiguration();

        return new VerificationPaiement(
            statut: VerificationPaiement::EN_ATTENTE,
            montant: (float) $paiement->montant,
            devise: $paiement->devise ?: 'XOF',
            transactionId: $paiement->prestataire_transaction_id,
            meta: ['mode' => 'simulation'],
            message: 'Paiement simulé en attente de confirmation.'
        );
    }
}
