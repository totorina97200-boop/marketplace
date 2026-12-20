<?php

namespace Tests\Feature;

use App\Mail\GuestOrderConfirmation;
use App\Models\Boutique;
use App\Models\Commande;
use App\Models\CjSupplierOrderApproval;
use App\Models\DeliveryDestination;
use App\Models\DeliveryRate;
use App\Models\Facture;
use App\Models\LigneCommande;
use App\Models\PaiementBoutique;
use App\Models\Produit;
use App\Models\StripeFinancialRecord;
use App\Models\User;
use App\Notifications\CommandeEnregistree;
use App\Notifications\NouvelleCommandeCommercant;
use App\Services\CommissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use Tests\Support\CreatesPublishedLegalDocuments;

class StripePaymentLifecycleTest extends TestCase
{
    use RefreshDatabase;
    use CreatesPublishedLegalDocuments;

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

    public function test_paid_cj_line_creates_one_review_and_manual_approval_never_calls_supplier_api(): void
    {
        Http::preventStrayRequests();
        $order = $this->createOrder();
        $store = Boutique::create([
            'user_id' => null,
            'nom' => 'Marché officiel',
            'slug' => 'marche-officiel-'.Str::uuid(),
            'statut' => 'active',
            'type_boutique' => 'cj',
        ]);
        $store->forceFill([
            'official_cj_key' => Boutique::OFFICIAL_CJ_KEY,
            'stripe_payout_classification' => 'official',
        ])->save();
        $product = $store->produits()->create([
            'nom' => 'Produit CJ commandé',
            'slug' => 'produit-cj-'.Str::uuid(),
            'prix' => 10,
            'stock' => 4,
            'actif' => true,
        ]);
        $product->forceFill([
            'origine' => Produit::ORIGINE_CJ,
            'cj_product_id' => 'cj-order-product',
            'cj_variant_id' => 'cj-order-variant',
            'cj_stock' => 12,
        ])->save();
        LigneCommande::create([
            'commande_id' => $order['commande']->id,
            'produit_id' => $product->id,
            'boutique_id' => $store->id,
            'quantite' => 2,
            'prix_unitaire' => 10,
        ]);
        $order['commande']->update(['total' => 47, 'items_subtotal' => 47]);
        app(CommissionService::class)->enregistrerPaiementsBoutiques($order['commande']);
        $session = [...$this->paidCheckoutSession($order['commande']), 'amount_total' => 4700];

        $this->postStripeWebhook($session, 'evt_paid_cj_review')->assertOk();
        $this->postStripeWebhook($session, 'evt_paid_cj_review')
            ->assertOk()
            ->assertSeeText('Evenement deja traite.');

        $approval = CjSupplierOrderApproval::query()->firstOrFail();
        $this->assertSame(CjSupplierOrderApproval::STATUS_AWAITING_REVIEW, $approval->status);
        $this->assertSame('cj-order-product', $approval->cj_product_id);
        $this->assertSame('cj-order-variant', $approval->cj_variant_id);
        $this->assertSame(2, $approval->quantity);
        $this->assertDatabaseCount('cj_supplier_order_approval_events', 1);

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)
            ->post(route('admin.produits-cj.commandes-fournisseur.approbation', $approval), [
                'evidence' => 'Produit, variante, quantité et stock CJ vérifiés.',
            ])
            ->assertRedirect(route('admin.produits-cj.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame(
            CjSupplierOrderApproval::STATUS_APPROVED_FOR_MANUAL_ORDER,
            $approval->fresh()->status
        );
        $this->assertDatabaseCount('cj_supplier_order_approval_events', 2);
        $this->actingAs($admin)
            ->get(route('admin.produits-cj.index'))
            ->assertOk()
            ->assertSeeText('Revue administrative des lignes fournisseur CJ')
            ->assertSeeText('Aucun ordre fournisseur n’a été envoyé');

        $this->actingAs($admin)
            ->post(route('admin.produits-cj.commandes-fournisseur.approbation', $approval), [
                'evidence' => 'Tentative répétée de validation administrative.',
            ])
            ->assertSessionHasErrors([
                'approval' => 'Cette ligne n’est pas en attente de revue administrative.',
            ]);
        $this->assertDatabaseCount('cj_supplier_order_approval_events', 2);
    }

