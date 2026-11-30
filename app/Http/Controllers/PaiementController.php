<?php

namespace App\Http\Controllers;

use App\Exceptions\PaiementConfigurationException;
use App\Exceptions\PaiementException;
use App\Exceptions\PaiementSecuriteException;
use App\Exceptions\PaiementVerificationException;
use App\Models\AnneeScolaire;
use App\Models\Eleve;
use App\Models\Paiement;
use App\Services\Paiements\PaiementGatewayFactory;
use App\Services\Paiements\PaiementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Contrôleur du parcours de paiement en ligne.
 *
 * Actions :
 *  - configuration : capacités publiques (pilote, devise, bornes) ;
 *  - initier       : crée le paiement local et renvoie l'URL prestataire ;
 *  - statut        : état d'un paiement du parent, resynchronisé au besoin ;
 *  - retour        : retour navigateur depuis le prestataire ;
 *  - webhook       : notification serveur CinetPay (simple signal) ;
 *  - simulation    : page et confirmation du guichet de démonstration.
 *
 * Règle d'or : le navigateur ne prouve jamais un paiement. Le retour et le
 * webhook ne font que déclencher une vérification serveur, seule source de
 * vérité pour le statut.
 */
class PaiementController extends Controller
{
    /**
     * @param  PaiementService         $paiementService  Orchestration métier.
     * @param  PaiementGatewayFactory  $gateways         Résolution du pilote.
     */
    public function __construct(
        private PaiementService $paiementService,
        private PaiementGatewayFactory $gateways,
    ) {}

    /**
     * Informations publiques permettant à l'interface parent d'afficher
     * les bons libellés et les bornes de montant sans exposer de secrets.
     *
     * La disponibilité réelle est testée en appelant verifierConfiguration()
     * sur le pilote actif. En production, le message d'erreur technique est
     * remplacé par un message générique.
     */
    public function configuration(): JsonResponse
    {
        $driver = (string) config('schoolpay.paiement.driver', 'simulation');
        $disponible = true;
        $message = '';

        try {
            $this->gateways->make($driver)->verifierConfiguration();
        } catch (PaiementConfigurationException $exception) {
            $disponible = false;
            $message = app()->environment('production')
                ? 'Le paiement en ligne est momentanément indisponible.'
                : $exception->getMessage();
        } catch (Throwable $exception) {
            report($exception);
            $disponible = false;
            $message = 'Le paiement en ligne est momentanément indisponible.';
        }

        $simulation = $driver === 'simulation';

        return response()->json([
            // Un pilote inconnu est exposé comme « indisponible ».
            'driver' => in_array($driver, ['simulation', 'cinetpay'], true) ? $driver : 'indisponible',
            'simulation' => $simulation,
            'disponible' => $disponible,
            'devise' => (string) config('schoolpay.paiement.devise', 'XOF'),
            'montant_min' => (int) config('schoolpay.paiement.montant_min', 1000),
            'montant_max' => (int) config('schoolpay.paiement.montant_max', 2500000),
            // En mode simulation (développement local), l'email et le téléphone
            // n'ont pas à être vérifiés pour permettre les tests.
            'email_requis' => ! $simulation,
            'telephone_requis' => ! $simulation,
            'message' => $message,
        ]);
    }

