<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ajout de la photo de profil.
 *
 * La colonne ne contient pas l'image mais le chemin relatif sur le disque
 * `public` (par exemple `profile-photos/xxx.jpg`). Le fichier lui-même est
 * servi via le lien symbolique /storage.
 *
 * Null signifie « aucune photo » : c'est l'état par défaut, et l'état après
 * suppression via ProfilePhotoController.
 */
return new class extends Migration
{
    /**
     * Ajoute la colonne `photo_profil`.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('photo_profil')->nullable()->after('telephone');
        });
    }

    /**
     * Retire la colonne (les fichiers déjà stockés ne sont pas supprimés).
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('photo_profil');
        });
    }
};
