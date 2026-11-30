<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Création de la table des notifications internes.
 *
 * Il s'agit de la cloche de notifications de l'application, distincte du
 * canal `notifications` de Laravel : le nom de table est identique mais le
 * modèle `AppNotification` en définit sa propre structure.
 *
 * `user_id` est en cascade : les notifications d'un compte supprimé n'ont
 * plus de destinataire. `read_at` à null signifie « non lue ».
 *
 * L'index (user_id, read_at) couvre les deux requêtes de l'interface :
 * lister les notifications d'un utilisateur et compter les non-lues.
 */
return new class extends Migration
{
    /**
     * Crée la table `notifications`.
     */
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 80);
            $table->string('title', 160);
            $table->text('message');
            $table->json('data')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'read_at']);
        });
    }

    /**
     * Supprime la table `notifications`.
     */
    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