    /**
     * Enregistre l'intention puis renvoie l'URL de paiement du prestataire.
     *
     * Validations :
     *  - élève, école et classe existants ;
     *  - montant entier dans les bornes configurées ;
     *  - mode de paiement parmi la liste autorisée.
     *
     * Sécurité :
     *  - l'élève doit appartenir au parent connecté ;
     *  - école et classe fournies doivent correspondre à celles de l'élève ;
     *  - email et téléphone vérifiés (défense en profondeur).
     *
     * Les erreurs du prestataire sont traduites en codes distincts :
     * 503 (configuration), 502 (injoignable), 409 (sécurité), 502 (métier).
     */
    public function initier(Request $request): JsonResponse
    {
        $minimum = max(100, (int) config('schoolpay.paiement.montant_min', 1000));
        $maximum = max($minimum, (int) config('schoolpay.paiement.montant_max', 2500000));

        $validated = $request->validate([
            'eleve_id' => ['required', 'integer', 'exists:eleves,id'],
            'ecole_id' => ['required', 'integer', 'exists:ecoles,id'],
            'classe_id' => ['required', 'integer', 'exists:classes,id'],
            'montant' => ['required', 'integer', 'min:'.$minimum, 'max:'.$maximum],
            'mode_paiement' => [
                'nullable',
                'string',
                'in:mobile_money,orange_money,moov_money,carte_bancaire',
            ],
        ]);

        $parent = $request->user();
        $simulation = config('schoolpay.paiement.driver') === 'simulation';

        // Défense en profondeur : les middlewares sont contournables si une
        // nouvelle route oublie de les déclarer. En mode simulation (local),
        // l'email et le téléphone n'ont pas à être vérifiés pour permettre
        // les tests de paiement sans contrainte.
        if (! $simulation && (! $parent->hasVerifiedEmail() || ! $parent->hasVerifiedTelephone())) {
            throw ValidationException::withMessages([
                'paiement' => ['Votre email et votre téléphone doivent être vérifiés avant tout paiement.'],
            ]);
        }

        // findOrFail après filtrage : un parent ne peut payer que pour ses élèves.
        $eleve = Eleve::query()
            ->where('parent_id', $parent->getKey())
            ->findOrFail($validated['eleve_id']);

        // École et classe doivent être cohérentes avec l'élève : empêche de
        // payer pour une autre scolarité en modifiant le formulaire.
        if ((int) $validated['ecole_id'] !== (int) $eleve->ecole_id
            || (int) $validated['classe_id'] !== (int) $eleve->classe_id) {
            throw ValidationException::withMessages([
                'ecole_id' => ['Les informations de scolarité ne correspondent pas à l’élève sélectionné.'],
            ]);
        }

        // Année active, sinon celle dont la période couvre aujourd'hui.
        $anneeScolaire = AnneeScolaire::anneeActive()
            ?? AnneeScolaire::query()
                ->whereDate('date_debut', '<=', now()->toDateString())
                ->whereDate('date_fin', '>=', now()->toDateString())
                ->first();

        try {
            $paiement = $this->paiementService->creerEtInitier(
                $parent,
                $eleve,
                $validated,
                $anneeScolaire
            );
        } catch (ValidationException $exception) {
            // Erreurs de validation métier : laissées telles quelles (422).
            throw $exception;
        } catch (PaiementConfigurationException $exception) {
            Log::warning('Paiement : configuration indisponible', [
                'message' => $exception->getMessage(),
            ]);

            return response()->json([
                'message' => app()->environment('production')
                    ? 'Le paiement en ligne est momentanément indisponible.'
                    : $exception->getMessage(),
                'code' => 'paiement_indisponible',
            ], 503);
        } catch (PaiementVerificationException $exception) {
            Log::warning('Paiement : initialisation impossible', [
                'message' => $exception->getMessage(),
            ]);

            return response()->json([
                'message' => 'Le prestataire de paiement n’a pas pu être contacté. Réessayez dans quelques instants.',
                'code' => 'paiement_indisponible',
            ], 502);
        } catch (PaiementSecuriteException $exception) {
            Log::error('Paiement : contrôle de sécurité échoué', [
                'message' => $exception->getMessage(),
            ]);

            return response()->json([
                'message' => 'Le paiement n’a pas pu être sécurisé. Contactez le support.',
                'code' => 'paiement_refuse',
            ], 409);
        } catch (PaiementException $exception) {
            Log::warning('Paiement : échec métier', [
                'message' => $exception->getMessage(),
            ]);

            return response()->json([
                'message' => 'Impossible d’initialiser le paiement pour le moment.',
                'code' => 'paiement_indisponible',
            ], 502);
        }

        // L'URL est rangée dans les métadonnées internes du paiement.
        $url = $paiement->prestataire_meta['initiation_url'] ?? null;

        if (! is_string($url) || $url === '') {
            Log::error('Paiement : URL d’initialisation absente', [
                'paiement_id' => $paiement->getKey(),
            ]);

            return response()->json([
                'message' => 'Le lien de paiement est indisponible. Réessayez dans quelques instants.',
                'code' => 'paiement_indisponible',
            ], 502);
        }

        return response()->json([
            'message' => $paiement->prestataire === 'simulation'
                ? 'Paiement de démonstration créé. Aucun montant réel ne sera débité.'
                : 'Paiement initialisé. Vous allez être redirigé vers le prestataire sécurisé.',
            'paiement_url' => $url,
            'simulation' => $paiement->prestataire === 'simulation',
            'paiement' => $paiement->load(['eleve', 'ecole', 'classe']),
        ], 201);
    }

