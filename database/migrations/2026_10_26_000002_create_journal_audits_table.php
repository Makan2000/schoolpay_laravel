<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Création du journal d'audit.
 *
 * Chaque requête mutante d'un administrateur y laisse une trace : action,
 * méthode HTTP, chemin, route, code de statut, adresse IP, user-agent et
 * payload (expurgé à la lecture).
 *
 * Les informations d'identité sont dupliquées (`user_nom`, `user_email`) et
 * `user_id` est nullable avec `nullOnDelete` : la trace doit rester lisible
 * et attribuable même après suppression du compte.
 *
 * Les index composites (action, date) et (utilisateur, date) correspondent
 * aux filtres de l'écran de consultation ; (statut_http, date) sert aux
 * compteurs succès / refus / erreurs.
 */
return new class extends Migration
{
    /**
     * Le journal d'audit conserve une trace des actions administratives
     * sensibles. Les informations de l'utilisateur sont dupliquées afin que
     * la trace reste lisible même après la suppression du compte.
     */
    public function up(): void
    {
        Schema::create('journal_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->string('user_nom')->nullable();
            $table->string('user_email')->nullable();
            $table->string('action', 100);
            $table->string('methode', 10);
            $table->string('chemin', 255);
            $table->string('route_nom', 150)->nullable();
            $table->unsignedSmallInteger('statut_http');
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();

            $table->index('created_at');
            $table->index(['action', 'created_at']);
            $table->index(['user_id', 'created_at']);
            $table->index(['statut_http', 'created_at']);
        });
    }

    /**
     * Supprime le journal d'audit.
     */
    public function down(): void
    {
        Schema::dropIfExists('journal_audits');
    }
};