    public function test_cj_manual_order_approval_is_blocked_by_a_refund_record(): void
    {
        Http::preventStrayRequests();
        $order = $this->createOrder();
        $store = Boutique::create([
            'user_id' => null,
            'nom' => 'Marché officiel',
            'slug' => 'marche-officiel-'.Str::uuid(),
            'statut' => 'active',
            'type_boutique' => 'cj',
        ]);
        $store->forceFill([
            'official_cj_key' => Boutique::OFFICIAL_CJ_KEY,
            'stripe_payout_classification' => 'official',
        ])->save();
        $product = $store->produits()->create([
            'nom' => 'Produit CJ remboursé',
            'slug' => 'produit-cj-'.Str::uuid(),
            'prix' => 10,
            'stock' => 4,
            'actif' => true,
        ]);
        $product->forceFill([
            'origine' => Produit::ORIGINE_CJ,
            'cj_product_id' => 'cj-refund-product',
            'cj_variant_id' => 'cj-refund-variant',
            'cj_stock' => 12,
        ])->save();
        LigneCommande::create([
            'commande_id' => $order['commande']->id,
            'produit_id' => $product->id,
            'boutique_id' => $store->id,
            'quantite' => 1,
            'prix_unitaire' => 10,
        ]);
        $order['commande']->update(['statut_paiement' => 'paye']);
        app(\App\Services\CjSupplierOrderApprovalService::class)
            ->recordPaidOrder($order['commande']);
        StripeFinancialRecord::query()->create([
            'stripe_object_id' => 're_cj_refund_block',
            'stripe_event_id' => 'evt_cj_refund_block',
            'stripe_event_created' => now()->timestamp,
            'object_type' => 'refund',
            'commande_id' => $order['commande']->id,
            'stripe_payment_intent_id' => 'pi_cj_refund_block',
            'amount_cents' => 1000,
            'currency' => 'eur',
            'status' => 'succeeded',
        ]);
        $approval = CjSupplierOrderApproval::query()->firstOrFail();
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post(route('admin.produits-cj.commandes-fournisseur.approbation', $approval), [
                'evidence' => 'Validation demandée malgré un remboursement connu.',
            ])
            ->assertSessionHasErrors([
                'approval' => 'La commande n’est plus éligible : paiement non confirmé, remboursement ou litige enregistré.',
            ]);

        $this->assertSame(CjSupplierOrderApproval::STATUS_AWAITING_REVIEW, $approval->fresh()->status);
        $this->assertDatabaseCount('cj_supplier_order_approval_events', 1);
    }

    public function test_cj_manual_order_approval_is_blocked_when_known_stock_cannot_cover_demand(): void
    {
        Http::preventStrayRequests();
        $order = $this->createOrder();
        $store = Boutique::create([
            'user_id' => null,
            'nom' => 'Marché officiel',
            'slug' => 'marche-officiel-'.Str::uuid(),
            'statut' => 'active',
            'type_boutique' => 'cj',
        ]);
        $store->forceFill([
            'official_cj_key' => Boutique::OFFICIAL_CJ_KEY,
            'stripe_payout_classification' => 'official',
        ])->save();
        $product = $store->produits()->create([
            'nom' => 'Produit CJ stock bas',
            'slug' => 'produit-cj-'.Str::uuid(),
            'prix' => 10,
            'stock' => 4,
            'actif' => true,
        ]);
        $product->forceFill([
            'origine' => Produit::ORIGINE_CJ,
            'cj_product_id' => 'cj-stock-product',
            'cj_variant_id' => 'cj-stock-variant',
            'cj_stock' => 1,
        ])->save();
        LigneCommande::create([
            'commande_id' => $order['commande']->id,
            'produit_id' => $product->id,
            'boutique_id' => $store->id,
            'quantite' => 2,
            'prix_unitaire' => 10,
        ]);
        $order['commande']->update(['statut_paiement' => 'paye']);
        app(\App\Services\CjSupplierOrderApprovalService::class)
            ->recordPaidOrder($order['commande']);
        $approval = CjSupplierOrderApproval::query()->firstOrFail();
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post(route('admin.produits-cj.commandes-fournisseur.approbation', $approval), [
                'evidence' => 'Le stock synchronisé est inférieur à la demande.',
            ])
            ->assertSessionHasErrors([
                'approval' => 'Le dernier stock CJ synchronisé ne couvre pas les quantités en revue ou déjà autorisées.',
            ]);

        $this->assertSame(CjSupplierOrderApproval::STATUS_AWAITING_REVIEW, $approval->fresh()->status);
        $this->assertDatabaseCount('cj_supplier_order_approval_events', 1);
    }

