<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Création de la table des classes.
 *
 * Une classe appartient obligatoirement à une école. La suppression en
 * cascade de l'école est neutralisée en pratique par les contraintes
 * restrictives des élèves, frais, factures et paiements, qui empêchent de
 * supprimer une école encore utilisée.
 */
return new class extends Migration
{
    /**
     * Crée la table `classes`.
     */
    public function up(): void
    {
        Schema::create('classes', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->foreignId('ecole_id')->constrained('ecoles')->onDelete('cascade');
            $table->timestamps();
        });
    }

    /**
     * Supprime la table `classes`.
     */
    public function down(): void
    {
        Schema::dropIfExists('classes');
    }
};
