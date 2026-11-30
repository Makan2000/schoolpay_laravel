<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Création de la table des élèves.
 *
 * Un élève est rattaché à un parent (compte utilisateur), à une école et à
 * une classe. Les trois clés étrangères sont en cascade : supprimer un
 * parent supprime ses élèves — mais en pratique la suppression d'un parent
 * est bloquée dès qu'il possède des paiements ou des factures, via leurs
 * contraintes restrictives.
 *
 * La cohérence école/classe n'est pas garantie par le schéma (une classe
 * pourrait appartenir à une autre école) : elle est vérifiée par les
 * contrôleurs avant chaque écriture.
 */
return new class extends Migration
{
    /**
     * Crée la table `eleves`.
     */
    public function up(): void
    {
        Schema::create('eleves', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->string('prenom')->nullable();
            $table->date('date_naissance')->nullable();
            $table->foreignId('parent_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('ecole_id')->constrained('ecoles')->onDelete('cascade');
            $table->foreignId('classe_id')->constrained('classes')->onDelete('cascade');
            $table->timestamps();
        });
    }

    /**
     * Supprime la table `eleves`.
     */
    public function down(): void
    {
        Schema::dropIfExists('eleves');
    }
};