    public function test_partial_refunds_are_idempotent_and_allocated_across_stores_in_cents(): void
    {
        $order = $this->createOrder();
        $merchant = User::factory()->create(['role' => 'commercant']);
        $secondBoutique = Boutique::create([
            'user_id' => $merchant->id,
            'nom' => 'Deuxième boutique',
            'slug' => 'boutique-'.Str::uuid(),
            'statut' => 'active',
        ]);
        $secondProduct = $secondBoutique->produits()->create([
            'nom' => 'Produit complémentaire',
            'slug' => 'produit-'.Str::uuid(),
            'prix' => 13.00,
            'stock' => 5,
            'actif' => true,
        ]);
        LigneCommande::create([
            'commande_id' => $order['commande']->id,
            'produit_id' => $secondProduct->id,
            'boutique_id' => $secondBoutique->id,
            'quantite' => 1,
            'prix_unitaire' => 13.00,
        ]);
        $order['commande']->update(['total' => 40.00, 'items_subtotal' => 40.00]);
        app(CommissionService::class)->enregistrerPaiementsBoutiques($order['commande']);
        $this->markOrderPaid($order['commande'], 'pi_multi_store_refund');

        $refund = [
            'id' => 're_multi_store_1',
            'object' => 'refund',
            'amount' => 1000,
            'currency' => 'eur',
            'status' => 'succeeded',
            'payment_intent' => 'pi_multi_store_refund',
            'charge' => 'ch_multi_store_refund',
        ];
        $this->postStripeEvent('refund.created', $refund, 'evt_multi_store_refund_1')->assertOk();
        $this->postStripeEvent('refund.created', $refund, 'evt_multi_store_refund_1')
            ->assertOk()
            ->assertSeeText('Evenement deja traite.');

        $this->postStripeEvent('refund.created', [
            ...$refund,
            'id' => 're_multi_store_2',
            'amount' => 501,
        ], 'evt_multi_store_refund_2')->assertOk();

        $records = StripeFinancialRecord::query()
            ->where('object_type', 'refund')
            ->with('allocations')
            ->get();
        $this->assertCount(2, $records);
        $this->assertSame(1501, (int) $records->sum('amount_cents'));
        $this->assertSame(1501, (int) $records->sum(fn ($record) => $record->allocations->sum('gross_cents')));
        $this->assertSame(150, (int) $records->sum(fn ($record) => $record->allocations->sum('commission_cents')));
        $this->assertSame(1351, (int) $records->sum(fn ($record) => $record->allocations->sum('net_cents')));
        $this->assertSame(
            1,
            \App\Models\StripeWebhookEvent::query()
                ->where('stripe_event_id', 'evt_multi_store_refund_1')
                ->count()
        );
    }

    public function test_charge_balance_transaction_records_exact_fees_once_across_duplicate_sources(): void
    {
        $order = $this->createOrder();
        $this->markOrderPaid($order['commande'], 'pi_charge_balance_fee');
        $stripeClient = \Mockery::mock(\Stripe\HttpClient\ClientInterface::class);
        $stripeClient->shouldReceive('request')
            ->twice()
            ->withArgs(fn ($method, $url): bool =>
                $method === 'get' &&
                str_ends_with($url, '/v1/balance_transactions/txn_charge_fee')
            )
            ->andReturn(
                $this->stripeResponse([
                    'id' => 'txn_charge_fee',
                    'object' => 'balance_transaction',
                    'amount' => 2700,
                    'fee' => 110,
                    'net' => 2590,
                    'currency' => 'eur',
                    'status' => 'available',
                    'type' => 'charge',
                    'reporting_category' => 'charge',
                    'source' => 'ch_charge_fee',
                    'fee_details' => [[
                        'amount' => 110,
                        'currency' => 'eur',
                        'type' => 'stripe_fee',
                        'description' => 'Processing fee',
                    ]],
                ]),
                $this->stripeResponse([
                    'id' => 'txn_charge_fee',
                    'object' => 'balance_transaction',
                    'amount' => 2700,
                    'fee' => 110,
                    'net' => 2590,
                    'currency' => 'eur',
                    'status' => 'available',
                    'type' => 'charge',
                    'reporting_category' => 'charge',
                    'source' => 'ch_charge_fee',
                    'fee_details' => [[
                        'amount' => 110,
                        'currency' => 'eur',
                        'type' => 'stripe_fee',
                        'description' => 'Processing fee',
                    ]],
                ])
            );
        \Stripe\ApiRequestor::setHttpClient($stripeClient);

        try {
            $charge = [
                'id' => 'ch_charge_fee',
                'object' => 'charge',
                'payment_intent' => 'pi_charge_balance_fee',
                'amount' => 2700,
                'currency' => 'eur',
                'status' => 'succeeded',
                'balance_transaction' => 'txn_charge_fee',
            ];
            $this->postStripeEvent('charge.succeeded', $charge, 'evt_charge_fee_1')->assertOk();
            $this->postStripeEvent('charge.updated', $charge, 'evt_charge_fee_2')->assertOk();
        } finally {
            \Stripe\ApiRequestor::setHttpClient(null);
        }

        $this->assertDatabaseCount('stripe_balance_transactions', 1);
        $this->assertDatabaseHas('stripe_balance_transactions', [
            'stripe_source_type' => 'charge',
            'stripe_source_id' => 'ch_charge_fee',
            'stripe_balance_transaction_id' => 'txn_charge_fee',
            'amount_cents' => 2700,
            'fee_cents' => 110,
            'net_cents' => 2590,
            'sync_status' => 'synced',
        ]);
        $this->assertSame(
            110,
            (int) \App\Models\StripeBalanceTransaction::query()->sum('fee_cents')
        );
    }

