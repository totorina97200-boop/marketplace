<?php

namespace Tests\Feature;

use App\Mail\GuestOrderConfirmation;
use App\Models\Boutique;
use App\Models\Commande;
use App\Models\DeliveryDestination;
use App\Models\DeliveryRate;
use App\Models\Facture;
use App\Models\LigneCommande;
use App\Models\PaiementBoutique;
use App\Models\Produit;
use App\Models\User;
use App\Notifications\CommandeEnregistree;
use App\Notifications\NouvelleCommandeCommercant;
use App\Services\CommissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class StripePaymentLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
            'services.stripe.currency' => 'eur',
            'services.stripe.secret' => 'sk_test_checkout',
            'services.stripe.webhook_secret' => 'whsec_test',
        ]);
    }

    public function test_webhook_requires_a_valid_signature_and_matching_paid_session(): void
    {
        $order = $this->createOrder();
        $session = $this->paidCheckoutSession($order['commande']);

        $this->assertDatabaseCount('factures', 0);
        $this->postStripeWebhook($session, 'evt_bad_signature', false)
            ->assertBadRequest();
        $this->postStripeWebhook(
            [...$session, 'id' => 'cs_forged'],
            'evt_wrong_session'
        )->assertServerError();
        $this->postStripeWebhook(
            [...$session, 'amount_total' => 2699],
            'evt_wrong_amount'
        )->assertServerError();
        $this->postStripeWebhook(
            [...$session, 'currency' => 'usd'],
            'evt_wrong_currency'
        )->assertServerError();
        $this->postStripeWebhook(
            [...$session, 'payment_status' => 'unpaid'],
            'evt_unpaid'
        )->assertOk();

        $this->assertSame('en_attente', $order['commande']->fresh()->statut_paiement);

        $this->postStripeWebhook($session, 'evt_paid')
            ->assertOk();
        $this->postStripeWebhook($session, 'evt_paid')
            ->assertOk()
            ->assertSeeText('Evenement deja traite.');

        $this->assertSame('paye', $order['commande']->fresh()->statut_paiement);
        $this->assertDatabaseHas('factures', [
            'commande_id' => $order['commande']->id,
            'status' => 'pending_legal_information',
        ]);
        $this->assertDatabaseMissing('factures', [
            'commande_id' => $order['commande']->id,
            'status' => 'issued',
        ]);
        $this->assertSame(
            1,
            $order['commande']->deliveryEvents()->where('stage', 'payment_confirmed')->count()
        );
        $this->assertSame(
            'paye',
            PaiementBoutique::where('commande_id', $order['commande']->id)->value('statut_paiement')
        );
        $this->assertDatabaseHas('stripe_webhook_events', [
            'stripe_event_id' => 'evt_paid',
            'status' => 'processed',
        ]);
    }

    public function test_signed_paid_webhook_issues_one_private_invoice_and_replay_does_not_duplicate_it(): void
    {
        Storage::fake('private');
        Mail::fake();
        Notification::fake([
            CommandeEnregistree::class,
            NouvelleCommandeCommercant::class,
        ]);
        $order = $this->createOrder(legalProfile: true);

        $this->assertDatabaseCount('factures', 0);
        $this->postStripeWebhook(
            $this->paidCheckoutSession($order['commande']),
            'evt_invoice_issued'
        )->assertOk();

        $facture = Facture::query()
            ->where('commande_id', $order['commande']->id)
            ->firstOrFail();
        $this->assertSame('issued', $facture->status);
        $this->assertTrue(Storage::disk('private')->exists($facture->storage_path));
        $this->assertStringStartsWith(
            '%PDF-',
            Storage::disk('private')->get($facture->storage_path)
        );
        $this->assertFalse(Storage::disk('public')->exists($facture->storage_path));

        $this->postStripeWebhook(
            $this->paidCheckoutSession($order['commande']),
            'evt_invoice_issued'
        )->assertOk();

        $this->assertDatabaseCount('factures', 1);
        Mail::assertSent(GuestOrderConfirmation::class);
        Notification::assertSentTo($order['customer'], CommandeEnregistree::class);
        Notification::assertSentTo($order['merchant'], NouvelleCommandeCommercant::class);
    }

    public function test_success_return_stays_pending_until_the_signed_webhook_confirms_payment(): void
    {
        $order = $this->createOrder();
        $successUrl = route('commandes.show', $order['commande']).'?paiement=retour';

        $this->actingAs($order['customer'])
            ->get($successUrl)
            ->assertOk()
            ->assertSee('Retour Stripe reçu : le paiement reste en attente de confirmation.')
            ->assertSee('En attente — aucun paiement confirmé');

        $this->assertSame('en_attente', $order['commande']->fresh()->statut_paiement);

        $this->postStripeWebhook(
            $this->paidCheckoutSession($order['commande']),
            'evt_success_return_paid'
        )->assertOk();

        $this->get($successUrl)
            ->assertOk()
            ->assertSee('Paiement confirmé par Stripe. Cette commande est payée.')
            ->assertSee('Payé — confirmé par Stripe');

        $this->assertSame('paye', $order['commande']->fresh()->statut_paiement);
    }

    public function test_failure_return_restores_guest_cart_without_changing_payment_or_stock(): void
    {
        $order = $this->createOrder(guest: true);
        $cart = [
            $order['product']->id => [
                'id' => $order['product']->id,
                'nom' => $order['product']->nom,
                'prix' => 27.0,
                'quantite' => 1,
                'image' => null,
                'stock' => 5,
            ],
        ];
        $stockBefore = $order['product']->stock;
        $expiresAt = $order['commande']->payment_expires_at;
        $url = route('paiements.echec', $order['commande']);

        $this->get($url)->assertForbidden();

        $this->withSession([
            'order_access_tokens.'.$order['commande']->id => $order['trackingToken'],
            'checkout_cancel_carts.'.$order['commande']->id => $cart,
        ])->get($url)
            ->assertOk()
            ->assertSee('Le paiement a échoué ou a été interrompu.')
            ->assertSee('La commande reste non payée.')
            ->assertSee(route('panier.index'), false)
            ->assertSee('Retour au panier');

        $this->assertSame($cart, session('panier'));
        $this->assertSame($stockBefore, $order['product']->fresh()->stock);
        $this->assertSame('en_attente', $order['commande']->fresh()->statut_paiement);
        $this->assertFalse($order['commande']->fresh()->stock_restitue);
        $this->assertSame(
            $expiresAt->toISOString(),
            $order['commande']->fresh()->payment_expires_at->toISOString()
        );
    }

    public function test_guest_cart_order_keeps_a_snapshot_for_the_failure_return(): void
    {
        $merchant = User::factory()->create(['role' => 'commercant']);
        $boutique = Boutique::create([
            'user_id' => $merchant->id,
            'nom' => 'Boutique Stripe',
            'slug' => 'boutique-'.Str::uuid(),
            'statut' => 'active',
        ]);
        $product = $boutique->produits()->create([
            'nom' => 'Produit Stripe',
            'slug' => 'produit-'.Str::uuid(),
            'prix' => 24.00,
            'stock' => 5,
            'actif' => true,
            'weight_grams' => 1000,
        ]);
        $destination = DeliveryDestination::where('code', 'MQ')->firstOrFail();
        $destination->update(['active' => true]);
        $rate = DeliveryRate::create([
            'destination_id' => $destination->id,
            'origin_code' => 'MQ',
            'mode' => 'normal',
            'label' => 'Grille manuelle test',
            'min_weight_grams' => 0,
            'max_weight_grams' => 30000,
            'min_quantity' => 1,
            'max_quantity' => 1000000,
            'base_fee' => 1,
            'fee_per_kg' => 2,
            'surcharge' => 0,
            'margin_percent' => 0,
            'minimum_days' => 1,
            'maximum_days' => 3,
            'cutoff_time' => '23:59:00',
            'service_days' => [1, 2, 3, 4, 5, 6, 7],
            'daily_capacity' => 50,
            'active' => true,
        ]);
        $cart = [
            $product->id => [
                'id' => $product->id,
                'nom' => $product->nom,
                'prix' => 24.0,
                'quantite' => 1,
                'image' => null,
                'stock' => 5,
            ],
        ];

        $this->withSession(['panier' => $cart])
            ->postJson(route('commandes.delivery-rates'), [
                'destination_code' => 'MQ',
                'delivery_mode' => 'normal',
                'ville' => 'Fort-de-France',
                'code_postal' => '97200',
            ])
            ->assertOk();

        $this->post(route('commandes.store'), [
            'first_name' => 'Sam',
            'last_name' => 'Client',
            'email' => 'sam@example.test',
            'telephone' => '0696000000',
            'adresse' => '1 rue du Centre',
            'code_postal' => '97200',
            'ville' => 'Fort-de-France',
            'destination_code' => 'MQ',
            'delivery_mode' => 'normal',
        ])->assertRedirect();

        $commande = Commande::latest('id')->firstOrFail();

        $this->assertSame($cart, session('checkout_cancel_carts.'.$commande->id));
        $this->assertNull(session('panier'));
        $this->assertSame(4, $product->fresh()->stock);

        $this->get(route('paiements.echec', $commande))
            ->assertOk()
            ->assertSee(route('panier.index'), false);

        $this->assertSame($cart, session('panier'));
        $this->assertSame('en_attente', $commande->fresh()->statut_paiement);
        $this->assertFalse($commande->fresh()->stock_restitue);
        $this->assertSame(4, $product->fresh()->stock);
    }

    /**
     * @return array{customer: ?User, merchant: User, commande: Commande, product: Produit, trackingToken: string}
     */
    private function createOrder(bool $guest = false, bool $legalProfile = false): array
    {
        $customer = $guest ? null : User::factory()->create();
        $merchant = User::factory()->create(['role' => 'commercant']);
        $boutique = Boutique::create([
            'user_id' => $merchant->id,
            'nom' => 'Boutique Stripe',
            'slug' => 'boutique-'.Str::uuid(),
            'statut' => 'active',
            'legal_name' => $legalProfile ? 'Vendeur légal test' : null,
            'address_line_1' => $legalProfile ? '1 rue du Marché' : null,
            'address_postal_code' => $legalProfile ? '97200' : null,
            'address_city' => $legalProfile ? 'Fort-de-France' : null,
            'address_country' => $legalProfile ? 'Martinique' : null,
        ]);
        $product = $boutique->produits()->create([
            'nom' => 'Produit Stripe',
            'slug' => 'produit-'.Str::uuid(),
            'prix' => 27.00,
            'stock' => 5,
            'actif' => true,
        ]);
        $trackingToken = Str::random(64);
        $commande = Commande::create([
            'numero' => 'CMD-'.Str::upper(Str::random(10)),
            'user_id' => $customer?->id,
            'customer_email' => $customer?->email ?? 'invite@example.test',
            'tracking_token' => $trackingToken,
            'tracking_token_hash' => hash('sha256', $trackingToken),
            'total' => 27.00,
            'items_subtotal' => 27.00,
            'delivery_fee' => 0,
            'currency' => 'eur',
            'statut' => 'en_attente',
            'statut_paiement' => 'en_attente',
            'payment_expires_at' => now()->addHour(),
            'stock_restitue' => false,
            'stripe_checkout_session_id' => 'cs_test_'.Str::uuid(),
        ]);
        LigneCommande::create([
            'commande_id' => $commande->id,
            'produit_id' => $product->id,
            'boutique_id' => $boutique->id,
            'quantite' => 1,
            'prix_unitaire' => 27.00,
        ]);

        app(CommissionService::class)->enregistrerPaiementsBoutiques($commande);

        return compact('customer', 'merchant', 'commande', 'product', 'trackingToken');
    }

    /**
     * @return array<string, mixed>
     */
    private function paidCheckoutSession(Commande $commande): array
    {
        return [
            'id' => $commande->stripe_checkout_session_id,
            'payment_status' => 'paid',
            'payment_intent' => 'pi_'.$commande->id,
            'metadata' => ['commande_id' => (string) $commande->id],
            'client_reference_id' => (string) $commande->id,
            'amount_total' => 2700,
            'currency' => 'eur',
        ];
    }

    /**
     * @param  array<string, mixed>  $session
     */
    private function postStripeWebhook(
        array $session,
        string $eventId,
        bool $validSignature = true
    ): TestResponse {
        $body = json_encode([
            'id' => $eventId,
            'object' => 'event',
            'api_version' => '2025-03-31.basil',
            'created' => now()->timestamp,
            'data' => ['object' => $session],
            'livemode' => false,
            'pending_webhooks' => 1,
            'type' => 'checkout.session.completed',
        ], JSON_THROW_ON_ERROR);
        $timestamp = (string) now()->timestamp;
        $signature = hash_hmac(
            'sha256',
            $timestamp.'.'.$body,
            'whsec_test'
        );

        if (! $validSignature) {
            $signature = 'invalid';
        }

        return $this->call('POST', route('stripe.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => 't='.$timestamp.',v1='.$signature,
        ], $body);
    }
}
