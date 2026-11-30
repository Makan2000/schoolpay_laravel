<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Création de la table des tokens Sanctum.
 *
 * `tokenable` est une relation polymorphe : elle permet d'attacher un token
 * à n'importe quel modèle, ici uniquement des utilisateurs.
 *
 * Le token lui-même n'est jamais stocké en clair : la colonne `token`
 * contient un hachage SHA-256, d'où sa longueur fixe de 64 caractères.
 * `expires_at` porte la durée de vie configurée (sanctum.expiration).
 */
return new class extends Migration
{
    /**
     * Crée la table `personal_access_tokens`.
     */
    public function up(): void
    {
        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Supprime la table des tokens.
     */
    public function down(): void
    {
        Schema::dropIfExists('personal_access_tokens');
    }
};
