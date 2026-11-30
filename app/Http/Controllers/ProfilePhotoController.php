<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Contrôleur de la photo de profil.
 *
 * Le fichier est stocké sur le disque « public » (accessible via /storage)
 * dans le dossier profile-photos. La base ne conserve que le chemin relatif.
 *
 * À chaque remplacement, l'ancien fichier est supprimé après l'enregistrement
 * du nouveau chemin : en cas d'échec d'écriture, l'ancienne photo reste
 * valide.
 */
class ProfilePhotoController extends Controller
{
    /**
     * Enregistre la photo de profil de l'utilisateur connecté.
     *
     * Validation :
     *  - image réelle (pas seulement une extension) ;
     *  - JPG, JPEG, PNG ou WebP ;
     *  - 2 Mo maximum.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'photo.required' => 'Veuillez sélectionner une photo.',
            'photo.image' => 'Le fichier choisi doit être une image.',
            'photo.mimes' => 'La photo doit être au format JPG, PNG ou WebP.',
            'photo.max' => 'La photo ne doit pas dépasser 2 Mo.',
            'photo.uploaded' => "La photo n'a pas pu être envoyée (2 Mo maximum).",
        ]);

        $user = $request->user();
        $anciennePhoto = $user->photo_profil;

        // Nom de fichier aléatoire généré par Laravel : pas de collision ni
        // d'écrasement, et pas d'extension dangereuse.
        $chemin = $validated['photo']->store('profile-photos', 'public');

        $user->photo_profil = $chemin;
        $user->save();

        // Nettoyage de l'ancienne photo seulement après succès.
        if ($anciennePhoto && $anciennePhoto !== $chemin) {
            Storage::disk('public')->delete($anciennePhoto);
        }

        return response()->json([
            'message' => 'Photo de profil mise à jour.',
            'user' => $user->fresh(),
        ]);
    }

    /**
     * Supprime la photo de profil de l'utilisateur connecté.
     *
     * Idempotent : si aucune photo n'est définie, la réponse reste un succès
     * et l'utilisateur est simplement retourné avec photo_profil à null.
     */
    public function destroy(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->photo_profil) {
            Storage::disk('public')->delete($user->photo_profil);
            $user->photo_profil = null;
            $user->save();
        }

        return response()->json([
            'message' => 'Photo de profil supprimée.',
            'user' => $user->fresh(),
        ]);
    }
}
