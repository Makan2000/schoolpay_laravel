<?php

namespace App\Http\Controllers;

use App\Models\AppNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Contrôleur des notifications internes.
 *
 * Les notifications sont propres à chaque utilisateur : toutes les requêtes
 * filtrent explicitement sur user_id, ce qui empêche un utilisateur de lire
 * ou de marquer les notifications d'un autre, même en devinant un
 * identifiant.
 *
 * L'interface interroge index() périodiquement (polling) pour alimenter la
 * cloche et le compteur de non-lues.
 */
class NotificationController extends Controller
{
    /**
     * Retourne les 20 dernières notifications et le nombre de non-lues.
     *
     * La limite fixe évite de renvoyer un historique volumineux à chaque
     * polling. Le compteur est calculé séparément car il porte sur tout
     * l'historique, pas seulement sur les 20 affichées.
     */
    public function index(Request $request): JsonResponse
    {
        $notifications = AppNotification::query()
            ->where('user_id', $request->user()->id)
            ->latest()
            ->limit(20)
            ->get();

        return response()->json([
            'notifications' => $notifications,
            'unread_count' => AppNotification::query()
                ->where('user_id', $request->user()->id)
                ->whereNull('read_at')
                ->count(),
        ]);
    }

    /**
     * Marque une notification comme lue.
     *
     * findOrFail avec le filtre user_id renvoie 404 si la notification
     * n'appartient pas à l'utilisateur : aucune information n'est divulguée
     * sur l'existence de l'identifiant.
     */
    public function markRead(Request $request, int $id): JsonResponse
    {
        $notification = AppNotification::query()
            ->where('user_id', $request->user()->id)
            ->findOrFail($id);

        // Idempotent : ne réécrit pas la date si déjà lue.
        if (! $notification->isRead()) {
            $notification->update(['read_at' => now()]);
        }

        return response()->json(['message' => 'Notification marquée comme lue.']);
    }

    /**
     * Marque toutes les notifications non lues de l'utilisateur comme lues.
     * Une seule requête UPDATE, sans charger les modèles en mémoire.
     */
    public function markAllRead(Request $request): JsonResponse
    {
        AppNotification::query()
            ->where('user_id', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json(['message' => 'Toutes les notifications sont marquées comme lues.']);
    }
}