    public function test_out_of_order_charge_event_does_not_replace_a_newer_balance_transaction(): void
    {
        $order = $this->createOrder();
        $this->markOrderPaid($order['commande'], 'pi_out_of_order_balance');
        $stripeClient = \Mockery::mock(\Stripe\HttpClient\ClientInterface::class);
        $stripeClient->shouldReceive('request')
            ->once()
            ->andReturn($this->stripeResponse([
                'id' => 'txn_newer_balance',
                'object' => 'balance_transaction',
                'amount' => 2700,
                'fee' => 110,
                'net' => 2590,
                'currency' => 'eur',
                'status' => 'available',
                'source' => 'ch_out_of_order',
            ]));
        \Stripe\ApiRequestor::setHttpClient($stripeClient);

        try {
            $charge = [
                'id' => 'ch_out_of_order',
                'object' => 'charge',
                'payment_intent' => 'pi_out_of_order_balance',
                'amount' => 2700,
                'currency' => 'eur',
                'status' => 'succeeded',
                'balance_transaction' => 'txn_newer_balance',
            ];
            $newerCreated = now()->timestamp + 60;
            $this->postStripeEvent(
                'charge.succeeded',
                $charge,
                'evt_newer_balance',
                $newerCreated
            )->assertOk();
            $this->postStripeEvent(
                'charge.updated',
                [...$charge, 'balance_transaction' => 'txn_stale_balance'],
                'evt_stale_balance',
                $newerCreated - 30
            )->assertOk();
        } finally {
            \Stripe\ApiRequestor::setHttpClient(null);
        }

        $this->assertDatabaseCount('stripe_balance_transactions', 1);
        $this->assertDatabaseHas('stripe_balance_transactions', [
            'stripe_source_id' => 'ch_out_of_order',
            'stripe_balance_transaction_id' => 'txn_newer_balance',
            'fee_cents' => 110,
            'sync_status' => 'synced',
        ]);
    }

    public function test_missing_stripe_fee_remains_incomplete_instead_of_being_estimated(): void
    {
        $order = $this->createOrder();
        $this->markOrderPaid($order['commande'], 'pi_missing_balance_fee');
        $stripeClient = \Mockery::mock(\Stripe\HttpClient\ClientInterface::class);
        $stripeClient->shouldReceive('request')
            ->once()
            ->andReturn($this->stripeResponse([
                'id' => 'txn_missing_fee',
                'object' => 'balance_transaction',
                'amount' => 2700,
                'net' => 2700,
                'currency' => 'eur',
                'status' => 'available',
                'source' => 'ch_missing_fee',
            ]));
        \Stripe\ApiRequestor::setHttpClient($stripeClient);

        try {
            $this->postStripeEvent('charge.succeeded', [
                'id' => 'ch_missing_fee',
                'object' => 'charge',
                'payment_intent' => 'pi_missing_balance_fee',
                'amount' => 2700,
                'currency' => 'eur',
                'status' => 'succeeded',
                'balance_transaction' => 'txn_missing_fee',
            ], 'evt_missing_balance_fee')->assertOk();
        } finally {
            \Stripe\ApiRequestor::setHttpClient(null);
        }

        $this->assertDatabaseHas('stripe_balance_transactions', [
            'stripe_balance_transaction_id' => 'txn_missing_fee',
            'fee_cents' => null,
            'sync_status' => 'incomplete',
        ]);
    }

    public function test_incoherent_stripe_balance_amounts_are_flagged_without_recalculating_the_fee(): void
    {
        $order = $this->createOrder();
        $this->markOrderPaid($order['commande'], 'pi_incoherent_balance');
        $stripeClient = \Mockery::mock(\Stripe\HttpClient\ClientInterface::class);
        $stripeClient->shouldReceive('request')
            ->once()
            ->andReturn($this->stripeResponse([
                'id' => 'txn_incoherent_balance',
                'object' => 'balance_transaction',
                'amount' => 2700,
                'fee' => 110,
                'net' => 2500,
                'currency' => 'eur',
                'status' => 'available',
                'source' => 'ch_incoherent_balance',
            ]));
        \Stripe\ApiRequestor::setHttpClient($stripeClient);

        try {
            $this->postStripeEvent('charge.succeeded', [
                'id' => 'ch_incoherent_balance',
                'object' => 'charge',
                'payment_intent' => 'pi_incoherent_balance',
                'amount' => 2700,
                'currency' => 'eur',
                'status' => 'succeeded',
                'balance_transaction' => 'txn_incoherent_balance',
            ], 'evt_incoherent_balance')->assertOk();
        } finally {
            \Stripe\ApiRequestor::setHttpClient(null);
        }

        $this->assertDatabaseHas('stripe_balance_transactions', [
            'stripe_balance_transaction_id' => 'txn_incoherent_balance',
            'fee_cents' => 110,
            'net_cents' => 2500,
            'sync_status' => 'inconsistent',
        ]);
    }

