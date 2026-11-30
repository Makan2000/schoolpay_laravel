<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Remplacement des suppressions en cascade des paiements par des
 * restrictions.
 *
 * Motivation métier : un paiement est une donnée financière. Si la
 * suppression d'un parent, d'un élève, d'une école ou d'une classe effaçait
 * ses paiements, l'historique comptable disparaîtrait silencieusement.
 *
 * Avec `restrictOnDelete`, la base refuse l'opération : le contrôleur peut
 * alors répondre 409 avec un message explicite plutôt que de perdre des
 * données.
 *
 * La migration procède en deux temps (drop puis add), car SQLite ne permet
 * pas de modifier une contrainte en place.
 */
return new class extends Migration
{
    /**
     * Les paiements sont des données financières : on empêche leur suppression
     * indirecte lorsqu'un utilisateur, un élève, une école ou une classe est supprimé.
     */
    public function up(): void
    {
        Schema::table('paiements', function (Blueprint $table) {
            $table->dropForeign(['parent_id']);
            $table->dropForeign(['eleve_id']);
            $table->dropForeign(['ecole_id']);
            $table->dropForeign(['classe_id']);
        });

        Schema::table('paiements', function (Blueprint $table) {
            $table->foreign('parent_id')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('eleve_id')->references('id')->on('eleves')->restrictOnDelete();
            $table->foreign('ecole_id')->references('id')->on('ecoles')->restrictOnDelete();
            $table->foreign('classe_id')->references('id')->on('classes')->restrictOnDelete();
        });
    }

    /**
     * Rétablit les suppressions en cascade d'origine.
     */
    public function down(): void
    {
        Schema::table('paiements', function (Blueprint $table) {
            $table->dropForeign(['parent_id']);
            $table->dropForeign(['eleve_id']);
            $table->dropForeign(['ecole_id']);
            $table->dropForeign(['classe_id']);
        });

        Schema::table('paiements', function (Blueprint $table) {
            $table->foreign('parent_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('eleve_id')->references('id')->on('eleves')->cascadeOnDelete();
            $table->foreign('ecole_id')->references('id')->on('ecoles')->cascadeOnDelete();
            $table->foreign('classe_id')->references('id')->on('classes')->cascadeOnDelete();
        });
    }
};
