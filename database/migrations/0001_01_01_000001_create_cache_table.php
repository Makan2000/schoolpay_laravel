<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Création des tables de cache applicatif.
 *
 * `cache` stocke les valeurs sérialisées avec leur date d'expiration ;
 * `cache_locks` implémente les verrous atomiques, utilisés notamment par
 * `withoutOverlapping` pour les tâches planifiées et par les protections
 * contre les exécutions concurrentes (campagnes de relances).
 */
return new class extends Migration
{
    /**
     * Crée les tables de cache et de verrous.
     */
    public function up(): void
    {
        Schema::create('cache', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->mediumText('value');
            $table->integer('expiration');
        });

        Schema::create('cache_locks', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->string('owner');
            $table->integer('expiration');
        });
    }

    /**
     * Supprime les tables de cache.
     */
    public function down(): void
    {
        Schema::dropIfExists('cache');
        Schema::dropIfExists('cache_locks');
    }
};
