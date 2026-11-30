<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ajout des index nécessaires aux rapports de paiement.
 *
 * Les rapports agrègent et filtrent par école, classe, statut et période.
 * Les index composites suivent l'ordre réel des filtres (colonne de
 * regroupement puis date) afin d'être utilisables par le planificateur.
 *
 * `created_at` est indexé séparément : la liste des paiements trie par date
 * de création décroissante.
 *
 * Les noms sont explicites pour permettre une suppression ciblée dans
 * `down()`.
 */
return new class extends Migration
{
    /**
     * Accélère les filtres et agrégats des rapports de paiement.
     */
    public function up(): void
    {
        Schema::table('paiements', function (Blueprint $table) {
            $table->index(['ecole_id', 'date_paiement'], 'paiements_ecole_date_index');
            $table->index(['classe_id', 'date_paiement'], 'paiements_classe_date_index');
            $table->index(['statut', 'date_paiement'], 'paiements_statut_date_index');
            $table->index('date_paiement', 'paiements_date_paiement_index');
            $table->index('created_at', 'paiements_created_at_index');
        });
    }

    /**
     * Supprime les index ajoutés.
     */
    public function down(): void
    {
        Schema::table('paiements', function (Blueprint $table) {
            $table->dropIndex('paiements_ecole_date_index');
            $table->dropIndex('paiements_classe_date_index');
            $table->dropIndex('paiements_statut_date_index');
            $table->dropIndex('paiements_date_paiement_index');
            $table->dropIndex('paiements_created_at_index');
        });
    }
};
