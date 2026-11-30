<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Création de la table des paiements.
 *
 * Chaque paiement duplique les identifiants parent / élève / école / classe
 * au moment de l'opération : les rapports peuvent ainsi être filtrés sans
 * jointure et l'historique reste lisible même si l'élève change de classe.
 *
 * `reference_transaction` est unique et sert de clé fonctionnelle exposée au
 * client (et au prestataire). Le statut par défaut est `valide`, adapté aux
 * paiements saisis hors ligne ; les paiements en ligne passent par
 * `en_attente` avant confirmation.
 *
 * Les contraintes de clés étrangères sont remplacées par des versions
 * restrictives dans une migration ultérieure.
 */
return new class extends Migration
{
    /**
     * Crée la table `paiements`.
     */
    public function up(): void
    {
        Schema::create('paiements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('eleve_id')->constrained('eleves')->onDelete('cascade');
            $table->foreignId('ecole_id')->constrained('ecoles')->onDelete('cascade');
            $table->foreignId('classe_id')->constrained('classes')->onDelete('cascade');
            $table->decimal('montant', 10, 2);
            $table->enum('statut', ['en_attente', 'valide', 'echoue'])->default('valide');
            $table->string('reference_transaction')->unique();
            $table->string('mode_paiement')->default('mobile_money');
            $table->timestamp('date_paiement')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Supprime la table `paiements`.
     */
    public function down(): void
    {
        Schema::dropIfExists('paiements');
    }
};
