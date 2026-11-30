<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * Contrôleur de validation d'email en local uniquement.
 *
 * Permet, pendant le développement, de valider l'adresse email d'un ou
 * plusieurs utilisateurs sans avoir à consulter les logs d'emails.
 *
 * Cette fonctionnalité est strictement réservée à l'environnement local
 * (APP_ENV=local). En toute autre environnement, toutes les routes renvoient
 * une erreur 403.
 */
class LocalEmailVerificationController extends Controller
{
    /**
     * Vérifie que l'application tourne en local.
     *
     * @return void
     * @throws \Symfony\Component\HttpKernel\Exception\HttpException 403 si ce n'est pas le local.
     */
    private function requireLocal(): void
    {
        if (! app()->environment('local')) {
            abort(403, 'Cette fonctionnalité est réservée à l’environnement local.');
        }
    }

    /**
     * Affiche la liste des utilisateurs dont l'email n'est pas encore vérifié.
     */
    public function index()
    {
        $this->requireLocal();

        $users = User::whereNull('email_verified_at')
            ->orderBy('created_at', 'desc')
            ->get(['id', 'nom', 'email', 'role', 'created_at']);

        return view('local-email-verify', compact('users'));
    }

    /**
     * Valide l'adresse email de l'utilisateur donné.
     */
    public function verify(Request $request, User $user)
    {
        $this->requireLocal();

        $request->validate([
            'confirm' => 'required|boolean',
        ]);

        if ($user->email_verified_at !== null) {
            return back()->with('info', "L'email de {$user->email} était déjà vérifié.");
        }

        $user->update(['email_verified_at' => now()]);

        return back()->with('success', "L'email de {$user->email} a été validé avec succès.");
    }
}
