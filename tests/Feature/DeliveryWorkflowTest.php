<?php

namespace Tests\Feature;

use App\Mail\GuestOrderConfirmation;
use App\Models\Boutique;
use App\Models\Commande;
use App\Models\CommandeDocument;
use App\Models\DeliveryDestination;
use App\Models\DeliveryEvent;
use App\Models\DeliveryEventType;
use App\Models\DeliveryPackage;
use App\Models\DeliveryPackageLine;
use App\Models\DeliveryRate;
use App\Models\DeliveryRateSupplement;
use App\Models\DeliverySetting;
use App\Models\LegalAcceptance;
use App\Models\LigneCommande;
use App\Models\PaiementBoutique;
use App\Models\Produit;
use App\Models\ProduitVariante;
use App\Models\StripeFinancialAllocation;
use App\Models\StripeFinancialRecord;
use App\Models\User;
use App\Services\DeliveryQuoteService;
use App\Services\ExchangeRateService;
use App\Services\TransfertStripeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
use Tests\Support\CreatesPublishedLegalDocuments;

class DeliveryWorkflowTest extends TestCase
{
    use RefreshDatabase;
    use CreatesPublishedLegalDocuments;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
    }

    public function test_free_delivery_threshold_is_country_specific_and_express_is_paid_by_default(): void
    {
        $product = $this->product();
        $service = app(DeliveryQuoteService::class);
        $destinations = DeliveryDestination::whereIn('code', ['MQ', 'FR', 'DM'])->get()->keyBy('code');

        foreach (['MQ', 'FR', 'DM'] as $code) {
            $destination = $destinations->get($code);
            $destination->update([
                'active' => true,
                'normal_free_threshold_eur' => $code === 'MQ' ? 200 : 150,
            ]);
            $this->rate($destination, 'normal');
        }
        $this->rate($destinations->get('MQ'), 'express');

        foreach ([100.00, 149.99, 150.00, 200.00] as $subtotal) {
            $product->update(['prix' => $subtotal]);

            foreach (['MQ', 'FR', 'DM'] as $code) {
                $quote = $service->quote(
                    $code,
                    'Fort-de-France',
                    'normal',
                    [['produit' => $product->fresh(), 'quantite' => 1]]
                );
                $threshold = $code === 'MQ' ? 200 : 150;

                $this->assertSame(
                    $subtotal >= $threshold ? 0.0 : 3.0,
                    $quote['fee'],
                    "{$code} normal at product subtotal {$subtotal}"
                );
            }

            $expressQuote = $service->quote(
                'MQ',
                'Fort-de-France',
                'express',
                [['produit' => $product->fresh(), 'quantite' => 1]]
            );
            $this->assertSame(3.0, $expressQuote['fee']);
        }
    }

    public function test_destinations_are_seeded_but_not_deliverable_until_configured(): void
    {
        foreach (['MQ', 'GP', 'SX', 'BL', 'DM', 'LC', 'BB', 'AG', 'KN', 'VC', 'GD', 'TT', 'JM', 'DO', 'HT', 'CU', 'PR', 'BS', 'FR', 'DE', 'GB'] as $code) {
            $this->assertDatabaseHas('delivery_destinations', [
                'code' => $code,
                'active' => false,
            ]);
        }

        $this->assertDatabaseHas('delivery_destinations', [
            'code' => 'MQ',
            'region' => 'Caraïbes',
            'classification' => 'Territoire français',
        ]);
    }

    public function test_daily_delivery_capacity_uses_the_martinique_calendar_day(): void
    {
        config(['services.delivery.timezone' => 'America/Martinique']);
        $this->travelTo(Carbon::parse('2026-12-20 02:00:00', 'UTC'));

        $product = $this->product();
        $destination = DeliveryDestination::where('code', 'MQ')->firstOrFail();
        $destination->update(['active' => true]);
        $rate = $this->rate($destination, 'normal', ['daily_capacity' => 1]);
        $commande = Commande::create([
            'numero' => 'CAP-'.Str::uuid(),
            'total' => 25.00,
            'delivery_rate_id' => $rate->id,
            'statut' => 'en_attente',
            'statut_paiement' => 'en_attente',
        ]);
        DB::table('commandes')
            ->where('id', $commande->id)
            ->update(['created_at' => '2026-12-20 01:00:00']);

        try {
            app(DeliveryQuoteService::class)->quote(
                'MQ',
                'Fort-de-France',
                'normal',
                [['produit' => $product, 'quantite' => 1]]
            );
            $this->fail('The local delivery day capacity must count UTC timestamps after midnight.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('livraison', $exception->errors());
        }
    }

    public function test_guest_can_buy_directly_without_changing_cart_and_webhook_confirms_payment(): void
    {
        Mail::fake();
        config([
            'services.stripe.currency' => 'eur',
            'services.stripe.secret' => 'sk_test_checkout',
            'services.stripe.webhook_secret' => 'whsec_guest_test',
        ]);
        $product = $this->product(['prix' => 24.00]);
        $cartProduct = $this->product(['prix' => 12.00]);
        $destination = DeliveryDestination::where('code', 'MQ')->firstOrFail();
        $destination->update(['active' => true]);
        $this->rate($destination, 'normal');
        DeliverySetting::updateOrCreate(['key' => 'fedex_enabled'], ['value' => '1']);
        Http::fake();
        $cart = [$cartProduct->id => [
            'id' => $cartProduct->id,
            'nom' => $cartProduct->nom,
            'prix' => (float) $cartProduct->prix,
            'quantite' => 1,
            'stock' => $cartProduct->stock,
        ]];

        $this->withSession(['panier' => $cart])
            ->get(route('produits.show', $product))
            ->assertOk()
            ->assertSee('Payer maintenant')
            ->assertSee('name="quantite"', false);

        $this->withSession(['panier' => $cart])
            ->from(route('produits.show', $product))
            ->post(route('panier.acheter-direct', $product), [
                'quantite' => 2,
                'prix' => 0.01,
            ])
            ->assertRedirect(route('commandes.create', ['source' => 'direct']))
            ->assertSessionHas('panier', $cart);

        $this->get(route('commandes.create', ['source' => 'direct']))
            ->assertOk()
            ->assertSee('Frais de livraison')
            ->assertDontSee('Calculer un devis')
            ->assertDontSee('Demander un devis');

        $this->postJson(route('commandes.delivery-rates'), [
            'destination_code' => 'MQ',
            'delivery_mode' => 'normal',
            'ville' => 'Fort-de-France',
            'code_postal' => '97200',
            'prix' => 0.01,
        ])
            ->assertOk()
            ->assertJsonPath('items_subtotal', 48)
            ->assertJsonPath('total', 53);

        $this->post(route('commandes.store'), [
            'first_name' => 'Sam',
            'last_name' => 'Client',
            'email' => 'sam@example.test',
            'telephone' => '0696000000',
            'adresse' => '1 rue du Centre',
            'complement_adresse' => 'Bâtiment A',
            'code_postal' => '97200',
            'ville' => 'Fort-de-France',
            'destination_code' => 'MQ',
            'delivery_mode' => 'normal',
            'prix' => 0.01,
        ])->assertRedirect();

        $commande = Commande::latest('id')->firstOrFail();
        $this->assertNull($commande->user_id);
        $this->assertSame('sam@example.test', $commande->customer_email);
        $this->assertDatabaseMissing('users', ['email' => 'sam@example.test']);
        $this->assertSame('53.00', $commande->total);
        $this->assertSame('4.80', $commande->commission_plateforme);
        $this->assertSame('43.20', $commande->montant_commercants);
        $this->assertSame('en_attente', $commande->statut_paiement);
        $this->assertSame(3, $product->fresh()->stock);
        $this->assertDatabaseHas('adresse_livraisons', [
            'commande_id' => $commande->id,
            'complement_adresse' => 'Bâtiment A',
        ]);
        $this->assertEquals($cart, session('panier'));

        $token = $commande->tracking_token;
        $this->get(route('commandes.tracking', $token))
            ->assertOk()
            ->assertSee('sam@example.test')
            ->assertSee('En attente');
        $this->get(route('commandes.tracking', str_repeat('a', 64)))
            ->assertNotFound();
        $this->get(route('paiements.create', $commande))
            ->assertOk()
            ->assertSee('1 rue du Centre')
            ->assertSee('sam@example.test');
        $this->post(route('panier.ajouter', $product), ['quantite' => 2])
            ->assertSessionHas('success', 'Produit ajouté au panier !');
        $this->assertSame(2, session('panier')[$product->id]['quantite']);
        $this->get(route('panier.index'))->assertOk();

        $commande->update(['stripe_checkout_session_id' => 'cs_guest_checkout']);
        $unpaidPayload = $this->stripeWebhookPayload([
            'id' => 'cs_guest_checkout',
            'payment_status' => 'unpaid',
            'payment_intent' => 'pi_guest_checkout',
            'metadata' => ['commande_id' => (string) $commande->id],
            'client_reference_id' => (string) $commande->id,
            'amount_total' => 5300,
            'currency' => 'eur',
        ], 'evt_guest_unpaid');
        $this->call('POST', route('stripe.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => $unpaidPayload['signature'],
        ], $unpaidPayload['body'])->assertOk();
        $this->assertSame('en_attente', $commande->fresh()->statut_paiement);

        $paidPayload = $this->stripeWebhookPayload([
            'id' => 'cs_guest_checkout',
            'payment_status' => 'paid',
            'payment_intent' => 'pi_guest_checkout',
            'metadata' => ['commande_id' => (string) $commande->id],
            'client_reference_id' => (string) $commande->id,
            'amount_total' => 5300,
            'currency' => 'eur',
        ], 'evt_guest_paid');
        $this->call('POST', route('stripe.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => $paidPayload['signature'],
        ], $paidPayload['body'])->assertOk();

        $this->assertSame('paye', $commande->fresh()->statut_paiement);
        $this->assertFalse($commande->fresh()->livraison_confirmee);
        Mail::assertSent(GuestOrderConfirmation::class);
        $this->assertSame('paye', $commande->paiementsBoutiques()->value('statut_paiement'));
        $this->assertNull($commande->paiementsBoutiques()->value('stripe_transfer_id'));
        Http::assertNothingSent();
    }

    public function test_checkout_displays_only_delivery_modes_with_a_valid_configured_rate(): void
    {
        $product = $this->product(['express_enabled' => false]);
        $destination = DeliveryDestination::where('code', 'MQ')->firstOrFail();
        $destination->update(['active' => true]);
        $this->rate($destination, 'normal');
        $this->rate($destination, 'express');

        $this->withSession([
            'panier' => [$product->id => ['quantite' => 1]],
        ])->postJson(route('commandes.delivery-rates'), [
            'destination_code' => 'MQ',
            'ville' => 'Fort-de-France',
            'code_postal' => '97200',
        ])
            ->assertOk()
            ->assertJsonPath('mode', 'normal')
            ->assertJsonCount(1, 'available_modes')
            ->assertJsonPath('available_modes.0.mode', 'normal');
    }

    public function test_checkout_detects_the_only_destination_configured_for_the_commune(): void
    {
        $product = $this->product(['express_enabled' => false]);
        $destination = DeliveryDestination::where('code', 'MQ')->firstOrFail();
        $destination->update(['active' => true]);
        $this->rate($destination, 'normal', [
            'zone_name' => 'Centre',
            'communes' => ['Fort-de-France'],
        ]);

        $this->withSession([
            'panier' => [$product->id => ['quantite' => 1]],
        ])->postJson(route('commandes.delivery-rates'), [
            'ville' => 'Fort-de-France',
            'code_postal' => '97200',
        ])
            ->assertOk()
            ->assertJsonPath('destination_code', 'MQ')
            ->assertJsonPath('destination_detected', true)
            ->assertJsonPath('destination_name', $destination->name)
            ->assertJsonPath('mode', 'normal');
    }

    public function test_checkout_requires_destination_selection_when_commune_matches_multiple_destinations(): void
    {
        $product = $this->product(['express_enabled' => false]);
        $destinations = DeliveryDestination::whereIn('code', ['MQ', 'GP'])->get();

        foreach ($destinations as $destination) {
            $destination->update(['active' => true]);
            $this->rate($destination, 'normal', ['commune' => 'Fort-de-France']);
        }

        $this->withSession([
            'panier' => [$product->id => ['quantite' => 1]],
        ])->postJson(route('commandes.delivery-rates'), [
            'ville' => 'Fort-de-France',
            'code_postal' => '97200',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('destination_code')
            ->assertJsonFragment(['destination_code' => [
                'Plusieurs destinations correspondent à cette commune. Choisis ta destination.',
            ]]);
    }

    public function test_guest_cannot_directly_buy_an_unavailable_product(): void
    {
        $product = $this->product(['stock' => 0]);
        $cart = ['existing-item' => ['id' => 999, 'quantite' => 1]];

        $this->withSession(['panier' => $cart])
            ->from(route('produits.show', $product))
            ->post(route('panier.acheter-direct', $product), ['quantite' => 1])
            ->assertRedirect(route('produits.show', $product))
            ->assertSessionHas('erreur', 'Ce produit n’est pas disponible.');

        $this->assertSame($cart, session('panier'));
        $this->assertSame(0, Commande::count());
    }

    public function test_normal_remains_available_when_express_is_incompatible_and_preparation_is_checked(): void
    {
        $product = $this->product(['express_enabled' => false]);
        $destination = DeliveryDestination::where('code', 'MQ')->firstOrFail();
        $destination->update(['active' => true]);
        $this->rate($destination, 'normal');
        $this->rate($destination, 'express');
        $service = app(DeliveryQuoteService::class);
        $items = [['produit' => $product, 'quantite' => 1]];

        $this->assertSame(3.0, $service->quote('MQ', 'Fort-de-France', 'normal', $items)['fee']);
        try {
            $service->quote('MQ', 'Fort-de-France', 'express', $items);
            $this->fail('An incompatible item must not receive an express quote.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('delivery_mode', $exception->errors());
        }

        $product->update([
            'express_enabled' => true,
            'preparation_delay' => 'custom',
            'preparation_hours' => 50,
        ]);
        try {
            $service->quote('MQ', 'Fort-de-France', 'express', [
                ['produit' => $product->fresh(), 'quantite' => 1],
            ]);
            $this->fail('Preparation taking longer than the configured express ETA must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('delivery_mode', $exception->errors());
        }
    }

    public function test_weight_and_quantity_zone_rates_select_the_matching_tranche(): void
    {
        $product = $this->product(['weight_grams' => 500]);
        $destination = DeliveryDestination::where('code', 'MQ')->firstOrFail();
        $destination->update(['active' => true]);
        $zone = [
            'zone_name' => 'Centre',
            'communes' => ['Fort-de-France', 'Lamentin'],
            'fee_per_kg' => 0,
            'surcharge' => 1,
        ];
        $this->rate($destination, 'normal', array_merge($zone, [
            'min_quantity' => 1,
            'max_quantity' => 1,
            'base_fee' => 2,
        ]));
        $this->rate($destination, 'normal', array_merge($zone, [
            'min_quantity' => 2,
            'max_quantity' => 10,
            'base_fee' => 7,
        ]));

        $service = app(DeliveryQuoteService::class);
        $oneItem = $service->quote(
            'MQ',
            'Lamentin',
            'normal',
            [['produit' => $product, 'quantite' => 1]]
        );
        $twoItems = $service->quote(
            'MQ',
            'Fort-de-France',
            'normal',
            [['produit' => $product, 'quantite' => 2]]
        );

        $this->assertSame(3.0, $oneItem['fee']);
        $this->assertSame(8.0, $twoItems['fee']);

        try {
            $service->quote(
                'MQ',
                'Saint-Joseph',
                'normal',
                [['produit' => $product, 'quantite' => 1]]
            );
            $this->fail('A commune outside the configured zone must not use that zone rate.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('livraison', $exception->errors());
        }
    }

    public function test_admin_configures_separate_weight_and_quantity_supplements_that_accumulate(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $product = $this->product(['weight_grams' => 500]);
        $destination = DeliveryDestination::where('code', 'MQ')->firstOrFail();
        $destination->update(['active' => true]);
        $rate = $this->rate($destination, 'normal', [
            'base_fee' => 10,
            'fee_per_kg' => 0,
            'surcharge' => 0,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.livraisons.tarifs.supplements.store', $rate), [
                'basis' => 'weight',
                'min_value' => 500,
                'max_value' => 1000,
                'amount_eur' => '2.25',
                'active' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->actingAs($admin)
            ->post(route('admin.livraisons.tarifs.supplements.store', $rate), [
                'basis' => 'quantity',
                'min_value' => 2,
                'max_value' => 3,
                'amount_eur' => '3.75',
                'active' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->actingAs($admin)
            ->post(route('admin.livraisons.tarifs.supplements.store', $rate), [
                'basis' => 'weight',
                'min_value' => 1000,
                'max_value' => 1500,
                'amount_eur' => '99.00',
                'active' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('min_value');
        $this->actingAs($admin)
            ->get(route('admin.livraisons.configuration'))
            ->assertOk()
            ->assertSee('Suppléments indépendants par tranche')
            ->assertSee('Supprimer ce tarif inutilisé');

        $quote = app(DeliveryQuoteService::class)->quote(
            'MQ',
            'Fort-de-France',
            'normal',
            [['produit' => $product, 'quantite' => 2]]
        );

        $this->assertSame(1, DeliveryRateSupplement::where('delivery_rate_id', $rate->id)
            ->where('basis', 'weight')->count());
        $this->assertSame(16.0, $quote['fee']);
        $this->assertSame(10.0, $quote['base_fee_eur']);
        $this->assertSame(2.25, $quote['weight_surcharge_eur']);
        $this->assertSame(3.75, $quote['quantity_surcharge_eur']);
        $this->assertSame(2, $quote['item_quantity']);
        $this->assertSame(1000, $quote['weight_grams']);
    }

    public function test_admin_can_delete_unused_tariffs_but_not_tariffs_used_by_orders(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $destination = DeliveryDestination::where('code', 'MQ')->firstOrFail();
        $usedRate = $this->rate($destination, 'normal');
        $unusedRate = $this->rate($destination, 'normal');
        $unusedSupplement = $unusedRate->supplements()->create([
            'basis' => 'weight',
            'min_value' => 1000,
            'max_value' => 2000,
            'amount_eur' => 1,
            'active' => true,
        ]);
        [, , , , $commande] = $this->orderWithLine();
        $commande->update(['delivery_rate_id' => $usedRate->id]);

        $this->actingAs($admin)
            ->delete(route('admin.livraisons.tarifs.destroy', $usedRate))
            ->assertRedirect()
            ->assertSessionHasErrors('tarif');

        $this->assertDatabaseHas('delivery_rates', ['id' => $usedRate->id]);
        $this->assertSame($usedRate->id, $commande->fresh()->delivery_rate_id);

        $this->actingAs($admin)
            ->delete(route('admin.livraisons.tarifs.destroy', $unusedRate))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('delivery_rates', ['id' => $unusedRate->id]);
        $this->assertDatabaseMissing('delivery_rate_supplements', ['id' => $unusedSupplement->id]);
    }

    public function test_express_is_martinique_only_and_requires_a_24_hour_rate(): void
    {
        $product = $this->product();
        $destination = DeliveryDestination::where('code', 'MQ')->firstOrFail();
        $destination->update(['active' => true]);
        $rate = $this->rate($destination, 'express', ['maximum_days' => 2]);
        $service = app(DeliveryQuoteService::class);
        $items = [['produit' => $product, 'quantite' => 1]];

        try {
            $service->quote('MQ', 'Fort-de-France', 'express', $items);
            $this->fail('Express must not be offered with a delivery estimate longer than 24 hours.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('livraison', $exception->errors());
        }

        $rate->update(['maximum_days' => 1]);
        $this->assertSame(3.0, $service->quote('MQ', 'Fort-de-France', 'express', $items)['fee']);

        try {
            $service->quote('FR', 'Paris', 'express', $items);
            $this->fail('Express must not be available outside Martinique.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('delivery_mode', $exception->errors());
        }
    }

    public function test_delivery_quote_rejects_missing_or_zero_product_weight(): void
    {
        $product = $this->product();
        $destination = DeliveryDestination::where('code', 'MQ')->firstOrFail();
        $destination->update(['active' => true]);
        $this->rate($destination, 'normal');

        foreach ([null, 0] as $weight) {
            $product->update(['weight_grams' => $weight]);

            try {
                app(DeliveryQuoteService::class)->quote(
                    'MQ',
                    'Fort-de-France',
                    'normal',
                    [['produit' => $product->fresh(), 'quantite' => 1]]
                );
                $this->fail('Missing or zero product weight must not be treated as free shipping weight.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('livraison', $exception->errors());
            }
        }
    }

    public function test_admin_can_configure_destination_thresholds_and_custom_unordered_package_events(): void
    {
        [, , $boutique, , $commande] = $this->orderWithLine();
        $package = DeliveryPackage::create([
            'commande_id' => $commande->id,
            'boutique_id' => $boutique->id,
            'status' => 'waiting',
            'weight_grams' => 1000,
        ]);
        $admin = User::factory()->create(['role' => 'admin']);
        $destination = DeliveryDestination::where('code', 'MQ')->firstOrFail();

        $this->actingAs($admin)
            ->patch(route('admin.livraisons.destinations.update', $destination), [
                'active' => '1',
                'customs_notes' => '',
                'normal_free_threshold_eur' => '175.00',
                'express_free_threshold_eur' => '',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('delivery_destinations', [
            'id' => $destination->id,
            'normal_free_threshold_eur' => '175.00',
            'express_free_threshold_eur' => null,
        ]);

        $product = $this->product(['prix' => 200]);
        $this->rate($destination, 'normal');
        $this->rate($destination, 'express');
        $service = app(DeliveryQuoteService::class);
        $items = [['produit' => $product, 'quantite' => 1]];
        $this->assertSame(0.0, $service->quote('MQ', 'Fort-de-France', 'normal', $items)['fee']);
        $this->assertSame(3.0, $service->quote('MQ', 'Fort-de-France', 'express', $items)['fee']);

        $this->actingAs($admin)
            ->patch(route('admin.livraisons.destinations.update', $destination), [
                'active' => '1',
                'customs_notes' => '',
                'normal_free_threshold_eur' => '175.00',
                'express_free_threshold_eur' => '100.00',
            ])
            ->assertRedirect();
        $this->assertSame(0.0, $service->quote('MQ', 'Fort-de-France', 'express', $items)['fee']);

        $this->actingAs($admin)
            ->post(route('admin.livraisons.evenements.store'), [
                'label' => 'Inspection personnalisée',
            ])
            ->assertRedirect();

        $eventType = DeliveryEventType::where('code', 'inspection_personnalisee')->firstOrFail();
        $this->actingAs($admin)
            ->patch(route('admin.livraisons.evenements.update', $eventType), [
                'label' => 'Inspection spéciale',
                'active' => '1',
            ])
            ->assertRedirect();

        $this->actingAs($admin)
            ->post(route('admin.livraisons.colis.evenements.store', $package), [
                'stage' => 'delivered',
                'details' => 'Étape ajoutée avant les autres événements.',
            ])
            ->assertRedirect();

        $this->actingAs($admin)
            ->post(route('admin.livraisons.colis.evenements.store', $package), [
                'stage' => $eventType->code,
                'details' => 'Étape personnalisée.',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('delivery_events', [
            'package_id' => $package->id,
            'stage' => 'delivered',
            'details' => 'Étape ajoutée avant les autres événements.',
        ]);
        $this->assertDatabaseHas('delivery_events', [
            'package_id' => $package->id,
            'stage' => 'inspection_personnalisee',
            'details' => 'Étape personnalisée.',
        ]);
        $this->assertSame('Inspection spéciale', $eventType->fresh()->label);
        $this->assertSame('waiting', $package->fresh()->status);
    }

    public function test_checkout_sends_the_exact_stored_product_and_delivery_total_to_stripe(): void
    {
        [$customer, $commande] = $this->checkoutOrder();
        $legalFields = $this->legalCheckoutFields();
        $lineItems = null;
        $checkoutParameters = null;
        $stripeClient = \Mockery::mock(\Stripe\HttpClient\ClientInterface::class);
        $stripeClient->shouldReceive('request')
            ->once()
            ->withArgs(function (
                $method,
                $url,
                $headers,
                $params,
                $hasFile,
                $apiMode
            ) use (&$lineItems, &$checkoutParameters): bool {
                $lineItems = $params['line_items'] ?? null;
                $checkoutParameters = $params;

                return $method === 'post'
                    && $url === 'https://api.stripe.com/v1/checkout/sessions'
                    && $apiMode === 'v1';
            })
            ->andReturn([
                json_encode([
                    'id' => 'cs_test_shipping_total',
                    'object' => 'checkout.session',
                    'url' => 'https://checkout.stripe.com/c/pay/cs_test_shipping_total',
                    'status' => 'open',
                    'mode' => 'payment',
                ], JSON_THROW_ON_ERROR),
                200,
                ['content-type' => 'application/json'],
            ]);
        \Stripe\ApiRequestor::setHttpClient($stripeClient);

        try {
            $this->actingAs($customer)
                ->post(route('paiements.checkout', $commande), $legalFields)
                ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_shipping_total');
        } finally {
            \Stripe\ApiRequestor::setHttpClient(null);
        }

        $this->assertSame([
            [
                'price_data' => [
                    'currency' => 'eur',
                    'product_data' => ['name' => 'Produit test'],
                    'unit_amount' => 2400,
                ],
                'quantity' => 1,
            ],
            [
                'price_data' => [
                    'currency' => 'eur',
                    'product_data' => [
                        'name' => 'Frais de livraison Marketplace',
                        'description' => 'Grille manuelle de test',
                    ],
                    'unit_amount' => 300,
                ],
                'quantity' => 1,
            ],
        ], $lineItems);
        $this->assertSame(
            route('commandes.show', $commande).'?paiement=retour',
            $checkoutParameters['success_url']
        );
        $this->assertSame(
            route('paiements.echec', $commande),
            $checkoutParameters['cancel_url']
        );
        $this->assertSame('cs_test_shipping_total', $commande->fresh()->stripe_checkout_session_id);
        $acceptance = LegalAcceptance::query()->sole();
        $this->assertSame($legalFields['legal_terms_version_id'], $acceptance->legal_document_version_id);
        $this->assertSame($customer->id, $acceptance->user_id);
        $this->assertSame($commande->id, $acceptance->commande_id);
        $this->assertSame('checkout', $acceptance->purpose);
        $this->assertNotNull($acceptance->accepted_at);
    }

    public function test_checkout_rejects_a_changed_delivery_total_before_creating_a_stripe_session(): void
    {
        [$customer, $commande, $rate] = $this->checkoutOrder();
        $rate->update(['base_fee' => 2]);
        $stripeClient = \Mockery::mock(\Stripe\HttpClient\ClientInterface::class);
        $stripeClient->shouldNotReceive('request');
        \Stripe\ApiRequestor::setHttpClient($stripeClient);

        try {
            $this->actingAs($customer)
                ->post(route('paiements.checkout', $commande), $this->legalCheckoutFields())
                ->assertRedirect(route('commandes.show', $commande))
                ->assertSessionHas('error', 'Le tarif de livraison ou le montant de la commande a changé. Aucun paiement ne sera lancé.');
        } finally {
            \Stripe\ApiRequestor::setHttpClient(null);
        }

        $this->assertNull($commande->fresh()->stripe_checkout_session_id);
    }

    public function test_checkout_rejects_a_snapshot_amount_that_differs_from_the_quote(): void
    {
        [$customer, $commande] = $this->checkoutOrder();
        $commande->update(['delivery_snapshot_final_fee' => 2.00]);
        $stripeClient = \Mockery::mock(\Stripe\HttpClient\ClientInterface::class);
        $stripeClient->shouldNotReceive('request');
        \Stripe\ApiRequestor::setHttpClient($stripeClient);

        try {
            $this->actingAs($customer)
                ->post(route('paiements.checkout', $commande), $this->legalCheckoutFields())
                ->assertRedirect(route('commandes.show', $commande))
                ->assertSessionHas('error', 'Le tarif de livraison ou le montant de la commande a changé. Aucun paiement ne sera lancé.');
        } finally {
            \Stripe\ApiRequestor::setHttpClient(null);
        }

        $this->assertNull($commande->fresh()->stripe_checkout_session_id);
    }

    public function test_manual_pending_quote_recalculation_refreshes_snapshot_but_paid_orders_are_untouched(): void
    {
        [, $commande, $rate] = $this->checkoutOrder();
        $line = $commande->lignes()->firstOrFail();
        DeliveryPackage::create([
            'commande_id' => $commande->id,
            'boutique_id' => $line->boutique_id,
            'status' => 'waiting',
            'weight_grams' => 2000,
        ]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post(route('admin.livraisons.commandes.recalculer-devis', $commande))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $commande->refresh();
        $this->assertSame(2000, $commande->delivery_snapshot_weight_grams);
        $this->assertSame('4.00', $commande->delivery_snapshot_weight_surcharge_eur);
        $this->assertSame('5.00', $commande->delivery_fee);
        $this->assertSame('5.00', $commande->delivery_snapshot_final_fee);

        $commande->update(['statut_paiement' => 'paye']);
        $rate->update(['base_fee' => 20]);
        $this->actingAs($admin)
            ->post(route('admin.livraisons.commandes.recalculer-devis', $commande))
            ->assertRedirect()
            ->assertSessionHasErrors('livraison');

        $this->assertSame('5.00', $commande->fresh()->delivery_snapshot_final_fee);
        $this->assertSame('5.00', $commande->fresh()->delivery_fee);
    }

    public function test_checkout_quote_is_revalidated_and_shipping_is_separate_from_shop_commission(): void
    {
        $client = User::factory()->create();
        $product = $this->product(['prix' => 24.00]);
        $destination = DeliveryDestination::where('code', 'MQ')->firstOrFail();
        $destination->update(['active' => true]);
        $rate = $this->rate($destination, 'normal', [
            'zone_name' => 'Centre',
            'communes' => ['Fort-de-France'],
        ]);
        $cart = [$product->id => ['quantite' => 1]];

        $this->actingAs($client)
            ->withSession(['panier' => $cart])
            ->postJson(route('commandes.delivery-rates'), [
                'destination_code' => 'MQ',
                'delivery_mode' => 'normal',
                'ville' => 'Fort-de-France',
                'code_postal' => '97200',
            ])
            ->assertOk()
            ->assertJsonPath('delivery_fee', 3)
            ->assertJsonPath('total', 27);

        $this->travel(2)->seconds();
        $this->actingAs($client)
            ->post(route('commandes.store'), [
                'nom_complet' => 'Client Test',
                'telephone' => '0696000000',
                'adresse' => '1 rue du Centre',
                'code_postal' => '97200',
                'ville' => 'Fort-de-France',
                'destination_code' => 'MQ',
                'delivery_mode' => 'normal',
            ])
            ->assertRedirect();

        $commande = Commande::latest('id')->firstOrFail();
        $commande->load('paiementsBoutiques');
        $this->assertSame('27.00', $commande->total);
        $this->assertSame('3.00', $commande->delivery_fee);
        $this->assertSame('24.00', $commande->items_subtotal);
        $this->assertSame('MQ', $commande->delivery_snapshot_destination_code);
        $this->assertSame($destination->name, $commande->delivery_snapshot_destination_name);
        $this->assertSame('Fort-de-France', $commande->delivery_snapshot_commune);
        $this->assertSame('Centre', $commande->delivery_snapshot_zone);
        $this->assertSame(1, $commande->delivery_snapshot_item_quantity);
        $this->assertSame(1000, $commande->delivery_snapshot_weight_grams);
        $this->assertSame('1.00', $commande->delivery_snapshot_base_fee_eur);
        $this->assertSame('0.00', $commande->delivery_snapshot_fixed_surcharge_eur);
        $this->assertSame('2.00', $commande->delivery_snapshot_weight_surcharge_eur);
        $this->assertSame('0.00', $commande->delivery_snapshot_quantity_surcharge_eur);
        $this->assertSame('0.00', $commande->delivery_snapshot_margin_percent);
        $this->assertSame('3.00', $commande->delivery_snapshot_final_fee);
        $this->assertSame('eur', $commande->delivery_snapshot_currency);
        $this->assertSame('2.40', $commande->commission_plateforme);
        $this->assertSame('21.60', $commande->montant_commercants);
        $this->assertDatabaseHas('delivery_packages', [
            'commande_id' => $commande->id,
            'boutique_id' => $product->boutique_id,
            'weight_grams' => 1000,
        ]);

        $product->update(['prix' => 200]);
        $this->actingAs($client)
            ->withSession(['panier' => $cart])
            ->postJson(route('commandes.delivery-rates'), [
                'destination_code' => 'MQ',
                'delivery_mode' => 'normal',
                'ville' => 'Fort-de-France',
                'code_postal' => '97200',
            ])
            ->assertOk();
        $product->update(['prix' => 201]);
        $this->actingAs($client)
            ->post(route('commandes.store'), [
                'nom_complet' => 'Client Test',
                'telephone' => '0696000000',
                'adresse' => '1 rue du Centre',
                'code_postal' => '97200',
                'ville' => 'Fort-de-France',
                'destination_code' => 'MQ',
                'delivery_mode' => 'normal',
            ])
            ->assertSessionHasErrors('livraison');

        $this->assertSame(1, Commande::count());
        $rate->update(['base_fee' => 999]);
        $this->assertSame('3.00', $commande->fresh()->delivery_fee);
        $this->assertSame('3.00', $commande->fresh()->delivery_snapshot_final_fee);
    }

    public function test_variant_checkout_uses_server_price_and_reserves_and_restores_variant_stock_once(): void
    {
        $product = $this->product(['prix' => 24.00]);
        $variant = $product->variantes()->create([
            'nom' => 'Grand format',
            'sku' => 'LGM-LARGE-001',
            'prix' => 30.00,
            'stock' => 2,
            'actif' => true,
        ]);
        $cart = [
            $product->id.':'.$variant->id => [
                'id' => $product->id,
                'variante_id' => $variant->id,
                'prix' => 0.01,
                'quantite' => 1,
            ],
        ];
        $destination = DeliveryDestination::where('code', 'MQ')->firstOrFail();
        $destination->update(['active' => true]);
        $this->rate($destination, 'normal');

        $this->withSession(['panier' => $cart])
            ->postJson(route('commandes.delivery-rates'), [
                'destination_code' => 'MQ',
                'delivery_mode' => 'normal',
                'ville' => 'Fort-de-France',
                'code_postal' => '97200',
            ])
            ->assertOk()
            ->assertJsonPath('items_subtotal', 30);

        $checkout = $this->get(route('commandes.create'))
            ->assertOk()
            ->assertSee('Grand format')
            ->assertSee('name="checkout_token"', false);
        $checkoutToken = session('checkout_attempt_key');

        $payload = [
            'first_name' => 'Sam',
            'last_name' => 'Client',
            'email' => 'sam@example.test',
            'telephone' => '0696000000',
            'adresse' => '1 rue du Centre',
            'code_postal' => '97200',
            'ville' => 'Fort-de-France',
            'destination_code' => 'MQ',
            'delivery_mode' => 'normal',
            'checkout_token' => $checkoutToken,
        ];
        $this->post(route('commandes.store'), $payload)->assertRedirect();

        $commande = Commande::latest('id')->firstOrFail();
        $line = $commande->lignes()->firstOrFail();
        $this->assertSame($variant->id, $line->produit_variante_id);
        $this->assertSame('30.00', $line->prix_unitaire);
        $this->assertSame('Produit test', $line->nom_produit_snapshot);
        $this->assertSame('Grand format', $line->nom_variante_snapshot);
        $this->assertSame('LGM-LARGE-001', $line->sku_variante_snapshot);
        $this->assertSame(1, $variant->fresh()->stock);
        $this->assertSame(4, $product->fresh()->stock);

        $this->post(route('commandes.store'), $payload)->assertRedirect();
        $this->assertSame(1, Commande::count());
        $this->assertSame(1, $variant->fresh()->stock);

        $commande->update(['payment_expires_at' => now()->subSecond()]);
        $this->assertTrue(app(\App\Services\StockCommandeService::class)->restituerSiExpiree($commande));
        $this->assertFalse(app(\App\Services\StockCommandeService::class)->restituerSiExpiree($commande));
        $this->assertSame(2, $variant->fresh()->stock);
        $this->assertSame(5, $product->fresh()->stock);
    }

    public function test_only_admin_can_confirm_pickup_and_admin_can_split_real_package_quantities(): void
    {
        [$merchant, $client, $boutique, $product, $commande, $line] = $this->orderWithLine(quantity: 3);
        $package = DeliveryPackage::create([
            'commande_id' => $commande->id,
            'boutique_id' => $boutique->id,
            'status' => 'ready_for_pickup',
            'weight_grams' => 3000,
        ]);
        DeliveryPackageLine::create([
            'package_id' => $package->id,
            'ligne_commande_id' => $line->id,
            'quantity' => 3,
        ]);

        $this->actingAs($merchant)
            ->post(route('admin.livraisons.colis.recuperer', $package))
            ->assertForbidden();

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)
            ->post(route('admin.livraisons.colis.recuperer', $package))
            ->assertSessionHasNoErrors();

        $this->assertSame('picked_up', $package->fresh()->status);
        $this->assertSame($admin->id, $package->fresh()->picked_up_by);

        [, , $splitBoutique, , $splitOrder, $splitLine] = $this->orderWithLine(quantity: 3);
        $waitingPackage = DeliveryPackage::create([
            'commande_id' => $splitOrder->id,
            'boutique_id' => $splitBoutique->id,
            'status' => 'waiting',
            'weight_grams' => 3000,
        ]);
        DeliveryPackageLine::create([
            'package_id' => $waitingPackage->id,
            'ligne_commande_id' => $splitLine->id,
            'quantity' => 3,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.livraisons.colis.diviser', $waitingPackage), [
                'ligne_commande_id' => $splitLine->id,
                'quantity' => 1,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(2, DeliveryPackageLine::where('package_id', $waitingPackage->id)->value('quantity'));
        $this->assertSame(3, DeliveryPackageLine::where('ligne_commande_id', $splitLine->id)->sum('quantity'));
        $this->assertSame(2, DeliveryPackageLine::where('ligne_commande_id', $splitLine->id)->count());
    }

    public function test_no_order_can_be_created_when_destination_or_rate_has_no_valid_tariff(): void
    {
        $client = User::factory()->create();
        $product = $this->product();
        $destination = DeliveryDestination::where('code', 'MQ')->firstOrFail();
        $destination->update(['active' => true]);
        $cart = [$product->id => ['quantite' => 1]];

        $this->actingAs($client)
            ->withSession(['panier' => $cart])
            ->postJson(route('commandes.delivery-rates'), [
                'destination_code' => 'MQ',
                'delivery_mode' => 'normal',
                'ville' => 'Fort-de-France',
                'code_postal' => '97200',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('livraison');

        $this->actingAs($client)
            ->withSession(['panier' => $cart])
            ->post(route('commandes.store'), [
                'nom_complet' => 'Client Test',
                'telephone' => '0696000000',
                'adresse' => '1 rue du Centre',
                'code_postal' => '97200',
                'ville' => 'Fort-de-France',
                'destination_code' => 'MQ',
                'delivery_mode' => 'normal',
            ])
            ->assertSessionHasErrors('livraison');

        $this->assertSame(0, Commande::count());
        $this->assertSame(5, $product->fresh()->stock);
    }

    public function test_multi_shop_order_creates_a_separate_package_per_shop_and_shipping_is_not_commissionable(): void
    {
        $client = User::factory()->create();
        $firstProduct = $this->product(['prix' => 24.00]);
        $secondProduct = $this->product(['prix' => 24.00]);
        $destination = DeliveryDestination::where('code', 'MQ')->firstOrFail();
        $destination->update(['active' => true]);
        $this->rate($destination, 'normal');
        $cart = [
            $firstProduct->id => ['quantite' => 1],
            $secondProduct->id => ['quantite' => 1],
        ];

        $this->actingAs($client)
            ->withSession(['panier' => $cart])
            ->postJson(route('commandes.delivery-rates'), [
                'destination_code' => 'MQ',
                'delivery_mode' => 'normal',
                'ville' => 'Fort-de-France',
                'code_postal' => '97200',
            ])
            ->assertOk()
            ->assertJsonPath('delivery_fee', 5)
            ->assertJsonPath('total', 53);

        $this->actingAs($client)
            ->post(route('commandes.store'), [
                'nom_complet' => 'Client Test',
                'telephone' => '0696000000',
                'adresse' => '1 rue du Centre',
                'code_postal' => '97200',
                'ville' => 'Fort-de-France',
                'destination_code' => 'MQ',
                'delivery_mode' => 'normal',
            ])
            ->assertRedirect();

        $commande = Commande::latest('id')->firstOrFail();
        $this->assertSame(2, $commande->deliveryPackages()->count());
        $this->assertEqualsCanonicalizing(
            [$firstProduct->boutique_id, $secondProduct->boutique_id],
            $commande->deliveryPackages()->pluck('boutique_id')->all()
        );
        $this->assertSame('5.00', $commande->delivery_fee);
        $this->assertSame('4.80', $commande->commission_plateforme);
        $this->assertSame('43.20', $commande->montant_commercants);
    }

    public function test_existing_stripe_transfer_id_is_idempotent_after_delivery_confirmation(): void
    {
        [, , $boutique, , $commande] = $this->orderWithLine();
        $this->classifyBoutiqueForPayout($boutique);
        $commande->update([
            'livraison_confirmee' => true,
            'livraison_confirmee_par' => 'client',
            'stripe_payment_intent_id' => 'pi_already_paid',
        ]);
        $payment = PaiementBoutique::create([
            'commande_id' => $commande->id,
            'boutique_id' => $boutique->id,
            'montant_brut' => 10,
            'commission_plateforme' => 1,
            'montant_net' => 9,
            'statut_paiement' => 'transfere',
            'stripe_transfer_id' => 'tr_already_transferred',
            'stripe_transfer_status' => 'transfere',
        ]);

        $result = app(TransfertStripeService::class)->transferer(
            $payment,
            'pi_already_paid'
        );

        $this->assertSame('tr_already_transferred', $result);
        $this->assertSame('tr_already_transferred', $payment->fresh()->stripe_transfer_id);
    }

    public function test_shop_transfer_is_blocked_until_delivery_is_confirmed(): void
    {
        [, , $boutique, , $commande] = $this->orderWithLine();
        $this->classifyBoutiqueForPayout($boutique);
        $commande->update([
            'statut_paiement' => 'paye',
            'stripe_payment_intent_id' => 'pi_paid_order',
            'livraison_confirmee' => false,
        ]);
        $payment = PaiementBoutique::create([
            'commande_id' => $commande->id,
            'boutique_id' => $boutique->id,
            'montant_brut' => 10,
            'commission_plateforme' => 1,
            'montant_net' => 9,
            'statut_paiement' => 'paye',
        ]);

        try {
            app(TransfertStripeService::class)->transferer($payment, 'pi_paid_order');
            $this->fail('A shop transfer must wait for delivery confirmation.');
        } catch (\RuntimeException $exception) {
            $this->assertSame(
                'La livraison doit être confirmée avant le transfert.',
                $exception->getMessage()
            );
        }

        $this->assertNull($payment->fresh()->stripe_transfer_id);
    }

    public function test_shop_transfer_blocks_a_boutique_with_an_unknown_type(): void
    {
        [, , $boutique, , $commande] = $this->orderWithLine();
        $payment = $this->prepareTransfer($commande, $boutique);
        $boutique->update(['type_boutique' => 'unclassified']);
        $stripeClient = \Mockery::mock(\Stripe\HttpClient\ClientInterface::class);
        $stripeClient->shouldNotReceive('request');
        \Stripe\ApiRequestor::setHttpClient($stripeClient);

        try {
            try {
                app(TransfertStripeService::class)->transferer($payment, 'pi_paid_order');
                $this->fail('A transfer must not be sent for an unclassified store.');
            } catch (\RuntimeException $exception) {
                $this->assertSame(
                    'Le type de boutique doit être vérifié avant tout transfert Stripe.',
                    $exception->getMessage()
                );
            }
        } finally {
            \Stripe\ApiRequestor::setHttpClient(null);
        }

        $this->assertNull($payment->fresh()->stripe_transfer_id);
    }

    public function test_shop_transfer_requires_delivery_proof_for_every_package(): void
    {
        [, , $boutique, , $commande] = $this->orderWithLine();
        $payment = $this->prepareTransfer($commande, $boutique);
        $this->createDeliveredPackage($commande, $boutique, false);

        $stripeClient = \Mockery::mock(\Stripe\HttpClient\ClientInterface::class);
        $stripeClient->shouldNotReceive('request');
        \Stripe\ApiRequestor::setHttpClient($stripeClient);

        try {
            try {
                app(TransfertStripeService::class)->transferer(
                    $payment,
                    'pi_paid_order'
                );
                $this->fail('A transfer must wait for proof for every package.');
            } catch (\RuntimeException $exception) {
                $this->assertSame(
                    'Chaque colis doit avoir un événement livré et un fichier de preuve privé avant le transfert.',
                    $exception->getMessage()
                );
            }
        } finally {
            \Stripe\ApiRequestor::setHttpClient(null);
        }

        $this->assertNull($payment->fresh()->stripe_transfer_id);
        $this->assertSame('paye', $payment->fresh()->statut_paiement);
    }

    public function test_shop_transfer_requires_a_private_proof_file_for_each_delivered_package(): void
    {
        [, , $boutique, , $commande] = $this->orderWithLine();
        $payment = $this->prepareTransfer($commande, $boutique);
        $this->createDeliveredPackage($commande, $boutique, true, false);

        $stripeClient = \Mockery::mock(\Stripe\HttpClient\ClientInterface::class);
        $stripeClient->shouldNotReceive('request');
        \Stripe\ApiRequestor::setHttpClient($stripeClient);

        try {
            try {
                app(TransfertStripeService::class)->transferer($payment, 'pi_paid_order');
                $this->fail('A transfer must wait for a private proof file for every package.');
            } catch (\RuntimeException $exception) {
                $this->assertSame(
                    'Chaque colis doit avoir un événement livré et un fichier de preuve privé avant le transfert.',
                    $exception->getMessage()
                );
            }
        } finally {
            \Stripe\ApiRequestor::setHttpClient(null);
        }

        $this->assertNull($payment->fresh()->stripe_transfer_id);
    }

    public function test_shop_transfer_rejects_a_delivery_proof_record_without_its_private_file(): void
    {
        [, , $boutique, , $commande] = $this->orderWithLine();
        $payment = $this->prepareTransfer($commande, $boutique);
        $proof = CommandeDocument::query()
            ->where('commande_id', $commande->id)
            ->where('document_type', 'delivery_proof')
            ->firstOrFail();
        Storage::disk('private')->delete($proof->storage_path);

        $stripeClient = \Mockery::mock(\Stripe\HttpClient\ClientInterface::class);
        $stripeClient->shouldNotReceive('request');
        \Stripe\ApiRequestor::setHttpClient($stripeClient);

        try {
            try {
                app(TransfertStripeService::class)->transferer($payment, 'pi_paid_order');
                $this->fail('A missing private delivery proof must block a transfer.');
            } catch (\RuntimeException $exception) {
                $this->assertSame(
                    'Chaque colis doit avoir un événement livré et un fichier de preuve privé avant le transfert.',
                    $exception->getMessage()
                );
            }
        } finally {
            \Stripe\ApiRequestor::setHttpClient(null);
        }

        $this->assertNull($payment->fresh()->stripe_transfer_id);
    }

    public function test_shop_transfer_waits_for_the_shared_financial_order_lock(): void
    {
        [, , $boutique, , $commande] = $this->orderWithLine();
        $payment = $this->prepareTransfer($commande, $boutique);
        $lock = Cache::lock('stripe-financial-order-'.$commande->id, 300);
        $this->assertTrue($lock->get());

        $stripeClient = \Mockery::mock(\Stripe\HttpClient\ClientInterface::class);
        $stripeClient->shouldNotReceive('request');
        \Stripe\ApiRequestor::setHttpClient($stripeClient);

        try {
            try {
                app(TransfertStripeService::class)->transferer($payment, 'pi_paid_order');
                $this->fail('A transfer must wait for an in-flight financial order operation.');
            } catch (\RuntimeException $exception) {
                $this->assertSame(
                    'Une opération financière Stripe est déjà en cours pour cette commande.',
                    $exception->getMessage()
                );
            }
        } finally {
            \Stripe\ApiRequestor::setHttpClient(null);
            $lock->release();
        }

        $this->assertNull($payment->fresh()->stripe_transfer_id);
    }

    public function test_shop_transfer_waits_for_the_shared_classification_lock(): void
    {
        [, , $boutique, , $commande] = $this->orderWithLine();
        $payment = $this->prepareTransfer($commande, $boutique);
        $lock = Cache::lock('stripe-payout-classification-boutique-'.$boutique->id, 300);
        $this->assertTrue($lock->get());

        $stripeClient = \Mockery::mock(\Stripe\HttpClient\ClientInterface::class);
        $stripeClient->shouldNotReceive('request');
        \Stripe\ApiRequestor::setHttpClient($stripeClient);

        try {
            try {
                app(TransfertStripeService::class)->transferer($payment, 'pi_paid_order');
                $this->fail('A transfer must wait for an in-flight shop classification change.');
            } catch (\RuntimeException $exception) {
                $this->assertSame(
                    'Une opération de versement est en cours pour cette boutique.',
                    $exception->getMessage()
                );
            }
        } finally {
            \Stripe\ApiRequestor::setHttpClient(null);
            $lock->release();
        }

        $this->assertNull($payment->fresh()->stripe_transfer_id);
    }

    public function test_official_shop_transfer_is_blocked_even_when_a_legacy_transfer_id_exists(): void
    {
        [, , $boutique, , $commande] = $this->orderWithLine();
        $payment = $this->prepareTransfer($commande, $boutique);
        $payment->update([
            'stripe_transfer_id' => 'tr_legacy_official',
            'stripe_transfer_status' => 'transfere',
            'stripe_transfer_amount_cents' => 900,
            'statut_paiement' => 'transfere',
        ]);
        $this->classifyBoutiqueForPayout($boutique, 'official');
        $stripeClient = \Mockery::mock(\Stripe\HttpClient\ClientInterface::class);
        $stripeClient->shouldNotReceive('request');
        \Stripe\ApiRequestor::setHttpClient($stripeClient);

        try {
            try {
                app(TransfertStripeService::class)->transferer($payment, 'pi_paid_order');
                $this->fail('An official shop must never be treated as an idempotent Connect payout.');
            } catch (\RuntimeException $exception) {
                $this->assertSame(
                    'Les recettes de la boutique officielle restent sur la plateforme; aucun transfert Connect n’est autorisé.',
                    $exception->getMessage()
                );
            }
        } finally {
            \Stripe\ApiRequestor::setHttpClient(null);
        }

        $this->assertSame('tr_legacy_official', $payment->fresh()->stripe_transfer_id);
    }

    public function test_shop_transfer_is_blocked_when_payout_classification_is_missing(): void
    {
        [, , $boutique, , $commande] = $this->orderWithLine();
        $payment = $this->prepareTransfer($commande, $boutique);
        $boutique->forceFill([
            'stripe_payout_classification' => 'unverified',
            'stripe_payout_classification_evidence' => null,
            'stripe_payout_classified_by' => null,
            'stripe_payout_classified_at' => null,
        ])->save();
        $stripeClient = \Mockery::mock(\Stripe\HttpClient\ClientInterface::class);
        $stripeClient->shouldNotReceive('request');
        \Stripe\ApiRequestor::setHttpClient($stripeClient);

        try {
            try {
                app(TransfertStripeService::class)->transferer($payment, 'pi_paid_order');
                $this->fail('An unverified shop must not receive a Connect transfer.');
            } catch (\RuntimeException $exception) {
                $this->assertSame(
                    'La boutique doit être vérifiée et classée comme indépendante par un administrateur avant tout transfert Stripe.',
                    $exception->getMessage()
                );
            }
        } finally {
            \Stripe\ApiRequestor::setHttpClient(null);
        }

        $this->assertNull($payment->fresh()->stripe_transfer_id);
    }

    public function test_authenticated_customer_cannot_confirm_delivery_or_trigger_transfers(): void
    {
        [, $client, , , $commande] = $this->orderWithLine();

        $this->actingAs($client)
            ->post('/commandes/'.$commande->id.'/confirmer-livraison')
            ->assertNotFound();

        $this->assertFalse($commande->fresh()->livraison_confirmee);
        $this->assertDatabaseCount('delivery_events', 0);
    }

    public function test_guest_tracking_cannot_confirm_delivery(): void
    {
        $this->post('/suivi-commande/'.str_repeat('a', 64).'/confirmer-livraison')
            ->assertNotFound();
    }

    public function test_admin_cannot_confirm_delivery_without_a_private_proof_for_every_package(): void
    {
        [, , , , $commande] = $this->orderWithLine();
        $admin = User::factory()->create(['role' => 'admin']);
        $transfertService = \Mockery::mock(TransfertStripeService::class);
        $transfertService->shouldNotReceive('transferer');
        $this->instance(TransfertStripeService::class, $transfertService);

        $this->actingAs($admin)
            ->post(route('admin.commandes.confirmer-livraison', $commande))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertFalse($commande->fresh()->livraison_confirmee);
        $this->assertDatabaseMissing('delivery_events', [
            'commande_id' => $commande->id,
            'stage' => 'delivery_confirmed',
        ]);
    }

    public function test_admin_confirmation_requires_private_package_proof_and_records_actor_history(): void
    {
        Storage::fake('private');
        [, , $boutique, , $commande] = $this->orderWithLine();
        $admin = User::factory()->create(['role' => 'admin']);
        $commande->update(['stripe_payment_intent_id' => 'pi_paid_order']);
        $this->createDeliveredPackage($commande, $boutique);
        PaiementBoutique::create([
            'commande_id' => $commande->id,
            'boutique_id' => $boutique->id,
            'montant_brut' => 10,
            'commission_plateforme' => 1,
            'montant_net' => 9,
            'statut_paiement' => 'paye',
        ]);

        $transfertService = \Mockery::mock(TransfertStripeService::class);
        $transfertService->shouldReceive('transferer')
            ->once()
            ->andReturn('tr_fake_confirmed_delivery');
        $this->instance(TransfertStripeService::class, $transfertService);

        $this->actingAs($admin)
            ->post(route('admin.commandes.confirmer-livraison', $commande))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertTrue($commande->fresh()->livraison_confirmee);
        $this->assertSame($admin->id, $commande->fresh()->livraison_confirmee_par_user_id);
        $this->assertNotNull($commande->fresh()->livraison_confirmee_le);
        $this->assertDatabaseHas('delivery_events', [
            'commande_id' => $commande->id,
            'stage' => 'delivered',
        ]);
        $this->assertDatabaseHas('delivery_events', [
            'commande_id' => $commande->id,
            'stage' => 'delivery_confirmed',
            'actor_id' => $admin->id,
        ]);
    }

    public function test_non_admin_is_forbidden_from_admin_delivery_confirmation(): void
    {
        [, $client, , , $commande] = $this->orderWithLine();

        $this->actingAs($client)
            ->post(route('admin.commandes.confirmer-livraison', $commande))
            ->assertForbidden();

        $this->assertFalse($commande->fresh()->livraison_confirmee);
    }

    public function test_shop_transfer_rejects_an_overallocated_payment_before_stripe_requests(): void
    {
        [, , $boutique, , $commande] = $this->orderWithLine();
        $payment = $this->prepareTransfer($commande, $boutique);
        $payment->update(['montant_net' => 10.01]);

        $stripeClient = \Mockery::mock(\Stripe\HttpClient\ClientInterface::class);
        $stripeClient->shouldNotReceive('request');
        \Stripe\ApiRequestor::setHttpClient($stripeClient);

        try {
            try {
                app(TransfertStripeService::class)->transferer(
                    $payment,
                    'pi_paid_order'
                );
                $this->fail('A transfer must not exceed the recorded net amount.');
            } catch (\RuntimeException $exception) {
                $this->assertSame(
                    'Les allocations de paiement boutique ne sont pas cohérentes.',
                    $exception->getMessage()
                );
            }
        } finally {
            \Stripe\ApiRequestor::setHttpClient(null);
        }

        $this->assertNull($payment->fresh()->stripe_transfer_id);
        $this->assertSame('paye', $payment->fresh()->statut_paiement);
    }

    public function test_shop_transfer_is_blocked_when_stripe_reports_a_refund(): void
    {
        [, , $boutique, , $commande] = $this->orderWithLine();
        $payment = $this->prepareTransfer($commande, $boutique);
        $stripeClient = $this->stripeReadClient([
            'id' => 'ch_refunded',
            'object' => 'charge',
            'amount_refunded' => 100,
            'disputed' => false,
        ]);
        \Stripe\ApiRequestor::setHttpClient($stripeClient);

        try {
            try {
                app(TransfertStripeService::class)->transferer(
                    $payment,
                    'pi_paid_order'
                );
                $this->fail('A refunded payment must not be transferred.');
            } catch (\RuntimeException $exception) {
                $this->assertSame(
                    'Les sommes remboursées par Stripe et le ledger ne concordent pas.',
                    $exception->getMessage()
                );
            }
        } finally {
            \Stripe\ApiRequestor::setHttpClient(null);
        }

        $this->assertNull($payment->fresh()->stripe_transfer_id);
        $this->assertSame('paye', $payment->fresh()->statut_paiement);
    }

    public function test_shop_transfer_is_blocked_while_stripe_reports_a_dispute(): void
    {
        [, , $boutique, , $commande] = $this->orderWithLine();
        $payment = $this->prepareTransfer($commande, $boutique);
        $stripeClient = $this->stripeReadClient([
            'id' => 'ch_disputed',
            'object' => 'charge',
            'amount_refunded' => 0,
            'disputed' => true,
        ]);
        \Stripe\ApiRequestor::setHttpClient($stripeClient);

        try {
            try {
                app(TransfertStripeService::class)->transferer(
                    $payment,
                    'pi_paid_order'
                );
                $this->fail('A disputed payment must not be transferred.');
            } catch (\RuntimeException $exception) {
                $this->assertSame(
                    'Un litige Stripe doit être clôturé et rapproché avant le transfert.',
                    $exception->getMessage()
                );
            }
        } finally {
            \Stripe\ApiRequestor::setHttpClient(null);
        }

        $this->assertNull($payment->fresh()->stripe_transfer_id);
        $this->assertSame('paye', $payment->fresh()->statut_paiement);
    }

    public function test_shop_transfer_uses_the_remaining_net_after_a_pending_refund(): void
    {
        [, , $boutique, , $commande] = $this->orderWithLine();
        $payment = $this->prepareTransfer($commande, $boutique);
        $record = StripeFinancialRecord::create([
            'stripe_object_id' => 're_partial_before_transfer',
            'stripe_event_id' => 'evt_partial_before_transfer',
            'stripe_event_created' => now()->timestamp,
            'object_type' => 'refund',
            'commande_id' => $commande->id,
            'stripe_payment_intent_id' => 'pi_paid_order',
            'stripe_charge_id' => 'ch_partial_before_transfer',
            'amount_cents' => 200,
            'currency' => 'eur',
            'status' => 'pending',
        ]);
        StripeFinancialAllocation::create([
            'stripe_financial_record_id' => $record->id,
            'paiement_boutique_id' => $payment->id,
            'gross_cents' => 200,
            'commission_cents' => 20,
            'net_cents' => 180,
        ]);
        $stripeClient = \Mockery::mock(\Stripe\HttpClient\ClientInterface::class);
        $stripeClient->shouldReceive('request')
            ->times(3)
            ->withArgs(function (...$arguments): bool {
                return true;
            })
            ->andReturn(
                $this->stripeResponse([
                    'id' => 'acct_test_merchant',
                    'object' => 'account',
                    'capabilities' => ['transfers' => 'active'],
                ]),
                $this->stripeResponse([
                    'id' => 'pi_paid_order',
                    'object' => 'payment_intent',
                    'status' => 'succeeded',
                    'amount' => 1000,
                    'currency' => 'eur',
                    'latest_charge' => [
                        'id' => 'ch_partial_before_transfer',
                        'object' => 'charge',
                        'amount_refunded' => 0,
                        'disputed' => false,
                    ],
                ]),
                $this->stripeResponse([
                    'id' => 'tr_partial_before_transfer',
                    'object' => 'transfer',
                    'amount' => 720,
                ])
            );
        \Stripe\ApiRequestor::setHttpClient($stripeClient);

        try {
            $transferId = app(TransfertStripeService::class)->transferer($payment, 'pi_paid_order');
        } finally {
            \Stripe\ApiRequestor::setHttpClient(null);
        }

        $this->assertSame('tr_partial_before_transfer', $transferId);
        $this->assertSame(720, (int) $payment->fresh()->stripe_transfer_amount_cents);
    }

    public function test_won_dispute_does_not_permanently_block_a_proven_delivery_transfer(): void
    {
        [, , $boutique, , $commande] = $this->orderWithLine();
        $payment = $this->prepareTransfer($commande, $boutique);
        StripeFinancialRecord::create([
            'stripe_object_id' => 'dp_won_before_transfer',
            'stripe_event_id' => 'evt_won_before_transfer',
            'stripe_event_created' => now()->timestamp,
            'object_type' => 'dispute',
            'commande_id' => $commande->id,
            'stripe_payment_intent_id' => 'pi_paid_order',
            'stripe_charge_id' => 'ch_won_before_transfer',
            'amount_cents' => 1000,
            'currency' => 'eur',
            'status' => 'won',
        ]);
        $stripeClient = \Mockery::mock(\Stripe\HttpClient\ClientInterface::class);
        $stripeClient->shouldReceive('request')
            ->times(3)
            ->withArgs(fn (...$arguments): bool => true)
            ->andReturn(
                $this->stripeResponse([
                    'id' => 'acct_test_merchant',
                    'object' => 'account',
                    'capabilities' => ['transfers' => 'active'],
                ]),
                $this->stripeResponse([
                    'id' => 'pi_paid_order',
                    'object' => 'payment_intent',
                    'status' => 'succeeded',
                    'amount' => 1000,
                    'currency' => 'eur',
                    'latest_charge' => [
                        'id' => 'ch_won_before_transfer',
                        'object' => 'charge',
                        'amount_refunded' => 0,
                        'disputed' => true,
                    ],
                ]),
                $this->stripeResponse([
                    'id' => 'tr_won_before_transfer',
                    'object' => 'transfer',
                    'amount' => 900,
                ])
            );
        \Stripe\ApiRequestor::setHttpClient($stripeClient);

        try {
            $transferId = app(TransfertStripeService::class)->transferer($payment, 'pi_paid_order');
        } finally {
            \Stripe\ApiRequestor::setHttpClient(null);
        }

        $this->assertSame('tr_won_before_transfer', $transferId);
    }

    public function test_shop_transfer_uses_the_validated_net_amount_and_is_idempotent(): void
    {
        [, , $boutique, , $commande] = $this->orderWithLine();
        $payment = $this->prepareTransfer($commande, $boutique);
        $requests = [];
        $stripeClient = \Mockery::mock(\Stripe\HttpClient\ClientInterface::class);
        $stripeClient->shouldReceive('request')
            ->times(3)
            ->withArgs(function (...$arguments) use (&$requests): bool {
                $requests[] = $arguments;

                return true;
            })
            ->andReturn(
                $this->stripeResponse([
                    'id' => 'acct_test_merchant',
                    'object' => 'account',
                    'capabilities' => ['transfers' => 'active'],
                ]),
                $this->stripeResponse([
                    'id' => 'pi_paid_order',
                    'object' => 'payment_intent',
                    'status' => 'succeeded',
                    'amount' => 1000,
                    'currency' => 'eur',
                    'latest_charge' => [
                        'id' => 'ch_paid',
                        'object' => 'charge',
                        'amount_refunded' => 0,
                        'disputed' => false,
                    ],
                ]),
                $this->stripeResponse([
                    'id' => 'tr_paid',
                    'object' => 'transfer',
                    'amount' => 900,
                ])
            );
        \Stripe\ApiRequestor::setHttpClient($stripeClient);

        try {
            $transferId = app(TransfertStripeService::class)->transferer(
                $payment,
                'pi_paid_order'
            );
            $duplicateTransferId = app(TransfertStripeService::class)->transferer(
                $payment,
                'pi_paid_order'
            );
        } finally {
            \Stripe\ApiRequestor::setHttpClient(null);
        }

        $this->assertSame('tr_paid', $transferId);
        $this->assertSame('tr_paid', $duplicateTransferId);
        $this->assertSame(900, $requests[2][3]['amount']);
        $this->assertContains(
            'Idempotency-Key: transfert-paiement-boutique-'.$payment->id,
            $requests[2][2]
        );
        $this->assertSame('tr_paid', $payment->fresh()->stripe_transfer_id);
        $this->assertSame('transfere', $payment->fresh()->statut_paiement);
    }

    public function test_legacy_fedex_settings_do_not_call_a_carrier_api(): void
    {
        Http::fake();
        $product = $this->product();
        $destination = DeliveryDestination::where('code', 'MQ')->firstOrFail();
        $destination->update(['active' => true]);
        $this->rate($destination, 'normal');
        DeliverySetting::updateOrCreate(['key' => 'fedex_enabled'], ['value' => '1']);
        $quote = app(DeliveryQuoteService::class)->quote(
            'MQ',
            'Fort-de-France',
            'normal',
            [['produit' => $product, 'quantite' => 1]]
        );

        $this->assertSame('manual', $quote['provider']);
        $this->assertSame(3.0, $quote['fee']);
        Http::assertNothingSent();
    }

    public function test_ecb_rate_must_be_fresh_and_enabled_for_non_eur_checkout(): void
    {
        Cache::forget('delivery.fx.ecb.USD');
        DeliverySetting::updateOrCreate(['key' => 'fx_enabled'], ['value' => '1']);
        config(['services.delivery.fx_max_age_hours' => 120]);
        Http::fake([
            'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml' => Http::response(
                '<Envelope><Cube><Cube time="'.now('UTC')->subDays(10)->format('Y-m-d')
                    .'"><Cube currency="USD" rate="1.1"/></Cube></Cube></Envelope>'
            ),
        ]);

        try {
            app(ExchangeRateService::class)->rateToEur('USD');
            $this->fail('A stale ECB rate must not be used to calculate a checkout price.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('livraison', $exception->errors());
        }
    }

    public function test_free_delivery_threshold_converts_non_eur_subtotal_using_the_ecb_rate(): void
    {
        Cache::forget('delivery.fx.ecb.USD');
        DeliverySetting::updateOrCreate(['key' => 'fx_enabled'], ['value' => '1']);
        config([
            'services.stripe.currency' => 'usd',
            'services.delivery.fx_max_age_hours' => 120,
        ]);
        $ecbDate = now('UTC')->format('Y-m-d');
        Http::fake([
            'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml' => Http::response(
                '<Envelope><Cube><Cube time="'.$ecbDate.'"><Cube currency="USD" rate="1.1"/></Cube></Cube></Envelope>'
            ),
        ]);

        $product = $this->product(['prix' => 165]);
        $destination = DeliveryDestination::where('code', 'MQ')->firstOrFail();
        $destination->update(['active' => true]);
        $this->rate($destination, 'normal');

        $quote = app(DeliveryQuoteService::class)->quote(
            'MQ',
            'Fort-de-France',
            'normal',
            [['produit' => $product, 'quantite' => 1]]
        );

        $this->assertSame(0.0, $quote['fee']);
        $this->assertSame('USD', $quote['fx']['currency']);
        $this->assertSame('0.9090909091', $quote['fx']['rate_to_eur']);
    }

    public function test_non_eur_quote_is_blocked_when_exchange_conversion_is_disabled(): void
    {
        DeliverySetting::updateOrCreate(['key' => 'fx_enabled'], ['value' => '0']);
        config(['services.stripe.currency' => 'usd']);
        DeliveryDestination::where('code', 'MQ')->update(['active' => true]);

        try {
            app(DeliveryQuoteService::class)->quote(
                'MQ',
                'Fort-de-France',
                'normal',
                []
            );
            $this->fail('A non-EUR quote must require a reliable exchange-rate source.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('livraison', $exception->errors());
        }
    }

    /**
     * @return array{User, Commande, DeliveryRate}
     */
    private function checkoutOrder(): array
    {
        config([
            'services.stripe.secret' => 'sk_test_checkout',
            'services.stripe.currency' => 'eur',
        ]);
        $customer = User::factory()->create();
        $product = $this->product(['prix' => 24.00]);
        $destination = DeliveryDestination::where('code', 'MQ')->firstOrFail();
        $destination->update(['active' => true]);
        $rate = $this->rate($destination, 'normal');

        $commande = Commande::create([
            'user_id' => $customer->id,
            'numero' => 'CMD-'.Str::upper(Str::random(10)),
            'total' => 27.00,
            'items_subtotal' => 24.00,
            'delivery_fee' => 3.00,
            'delivery_mode' => 'normal',
            'delivery_destination_id' => $destination->id,
            'delivery_rate_id' => $rate->id,
            'delivery_provider' => 'manual',
            'delivery_quote_status' => 'confirmed_manual',
            'delivery_quote_expires_at' => now()->addHour(),
            'delivery_estimate_min_days' => $rate->minimum_days,
            'delivery_estimate_max_days' => $rate->maximum_days,
            'delivery_snapshot_destination_code' => $destination->code,
            'delivery_snapshot_destination_name' => $destination->name,
            'delivery_snapshot_commune' => 'Fort-de-France',
            'delivery_snapshot_item_quantity' => 1,
            'delivery_snapshot_weight_grams' => 1000,
            'delivery_snapshot_base_fee_eur' => 1.00,
            'delivery_snapshot_fixed_surcharge_eur' => 0.00,
            'delivery_snapshot_weight_surcharge_eur' => 2.00,
            'delivery_snapshot_quantity_surcharge_eur' => 0.00,
            'delivery_snapshot_margin_percent' => 0.00,
            'delivery_snapshot_final_fee' => 3.00,
            'delivery_snapshot_currency' => 'eur',
            'currency' => 'eur',
            'fx_rate_to_eur' => '1.0000000000',
            'fx_source' => 'identity',
            'statut' => 'en_attente',
            'statut_paiement' => 'en_attente',
            'payment_expires_at' => now()->addHour(),
        ]);

        \App\Models\AdresseLivraison::create([
            'commande_id' => $commande->id,
            'nom_complet' => 'Client Test',
            'telephone' => '0696000000',
            'adresse' => '1 rue du Centre',
            'code_postal' => '97200',
            'ville' => 'Fort-de-France',
            'pays' => $destination->name,
        ]);
        LigneCommande::create([
            'commande_id' => $commande->id,
            'produit_id' => $product->id,
            'boutique_id' => $product->boutique_id,
            'quantite' => 1,
            'prix_unitaire' => 24.00,
        ]);

        return [$customer, $commande, $rate];
    }

    private function rate(DeliveryDestination $destination, string $mode, array $overrides = []): DeliveryRate
    {
        return DeliveryRate::create(array_merge([
            'destination_id' => $destination->id,
            'origin_code' => 'MQ',
            'mode' => $mode,
            'label' => 'Grille manuelle de test',
            'commune' => null,
            'min_weight_grams' => 0,
            'max_weight_grams' => 30000,
            'min_quantity' => 1,
            'max_quantity' => 1000000,
            'base_fee' => 1,
            'fee_per_kg' => 2,
            'surcharge' => 0,
            'margin_percent' => 0,
            'minimum_days' => 1,
            'maximum_days' => $mode === 'express' ? 1 : 3,
            'cutoff_time' => '23:59:00',
            'service_days' => [1, 2, 3, 4, 5, 6, 7],
            'daily_capacity' => 50,
            'active' => true,
        ], $overrides));
    }

    private function product(array $attributes = []): Produit
    {
        $merchant = User::factory()->create(['role' => 'commercant']);
        $boutique = Boutique::create([
            'user_id' => $merchant->id,
            'nom' => 'Boutique livraison',
            'slug' => 'boutique-'.Str::uuid(),
            'statut' => 'active',
        ]);

        return $boutique->produits()->create(array_merge([
            'nom' => 'Produit test',
            'slug' => 'produit-'.Str::uuid(),
            'prix' => 24.00,
            'stock' => 5,
            'actif' => true,
            'express_enabled' => true,
            'preparation_delay' => 'immediate',
            'weight_grams' => 1000,
            'length_cm' => 10,
            'width_cm' => 10,
            'height_cm' => 10,
        ], $attributes));
    }

    private function orderWithLine(int $quantity = 1): array
    {
        $merchant = User::factory()->create(['role' => 'commercant']);
        $client = User::factory()->create();
        $boutique = Boutique::create([
            'user_id' => $merchant->id,
            'nom' => 'Boutique colis',
            'slug' => 'boutique-'.Str::uuid(),
            'statut' => 'active',
            'type_boutique' => 'commercant',
        ]);
        $product = $boutique->produits()->create([
            'nom' => 'Produit colis',
            'slug' => 'produit-'.Str::uuid(),
            'prix' => 10.00,
            'stock' => 5,
            'actif' => true,
            'weight_grams' => 1000,
        ]);
        $commande = Commande::create([
            'user_id' => $client->id,
            'numero' => 'CMD-'.Str::upper(Str::random(10)),
            'total' => 10 * $quantity,
            'statut' => 'confirmee',
            'statut_paiement' => 'paye',
        ]);
        $line = LigneCommande::create([
            'commande_id' => $commande->id,
            'produit_id' => $product->id,
            'boutique_id' => $boutique->id,
            'quantite' => $quantity,
            'prix_unitaire' => 10,
        ]);

        return [$merchant, $client, $boutique, $product, $commande, $line];
    }

    /**
     * @return array{legal_terms_accepted: string, legal_terms_version_id: int}
     */
    private function legalCheckoutFields(): array
    {
        $version = $this->publishLegalDocument('terms_of_sale');

        return [
            'legal_terms_accepted' => '1',
            'legal_terms_version_id' => $version->id,
        ];
    }

    private function prepareTransfer(Commande $commande, Boutique $boutique): PaiementBoutique
    {
        Storage::fake('private');
        config([
            'services.stripe.secret' => 'sk_test_transfer_fake',
            'services.stripe.currency' => 'eur',
        ]);
        $boutique->update(['stripe_account_id' => 'acct_test_merchant']);
        $this->classifyBoutiqueForPayout($boutique);
        $commande->update([
            'livraison_confirmee' => true,
            'livraison_confirmee_par' => 'admin',
            'stripe_payment_intent_id' => 'pi_paid_order',
        ]);
        $this->createDeliveredPackage($commande, $boutique);

        return PaiementBoutique::create([
            'commande_id' => $commande->id,
            'boutique_id' => $boutique->id,
            'montant_brut' => 10,
            'commission_plateforme' => 1,
            'montant_net' => 9,
            'statut_paiement' => 'paye',
        ]);
    }

    private function classifyBoutiqueForPayout(
        Boutique $boutique,
        string $classification = 'independent'
    ): void {
        $admin = User::factory()->create(['role' => 'admin']);
        $evidence = 'Vérification administrative de la boutique.';
        $classifiedAt = now();

        $boutique->forceFill([
            'stripe_payout_classification' => $classification,
            'stripe_payout_classification_evidence' => $evidence,
            'stripe_payout_classified_by' => $admin->id,
            'stripe_payout_classified_at' => $classifiedAt,
        ])->save();
        $boutique->stripePayoutClassificationEvents()->create([
            'classification' => $classification,
            'evidence' => $evidence,
            'actor_id' => $admin->id,
            'actor_label' => $admin->name,
            'created_at' => $classifiedAt,
        ]);
    }

    private function createDeliveredPackage(
        Commande $commande,
        Boutique $boutique,
        bool $recordProof = true,
        bool $recordDocumentProof = true
    ): DeliveryPackage {
        $package = DeliveryPackage::create([
            'commande_id' => $commande->id,
            'boutique_id' => $boutique->id,
            'status' => 'delivered',
        ]);

        if ($recordProof) {
            $actor = User::factory()->create(['role' => 'admin']);
            DeliveryEvent::create([
                'commande_id' => $commande->id,
                'package_id' => $package->id,
                'stage' => 'delivered',
                'actor_id' => $actor->id,
                'actor_label' => 'Marketplace',
                'details' => 'Preuve de livraison test.',
                'occurred_at' => now(),
            ]);

            if ($recordDocumentProof) {
                $path = 'delivery-proofs/'.$package->id.'/preuve.pdf';
                Storage::disk('private')->put($path, "%PDF-1.4\n%%EOF");
                CommandeDocument::create([
                    'commande_id' => $commande->id,
                    'package_id' => $package->id,
                    'boutique_id' => $boutique->id,
                    'uploaded_by' => $actor->id,
                    'document_type' => 'delivery_proof',
                    'source' => 'manual',
                    'storage_path' => $path,
                    'original_file_name' => 'preuve.pdf',
                    'mime_type' => 'application/pdf',
                ]);
            }
        }

        return $package;
    }

    private function stripeReadClient(array $charge): \Mockery\MockInterface
    {
        $stripeClient = \Mockery::mock(\Stripe\HttpClient\ClientInterface::class);
        $stripeClient->shouldReceive('request')
            ->twice()
            ->andReturn(
                $this->stripeResponse([
                    'id' => 'acct_test_merchant',
                    'object' => 'account',
                    'capabilities' => ['transfers' => 'active'],
                ]),
                $this->stripeResponse([
                    'id' => 'pi_paid_order',
                    'object' => 'payment_intent',
                    'status' => 'succeeded',
                    'amount' => 1000,
                    'currency' => 'eur',
                    'latest_charge' => $charge,
                ])
            );

        return $stripeClient;
    }

    private function stripeResponse(array $data): array
    {
        return [
            json_encode($data, JSON_THROW_ON_ERROR),
            200,
            ['content-type' => 'application/json'],
        ];
    }

    /**
     * @param  array<string, mixed>  $session
     * @return array{body: string, signature: string}
     */
    private function stripeWebhookPayload(array $session, string $eventId): array
    {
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
            (string) config('services.stripe.webhook_secret')
        );

        return [
            'body' => $body,
            'signature' => 't='.$timestamp.',v1='.$signature,
        ];
    }
}