    public function test_stripe_balance_read_failure_is_persisted_as_an_error_without_a_fee_fallback(): void
    {
        $order = $this->createOrder();
        $this->markOrderPaid($order['commande'], 'pi_balance_read_failure');
        $stripeClient = \Mockery::mock(\Stripe\HttpClient\ClientInterface::class);
        $stripeClient->shouldReceive('request')
            ->once()
            ->andReturn([
                json_encode([
                    'error' => [
                        'type' => 'api_error',
                        'message' => 'Temporary Stripe read failure.',
                    ],
                ], JSON_THROW_ON_ERROR),
                500,
                ['content-type' => 'application/json'],
            ]);
        \Stripe\ApiRequestor::setHttpClient($stripeClient);

        try {
            $this->postStripeEvent('charge.succeeded', [
                'id' => 'ch_balance_read_failure',
                'object' => 'charge',
                'payment_intent' => 'pi_balance_read_failure',
                'amount' => 2700,
                'currency' => 'eur',
                'status' => 'succeeded',
                'balance_transaction' => 'txn_balance_read_failure',
            ], 'evt_balance_read_failure')->assertOk();
        } finally {
            \Stripe\ApiRequestor::setHttpClient(null);
        }

        $this->assertDatabaseHas('stripe_balance_transactions', [
            'stripe_balance_transaction_id' => 'txn_balance_read_failure',
            'fee_cents' => null,
            'sync_status' => 'error',
        ]);
    }

    public function test_refund_balance_transaction_fee_is_linked_to_refund_without_seller_attribution(): void
    {
        $order = $this->createOrder();
        $this->markOrderPaid($order['commande'], 'pi_refund_balance_fee');
        $stripeClient = \Mockery::mock(\Stripe\HttpClient\ClientInterface::class);
        $stripeClient->shouldReceive('request')
            ->once()
            ->andReturn($this->stripeResponse([
                'id' => 'txn_refund_fee',
                'object' => 'balance_transaction',
                'amount' => -1000,
                'fee' => 45,
                'net' => -1045,
                'currency' => 'eur',
                'status' => 'available',
                'type' => 'refund',
                'reporting_category' => 'refund',
                'source' => 're_refund_balance_fee',
            ]));
        \Stripe\ApiRequestor::setHttpClient($stripeClient);

        try {
            $this->postStripeEvent('refund.created', [
                'id' => 're_refund_balance_fee',
                'object' => 'refund',
                'amount' => 1000,
                'currency' => 'eur',
                'status' => 'succeeded',
                'payment_intent' => 'pi_refund_balance_fee',
                'charge' => 'ch_refund_balance_fee',
                'balance_transaction' => 'txn_refund_fee',
            ], 'evt_refund_balance_fee')->assertOk();
        } finally {
            \Stripe\ApiRequestor::setHttpClient(null);
        }

        $record = StripeFinancialRecord::query()
            ->where('stripe_object_id', 're_refund_balance_fee')
            ->firstOrFail();
        $this->assertDatabaseHas('stripe_balance_transactions', [
            'stripe_source_type' => 'refund',
            'stripe_source_id' => 're_refund_balance_fee',
            'stripe_financial_record_id' => $record->id,
            'fee_cents' => 45,
            'sync_status' => 'synced',
        ]);
        $this->assertSame(900, (int) $record->allocations()->sum('net_cents'));
    }

    public function test_financial_event_rejects_a_refund_larger_than_the_order(): void
    {
        $order = $this->createOrder();
        $this->markOrderPaid($order['commande'], 'pi_oversized_refund');

        $this->postStripeEvent('refund.created', [
            'id' => 're_oversized',
            'object' => 'refund',
            'amount' => 2701,
            'currency' => 'eur',
            'status' => 'succeeded',
            'payment_intent' => 'pi_oversized_refund',
            'charge' => 'ch_oversized_refund',
        ], 'evt_oversized_refund')->assertServerError();

        $this->assertDatabaseMissing('stripe_financial_records', [
            'stripe_object_id' => 're_oversized',
        ]);
        $this->assertDatabaseHas('stripe_webhook_events', [
            'stripe_event_id' => 'evt_oversized_refund',
            'status' => 'failed',
        ]);

        $this->postStripeEvent('refund.created', [
            'id' => 're_first_refund',
            'object' => 'refund',
            'amount' => 2000,
            'currency' => 'eur',
            'status' => 'succeeded',
            'payment_intent' => 'pi_oversized_refund',
            'charge' => 'ch_oversized_refund',
        ], 'evt_first_refund')->assertOk();
        $this->postStripeEvent('refund.created', [
            'id' => 're_cumulative_oversized',
            'object' => 'refund',
            'amount' => 800,
            'currency' => 'eur',
            'status' => 'succeeded',
            'payment_intent' => 'pi_oversized_refund',
            'charge' => 'ch_oversized_refund',
        ], 'evt_cumulative_oversized')->assertServerError();
        $this->assertDatabaseMissing('stripe_financial_records', [
            'stripe_object_id' => 're_cumulative_oversized',
        ]);
    }

