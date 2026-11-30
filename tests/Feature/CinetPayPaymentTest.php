<?php

namespace Tests\Feature;

use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\Ecole;
use App\Models\Eleve;
use App\Models\Paiement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Parcours de paiement en ligne, du guichet simulé à CinetPay.
 *
 * Principe testé de bout en bout : le navigateur ne fait jamais autorité.
 * Le retour utilisateur et le webhook ne sont que des signaux ; le statut
 * est toujours relu auprès du prestataire (ou confirmé par le service de
 * simulation) avant d'être enregistré.
 *
 * Couvre notamment :
 *  - la configuration publique sans secret et l'indisponibilité propre
 *    lorsqu'un pilote est mal configuré ;
 *  - l'obligation d'un téléphone vérifié et le respect des bornes de montant ;
 *  - la signature des URLs de simulation et le refus d'une URL altérée ;
 *  - l'isolation des statuts par parent ;
 *  - le verrouillage du statut des paiements en ligne côté super admin ;
 *  - la validation du jeton de webhook, la cohérence de la transaction et la
 *    non-régression d'un paiement validé ;
 *  - la redirection de retour sans création d'accès pour une référence
 *    inconnue.
 */
class CinetPayPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        config([
            'schoolpay.paiement.driver' => 'simulation',
            'schoolpay.paiement.devise' => 'XOF',
            'schoolpay.paiement.montant_min' => 1000,
            'schoolpay.paiement.montant_max' => 2500000,
            'schoolpay.paiement.cooldown_verification_secondes' => 0,
        ]);
    }

    /**
     * @return array{parent: User, ecole: Ecole, classe: Classe, eleve: Eleve, annee: AnneeScolaire}
     */
    private function makeContexte(): array
    {
        $parent = User::factory()->telephoneVerified()->create([
            'role' => 'parent',
            'nom' => 'Aminata Diallo',
            'telephone' => '69000000',
        ]);
        $ecole = Ecole::factory()->create(['nom' => 'École Les Palmiers']);
        $classe = Classe::factory()->create([
            'ecole_id' => $ecole->id,
            'nom' => 'CM2 A',
        ]);
        $eleve = Eleve::factory()->forClasse($classe)->create([
            'parent_id' => $parent->id,
            'nom' => 'Diallo',
            'prenom' => 'Aminata',
        ]);
        $annee = AnneeScolaire::create([
            'nom' => '2026-2027',
            'date_debut' => '2026-09-01',
            'date_fin' => '2027-06-30',
            'active' => true,
        ]);

        return compact('parent', 'ecole', 'classe', 'eleve', 'annee');
    }

    /**
     * @param  array<string, mixed>  $surcharges
     */
    private function creerPaiementCinetPay(array $contexte, array $surcharges = []): Paiement
    {
        return Paiement::create(array_merge([
            'parent_id' => $contexte['parent']->id,
            'eleve_id' => $contexte['eleve']->id,
            'ecole_id' => $contexte['ecole']->id,
            'classe_id' => $contexte['classe']->id,
            'annee_scolaire_id' => $contexte['annee']->id,
            'montant' => 5000,
            'devise' => 'XOF',
            'statut' => 'en_attente',
            'reference_transaction' => 'SP-'.Str::upper((string) Str::ulid()),
            'mode_paiement' => 'mobile_money',
            'prestataire' => 'cinetpay',
            'prestataire_transaction_id' => 'CP-TX-1',
            'telephone_paiement' => '+22369000000',
            'date_paiement' => null,
            'initie_le' => now(),
            'prestataire_meta' => [
                'initiation' => [
                    'notify_token' => 'notify-token-secret',
                    'transaction_id' => 'CP-TX-1',
                ],
            ],
        ], $surcharges));
    }

    private function configurerCinetPay(): void
    {
        config([
            'schoolpay.paiement.driver' => 'cinetpay',
            'schoolpay.paiement.cinetpay.api_key' => 'sk_test_schoolpay',
            'schoolpay.paiement.cinetpay.api_password' => 'secret-test',
            'schoolpay.paiement.cinetpay.environnement' => 'sandbox',
            'schoolpay.paiement.cinetpay.base_url' => null,
            'schoolpay.paiement.cinetpay.pays' => 'ML',
            'schoolpay.paiement.cinetpay.devise' => 'XOF',
            'schoolpay.paiement.cinetpay.canal' => null,
        ]);
    }

    public function test_la_configuration_simulation_est_publique_et_sans_secret(): void
    {
        $response = $this->getJson('/api/paiements/configuration')
            ->assertOk()
            ->assertJsonPath('driver', 'simulation')
            ->assertJsonPath('simulation', true)
            ->assertJsonPath('disponible', true)
            ->assertJsonPath('devise', 'XOF')
            ->assertJsonPath('montant_min', 1000)
            ->assertJsonPath('montant_max', 2500000);

        $this->assertArrayNotHasKey('api_key', $response->json());
        $this->assertArrayNotHasKey('api_password', $response->json());
    }

    public function test_la_configuration_cinetpay_incomplete_reste_indisponible_sans_fuite(): void
    {
        config([
            'schoolpay.paiement.driver' => 'cinetpay',
            'schoolpay.paiement.cinetpay.api_key' => null,
            'schoolpay.paiement.cinetpay.api_password' => null,
        ]);

        $response = $this->getJson('/api/paiements/configuration')
            ->assertOk()
            ->assertJsonPath('driver', 'cinetpay')
            ->assertJsonPath('disponible', false);

        $this->assertNotEmpty($response->json('message'));
        $this->assertArrayNotHasKey('api_key', $response->json());
        $this->assertArrayNotHasKey('api_password', $response->json());
    }

    public function test_un_telephone_non_verifie_bloque_l_initiation_du_paiement(): void
    {
        ['parent' => $parent, 'ecole' => $ecole, 'classe' => $classe, 'eleve' => $eleve] = $this->makeContexte();
        $parent->forceFill(['telephone_verified_at' => null])->save();

        Sanctum::actingAs($parent);

        $this->postJson('/api/parent/paiements/payer', [
            'eleve_id' => $eleve->id,
            'ecole_id' => $ecole->id,
            'classe_id' => $classe->id,
            'montant' => 5000,
        ])->assertForbidden()
            ->assertJsonPath('code', 'telephone_not_verified');

        $this->assertDatabaseCount('paiements', 0);
    }

    public function test_l_initiation_simulation_cree_un_paiement_en_attente_et_une_url_signee(): void
    {
        ['parent' => $parent, 'ecole' => $ecole, 'classe' => $classe, 'eleve' => $eleve, 'annee' => $annee] = $this->makeContexte();

        Sanctum::actingAs($parent);

        $response = $this->postJson('/api/parent/paiements/payer', [
            'eleve_id' => $eleve->id,
            'ecole_id' => $ecole->id,
            'classe_id' => $classe->id,
            'montant' => 5000,
            'mode_paiement' => 'orange_money',
        ])->assertCreated()
            ->assertJsonPath('simulation', true)
            ->assertJsonPath('paiement.statut', 'en_attente')
            ->assertJsonPath('paiement.prestataire', 'simulation')
            ->assertJsonPath('paiement.montant', '5000.00');

        $url = (string) $response->json('paiement_url');

        $this->assertStringContainsString('/api/paiements/simulation/', $url);
        $this->assertStringContainsString('signature=', $url);

        $paiement = Paiement::firstOrFail();

        $this->assertSame('simulation', $paiement->prestataire);
        $this->assertSame('SIM-'.$paiement->reference_transaction, $paiement->prestataire_transaction_id);
        $this->assertSame('XOF', $paiement->devise);
        $this->assertSame('orange_money', $paiement->mode_paiement);
        $this->assertSame('+22369000000', $paiement->telephone_paiement);
        $this->assertSame($annee->id, $paiement->annee_scolaire_id);
        $this->assertNotNull($paiement->initie_le);
        $this->assertNull($paiement->date_paiement);
        $this->assertSame($url, $paiement->prestataire_meta['initiation_url']);
    }

    public function test_les_bornes_de_montant_sont_appliquees_avant_toute_creation(): void
    {
        ['parent' => $parent, 'ecole' => $ecole, 'classe' => $classe, 'eleve' => $eleve] = $this->makeContexte();

        Sanctum::actingAs($parent);

        foreach ([999, 2500001, 5000.5] as $montant) {
            $this->postJson('/api/parent/paiements/payer', [
                'eleve_id' => $eleve->id,
                'ecole_id' => $ecole->id,
                'classe_id' => $classe->id,
                'montant' => $montant,
            ])->assertStatus(422)
                ->assertJsonValidationErrors('montant');
        }

        $this->assertDatabaseCount('paiements', 0);
    }

    public function test_le_guichet_simulation_signe_permet_de_confirmer_un_succes(): void
    {
        ['parent' => $parent, 'ecole' => $ecole, 'classe' => $classe, 'eleve' => $eleve] = $this->makeContexte();

        Sanctum::actingAs($parent);

        $url = (string) $this->postJson('/api/parent/paiements/payer', [
            'eleve_id' => $eleve->id,
            'ecole_id' => $ecole->id,
            'classe_id' => $classe->id,
            'montant' => 5000,
        ])->assertCreated()->json('paiement_url');

        $paiement = Paiement::firstOrFail();

        $this->get($url)
            ->assertOk()
            ->assertSee($paiement->reference_transaction)
            ->assertSee('Guichet de paiement simulé');

        $this->post($url, ['resultat' => 'succes'])
            ->assertRedirect()
            ->assertRedirectContains('/parent?')
            ->assertRedirectContains('paiement_statut=valide');

        $paiement->refresh();

        $this->assertSame('valide', $paiement->statut);
        $this->assertNotNull($paiement->date_paiement);
        $this->assertNotNull($paiement->confirme_le);
        $this->assertSame('succes', $paiement->prestataire_meta['simulation']['resultat']);

        // La page finale ne doit plus proposer le formulaire et doit fournir
        // un lien de retour valide, sans bouton imbriqué dans un lien.
        $this->get($url)
            ->assertOk()
            ->assertSee('Retour à mon espace parent')
            ->assertSee('button-link', false)
            ->assertDontSee('Simuler un paiement réussi')
            ->assertDontSee('<button type="button" class="success">Retour', false);
    }

    public function test_un_refus_simule_est_definitif_et_ne_peut_pas_devenir_un_succes(): void
    {
        ['parent' => $parent, 'ecole' => $ecole, 'classe' => $classe, 'eleve' => $eleve] = $this->makeContexte();

        Sanctum::actingAs($parent);

        $url = (string) $this->postJson('/api/parent/paiements/payer', [
            'eleve_id' => $eleve->id,
            'ecole_id' => $ecole->id,
            'classe_id' => $classe->id,
            'montant' => 5000,
        ])->assertCreated()->json('paiement_url');

        $this->post($url, ['resultat' => 'echec'])->assertRedirect();

        $paiement = Paiement::firstOrFail();
        $this->assertSame('echoue', $paiement->statut);

        $this->post($url, ['resultat' => 'succes'])->assertRedirect();
        $this->assertSame('echoue', $paiement->fresh()->statut);
    }

    public function test_une_url_de_simulation_alteree_est_refusee(): void
    {
        ['parent' => $parent, 'ecole' => $ecole, 'classe' => $classe, 'eleve' => $eleve] = $this->makeContexte();

        Sanctum::actingAs($parent);

        $url = (string) $this->postJson('/api/parent/paiements/payer', [
            'eleve_id' => $eleve->id,
            'ecole_id' => $ecole->id,
            'classe_id' => $classe->id,
            'montant' => 5000,
        ])->assertCreated()->json('paiement_url');

        $urlAlteree = preg_replace(
            '/signature=[^&]+/',
            'signature='.str_repeat('0', 64),
            $url
        );

        $this->get($urlAlteree)->assertForbidden();
        $this->assertSame('en_attente', Paiement::firstOrFail()->statut);
    }

    public function test_le_statut_d_un_paiement_est_reserve_a_son_parent(): void
    {
        $contexte = $this->makeContexte();
        $autreParent = User::factory()->telephoneVerified()->create(['role' => 'parent']);
        $paiement = $this->creerPaiementCinetPay($contexte);

        Sanctum::actingAs($autreParent);

        $this->getJson('/api/parent/paiements/'.$paiement->reference_transaction.'/statut')
            ->assertNotFound();
    }

    public function test_le_statut_simulation_reste_en_attente_sans_confirmation(): void
    {
        ['parent' => $parent, 'ecole' => $ecole, 'classe' => $classe, 'eleve' => $eleve, 'annee' => $annee] = $this->makeContexte();

        $paiement = Paiement::create([
            'parent_id' => $parent->id,
            'eleve_id' => $eleve->id,
            'ecole_id' => $ecole->id,
            'classe_id' => $classe->id,
            'annee_scolaire_id' => $annee->id,
            'montant' => 5000,
            'devise' => 'XOF',
            'statut' => 'en_attente',
            'reference_transaction' => 'SP-'.Str::upper((string) Str::ulid()),
            'mode_paiement' => 'mobile_money',
            'prestataire' => 'simulation',
            'prestataire_transaction_id' => null,
            'telephone_paiement' => '+22369000000',
            'date_paiement' => null,
            'initie_le' => now(),
        ]);

        Sanctum::actingAs($parent);

        $this->getJson('/api/parent/paiements/'.$paiement->reference_transaction.'/statut')
            ->assertOk()
            ->assertJsonPath('statut', 'en_attente')
            ->assertJsonPath('paiement.statut', 'en_attente');
    }

    public function test_le_statut_accepte_une_ancienne_reference_avec_underscore(): void
    {
        ['parent' => $parent, 'ecole' => $ecole, 'classe' => $classe, 'eleve' => $eleve, 'annee' => $annee] = $this->makeContexte();

        $paiement = Paiement::create([
            'parent_id' => $parent->id,
            'eleve_id' => $eleve->id,
            'ecole_id' => $ecole->id,
            'classe_id' => $classe->id,
            'annee_scolaire_id' => $annee->id,
            'montant' => 5000,
            'devise' => 'XOF',
            'statut' => 'en_attente',
            'reference_transaction' => 'SCHOOLPAY_ABC123_1234567890',
            'mode_paiement' => 'mobile_money',
            'prestataire' => null,
            'telephone_paiement' => '+22369000000',
            'date_paiement' => null,
        ]);

        Sanctum::actingAs($parent);

        $this->getJson('/api/parent/paiements/'.$paiement->reference_transaction.'/statut')
            ->assertOk()
            ->assertJsonPath('statut', 'en_attente');
    }

    public function test_le_superadmin_ne_peut_pas_modifier_le_statut_d_un_paiement_en_ligne(): void
    {
        $contexte = $this->makeContexte();
        $admin = User::factory()->superadmin()->create();
        $paiement = $this->creerPaiementCinetPay($contexte);

        Sanctum::actingAs($admin);

        $this->putJson("/api/superadmin/paiements/{$paiement->id}/statut", [
            'statut' => 'valide',
        ])->assertStatus(409)
            ->assertJsonPath('code', 'paiement_statut_verrouille');

        $this->assertSame('en_attente', $paiement->fresh()->statut);
    }

    public function test_l_initiation_cinetpay_envoie_les_bons_parametres_et_stocke_le_jeton(): void
    {
        ['parent' => $parent, 'ecole' => $ecole, 'classe' => $classe, 'eleve' => $eleve] = $this->makeContexte();
        $this->configurerCinetPay();

        Http::fake([
            'https://api.cinetpay.net/v1/oauth/login' => Http::response([
                'code' => 200,
                'status' => 'OK',
                'access_token' => 'jwt-test',
                'expires_in' => 300,
            ]),
            'https://api.cinetpay.net/v1/payment' => function ($request) {
                return Http::response([
                    'code' => 201,
                    'status' => 'INITIATED',
                    'merchant_transaction_id' => $request['merchant_transaction_id'],
                    'transaction_id' => 'CP-TX-INIT',
                    'notify_token' => 'notify-token-init',
                    'payment_token' => 'payment-token-init',
                    'payment_url' => 'https://secure.cinetpay.net/checkout/abc',
                    'details' => [
                        'code' => 201,
                        'status' => 'INITIATED',
                        'message' => 'OK',
                        'must_be_redirected' => true,
                    ],
                ], 201);
            },
        ]);

        Sanctum::actingAs($parent);

        $response = $this->postJson('/api/parent/paiements/payer', [
            'eleve_id' => $eleve->id,
            'ecole_id' => $ecole->id,
            'classe_id' => $classe->id,
            'montant' => 5000,
            'mode_paiement' => 'mobile_money',
        ])->assertCreated()
            ->assertJsonPath('simulation', false)
            ->assertJsonPath('paiement_url', 'https://secure.cinetpay.net/checkout/abc');

        $paiement = Paiement::firstOrFail();

        $this->assertSame('cinetpay', $paiement->prestataire);
        $this->assertSame('CP-TX-INIT', $paiement->prestataire_transaction_id);
        $this->assertSame('notify-token-init', $paiement->prestataire_meta['initiation']['notify_token']);
        $this->assertSame('https://secure.cinetpay.net/checkout/abc', $paiement->prestataire_meta['initiation_url']);

        Http::assertSent(function ($request) use ($paiement) {
            return $request->method() === 'POST'
                && $request->url() === 'https://api.cinetpay.net/v1/payment'
                && $request['amount'] === 5000
                && $request['currency'] === 'XOF'
                && $request['merchant_transaction_id'] === $paiement->reference_transaction
                && str_contains($request['success_url'], '/api/paiements/retour?reference=')
                && str_contains($request['notify_url'], '/api/paiements/webhook/cinetpay')
                && $request['client_phone_number'] === '+22369000000';
        });
    }

    public function test_le_webhook_refuse_un_jeton_invalide_sans_appeler_cinetpay(): void
    {
        $contexte = $this->makeContexte();
        $this->configurerCinetPay();
        Http::fake();

        $paiement = $this->creerPaiementCinetPay($contexte);

        $this->postJson('/api/paiements/webhook/cinetpay', [
            'notify_token' => 'jeton-invalide',
            'merchant_transaction_id' => $paiement->reference_transaction,
            'transaction_id' => 'CP-TX-1',
        ])->assertUnauthorized();

        Http::assertNothingSent();
        $this->assertSame('en_attente', $paiement->fresh()->statut);
    }

    public function test_le_webhook_refuse_une_transaction_incoherente(): void
    {
        $contexte = $this->makeContexte();
        $this->configurerCinetPay();
        Http::fake();

        $paiement = $this->creerPaiementCinetPay($contexte);

        $this->postJson('/api/paiements/webhook/cinetpay', [
            'notify_token' => 'notify-token-secret',
            'merchant_transaction_id' => $paiement->reference_transaction,
            'transaction_id' => 'CP-AUTRE',
        ])->assertStatus(409);

        Http::assertNothingSent();
        $this->assertSame('en_attente', $paiement->fresh()->statut);
    }

    public function test_le_webhook_confirme_le_statut_canonique_cinetpay(): void
    {
        $contexte = $this->makeContexte();
        $this->configurerCinetPay();

        $paiement = $this->creerPaiementCinetPay($contexte);

        Http::fake([
            'https://api.cinetpay.net/v1/oauth/login' => Http::response([
                'code' => 200,
                'status' => 'OK',
                'access_token' => 'jwt-test',
                'expires_in' => 300,
            ]),
            'https://api.cinetpay.net/v1/payment/'.$paiement->reference_transaction => Http::response([
                'code' => 200,
                'status' => 'SUCCESS',
                'merchant_transaction_id' => $paiement->reference_transaction,
                'transaction_id' => 'CP-TX-1',
                'amount' => 5000,
                'currency' => 'XOF',
            ]),
        ]);

        $this->postJson('/api/paiements/webhook/cinetpay', [
            'notify_token' => 'notify-token-secret',
            'merchant_transaction_id' => $paiement->reference_transaction,
            'transaction_id' => 'CP-TX-1',
        ])->assertOk();

        $paiement->refresh();

        $this->assertSame('valide', $paiement->statut);
        $this->assertNotNull($paiement->date_paiement);
        $this->assertNotNull($paiement->confirme_le);
        $this->assertSame('SUCCESS', $paiement->prestataire_meta['verification']['statut']);
    }

    public function test_un_montant_cinetpay_different_laisse_le_paiement_en_attente(): void
    {
        $contexte = $this->makeContexte();
        $this->configurerCinetPay();

        $paiement = $this->creerPaiementCinetPay($contexte);

        Http::fake([
            'https://api.cinetpay.net/v1/oauth/login' => Http::response([
                'code' => 200,
                'status' => 'OK',
                'access_token' => 'jwt-test',
                'expires_in' => 300,
            ]),
            'https://api.cinetpay.net/v1/payment/'.$paiement->reference_transaction => Http::response([
                'code' => 200,
                'status' => 'SUCCESS',
                'merchant_transaction_id' => $paiement->reference_transaction,
                'transaction_id' => 'CP-TX-1',
                'amount' => 999999,
                'currency' => 'XOF',
            ]),
        ]);

        $this->postJson('/api/paiements/webhook/cinetpay', [
            'notify_token' => 'notify-token-secret',
            'merchant_transaction_id' => $paiement->reference_transaction,
            'transaction_id' => 'CP-TX-1',
        ])->assertOk();

        $paiement->refresh();

        $this->assertSame('en_attente', $paiement->statut);
        $this->assertStringContainsString('montant', (string) $paiement->derniere_erreur);
    }

    public function test_un_paiement_valide_ne_redescend_jamais_vers_echoue(): void
    {
        $contexte = $this->makeContexte();
        $this->configurerCinetPay();

        $paiement = $this->creerPaiementCinetPay($contexte, [
            'statut' => 'valide',
            'date_paiement' => now(),
            'confirme_le' => now(),
        ]);

        Http::fake();

        $this->postJson('/api/paiements/webhook/cinetpay', [
            'notify_token' => 'notify-token-secret',
            'merchant_transaction_id' => $paiement->reference_transaction,
            'transaction_id' => 'CP-TX-1',
        ])->assertOk();

        Http::assertNothingSent();
        $this->assertSame('valide', $paiement->fresh()->statut);
    }

    public function test_le_retour_navigateur_verifie_le_statut_et_redirige_le_parent(): void
    {
        $contexte = $this->makeContexte();
        $this->configurerCinetPay();

        $paiement = $this->creerPaiementCinetPay($contexte);

        Http::fake([
            'https://api.cinetpay.net/v1/oauth/login' => Http::response([
                'code' => 200,
                'status' => 'OK',
                'access_token' => 'jwt-test',
                'expires_in' => 300,
            ]),
            'https://api.cinetpay.net/v1/payment/'.$paiement->reference_transaction => Http::response([
                'code' => 200,
                'status' => 'SUCCESS',
                'merchant_transaction_id' => $paiement->reference_transaction,
                'transaction_id' => 'CP-TX-1',
                'amount' => 5000,
                'currency' => 'XOF',
            ]),
        ]);

        $this->get('/api/paiements/retour?reference='.$paiement->reference_transaction)
            ->assertRedirect()
            ->assertRedirectContains('/parent?')
            ->assertRedirectContains('paiement_ref='.$paiement->reference_transaction)
            ->assertRedirectContains('paiement_statut=valide');

        $this->assertSame('valide', $paiement->fresh()->statut);
    }

    public function test_le_retour_avec_une_reference_inconnue_ne_cree_aucun_acces(): void
    {
        Http::fake();

        $reference = 'SP-'.Str::upper((string) Str::ulid());

        $this->get('/api/paiements/retour?reference='.$reference)
            ->assertRedirect()
            ->assertRedirectContains('paiement_statut=introuvable');

        Http::assertNothingSent();
        $this->assertDatabaseCount('paiements', 0);
    }
}
