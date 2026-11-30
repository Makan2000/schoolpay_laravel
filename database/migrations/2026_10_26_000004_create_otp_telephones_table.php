<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Création de la table des codes OTP téléphone.
 *
 * Le code n'est jamais stocké en clair : `code_hash` contient un hachage
 * comparé à temps constant. `tentatives` compte les essais infructueux et
 * permet de bloquer un code après un seuil.
 *
 * `consomme_le` marque l'utilisation (ou l'invalidation) : un code consommé
 * ne peut plus servir, même s'il n'a pas encore expiré.
 *
 * `ip_address` est conservée pour la traçabilité et la limitation de débit,
 * puis purgée avec les codes anciens par une commande planifiée.
 *
 * La cascade sur `user_id` est cohérente : supprimer un compte efface ses
 * codes, qui n'ont plus aucune utilité.
 */
return new class extends Migration
{
    /**
     * Les codes OTP sont stockés sous forme hachée. Les anciennes entrées sont
     * purgées par une commande planifiée afin de limiter la conservation des
     * numéros et des adresses IP.
     */
    public function up(): void
    {
        Schema::create('otp_telephones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();
            $table->string('telephone', 20);
            $table->string('code_hash');
            $table->unsignedTinyInteger('tentatives')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('consomme_le')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            // Recherche du dernier code d'un utilisateur (statut, cooldown).
            $table->index(['user_id', 'created_at']);
            $table->index('telephone');
            $table->index('expires_at');
            $table->index('consomme_le');
        });
    }

    /**
     * Supprime la table des codes OTP.
     */
    public function down(): void
    {
        Schema::dropIfExists('otp_telephones');
    }
};