    public function test_unconfirmed_transfer_with_a_refund_requires_manual_reconciliation(): void
    {
        $order = $this->createOrder();
        $this->markOrderPaid($order['commande'], 'pi_uncertain_transfer');
        $payment = $order['commande']->paiementsBoutiques()->firstOrFail();
        $payment->update([
            'stripe_transfer_status' => 'erreur',
            'stripe_transfer_amount_cents' => 2430,
        ]);

        $this->postStripeEvent('refund.created', [
            'id' => 're_uncertain_transfer',
            'object' => 'refund',
            'amount' => 2700,
            'currency' => 'eur',
            'status' => 'succeeded',
            'payment_intent' => 'pi_uncertain_transfer',
            'charge' => 'ch_uncertain_transfer',
        ], 'evt_uncertain_transfer')->assertOk();

        $this->assertDatabaseHas('stripe_financial_records', [
            'stripe_object_id' => 're_uncertain_transfer',
            'manual_reconciliation_required' => true,
        ]);
        $this->assertDatabaseHas('stripe_financial_allocations', [
            'paiement_boutique_id' => $payment->id,
            'stripe_transfer_reversal_id' => null,
            'reversal_status' => 'manual_review',
        ]);
    }

    public function test_financial_webhook_waits_for_the_shared_order_lock(): void
    {
        $order = $this->createOrder();
        $this->markOrderPaid($order['commande'], 'pi_financial_order_lock');
        $lock = Cache::lock('stripe-financial-order-'.$order['commande']->id, 300);
        $this->assertTrue($lock->get());

        try {
            $this->postStripeEvent('refund.created', [
                'id' => 're_locked_order',
                'object' => 'refund',
                'amount' => 100,
                'currency' => 'eur',
                'status' => 'succeeded',
                'payment_intent' => 'pi_financial_order_lock',
                'charge' => 'ch_locked_order',
            ], 'evt_locked_order')->assertServerError();
        } finally {
            $lock->release();
        }

        $this->assertDatabaseMissing('stripe_financial_records', [
            'stripe_object_id' => 're_locked_order',
        ]);
    }

    public function test_dispute_created_blocks_in_ledger_and_a_won_update_is_recorded(): void
    {
        $order = $this->createOrder();
        $this->markOrderPaid($order['commande'], 'pi_dispute_transition');

        $dispute = [
            'id' => 'dp_transition',
            'object' => 'dispute',
            'amount' => 2700,
            'currency' => 'eur',
            'status' => 'needs_response',
            'payment_intent' => 'pi_dispute_transition',
            'charge' => 'ch_dispute_transition',
        ];
        $this->postStripeEvent('charge.dispute.created', $dispute, 'evt_dispute_open')
            ->assertOk();
        $this->assertDatabaseHas('stripe_financial_records', [
            'stripe_object_id' => 'dp_transition',
            'status' => 'needs_response',
        ]);

        $this->postStripeEvent('charge.dispute.closed', [
            ...$dispute,
            'status' => 'won',
        ], 'evt_dispute_won')->assertOk();

        $this->assertDatabaseHas('stripe_financial_records', [
            'stripe_object_id' => 'dp_transition',
            'status' => 'won',
            'manual_reconciliation_required' => false,
        ]);
    }

    public function test_lost_dispute_after_transfer_creates_a_confirmed_reversal(): void
    {
        $order = $this->createOrder();
        $this->markOrderPaid($order['commande'], 'pi_lost_dispute');
        $payment = $order['commande']->paiementsBoutiques()->firstOrFail();
        $payment->update([
            'stripe_transfer_id' => 'tr_lost_dispute',
            'stripe_transfer_status' => 'transfere',
            'stripe_transfer_amount_cents' => 2430,
            'stripe_transfer_reversed_cents' => 0,
        ]);
        $stripeClient = \Mockery::mock(\Stripe\HttpClient\ClientInterface::class);
        $stripeClient->shouldReceive('request')
            ->once()
            ->andReturn([
                json_encode([
                    'id' => 'trr_lost_dispute',
                    'object' => 'transfer_reversal',
                    'amount' => 2430,
                    'currency' => 'eur',
                    'transfer' => 'tr_lost_dispute',
                    'balance_transaction' => [
                        'id' => 'txn_lost_dispute_reversal',
                        'object' => 'balance_transaction',
                        'amount' => -2430,
                        'fee' => 0,
                        'net' => -2430,
                        'currency' => 'eur',
                        'status' => 'available',
                        'source' => 'trr_lost_dispute',
                    ],
                ], JSON_THROW_ON_ERROR),
                200,
                ['content-type' => 'application/json'],
            ]);
        \Stripe\ApiRequestor::setHttpClient($stripeClient);

        try {
            $this->postStripeEvent('charge.dispute.closed', [
                'id' => 'dp_lost_dispute',
                'object' => 'dispute',
                'amount' => 2700,
                'currency' => 'eur',
                'status' => 'lost',
                'payment_intent' => 'pi_lost_dispute',
                'charge' => 'ch_lost_dispute',
            ], 'evt_lost_dispute')->assertOk();
        } finally {
            \Stripe\ApiRequestor::setHttpClient(null);
        }

        $this->assertDatabaseHas('stripe_financial_records', [
            'stripe_object_id' => 'dp_lost_dispute',
            'status' => 'lost',
        ]);
        $this->assertDatabaseHas('stripe_financial_allocations', [
            'paiement_boutique_id' => $payment->id,
            'stripe_transfer_reversal_id' => 'trr_lost_dispute',
            'reversed_cents' => 2430,
            'reversal_status' => 'reversed',
        ]);
        $this->assertDatabaseHas('stripe_balance_transactions', [
            'stripe_source_type' => 'transfer_reversal',
            'stripe_source_id' => 'trr_lost_dispute',
            'stripe_balance_transaction_id' => 'txn_lost_dispute_reversal',
            'fee_cents' => 0,
            'sync_status' => 'synced',
        ]);
    }

