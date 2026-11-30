<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Photo de profil.
 *
 * Vérifie l'envoi et le remplacement d'une photo (l'ancienne est supprimée),
 * la suppression par un super admin, le rejet d'un fichier qui n'est pas une
 * image, l'acceptation d'une image de 2 Mo, le rejet au-delà de 2 Mo avec un
 * message français, et l'interdiction pour un visiteur non authentifié.
 */
class ProfilePhotoTest extends TestCase
{
    use RefreshDatabase;

    private function photo(string $nom = 'avatar.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nom, $this->contenuPhoto());
    }

    /**
     * Retourne un PNG valide, éventuellement complété pour atteindre la taille voulue.
     */
    private function contenuPhoto(?int $taille = null): string
    {
        $png = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='
        );

        if ($taille === null || $taille <= strlen($png)) {
            return $png;
        }

        return $png.str_repeat("\0", $taille - strlen($png));
    }

    public function test_parent_can_upload_and_replace_their_profile_photo(): void
    {
        Storage::fake('public');

        $parent = User::factory()->create(['role' => 'parent']);
        Sanctum::actingAs($parent);

        $this->post('/api/me/photo', [
            'photo' => $this->photo('avatar.png'),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('user.id', $parent->id);

        $premierePhoto = $parent->fresh()->photo_profil;

        $this->assertNotNull($premierePhoto);
        Storage::disk('public')->assertExists($premierePhoto);

        $this->post('/api/me/photo', [
            'photo' => $this->photo('nouvelle-photo.png'),
        ], ['Accept' => 'application/json'])
            ->assertOk();

        $secondePhoto = $parent->fresh()->photo_profil;

        $this->assertNotSame($premierePhoto, $secondePhoto);
        Storage::disk('public')->assertMissing($premierePhoto);
        Storage::disk('public')->assertExists($secondePhoto);
    }

    public function test_superadmin_can_delete_their_profile_photo(): void
    {
        Storage::fake('public');

        $admin = User::factory()->superadmin()->create();
        Sanctum::actingAs($admin);

        $this->post('/api/me/photo', [
            'photo' => $this->photo('admin.png'),
        ], ['Accept' => 'application/json'])->assertOk();

        $chemin = $admin->fresh()->photo_profil;
        Storage::disk('public')->assertExists($chemin);

        $this->deleteJson('/api/me/photo')
            ->assertOk()
            ->assertJsonPath('user.photo_profil', null);

        $this->assertNull($admin->fresh()->photo_profil);
        Storage::disk('public')->assertMissing($chemin);
    }

    public function test_profile_photo_must_be_a_valid_image(): void
    {
        Storage::fake('public');

        $parent = User::factory()->create(['role' => 'parent']);
        Sanctum::actingAs($parent);

        $this->post('/api/me/photo', [
            'photo' => UploadedFile::fake()->create('document.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('photo');

        $this->assertNull($parent->fresh()->photo_profil);
    }

    public function test_photo_of_two_megabytes_is_accepted(): void
    {
        Storage::fake('public');

        $parent = User::factory()->create(['role' => 'parent']);
        Sanctum::actingAs($parent);

        $contenu = $this->contenuPhoto(2 * 1024 * 1024);

        $this->post('/api/me/photo', [
            'photo' => UploadedFile::fake()->createWithContent('photo-2mo.png', $contenu),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('user.id', $parent->id);

        Storage::disk('public')->assertExists($parent->fresh()->photo_profil);
    }

    public function test_photo_larger_than_two_megabytes_is_rejected_with_a_french_message(): void
    {
        Storage::fake('public');

        $parent = User::factory()->create(['role' => 'parent']);
        Sanctum::actingAs($parent);

        $contenu = $this->contenuPhoto(2 * 1024 * 1024 + 1024);

        $this->post('/api/me/photo', [
            'photo' => UploadedFile::fake()->createWithContent('photo-trop-lourde.png', $contenu),
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['photo' => 'La photo ne doit pas dépasser 2 Mo.']);

        $this->assertNull($parent->fresh()->photo_profil);
    }

    public function test_guest_cannot_change_a_profile_photo(): void
    {
        Storage::fake('public');

        $this->post('/api/me/photo', [
            'photo' => $this->photo(),
        ], ['Accept' => 'application/json'])->assertUnauthorized();
    }
}
