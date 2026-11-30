<?php

namespace App\Http\Controllers;

use App\Models\Parametre;
use App\Services\ParametreService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Paramètres persistants de la plateforme (super administrateur).
 *
 * Seules les clés figurant dans la liste blanche sont acceptées, ce qui
 * empêche l'injection de paramètres arbitraires. Les valeurs sont typées
 * et validées selon leur nature.
 */
class ParametreController extends Controller
{
    /**
     * Clés modifiables depuis l'interface, avec leur type et leurs bornes.
     *
     * @var array<string, array{type: string, groupe: string, rules: array<int, string|object>}>
     */
    private const CLES = [
        'relances.jours_avant' => [
            'type' => 'int',
            'groupe' => 'relances',
            'rules' => ['required', 'integer', 'min:1', 'max:30'],
        ],
        'relances.cooldown_jours' => [
            'type' => 'int',
            'groupe' => 'relances',
            'rules' => ['required', 'integer', 'min:1', 'max:60'],
        ],
        'relances.heure' => [
            'type' => 'string',
            'groupe' => 'relances',
            'rules' => ['required', 'regex:/^\d{2}:\d{2}$/'],
        ],
        'audit.retention_jours' => [
            'type' => 'int',
            'groupe' => 'audit',
            'rules' => ['required', 'integer', 'min:30', 'max:3650'],
        ],
    ];

    public function __construct(private ParametreService $service) {}

    /**
     * Retourne les paramètres modifiables avec leur valeur actuelle
     * (persistée ou repli config) et les valeurs de repli.
     */
    public function index(): JsonResponse
    {
        $valeurs = [];

        foreach (self::CLES as $cle => $meta) {
            $repli = $this->repli($cle);
            $valeurs[$cle] = [
                'valeur' => $this->service->get($cle, $repli),
                'repli' => $repli,
                'type' => $meta['type'],
                'groupe' => $meta['groupe'],
            ];
        }

        // Statut des intégrations (lecture seule).
        $integrations = [
            'sms' => [
                'driver' => config('schoolpay.sms.driver'),
                'configure' => (bool) config('schoolpay.sms.driver'),
            ],
            'paiement' => [
                'driver' => config('schoolpay.paiement.driver'),
                'devise' => config('schoolpay.paiement.devise'),
            ],
            'mail' => [
                'driver' => config('mail.default'),
            ],
        ];

        // Préférences de notification de l'administrateur connecté.
        $admin = auth()->user();
        $preferences = $admin?->preferences_notifications ?? [
            'alertes_paiement_echoue' => true,
            'alertes_relance_echouee' => true,
            'nouveau_parent' => true,
        ];

        return response()->json([
            'parametres' => $valeurs,
            'integrations' => $integrations,
            'preferences' => $preferences,
        ]);
    }

    /**
     * Met à jour un ou plusieurs paramètres de la liste blanche.
     */
    public function update(Request $request): JsonResponse
    {
        $payload = $request->validate([
            'parametres' => ['required', 'array'],
            'parametres.*.cle' => ['required', 'string', Rule::in(array_keys(self::CLES))],
            'parametres.*.valeur' => ['required'],
        ]);

        $userId = $request->user()?->id;

        foreach ($payload['parametres'] as $item) {
            $cle = $item['cle'];
            $meta = self::CLES[$cle];

            // Validation typée individuelle.
            $valeur = $item['valeur'];
            validator(['valeur' => $valeur], ['valeur' => $meta['rules']])->validate();

            $this->service->set($cle, $valeur, $meta['type'], $meta['groupe'], $userId);
        }

        $this->service->flush();

        return response()->json([
            'message' => 'Paramètres mis à jour.',
        ]);
    }

    /**
     * Met à jour les préférences de notification de l'administrateur.
     */
    public function updatePreferences(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'alertes_paiement_echoue' => ['boolean'],
            'alertes_relance_echouee' => ['boolean'],
            'nouveau_parent' => ['boolean'],
        ]);

        $user = $request->user();
        $preferences = array_merge(
            $user->preferences_notifications ?? [],
            $validated
        );
        $user->preferences_notifications = $preferences;
        $user->save();

        return response()->json([
            'message' => 'Préférences mises à jour.',
            'preferences' => $user->fresh()->preferences_notifications,
        ]);
    }

    /**
     * Valeur de repli (config) pour une clé.
     */
    private function repli(string $cle)
    {
        return match ($cle) {
            'relances.jours_avant' => (int) config('schoolpay.relances.jours_avant', 7),
            'relances.cooldown_jours' => (int) config('schoolpay.relances.cooldown_jours', 7),
            'relances.heure' => config('schoolpay.relances.heure', '08:00'),
            'audit.retention_jours' => (int) config('schoolpay.audit.retention_jours', 365),
            default => null,
        };
    }
}
