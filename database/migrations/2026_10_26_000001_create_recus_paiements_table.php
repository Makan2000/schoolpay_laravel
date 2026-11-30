<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Création de la table des reçus de paiement.
 *
 * Un reçu est un document figé : il conserve une copie des libellés (parent,
 * élève, école, classe, année, montant, mode) au moment de l'émission, afin
 * de rester identique même si les entités sont renommées plus tard.
 *
 * `paiement_id` est à la fois unique et restrictif :
 *  - unique : un paiement n'a qu'un seul reçu, ce qui rend la génération
 *    idempotente au niveau de la base ;
 *  - restrictif : supprimer un paiement ayant un reçu est refusé.
 *
 * `code` est le code public de vérification, unique et indexé par la
 * contrainte. `eleve_nom` est dimensionné à 511 caractères pour absorber un
 * nom complet long sans troncature.
 */
return new class extends Migration
{
    /**
     * Les reçus conservent un snapshot des informations du paiement au moment
     * de leur émission. Ils restent consultables même si l'élève, l'école ou
     * la classe sont ensuite renommés.
     */
    public function up(): void
    {
        Schema::create('recus_paiements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('paiement_id')
                ->unique()
                ->constrained('paiements')
                ->restrictOnDelete();
            $table->string('code', 40)->unique();
            $table->string('reference_transaction');
            $table->string('parent_nom');
            $table->string('eleve_nom', 511);
            $table->string('ecole_nom');
            $table->string('classe_nom');
            $table->string('annee_scolaire')->nullable();
            $table->decimal('montant', 10, 2);
            $table->string('mode_paiement');
            $table->timestamp('date_paiement')->nullable();
            $table->timestamp('emis_le');
            $table->timestamps();

            // Index de tri de la liste des reçus (ordre chronologique inverse).
            $table->index('emis_le');
        });
    }

    /**
     * Supprime la table des reçus.
     */
    public function down(): void
    {
        Schema::dropIfExists('recus_paiements');
    }
};
