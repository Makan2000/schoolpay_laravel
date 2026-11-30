<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Création de la table des lignes de facture.
 *
 * Chaque ligne reprend un libellé, un montant et une échéance. Elle est
 * supprimée en cascade avec sa facture : une ligne n'a aucun sens seule.
 *
 * `frais_scolaire_id` est nullable et en `nullOnDelete` : si le barème
 * d'origine est supprimé, la ligne de facture subsiste avec son libellé
 * figé. L'historique de facturation reste donc intact.
 *
 * `date_echeance` est indexée : les relances recherchent les échéances
 * proches ou dépassées sur l'ensemble des lignes.
 */
return new class extends Migration
{
    /**
     * Crée la table `facture_lignes`.
     */
    public function up(): void
    {
        Schema::create('facture_lignes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facture_id')
                ->constrained('factures')
                ->cascadeOnDelete();
            $table->foreignId('frais_scolaire_id')
                ->nullable()
                ->constrained('frais_scolaires')
                ->nullOnDelete();
            $table->string('libelle');
            $table->decimal('montant', 12, 2);
            $table->date('date_echeance')->nullable();
            $table->timestamps();

            $table->index('facture_id', 'facture_lignes_facture_index');
            $table->index('date_echeance', 'facture_lignes_echeance_index');
        });
    }

    /**
     * Supprime la table `facture_lignes`.
     */
    public function down(): void
    {
        Schema::dropIfExists('facture_lignes');
    }
};
