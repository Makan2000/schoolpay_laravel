<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rattachement des paiements à une année scolaire.
 *
 * La colonne est nullable pour ne pas invalider les paiements déjà
 * enregistrés avant cette évolution. Les nouveaux paiements la renseignent
 * systématiquement (année active ou année couvrant la date du jour).
 *
 * L'index composite (année, élève, statut) sert au calcul du montant payé
 * pour un élève sur une année donnée : c'est la requête la plus fréquente
 * de la facturation.
 *
 * `restrictOnDelete` : une année référencée par un paiement ne peut pas être
 * supprimée, ce qui préserve la traçabilité comptable.
 */
return new class extends Migration
{
    /**
     * Ajoute la colonne et l'index.
     */
    public function up(): void
    {
        Schema::table('paiements', function (Blueprint $table) {
            $table->foreignId('annee_scolaire_id')
                ->nullable()
                ->after('classe_id')
                ->constrained('annees_scolaires')
                ->restrictOnDelete();

            $table->index(
                ['annee_scolaire_id', 'eleve_id', 'statut'],
                'paiements_annee_eleve_statut_index'
            );
        });
    }

    /**
     * Retire l'index puis la colonne et sa contrainte.
     */
    public function down(): void
    {
        Schema::table('paiements', function (Blueprint $table) {
            $table->dropIndex('paiements_annee_eleve_statut_index');
            $table->dropConstrainedForeignId('annee_scolaire_id');
        });
    }
};