    /**
     * Statut d'un paiement du parent connecté. Le statut est rafraîchi depuis
     * le prestataire lorsque cela est nécessaire, jamais depuis le navigateur.
     *
     * Une erreur de vérification n'empêche pas de répondre : le dernier
     * statut connu est renvoyé avec `verification_indisponible: true`, ce qui
     * permet au frontend de continuer à interroger sans afficher d'erreur.
     */
    public function statut(Request $request, string $reference): JsonResponse
    {
        $paiement = Paiement::query()
            ->where('parent_id', $request->user()->getKey())
            ->where('reference_transaction', $reference)
            ->with(['eleve', 'ecole', 'classe'])
            ->firstOrFail();

        $verificationIndisponible = false;

        try {
            $paiement = $this->paiementService->verifierEtSynchroniser($paiement);
        } catch (PaiementSecuriteException $exception) {
            // Incohérence : incident à tracer, paiement laissé en attente.
            Log::error('Paiement : incohérence lors de la vérification', [
                'paiement_id' => $paiement->getKey(),
                'message' => $exception->getMessage(),
            ]);
            $verificationIndisponible = true;
        } catch (PaiementException $exception) {
            Log::warning('Paiement : vérification différée', [
                'paiement_id' => $paiement->getKey(),
                'message' => $exception->getMessage(),
            ]);
            $verificationIndisponible = true;
        } catch (Throwable $exception) {
            report($exception);
            $verificationIndisponible = true;
        }

        return response()->json([
            'paiement' => $paiement->fresh()->load(['eleve', 'ecole', 'classe']),
            'statut' => $paiement->statut,
            'statut_label' => $this->libelleStatut($paiement->statut),
            'verification_indisponible' => $verificationIndisponible,
        ]);
    }

    /**
     * Retour navigateur depuis CinetPay. Le paramètre de référence ne sert
     * qu'à retrouver le paiement : le statut est toujours revérifié par l'API.
     *
     * Le parent est ensuite redirigé vers /parent avec la référence et le
     * statut, pour afficher un bandeau de confirmation.
     */
    public function retour(Request $request): RedirectResponse
    {
        $reference = $this->referenceDepuisRequete($request);
        $statut = 'introuvable';
        $paiement = null;

        if ($reference !== '') {
            $paiement = Paiement::query()
                ->where('reference_transaction', $reference)
                ->first();
        }

        if ($paiement) {
            $statut = $paiement->statut;

            // Pas de nouvel appel si le paiement est déjà définitif.
            if ($paiement->prestataire !== null && $statut !== 'valide') {
                try {
                    $paiement = $this->paiementService->verifierEtSynchroniser($paiement);
                    $statut = $paiement->statut;
                } catch (PaiementException $exception) {
                    Log::warning('Paiement : vérification au retour impossible', [
                        'paiement_id' => $paiement->getKey(),
                        'message' => $exception->getMessage(),
                    ]);
                } catch (Throwable $exception) {
                    report($exception);
                }
            }
        }

        return redirect()->away($this->urlFrontend([
            'paiement_ref' => $reference !== '' ? $reference : null,
            'paiement_statut' => $statut,
        ]));
    }

