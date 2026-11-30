<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ajout des champs liés aux prestataires de paiement en ligne.
 *
 * Cycle de vie d'un paiement en ligne :
 *  1. `initie_le` : intention créée, URL de paiement obtenue ;
 *  2. `prestataire_transaction_id` : identifiant attribué par le prestataire ;
 *  3. `confirme_le` : statut définitif enregistré après vérification serveur ;
 *  4. `derniere_verification_le` : date du dernier contrôle (utilisée pour
 *     espacer les appels à l'API) ;
 *  5. `derniere_erreur` : dernier échec connu, tronqué à 500 caractères.
 *
 * `prestataire_meta` stocke les métadonnées internes (jeton de notification,
 * URL d'initiation, réponse brute expurgée) sans les exposer au parent.
 * `devise` est fixée à XOF par défaut.
 *
 * L'index (prestataire, transaction) sert à retrouver un paiement depuis un
 * webhook, qui ne dispose que de ces informations.
 */
return new class extends Migration
{
    /**
     * Un paiement en ligne passe d'abord par un prestataire externe.
     * Ces colonnes conservent la trace de l'initialisation et de la
     * confirmation sans exposer les réponses brutes au parent.
     */
    public function up(): void
    {
        Schema::table('paiements', function (Blueprint $table) {
            $table->string('devise', 3)->default('XOF')->after('montant');
            $table->string('prestataire', 20)->nullable()->after('mode_paiement');
            $table->string('prestataire_transaction_id', 100)->nullable()->after('prestataire');
            $table->string('telephone_paiement', 20)->nullable()->after('prestataire_transaction_id');
            $table->timestamp('initie_le')->nullable()->after('date_paiement');
            $table->timestamp('confirme_le')->nullable()->after('initie_le');
            $table->timestamp('derniere_verification_le')->nullable()->after('confirme_le');
            $table->json('prestataire_meta')->nullable()->after('derniere_verification_le');
            $table->string('derniere_erreur', 500)->nullable()->after('prestataire_meta');

            $table->index(
                ['prestataire', 'prestataire_transaction_id'],
                'paiements_prestataire_transaction_index'
            );
        });
    }

    /**
     * Retire l'index puis toutes les colonnes ajoutées.
     */
    public function down(): void
    {
        Schema::table('paiements', function (Blueprint $table) {
            $table->dropIndex('paiements_prestataire_transaction_index');
            $table->dropColumn([
                'devise',
                'prestataire',
                'prestataire_transaction_id',
                'telephone_paiement',
                'initie_le',
                'confirme_le',
                'derniere_verification_le',
                'prestataire_meta',
                'derniere_erreur',
            ]);
        });
    }
};