    public function test_successful_refund_after_transfer_creates_one_confirmed_capped_reversal(): void
    {
        $order = $this->createOrder();
        $this->markOrderPaid($order['commande'], 'pi_refund_after_transfer');
        $payment = $order['commande']->paiementsBoutiques()->firstOrFail();
        $payment->update([
            'stripe_transfer_id' => 'tr_refund_after_transfer',
            'stripe_transfer_status' => 'transfere',
            'stripe_transfer_amount_cents' => 2430,
            'stripe_transfer_reversed_cents' => 0,
        ]);
        $stripeClient = \Mockery::mock(\Stripe\HttpClient\ClientInterface::class);
        $reversalAmounts = [];
        $stripeClient->shouldReceive('request')
            ->twice()
            ->withArgs(function ($method, $url, $headers, $params, $hasFile, $apiMode) use (&$reversalAmounts): bool {
                $reversalAmounts[] = $params['amount'] ?? null;

                return $method === 'post'
                    && $url === 'https://api.stripe.com/v1/transfers/tr_refund_after_transfer/reversals'
                    && $apiMode === 'v1';
            })
            ->andReturn(
                [
                    json_encode([
                        'id' => 'trr_refund_after_transfer_1',
                        'object' => 'transfer_reversal',
                        'amount' => 1350,
                        'currency' => 'eur',
                        'transfer' => 'tr_refund_after_transfer',
                    ], JSON_THROW_ON_ERROR),
                    200,
                    ['content-type' => 'application/json'],
                ],
                [
                    json_encode([
                        'id' => 'trr_refund_after_transfer_2',
                        'object' => 'transfer_reversal',
                        'amount' => 1080,
                        'currency' => 'eur',
                        'transfer' => 'tr_refund_after_transfer',
                    ], JSON_THROW_ON_ERROR),
                    200,
                    ['content-type' => 'application/json'],
                ]
            );
        \Stripe\ApiRequestor::setHttpClient($stripeClient);

        try {
            $refund = [
                'id' => 're_refund_after_transfer_1',
                'object' => 'refund',
                'amount' => 1500,
                'currency' => 'eur',
                'status' => 'succeeded',
                'payment_intent' => 'pi_refund_after_transfer',
                'charge' => 'ch_refund_after_transfer',
            ];
            $this->postStripeEvent('refund.created', $refund, 'evt_refund_after_transfer')
                ->assertOk();
            $this->postStripeEvent('refund.created', $refund, 'evt_refund_after_transfer')
                ->assertOk()
                ->assertSeeText('Evenement deja traite.');
            $this->postStripeEvent('refund.created', [
                ...$refund,
                'id' => 're_refund_after_transfer_2',
                'amount' => 1200,
            ], 'evt_refund_after_transfer_2')->assertOk();
        } finally {
            \Stripe\ApiRequestor::setHttpClient(null);
        }

        $this->assertDatabaseHas('stripe_financial_allocations', [
            'paiement_boutique_id' => $payment->id,
            'stripe_transfer_reversal_id' => 'trr_refund_after_transfer_1',
            'reversed_cents' => 1350,
            'reversal_status' => 'reversed',
        ]);
        $this->assertDatabaseHas('stripe_financial_allocations', [
            'paiement_boutique_id' => $payment->id,
            'stripe_transfer_reversal_id' => 'trr_refund_after_transfer_2',
            'reversed_cents' => 1080,
            'reversal_status' => 'reversed',
        ]);
        $this->assertSame([1350, 1080], $reversalAmounts);
        $this->assertSame(2430, (int) $payment->fresh()->stripe_transfer_reversed_cents);
    }

