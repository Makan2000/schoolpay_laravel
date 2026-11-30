<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Création de la table des factures.
 *
 * Une facture est émise pour un élève et une année scolaire donnés :
 * la contrainte `factures_annee_eleve_unique` garantit qu'il n'existe qu'une
 * seule facture par élève et par année. C'est ce qui rend la génération
 * idempotente (une relance de la génération ne crée pas de doublon).
 *
 * Comme pour les paiements, les identifiants parent / école / classe sont
 * dupliqués sur la facture : le document reste lisible et filtrable même si
 * l'élève change de classe ultérieurement.
 *
 * Toutes les clés étrangères sont restrictives afin de préserver
 * l'historique financier.
 */
return new class extends Migration
{
    /**
     * Crée la table `factures`.
     */
    public function up(): void
    {
        Schema::create('factures', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 40)->unique();
            $table->foreignId('annee_scolaire_id')
                ->constrained('annees_scolaires')
                ->restrictOnDelete();
            $table->foreignId('parent_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->foreignId('eleve_id')
                ->constrained('eleves')
                ->restrictOnDelete();
            $table->foreignId('ecole_id')
                ->constrained('ecoles')
                ->restrictOnDelete();
            $table->foreignId('classe_id')
                ->constrained('classes')
                ->restrictOnDelete();
            $table->decimal('total', 12, 2);
            $table->date('date_emission');
            $table->date('date_echeance')->nullable();
            $table->timestamps();

            // Une seule facture par élève et par année scolaire.
            $table->unique(
                ['annee_scolaire_id', 'eleve_id'],
                'factures_annee_eleve_unique'
            );
            $table->index(
                ['annee_scolaire_id', 'ecole_id', 'classe_id'],
                'factures_contexte_index'
            );
            $table->index(
                ['annee_scolaire_id', 'date_echeance'],
                'factures_echeance_index'
            );
        });
    }

    /**
     * Supprime la table `factures`.
     */
    public function down(): void
    {
        Schema::dropIfExists('factures');
    }
};
