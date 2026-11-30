<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ajout de la date de vérification du téléphone.
 *
 * `telephone_verified_at` à null signifie « numéro non vérifié ». Toute
 * modification du numéro remet cette colonne à null et invalide les codes en
 * cours (voir ParentController et SuperAdminController).
 *
 * L'index sert aux vérifications d'éligibilité au paiement, qui contrôlent
 * ce champ pour chaque tentative.
 */
return new class extends Migration
{
    /**
     * Ajoute la date de vérification du téléphone. Le numéro reste modifiable,
     * mais toute modification réinitialise cette date et impose un nouveau code.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('telephone_verified_at')->nullable()->after('telephone');
            $table->index('telephone_verified_at');
        });
    }

    /**
     * Retire l'index puis la colonne.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['telephone_verified_at']);
            $table->dropColumn('telephone_verified_at');
        });
    }
};