    public function test_unconfirmed_reversal_remains_retryable_without_recording_success(): void
    {
        $order = $this->createOrder();
        $this->markOrderPaid($order['commande'], 'pi_reversal_retry');
        $payment = $order['commande']->paiementsBoutiques()->firstOrFail();
        $payment->update([
            'stripe_transfer_id' => 'tr_reversal_retry',
            'stripe_transfer_status' => 'transfere',
            'stripe_transfer_amount_cents' => 2430,
            'stripe_transfer_reversed_cents' => 0,
        ]);
        $stripeClient = \Mockery::mock(\Stripe\HttpClient\ClientInterface::class);
        $stripeClient->shouldReceive('request')
            ->twice()
            ->andReturn(
                [
                    json_encode(['error' => ['type' => 'api_error', 'message' => 'Temporary failure']], JSON_THROW_ON_ERROR),
                    500,
                    ['content-type' => 'application/json'],
                ],
                [
                    json_encode([
                        'id' => 'trr_reversal_retry',
                        'object' => 'transfer_reversal',
                        'amount' => 2430,
                        'currency' => 'eur',
                        'transfer' => 'tr_reversal_retry',
                    ], JSON_THROW_ON_ERROR),
                    200,
                    ['content-type' => 'application/json'],
                ]
            );
        \Stripe\ApiRequestor::setHttpClient($stripeClient);

        try {
            $refund = [
                'id' => 're_reversal_retry',
                'object' => 'refund',
                'amount' => 2700,
                'currency' => 'eur',
                'status' => 'succeeded',
                'payment_intent' => 'pi_reversal_retry',
                'charge' => 'ch_reversal_retry',
            ];
            $this->postStripeEvent('refund.created', $refund, 'evt_reversal_retry')
                ->assertServerError();
            $this->assertDatabaseHas('stripe_financial_allocations', [
                'paiement_boutique_id' => $payment->id,
                'stripe_transfer_reversal_id' => null,
                'reversal_status' => 'error',
            ]);
            $this->postStripeEvent('refund.created', $refund, 'evt_reversal_retry')
                ->assertOk();
        } finally {
            \Stripe\ApiRequestor::setHttpClient(null);
        }

        $this->assertDatabaseHas('stripe_financial_allocations', [
            'paiement_boutique_id' => $payment->id,
            'stripe_transfer_reversal_id' => 'trr_reversal_retry',
            'reversed_cents' => 2430,
            'reversal_status' => 'reversed',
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

    public function test_checkout_rejects_an_oversized_legacy_order_before_stripe_access(): void
    {
        $order = $this->createOrder(guest: true);
        $order['commande']->update(['total' => 1_000_000]);
        config(['services.stripe.secret' => null]);

        $this->withSession([
            'order_access_tokens.'.$order['commande']->id => $order['trackingToken'],
        ])->post(route('paiements.checkout', $order['commande']), [
            'legal_terms_accepted' => '1',
            'legal_terms_version_id' => $this->publishLegalDocument('terms_of_sale')->id,
        ])
            ->assertRedirect(route('commandes.tracking', $order['trackingToken']))
            ->assertSessionHas('error', 'Le montant dépasse le plafond pris en charge par Stripe.');
    }

    public function test_checkout_is_blocked_without_published_terms_before_creating_a_stripe_session(): void
    {
        Http::preventStrayRequests();
        $order = $this->createOrder(guest: true);
        $existingSessionId = $order['commande']->stripe_checkout_session_id;

        $this->withSession([
            'order_access_tokens.'.$order['commande']->id => $order['trackingToken'],
        ])->post(route('paiements.checkout', $order['commande']))
            ->assertRedirect(route('commandes.tracking', $order['trackingToken']))
            ->assertSessionHas(
               'error',
               'Le Centre juridique doit publier les conditions de vente avant tout paiement.'
            );

        $this->assertSame('en_attente', $order['commande']->fresh()->statut_paiement);
        $this->assertSame($existingSessionId, $order['commande']->fresh()->stripe_checkout_session_id);
        $this->assertDatabaseCount('legal_acceptances', 0);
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

    private function markOrderPaid(Commande $commande, string $paymentIntentId): void
    {
        $commande->update([
            'stripe_payment_intent_id' => $paymentIntentId,
            'statut_paiement' => 'paye',
        ]);
        $commande->paiementsBoutiques()->update(['statut_paiement' => 'paye']);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: string, 1: int, 2: array<string, string>}
     */
    private function stripeResponse(array $data): array
    {
        return [
            json_encode($data, JSON_THROW_ON_ERROR),
            200,
            ['content-type' => 'application/json'],
        ];
    }

    /**
     * @param  array<string, mixed>  $object
     */
    private function postStripeEvent(
        string $type,
        array $object,
        string $eventId,
        ?int $created = null
    ): TestResponse {
        $body = json_encode([
            'id' => $eventId,
            'object' => 'event',
            'api_version' => '2025-03-31.basil',
            'created' => $created ?? now()->timestamp,
            'data' => ['object' => $object],
            'livemode' => false,
            'pending_webhooks' => 1,
            'type' => $type,
        ], JSON_THROW_ON_ERROR);
        $timestamp = (string) now()->timestamp;
        $signature = hash_hmac('sha256', $timestamp.'.'.$body, 'whsec_test');

        return $this->call('POST', route('stripe.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => 't='.$timestamp.',v1='.$signature,
        ], $body);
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
