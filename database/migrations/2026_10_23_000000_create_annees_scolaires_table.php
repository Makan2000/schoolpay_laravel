<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Création de la table des années scolaires.
 *
 * Le nom est unique et limité à 50 caractères ; la période est bornée par
 * `date_debut` et `date_fin`. L'unicité de l'année active n'est pas garantie
 * par le schéma (un index booléen ne le permet pas) : elle est assurée par
 * le modèle, qui désactive les autres années lors d'une activation.
 *
 * `active` est indexé car il est filtré à chaque calcul d'année courante.
 */
return new class extends Migration
{
    /**
     * Crée la table `annees_scolaires`.
     */
    public function up(): void
    {
        Schema::create('annees_scolaires', function (Blueprint $table) {
            $table->id();
            $table->string('nom', 50)->unique();
            $table->date('date_debut');
            $table->date('date_fin');
            $table->boolean('active')->default(false)->index();
            $table->timestamps();
        });
    }

    /**
     * Supprime la table `annees_scolaires`.
     */
    public function down(): void
    {
        Schema::dropIfExists('annees_scolaires');
    }
};