    /**
     * Webhook CinetPay : simple signal. Le jeton est vérifié en temps constant,
     * puis le statut canonique est relu auprès de l'API avant toute mise à jour.
     *
     * Réponses :
     *  - 200 : ignoré (champs manquants, paiement inconnu) ou déjà validé ;
     *  - 401 : notify_token invalide ;
     *  - 409 : transaction incohérente ;
     *  - 503 : vérification impossible pour l'instant (le prestataire
     *    réessaiera).
     *
     * Toujours répondre 200 sur un paiement inconnu évite de révéler quelles
     * références existent.
     */
    public function webhook(Request $request): JsonResponse
    {
        $payload = $request->json()->all();

        // Certains prestataires envoient du form-encoded : repli sur all().
        if (! is_array($payload) || $payload === []) {
            $payload = $request->all();
        }

        // Aplatissement du bloc « data » éventuel.
        if (isset($payload['data']) && is_array($payload['data'])) {
            $payload = array_merge($payload, $payload['data']);
        }

        $notifyToken = is_string($payload['notify_token'] ?? null)
            ? trim($payload['notify_token'])
            : '';
        $reference = $this->referenceDepuisTableau($payload);
        $transactionId = is_string($payload['transaction_id'] ?? null)
            ? trim($payload['transaction_id'])
            : '';

        if ($notifyToken === '' || $reference === '' || $transactionId === '') {
            return response()->json(['message' => 'Notification ignorée.'], 200);
        }

        $paiement = Paiement::query()
            ->where('reference_transaction', $reference)
            ->where('prestataire', 'cinetpay')
            ->first();

        if (! $paiement) {
            Log::warning('CinetPay webhook : paiement inconnu', ['reference' => $reference]);

            return response()->json(['message' => 'Notification ignorée.'], 200);
        }

        // Le jeton attendu a été enregistré lors de l'initiation.
        $notifyTokenAttendu = $paiement->prestataire_meta['initiation']['notify_token'] ?? null;

        if (! is_string($notifyTokenAttendu) || $notifyTokenAttendu === ''
            || ! hash_equals($notifyTokenAttendu, $notifyToken)) {
            Log::warning('CinetPay webhook : jeton invalide', [
                'paiement_id' => $paiement->getKey(),
            ]);

            return response()->json(['message' => 'Notification refusée.'], 401);
        }

        // L'identifiant de transaction ne doit pas changer.
        if ($paiement->prestataire_transaction_id !== null
            && $paiement->prestataire_transaction_id !== ''
            && ! hash_equals((string) $paiement->prestataire_transaction_id, $transactionId)) {
            Log::warning('CinetPay webhook : transaction incohérente', [
                'paiement_id' => $paiement->getKey(),
            ]);

            return response()->json(['message' => 'Notification refusée.'], 409);
        }

        // Paiement déjà validé : accusé de réception sans nouvel appel.
        if ($paiement->statut === 'valide') {
            return response()->json(['message' => 'Notification reçue.'], 200);
        }

        try {
            // $forcer = true : on ignore le cooldown, car le prestataire
            // signale un changement d'état.
            $this->paiementService->verifierEtSynchroniser($paiement, true);
        } catch (PaiementSecuriteException $exception) {
            Log::error('CinetPay webhook : contrôle de sécurité échoué', [
                'paiement_id' => $paiement->getKey(),
                'message' => $exception->getMessage(),
            ]);
        } catch (PaiementException $exception) {
            Log::warning('CinetPay webhook : vérification différée', [
                'paiement_id' => $paiement->getKey(),
                'message' => $exception->getMessage(),
            ]);

            return response()->json(['message' => 'Vérification différée.'], 503);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => 'Vérification différée.'], 503);
        }

        return response()->json(['message' => 'Notification reçue.'], 200);
    }

    /**
     * Page locale signée qui remplace le guichet CinetPay en développement.
     *
     * La vue reçoit le paiement, l'élève, l'école, l'URL d'action (signée)
     * et un indicateur « terminé » pour ne pas proposer deux fois la
     * confirmation.
     */
    public function simulationPage(Request $request, string $reference)
    {
        $paiement = $this->paiementSimulation($reference);

        return view('paiements.simulation', [
            'paiement' => $paiement,
            'eleve' => $paiement->eleve,
            'ecole' => $paiement->ecole,
            'action' => $request->fullUrl(),
            'termine' => $paiement->statut !== 'en_attente',
        ]);
    }

    /**
     * Confirmation du guichet simulé. La route est signée et expire avec le
     * lien ; elle ne peut jamais confirmer un paiement CinetPay réel.
     *
     * Le service refuse par ailleurs tout paiement qui n'est pas en
     * simulation et tout paiement déjà sorti de l'état « en_attente ».
     */
    public function simulationTerminer(Request $request, string $reference): RedirectResponse
    {
        $validated = $request->validate([
            'resultat' => ['required', 'string', 'in:succes,echec'],
        ]);

        $paiement = $this->paiementSimulation($reference);

        $paiement = $this->paiementService->confirmerSimulation(
            $paiement,
            $validated['resultat'] === 'succes'
        );

        return redirect()->away($this->urlFrontend([
            'paiement_ref' => $paiement->reference_transaction,
            'paiement_statut' => $paiement->statut,
        ]));
    }

    /**
     * Charge un paiement de simulation à partir de sa référence.
     * firstOrFail renvoie 404 si la référence n'est pas une simulation.
     */
    private function paiementSimulation(string $reference): Paiement
    {
        return Paiement::query()
            ->where('reference_transaction', $reference)
            ->where('prestataire', 'simulation')
            ->with(['eleve', 'ecole', 'classe'])
            ->firstOrFail();
    }

    /**
     * Extrait une référence valide depuis la requête (query ou body).
     *
     * Le format est restreint (10 à 40 caractères alphanumériques, tiret ou
     * underscore) pour éviter toute injection dans les URL de redirection.
     */
    private function referenceDepuisRequete(Request $request): string
    {
        foreach (['reference', 'merchant_transaction_id'] as $cle) {
            $valeur = $request->query($cle) ?? $request->input($cle);

            if (is_string($valeur) && preg_match('/^[A-Za-z0-9_\-]{10,40}$/', $valeur) === 1) {
                return $valeur;
            }
        }

        return '';
    }

    /**
     * Extrait une référence valide depuis un payload de webhook.
     *
     * @param  array<string, mixed>  $payload
     */
    private function referenceDepuisTableau(array $payload): string
    {
        foreach (['merchant_transaction_id', 'reference'] as $cle) {
            $valeur = $payload[$cle] ?? null;

            if (is_string($valeur) && preg_match('/^[A-Za-z0-9_\-]{10,40}$/', $valeur) === 1) {
                return $valeur;
            }
        }

        return '';
    }

    /**
     * Construit l'URL de retour vers l'espace parent.
     *
     * Les paramètres vides sont retirés pour ne pas produire
     * « ?paiement_ref=&paiement_statut= ».
     *
     * @param  array<string, string|null>  $parametres
     */
    private function urlFrontend(array $parametres): string
    {
        $base = rtrim((string) config('app.frontend_url', config('app.url')), '/');
        $propres = array_filter(
            $parametres,
            fn ($valeur) => $valeur !== null && $valeur !== ''
        );

        return $base.'/parent?'.http_build_query($propres);
    }

    /**
     * Libellé français d'un statut de paiement.
     */
    private function libelleStatut(string $statut): string
    {
        return [
            'en_attente' => 'En attente de confirmation',
            'valide' => 'Paiement validé',
            'echoue' => 'Paiement échoué',
        ][$statut] ?? 'Statut inconnu';
    }
}
