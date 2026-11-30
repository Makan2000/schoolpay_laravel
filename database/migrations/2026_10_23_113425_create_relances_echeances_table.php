<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Création du journal des relances d'échéances.
 *
 * Chaque envoi — réussi ou en échec — laisse une ligne. Les informations
 * utiles sont dénormalisées (référence de facture, nom d'année, nom d'élève,
 * destinataire) : l'historique reste lisible même si la facture, l'année ou
 * l'élève est ensuite supprimé. Les clés étrangères sont nullables et en
 * `nullOnDelete` pour la même raison.
 *
 * La contrainte `relances_facture_type_jour_unique` empêche d'envoyer deux
 * fois la même relance (même type) le même jour pour une facture : c'est la
 * garantie anti-doublon de dernier recours, en complément du cooldown géré
 * par le service.
 *
 * `jour` est la date de référence de la campagne, distincte de `envoye_le`
 * qui porte l'horodatage précis de l'envoi.
 */
return new class extends Migration
{
    /**
     * Journal des relances d'échéances envoyées aux parents.
     * Les snapshots permettent de conserver l'historique même si la
     * facture ou l'année est ensuite supprimée.
     */
    public function up(): void
    {
        Schema::create('relances_echeances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facture_id')
                ->nullable()
                ->constrained('factures')
                ->nullOnDelete();
            $table->string('facture_reference', 40);
            $table->foreignId('annee_scolaire_id')
                ->nullable()
                ->constrained('annees_scolaires')
                ->nullOnDelete();
            $table->string('annee_nom')->nullable();
            $table->foreignId('parent_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->foreignId('eleve_id')
                ->nullable()
                ->constrained('eleves')
                ->nullOnDelete();
            $table->string('eleve_nom');
            $table->string('destinataire');
            // `prochaine` (échéance à venir) ou `retard` (échéance dépassée).
            $table->string('type', 20);
            $table->string('canal', 20)->default('email');
            $table->string('statut', 20)->default('envoyee');
            // Détail des échéances concernées, figé au moment de l'envoi.
            $table->json('echeances')->nullable();
            $table->decimal('montant_solde', 12, 2)->default(0);
            $table->date('jour');
            $table->timestamp('envoye_le')->nullable();
            $table->text('erreur')->nullable();
            $table->timestamps();

            $table->unique(
                ['facture_id', 'type', 'jour'],
                'relances_facture_type_jour_unique'
            );
            $table->index(['annee_scolaire_id', 'statut']);
            $table->index(['statut', 'envoye_le']);
            $table->index('destinataire');
        });
    }

    /**
     * Supprime le journal des relances.
     */
    public function down(): void
    {
        Schema::dropIfExists('relances_echeances');
    }
};
