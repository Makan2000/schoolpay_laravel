<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ajout des index de performance sur les clés étrangères les plus filtrées.
 *
 * SQLite ne crée pas automatiquement d'index pour les clés étrangères. Sans
 * ces index, chaque jointure ou filtre (dashboard parent, listes superadmin,
 * rapports, calcul des soldes) provoque un balayage complet de table.
 *
 * Les index couvrent :
 *  - `classes.ecole_id` ;
 *  - `eleves.parent_id`, `eleves.ecole_id`, `eleves.classe_id` ;
 *  - `paiements.parent_id`, `paiements.eleve_id` ;
 *  - `factures.parent_id`, `factures.eleve_id`, `factures.classe_id`.
 *
 * Les noms sont explicites pour permettre une suppression sélective et
 * éviter les collisions avec les index déjà créés par d'autres migrations.
 */
return new class extends Migration
{
    /**
     * Ajoute les index manquants sur les clés étrangères les plus filtrées.
     *
     * SQLite ne crée pas d'index automatiquement pour les clés étrangères,
     * ce qui provoque des scans complets sur les jointures et les filtres
     * (dashboard parent, listes superadmin, rapports).
     */
    public function up(): void
    {
        Schema::table('classes', function (Blueprint $table) {
            $table->index('ecole_id', 'classes_ecole_id_index');
        });

        Schema::table('eleves', function (Blueprint $table) {
            $table->index('parent_id', 'eleves_parent_id_index');
            $table->index('ecole_id', 'eleves_ecole_id_index');
            $table->index('classe_id', 'eleves_classe_id_index');
        });

        Schema::table('paiements', function (Blueprint $table) {
            $table->index('parent_id', 'paiements_parent_id_index');
            $table->index('eleve_id', 'paiements_eleve_id_index');
        });

        Schema::table('factures', function (Blueprint $table) {
            $table->index('parent_id', 'factures_parent_id_index');
            $table->index('eleve_id', 'factures_eleve_id_index');
            $table->index('classe_id', 'factures_classe_id_index');
        });
    }

    /**
     * Supprime les index dans l'ordre inverse de leur création.
     */
    public function down(): void
    {
        Schema::table('factures', function (Blueprint $table) {
            $table->dropIndex('factures_parent_id_index');
            $table->dropIndex('factures_eleve_id_index');
            $table->dropIndex('factures_classe_id_index');
        });

        Schema::table('paiements', function (Blueprint $table) {
            $table->dropIndex('paiements_parent_id_index');
            $table->dropIndex('paiements_eleve_id_index');
        });

        Schema::table('eleves', function (Blueprint $table) {
            $table->dropIndex('eleves_parent_id_index');
            $table->dropIndex('eleves_ecole_id_index');
            $table->dropIndex('eleves_classe_id_index');
        });

        Schema::table('classes', function (Blueprint $table) {
            $table->dropIndex('classes_ecole_id_index');
        });
    }
};
