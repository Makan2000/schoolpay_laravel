<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Création de la table des écoles.
 *
 * Une école est identifiée par son email (unique). Le code d'invitation,
 * ajouté par une migration ultérieure, permet aux parents de rattacher un
 * élève à l'établissement.
 *
 * Les relations vers les classes, élèves, frais et factures sont définies
 * dans leurs propres migrations.
 */
return new class extends Migration
{
    /**
     * Crée la table `ecoles`.
     */
    public function up(): void
    {
        Schema::create('ecoles', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->string('email')->unique();
            $table->string('telephone')->nullable();
            $table->text('adresse')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Supprime la table `ecoles`.
     *
     * En pratique, la suppression est bloquée par les clés étrangères
     * restrictives des tables dépendantes.
     */
    public function down(): void
    {
        Schema::dropIfExists('ecoles');
    }
};
