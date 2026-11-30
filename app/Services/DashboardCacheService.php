<?php

namespace App\Services;

use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Cache de lecture des tableaux de bord et des référentiels de formulaires.
 *
 * Deux familles de données sont mises en cache :
 *  - les indicateurs du tableau de bord superadmin (60 s), qui reposent sur
 *    une quinzaine de requêtes d'agrégation ;
 *  - les listes de référence (écoles, classes, parents) utilisées par les
 *    menus déroulants (10 min), très lues et rarement modifiées.
 *
 * L'invalidation est globale : chaque écriture sur une entité concernée
 * incrémente une version de clé, ce qui rend instantanément obsolètes toutes
 * les entrées précédentes. Les anciennes entrées disparaissent d'elles-mêmes
 * à l'expiration de leur TTL, sans avoir à énumérer les clés (le store
 * « file » ne gère pas les tags).
 */
class DashboardCacheService
{
    /** Clé stockant la version courante du cache. */
    private const VERSION_KEY = 'dashboard-cache-version';

    /** Durée de vie des indicateurs du tableau de bord, en secondes. */
    private const STATS_TTL = 60;

    /** Durée de vie des listes de référence, en secondes. */
    private const OPTIONS_TTL = 600;

    /**
     * Indicateurs globaux du tableau de bord superadmin.
     *
     * @param  Closure(): array  $callback
     * @return array<string, mixed>
     */
    public function stats(Closure $callback): array
    {
        return Cache::remember($this->key('stats'), self::STATS_TTL, $callback);
    }

    /**
     * Liste complète des écoles pour les listes déroulantes.
     *
     * @param  Closure(): array  $callback
     * @return array<int, mixed>
     */
    public function ecolesOptions(Closure $callback): array
    {
        return Cache::remember($this->key('options-ecoles'), self::OPTIONS_TTL, $callback);
    }

    /**
     * Liste complète des classes pour les listes déroulantes.
     *
     * @param  Closure(): array  $callback
     * @return array<int, mixed>
     */
    public function classesOptions(Closure $callback): array
    {
        return Cache::remember($this->key('options-classes'), self::OPTIONS_TTL, $callback);
    }

    /**
     * Liste allégée des parents pour les listes déroulantes.
     *
     * @param  Closure(): array  $callback
     * @return array<int, mixed>
     */
    public function parentsOptions(Closure $callback): array
    {
        return Cache::remember($this->key('options-parents'), self::OPTIONS_TTL, $callback);
    }

    /**
     * Référentiel écoles + classes du formulaire d'ajout d'élève (parent).
     *
     * @param  Closure(): array  $callback
     * @return array<int, mixed>
     */
    public function ecolesReferentiel(Closure $callback): array
    {
        return Cache::remember($this->key('referentiel-ecoles'), self::OPTIONS_TTL, $callback);
    }

    /**
     * Classes d'une école, pour le formulaire d'ajout d'élève (parent).
     *
     * @param  Closure(): array  $callback
     * @return array<int, mixed>
     */
    public function classesByEcole(int $ecoleId, Closure $callback): array
    {
        return Cache::remember(
            $this->key('referentiel-classes-'.$ecoleId),
            self::OPTIONS_TTL,
            $callback,
        );
    }

    /**
     * Invalide toutes les entrées de lecture.
     *
     * L'incrément de version est atomique et suffit : les clés changent,
     * les anciennes valeurs ne sont plus jamais relues.
     */
    public function forget(): void
    {
        Cache::forever(self::VERSION_KEY, $this->version() + 1);
    }

    private function key(string $name): string
    {
        return 'dashboard:v'.$this->version().':'.$name;
    }

    private function version(): int
    {
        return (int) Cache::get(self::VERSION_KEY, 1);
    }
}
