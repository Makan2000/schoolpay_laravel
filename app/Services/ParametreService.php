<?php

namespace App\Services;

use App\Models\Parametre;
use Illuminate\Support\Facades\Cache;

/**
 * Lecture des paramètres persistants avec repli sur la configuration.
 *
 * Les valeurs sont mises en cache 5 minutes pour éviter une requête à chaque
 * lecture dans les services métier (relances, audit). L'invalidation est
 * explicite après une mise à jour.
 */
class ParametreService
{
    public const CACHE_KEY = 'parametres.all';
    public const CACHE_TTL = 300;

    /**
     * Retourne la valeur typée d'un paramètre, ou la valeur de repli.
     *
     * @param  string  $cle  Clé du paramètre (ex. `relances.heure`).
     * @param  mixed   $repli Valeur par défaut (souvent `config(...)`).
     * @return mixed
     */
    public function get(string $cle, $repli = null)
    {
        $parametres = $this->all();

        if (! array_key_exists($cle, $parametres)) {
            return $repli;
        }

        return $this->caster($parametres[$cle]['valeur'], $parametres[$cle]['type']);
    }

    /**
     * Retourne tous les paramètres sous forme associative [cle => [...]].
     *
     * @return array<string, array{valeur: ?string, type: string, groupe: string}>
     */
    public function all(): array
    {
        return Cache::remember(self::CACHE_KEY, self::CACHE_TTL, function () {
            $result = [];

            foreach (Parametre::query()->get() as $parametre) {
                $result[$parametre->cle] = [
                    'valeur' => $parametre->valeur,
                    'type' => $parametre->type,
                    'groupe' => $parametre->groupe,
                ];
            }

            return $result;
        });
    }

    /**
     * Enregistre ou met à jour un paramètre et invalide le cache.
     */
    public function set(string $cle, $valeur, string $type = 'string', string $groupe = 'general', ?int $userId = null): Parametre
    {
        $parametre = Parametre::query()->updateOrCreate(
            ['cle' => $cle],
            [
                'valeur' => $this->serialiser($valeur, $type),
                'type' => $type,
                'groupe' => $groupe,
                'modifie_par' => $userId,
            ]
        );

        Cache::forget(self::CACHE_KEY);

        return $parametre;
    }

    /**
     * Invalide le cache (utile après une mise à jour groupée).
     */
    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    private function caster(?string $valeur, string $type)
    {
        if ($valeur === null) {
            return null;
        }

        return match ($type) {
            'int' => (int) $valeur,
            'bool' => filter_var($valeur, FILTER_VALIDATE_BOOLEAN),
            'json' => json_decode($valeur, true),
            default => $valeur,
        };
    }

    private function serialiser($valeur, string $type): ?string
    {
        if ($valeur === null) {
            return null;
        }

        return match ($type) {
            'bool' => $valeur ? '1' : '0',
            'json' => json_encode($valeur),
            default => (string) $valeur,
        };
    }
}
