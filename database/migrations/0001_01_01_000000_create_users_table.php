<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Création des tables d'authentification de base.
 *
 * Trois tables :
 *  - `users` : comptes parents et super administrateurs, distingués par le
 *    rôle. Le téléphone est facultatif mais unique en pratique (garanti par
 *    la logique applicative, pas par un index) ;
 *  - `password_reset_tokens` : jetons de réinitialisation, un par email ;
 *  - `sessions` : sessions serveur (non utilisées par l'API Sanctum, mais
 *    requises par le socle Laravel).
 *
 * L'ordre de suppression dans `down()` est volontaire : les tables sont
 * indépendantes, mais la convention reste « enfants d'abord ».
 */
return new class extends Migration
{
    /**
     * Crée les trois tables.
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            // Rôle unique par compte : pas de cumul parent + administrateur.
            $table->enum('role', ['superadmin', 'parent'])->default('parent');
            $table->string('telephone')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    /**
     * Supprime les trois tables.
     */
    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
