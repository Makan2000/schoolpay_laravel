<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Création de la table des barèmes de frais scolaires.
 *
 * Un barème est défini par le quadruplet année / école / classe / libellé.
 * L'unicité composite empêche de facturer deux fois le même frais pour la
 * même classe et la même année.
 *
 * Les trois clés étrangères sont restrictives : supprimer une année, une
 * école ou une classe encore utilisée par un barème est refusé, ce qui
 * protège la cohérence des factures à venir.
 *
 * L'index `frais_scolaires_contexte_index` accélère la recherche des barèmes
 * applicables à un élève (année + école + classe).
 *
 * Le montant est en DECIMAL(12,2) et non en flottant : les calculs monétaires
 * doivent rester exacts.
 */
return new class extends Migration
{
    /**
     * Crée la table `frais_scolaires`.
     */
    public function up(): void
    {
        Schema::create('frais_scolaires', function (Blueprint $table) {
            $table->id();
            $table->foreignId('annee_scolaire_id')
                ->constrained('annees_scolaires')
                ->restrictOnDelete();
            $table->foreignId('ecole_id')
                ->constrained('ecoles')
                ->restrictOnDelete();
            $table->foreignId('classe_id')
                ->constrained('classes')
                ->restrictOnDelete();
            $table->string('libelle');
            $table->decimal('montant', 12, 2);
            $table->date('date_echeance')->nullable();
            $table->timestamps();

            $table->unique(
                ['annee_scolaire_id', 'ecole_id', 'classe_id', 'libelle'],
                'frais_scolaires_unique'
            );
            $table->index(
                ['annee_scolaire_id', 'ecole_id', 'classe_id'],
                'frais_scolaires_contexte_index'
            );
        });
    }

    /**
     * Supprime la table `frais_scolaires`.
     */
    public function down(): void
    {
        Schema::dropIfExists('frais_scolaires');
    }
};
