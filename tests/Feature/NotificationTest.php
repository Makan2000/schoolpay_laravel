<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Notifications internes de l'application.
 *
 * Vérifie la liste des notifications de l'utilisateur connecté, le compteur
 * de non-lues et le marquage comme lue (unitaire et global).
 */
class NotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_list_and_mark_notifications_as_read(): void
    {
        $user = User::factory()->create(['role' => 'parent']);
        Sanctum::actingAs($user);

        $notification = AppNotification::create([
            'user_id' => $user->id,
            'type' => 'receipt',
            'title' => 'Reçu disponible',
            'message' => 'Le reçu de votre paiement est disponible.',
            'data' => ['code' => 'REC-001'],
        ]);

        AppNotification::create([
            'user_id' => User::factory()->create()->id,
            'type' => 'receipt',
            'title' => 'Autre utilisateur',
            'message' => 'Notification privée.',
        ]);

        $this->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonCount(1, 'notifications')
            ->assertJsonPath('notifications.0.id', $notification->id);

        $this->postJson("/api/notifications/{$notification->id}/read")->assertOk();

        $this->assertNotNull($notification->fresh()->read_at);

        AppNotification::create([
            'user_id' => $user->id,
            'type' => 'receipt',
            'title' => 'Deuxième reçu',
            'message' => 'Nouveau reçu disponible.',
        ]);

        $this->postJson('/api/notifications/read-all')->assertOk();

        $this->assertSame(
            0,
            AppNotification::where('user_id', $user->id)->whereNull('read_at')->count()
        );
    }
}
