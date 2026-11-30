<?php

namespace Tests\Feature;

use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\Ecole;
use App\Models\Eleve;
use App\Models\Facture;
use App\Models\FraisScolaire;
use App\Models\Paiement;
use App\Models\RelanceEcheance;
use App\Models\User;
use App\Notifications\RelanceEcheanceNotification;
use App\Services\FactureService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Relances d'échéances (envoi, cooldown et historique).
 *
 * Vérifie l'envoi d'une relance pour une échéance proche, le regroupement
 * des échéances proches et dépassées en une seule relance « retard », les
 * cas de non-envoi (facture soldée, aucune échéance dans la fenêtre, frais
 * sans échéance), le blocage par cooldown et par verrou de campagne, la
 * reprise après expiration du cooldown, le respect du périmètre
 * école/classe, la pagination et les filtres de l'historique, la commande
 * artisan (année active, options, absence d'année), et la conservation de
 * l'historique après suppression d'une facture.
 */
class InvoiceReminderTest extends TestCase
{
    use RefreshDatabase;

    private function makeContext(): array
    {
        $admin = User::factory()->superadmin()->create();
        $parent = User::factory()->create([
            'role' => 'parent',
            'email' => 'parent-'.Str::lower(Str::random(8)).'@example.test',
        ]);
        $ecole = Ecole::factory()->create();
        $classe = Classe::factory()->create(['ecole_id' => $ecole->id]);
        $eleve = Eleve::factory()->forClasse($classe)->create(['parent_id' => $parent->id]);

        $annee = AnneeScolaire::create([
            'nom' => '2026-2027',
            'date_debut' => now()->copy()->subMonths(3)->toDateString(),
            'date_fin' => now()->copy()->addMonths(9)->toDateString(),
            'active' => true,
        ]);

        return compact('admin', 'parent', 'ecole', 'classe', 'eleve', 'annee');
    }

    private function addFrais(
        AnneeScolaire $annee,
        Classe $classe,
        string $libelle,
        float $montant,
        ?string $dateEcheance
    ): FraisScolaire {
        return FraisScolaire::create([
            'annee_scolaire_id' => $annee->id,
            'ecole_id' => $classe->ecole_id,
            'classe_id' => $classe->id,
            'libelle' => $libelle,
            'montant' => $montant,
            'date_echeance' => $dateEcheance,
        ]);
    }

    private function genererFactures(AnneeScolaire $annee): void
    {
        app(FactureService::class)->genererFactures($annee);
    }

    private function factureDe(AnneeScolaire $annee, Eleve $eleve): Facture
    {
        return Facture::query()
            ->where('annee_scolaire_id', $annee->id)
            ->where('eleve_id', $eleve->id)
            ->firstOrFail();
    }

    private function payer(Eleve $eleve, float $montant, AnneeScolaire $annee): Paiement
    {
        return Paiement::create([
            'parent_id' => $eleve->parent_id,
            'eleve_id' => $eleve->id,
            'ecole_id' => $eleve->ecole_id,
            'classe_id' => $eleve->classe_id,
            'annee_scolaire_id' => $annee->id,
            'montant' => $montant,
            'statut' => 'valide',
            'reference_transaction' => 'REMINDER_'.Str::uuid(),
            'mode_paiement' => 'mobile_money',
            'date_paiement' => now()->toDateTimeString(),
        ]);
    }

    private function creerRelance(array $overrides = []): RelanceEcheance
    {
        return RelanceEcheance::create(array_merge([
            'facture_id' => null,
            'facture_reference' => 'FAC-TEST-000001',
            'annee_scolaire_id' => null,
            'annee_nom' => '2026-2027',
            'parent_id' => null,
            'eleve_id' => null,
            'eleve_nom' => 'Dossou Alice',
            'destinataire' => 'parent@example.test',
            'type' => 'prochaine',
            'canal' => 'email',
            'statut' => 'envoyee',
            'echeances' => [],
            'montant_solde' => 100000,
            'jour' => now()->toDateString(),
            'envoye_le' => now(),
        ], $overrides));
    }

    public function test_superadmin_can_send_an_upcoming_reminder_and_it_is_logged(): void
    {
        ['admin' => $admin, 'parent' => $parent, 'annee' => $annee, 'classe' => $classe] = $this->makeContext();

        $this->addFrais($annee, $classe, 'Frais de scolarité', 100000, now()->addDays(3)->toDateString());
        $this->genererFactures($annee);
        $facture = $this->factureDe($annee, Eleve::firstOrFail());

        Notification::fake();
        Sanctum::actingAs($admin);

        $this->postJson('/api/superadmin/relances-echeances/envoyer', [
            'annee_scolaire_id' => $annee->id,
        ])->assertOk()
            ->assertJsonPath('resultat.factures_examinees', 1)
            ->assertJsonPath('resultat.relances_envoyees', 1)
            ->assertJsonPath('resultat.relances_prochaines', 1)
            ->assertJsonPath('resultat.relances_retard', 0)
            ->assertJsonPath('resultat.echecs', 0);

        Notification::assertSentOnDemand(
            RelanceEcheanceNotification::class,
            function (RelanceEcheanceNotification $notification, array $channels, $notifiable) use ($parent, $facture) {
                $mail = $notification->toMail($parent);

                return $notifiable->routes['mail'] === $parent->email
                    && in_array('mail', $channels, true)
                    && $notification->type === 'prochaine'
                    && $notification->facture->is($facture)
                    && str_contains($mail->subject, 'Échéance proche')
                    && str_contains($mail->greeting, $parent->nom)
                    && str_contains($mail->actionUrl, '/parent')
                    && str_contains(implode(' ', $mail->introLines), 'Frais de scolarité')
                    && str_contains(implode(' ', $mail->outroLines), 'Solde restant');
            }
        );

        $this->assertDatabaseHas('relances_echeances', [
            'facture_id' => $facture->id,
            'annee_scolaire_id' => $annee->id,
            'parent_id' => $parent->id,
            'type' => 'prochaine',
            'statut' => 'envoyee',
            'destinataire' => $parent->email,
        ]);

        $this->assertSame(
            now()->toDateString(),
            RelanceEcheance::firstOrFail()->jour->toDateString()
        );
    }

    public function test_overdue_and_upcoming_lines_are_grouped_in_one_overdue_reminder(): void
    {
        ['admin' => $admin, 'annee' => $annee, 'classe' => $classe, 'eleve' => $eleve] = $this->makeContext();

        $this->addFrais($annee, $classe, 'Frais de scolarité', 60000, now()->subDays(2)->toDateString());
        $this->addFrais($annee, $classe, 'Frais de cantine', 40000, now()->addDays(3)->toDateString());
        $this->genererFactures($annee);

        Notification::fake();
        Sanctum::actingAs($admin);

        $this->postJson('/api/superadmin/relances-echeances/envoyer', [
            'annee_scolaire_id' => $annee->id,
        ])->assertOk()
            ->assertJsonPath('resultat.relances_envoyees', 1)
            ->assertJsonPath('resultat.relances_retard', 1)
            ->assertJsonPath('resultat.relances_prochaines', 0);

        $facture = $this->factureDe($annee, $eleve);

        Notification::assertSentOnDemand(
            RelanceEcheanceNotification::class,
            function (RelanceEcheanceNotification $notification, array $channels, $notifiable) use ($facture) {
                $mail = $notification->toMail($notifiable);

                return $notification->type === 'retard'
                    && $notification->facture->is($facture)
                    && count($notification->echeances) === 2
                    && str_contains($mail->subject, 'Échéance en retard')
                    && str_contains(implode(' ', $mail->introLines), 'Frais de scolarité')
                    && str_contains(implode(' ', $mail->introLines), 'Frais de cantine');
            }
        );

        $this->assertDatabaseHas('relances_echeances', [
            'facture_id' => $facture->id,
            'type' => 'retard',
            'statut' => 'envoyee',
        ]);
    }

    public function test_reminder_is_not_sent_for_a_paid_invoice(): void
    {
        ['admin' => $admin, 'annee' => $annee, 'classe' => $classe, 'eleve' => $eleve] = $this->makeContext();

        $this->addFrais($annee, $classe, 'Frais de scolarité', 100000, now()->addDays(3)->toDateString());
        $this->genererFactures($annee);
        $this->payer($eleve, 100000, $annee);

        Notification::fake();
        Sanctum::actingAs($admin);

        $this->postJson('/api/superadmin/relances-echeances/envoyer', [
            'annee_scolaire_id' => $annee->id,
        ])->assertOk()
            ->assertJsonPath('resultat.relances_envoyees', 0)
            ->assertJsonPath('resultat.ignorees_soldees', 1);

        Notification::assertNothingSent();
        $this->assertDatabaseCount('relances_echeances', 0);
    }

    public function test_reminder_is_not_sent_without_an_upcoming_or_overdue_deadline(): void
    {
        ['admin' => $admin, 'annee' => $annee, 'classe' => $classe] = $this->makeContext();

        $this->addFrais($annee, $classe, 'Frais de scolarité', 100000, now()->addDays(30)->toDateString());
        $this->genererFactures($annee);

        Notification::fake();
        Sanctum::actingAs($admin);

        $this->postJson('/api/superadmin/relances-echeances/envoyer', [
            'annee_scolaire_id' => $annee->id,
        ])->assertOk()
            ->assertJsonPath('resultat.relances_envoyees', 0)
            ->assertJsonPath('resultat.ignorees_sans_echeance', 1);

        Notification::assertNothingSent();
    }

    public function test_reminder_is_not_sent_for_a_fee_without_a_deadline(): void
    {
        ['admin' => $admin, 'annee' => $annee, 'classe' => $classe] = $this->makeContext();

        $this->addFrais($annee, $classe, 'Frais de scolarité', 100000, null);
        $this->genererFactures($annee);

        Notification::fake();
        Sanctum::actingAs($admin);

        $this->postJson('/api/superadmin/relances-echeances/envoyer', [
            'annee_scolaire_id' => $annee->id,
        ])->assertOk()
            ->assertJsonPath('resultat.relances_envoyees', 0)
            ->assertJsonPath('resultat.ignorees_sans_echeance', 1);

        Notification::assertNothingSent();
    }

    public function test_reminder_cooldown_blocks_duplicate_sends(): void
    {
        ['admin' => $admin, 'annee' => $annee, 'classe' => $classe] = $this->makeContext();

        $this->addFrais($annee, $classe, 'Frais de scolarité', 100000, now()->addDays(3)->toDateString());
        $this->genererFactures($annee);

        Notification::fake();
        Sanctum::actingAs($admin);

        $this->postJson('/api/superadmin/relances-echeances/envoyer', [
            'annee_scolaire_id' => $annee->id,
        ])->assertOk()
            ->assertJsonPath('resultat.relances_envoyees', 1);

        $this->postJson('/api/superadmin/relances-echeances/envoyer', [
            'annee_scolaire_id' => $annee->id,
        ])->assertOk()
            ->assertJsonPath('resultat.relances_envoyees', 0)
            ->assertJsonPath('resultat.ignorees_recentes', 1);

        $this->assertDatabaseCount('relances_echeances', 1);
    }

    public function test_a_running_campaign_returns_a_conflict(): void
    {
        ['admin' => $admin, 'annee' => $annee, 'classe' => $classe] = $this->makeContext();

        $this->addFrais($annee, $classe, 'Frais de scolarité', 100000, now()->addDays(3)->toDateString());
        $this->genererFactures($annee);

        Notification::fake();
        Sanctum::actingAs($admin);

        $lock = Cache::lock('schoolpay:relances:'.$annee->id, 300);
        $this->assertTrue($lock->get());

        try {
            $this->postJson('/api/superadmin/relances-echeances/envoyer', [
                'annee_scolaire_id' => $annee->id,
            ])->assertStatus(409);

            Notification::assertNothingSent();
            $this->assertDatabaseCount('relances_echeances', 0);
        } finally {
            $lock->release();
        }
    }

    public function test_reminder_is_sent_again_after_the_cooldown_expires(): void
    {
        ['admin' => $admin, 'annee' => $annee, 'classe' => $classe, 'eleve' => $eleve] = $this->makeContext();

        $this->addFrais($annee, $classe, 'Frais de scolarité', 100000, now()->subDays(3)->toDateString());
        $this->genererFactures($annee);
        $facture = $this->factureDe($annee, $eleve);

        $this->creerRelance([
            'facture_id' => $facture->id,
            'facture_reference' => $facture->reference,
            'annee_scolaire_id' => $annee->id,
            'annee_nom' => $annee->nom,
            'parent_id' => $eleve->parent_id,
            'eleve_id' => $eleve->id,
            'eleve_nom' => $eleve->nom,
            'type' => 'retard',
            'jour' => now()->subDays(8)->toDateString(),
            'envoye_le' => now()->subDays(8),
        ]);

        Notification::fake();
        Sanctum::actingAs($admin);

        $this->postJson('/api/superadmin/relances-echeances/envoyer', [
            'annee_scolaire_id' => $annee->id,
        ])->assertOk()
            ->assertJsonPath('resultat.relances_envoyees', 1)
            ->assertJsonPath('resultat.relances_retard', 1);

        $this->assertDatabaseCount('relances_echeances', 2);
    }

    public function test_reminder_sending_respects_school_and_class_scope(): void
    {
        ['admin' => $admin, 'annee' => $annee, 'ecole' => $ecole, 'classe' => $classe, 'eleve' => $eleve] = $this->makeContext();

        $autreEcole = Ecole::factory()->create();
        $autreClasse = Classe::factory()->create(['ecole_id' => $autreEcole->id]);
        $autreEleve = Eleve::factory()->forClasse($autreClasse)->create(['parent_id' => $eleve->parent_id]);

        $this->addFrais($annee, $classe, 'Frais de scolarité', 100000, now()->addDays(3)->toDateString());
        $this->addFrais($annee, $autreClasse, 'Frais de scolarité', 120000, now()->addDays(3)->toDateString());
        $this->genererFactures($annee);

        Notification::fake();
        Sanctum::actingAs($admin);

        $this->postJson('/api/superadmin/relances-echeances/envoyer', [
            'annee_scolaire_id' => $annee->id,
            'ecole_id' => $ecole->id,
        ])->assertOk()
            ->assertJsonPath('resultat.factures_examinees', 1)
            ->assertJsonPath('resultat.relances_envoyees', 1);

        $factureA = $this->factureDe($annee, $eleve);
        $factureB = $this->factureDe($annee, $autreEleve);

        $this->assertDatabaseHas('relances_echeances', ['facture_id' => $factureA->id]);
        $this->assertDatabaseMissing('relances_echeances', ['facture_id' => $factureB->id]);

        $this->postJson('/api/superadmin/relances-echeances/envoyer', [
            'annee_scolaire_id' => $annee->id,
            'ecole_id' => $ecole->id,
            'classe_id' => $autreClasse->id,
        ])->assertStatus(422)
            ->assertJsonValidationErrors('classe_id');
    }

    public function test_reminder_history_is_paginated_filtered_and_protected(): void
    {
        ['admin' => $admin, 'parent' => $parent, 'annee' => $annee] = $this->makeContext();

        $this->creerRelance([
            'annee_scolaire_id' => $annee->id,
            'annee_nom' => $annee->nom,
            'facture_reference' => 'FAC-HIST-000001',
            'eleve_nom' => 'Dossou Alice',
            'type' => 'prochaine',
            'statut' => 'envoyee',
            'montant_solde' => 75000,
        ]);

        $this->creerRelance([
            'annee_scolaire_id' => $annee->id,
            'annee_nom' => $annee->nom,
            'facture_reference' => 'FAC-HIST-000002',
            'eleve_nom' => 'Koffi Bruno',
            'type' => 'retard',
            'statut' => 'echec',
            'montant_solde' => 50000,
            'envoye_le' => null,
            'erreur' => 'Connexion SMTP refusée.',
        ]);

        Sanctum::actingAs($admin);

        $this->getJson("/api/superadmin/relances-echeances?annee_scolaire_id={$annee->id}")
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('resume.nombre_total', 2)
            ->assertJsonPath('resume.nombre_envoyees', 1)
            ->assertJsonPath('resume.nombre_echecs', 1)
            ->assertJsonPath('resume.montant_relance', 75000)
            ->assertJsonPath('configuration.jours_avant', 7)
            ->assertJsonPath('configuration.cooldown_jours', 7);

        $this->getJson("/api/superadmin/relances-echeances?annee_scolaire_id={$annee->id}&statut=envoyee&type=prochaine&search=Alice")
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.facture_reference', 'FAC-HIST-000001')
            ->assertJsonPath('data.0.statut', 'envoyee')
            ->assertJsonPath('data.0.type', 'prochaine');

        $this->getJson('/api/superadmin/relances-echeances?statut=invalide')
            ->assertStatus(422)
            ->assertJsonValidationErrors('statut');

        Sanctum::actingAs($parent);

        $this->getJson('/api/superadmin/relances-echeances')->assertForbidden();
        $this->postJson('/api/superadmin/relances-echeances/envoyer', [
            'annee_scolaire_id' => $annee->id,
        ])->assertForbidden();

        auth()->forgetGuards();
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/superadmin/relances-echeances')->assertUnauthorized();
    }

    public function test_command_sends_reminders_for_the_active_year(): void
    {
        ['annee' => $annee, 'classe' => $classe] = $this->makeContext();

        $this->addFrais($annee, $classe, 'Frais de scolarité', 100000, now()->addDays(3)->toDateString());
        $this->genererFactures($annee);

        Notification::fake();

        $exitCode = Artisan::call('schoolpay:relancer-echeances');
        $output = Artisan::output();

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('Relances envoyées : 1', $output);
        $this->assertDatabaseCount('relances_echeances', 1);
    }

    public function test_command_respects_school_and_class_options(): void
    {
        ['annee' => $annee, 'ecole' => $ecole, 'classe' => $classe] = $this->makeContext();

        $autreEcole = Ecole::factory()->create();
        $autreClasse = Classe::factory()->create(['ecole_id' => $autreEcole->id]);
        $autreEleve = Eleve::factory()->forClasse($autreClasse)->create();

        $this->addFrais($annee, $classe, 'Frais de scolarité', 100000, now()->addDays(3)->toDateString());
        $this->addFrais($annee, $autreClasse, 'Frais de scolarité', 120000, now()->addDays(3)->toDateString());
        $this->genererFactures($annee);

        $factureA = $this->factureDe($annee, Eleve::where('classe_id', $classe->id)->firstOrFail());
        $factureB = $this->factureDe($annee, $autreEleve);

        Notification::fake();

        $exitCode = Artisan::call('schoolpay:relancer-echeances', [
            '--annee' => $annee->id,
            '--ecole' => $ecole->id,
            '--classe' => $classe->id,
        ]);

        $this->assertSame(0, $exitCode);
        $this->assertDatabaseHas('relances_echeances', ['facture_id' => $factureA->id]);
        $this->assertDatabaseMissing('relances_echeances', ['facture_id' => $factureB->id]);

        $exitCode = Artisan::call('schoolpay:relancer-echeances', [
            '--annee' => $annee->id,
            '--ecole' => $ecole->id,
            '--classe' => $autreClasse->id,
        ]);

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('n’appartient pas à cette école', Artisan::output());
        $this->assertDatabaseCount('relances_echeances', 1);
    }

    public function test_command_fails_without_an_active_school_year(): void
    {
        Notification::fake();

        $exitCode = Artisan::call('schoolpay:relancer-echeances');
        $output = Artisan::output();

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('Aucune année scolaire active', $output);
        Notification::assertNothingSent();
    }

    public function test_reminder_history_survives_invoice_deletion(): void
    {
        ['admin' => $admin, 'annee' => $annee, 'classe' => $classe, 'eleve' => $eleve] = $this->makeContext();

        $this->addFrais($annee, $classe, 'Frais de scolarité', 100000, now()->addDays(3)->toDateString());
        $this->genererFactures($annee);
        $facture = $this->factureDe($annee, $eleve);

        Notification::fake();
        Sanctum::actingAs($admin);

        $this->postJson('/api/superadmin/relances-echeances/envoyer', [
            'annee_scolaire_id' => $annee->id,
        ])->assertOk();

        $this->deleteJson("/api/superadmin/factures/{$facture->id}")->assertOk();

        $relance = RelanceEcheance::firstOrFail();

        $this->assertNull($relance->facture_id);
        $this->assertSame($facture->reference, $relance->facture_reference);
        $this->assertSame($annee->id, $relance->annee_scolaire_id);
    }
}
