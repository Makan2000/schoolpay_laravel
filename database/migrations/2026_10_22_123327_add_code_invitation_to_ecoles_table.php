<?php

use App\Models\Ecole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ajout du code d'invitation aux écoles.
 *
 * Le code permet à un parent de prouver qu'il appartient bien à
 * l'établissement avant de rattacher un élève. Il est généré par le modèle
 * (Ecole::generateCodeInvitation) et non par l'utilisateur.
 *
 * La colonne est d'abord nullable : on renseigne les écoles existantes, puis
 * on ajoute la contrainte d'unicité. L'ajouter directement en NOT NULL
 * échouerait sur une table déjà peuplée.
 *
 * `timestamps = false` évite de modifier `updated_at` lors du remplissage
 * rétroactif, qui n'est pas une modification métier de l'école.
 */
return new class extends Migration
{
    /**
     * Ajoute la colonne, la remplit pour les écoles existantes, puis la rend
     * unique.
     */
    public function up(): void
    {
        Schema::table('ecoles', function (Blueprint $table) {
            $table->string('code_invitation', 12)->nullable()->after('email');
        });

        // Génère un code pour les écoles déjà présentes avant d'ajouter l'unicité.
        Ecole::query()->orderBy('id')->each(function (Ecole $ecole) {
            $ecole->timestamps = false;
            $ecole->forceFill([
                'code_invitation' => Ecole::generateCodeInvitation(),
            ])->save();
        });

        Schema::table('ecoles', function (Blueprint $table) {
            $table->unique('code_invitation');
        });
    }

    /**
     * Retire la contrainte d'unicité puis la colonne.
     */
    public function down(): void
    {
        Schema::table('ecoles', function (Blueprint $table) {
            $table->dropUnique(['code_invitation']);
        });

        Schema::table('ecoles', function (Blueprint $table) {
            $table->dropColumn('code_invitation');
        });
    }
};
