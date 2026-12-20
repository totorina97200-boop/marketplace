<?php

namespace Tests\Feature;

use App\Models\Boutique;
use App\Models\Commande;
use App\Models\CommandeDocument;
use App\Models\DeliveryPackage;
use App\Models\PaiementBoutique;
use App\Models\StripeBalanceTransaction;
use App\Models\StripeFinancialAllocation;
use App\Models\StripeFinancialRecord;
use App\Models\User;
use App\Services\CommissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminFacturationExpeditionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        $this->withoutVite();
    }

    public function test_admin_uploads_and_downloads_a_private_shipping_document(): void
    {
        Storage::fake('private');
        $admin = User::factory()->create(['role' => 'admin']);
        $merchant = User::factory()->create(['role' => 'commercant']);
        $commande = $this->createOrder();

        $this->actingAs($merchant)
            ->post(route('admin.facturation-expeditions.documents.store', $commande), [
                'document_type' => 'shipping_label',
                'document' => UploadedFile::fake()->createWithContent(
                    'etiquette.pdf',
                    "%PDF-1.4\n%%EOF"
                ),
            ])
            ->assertForbidden();

        $this->actingAs($admin)
            ->post(route('admin.facturation-expeditions.documents.store', $commande), [
                'document_type' => 'shipping_label',
                'document' => UploadedFile::fake()->createWithContent(
                    'etiquette.pdf',
                    "%PDF-1.4\n%%EOF"
                ),
                'provider' => 'Transporteur saisi par admin',
                'document_date' => '2025-01-02',
            ])
            ->assertRedirect();

        $document = CommandeDocument::query()->firstOrFail();
        $this->assertSame('manual', $document->source);
        $this->assertSame('shipping_label', $document->document_type);
        $this->assertSame('Transporteur saisi par admin', $document->provider);
        $this->assertTrue(Storage::disk('private')->exists($document->storage_path));
        $this->assertFalse(Storage::disk('public')->exists($document->storage_path));

        $this->actingAs($admin)
            ->get(route('admin.facturation-expeditions.index', [
                'provider' => 'Transporteur saisi par admin',
            ]))
            ->assertOk()
            ->assertSee($commande->numero);

        $this->actingAs($merchant)
            ->get(route('admin.facturation-expeditions.documents.download', $document))
            ->assertForbidden();
        $this->actingAs($admin)
            ->get(route('admin.facturation-expeditions.documents.download', $document))
            ->assertOk();
    }

    public function test_delivery_proof_upload_requires_a_package_and_is_scoped_to_its_order(): void
    {
        Storage::fake('private');
        $admin = User::factory()->create(['role' => 'admin']);
        $merchant = User::factory()->create(['role' => 'commercant']);
        $boutique = Boutique::create([
            'user_id' => $merchant->id,
            'nom' => 'Boutique preuve',
            'slug' => 'boutique-'.Str::uuid(),
            'statut' => 'active',
        ]);
        $commande = $this->createOrder();
        $package = DeliveryPackage::create([
            'commande_id' => $commande->id,
            'boutique_id' => $boutique->id,
            'status' => 'delivered',
        ]);
        $documentFile = fn () => UploadedFile::fake()->createWithContent(
            'preuve.pdf',
            "%PDF-1.4\n%%EOF"
        );

        $this->actingAs($admin)
            ->post(route('admin.facturation-expeditions.documents.store', $commande), [
                'document_type' => 'delivery_proof',
                'document' => $documentFile(),
            ])
            ->assertSessionHasErrors('package_id');

        $this->assertDatabaseCount('commande_documents', 0);

        $this->actingAs($admin)
            ->post(route('admin.facturation-expeditions.documents.store', $commande), [
                'document_type' => 'delivery_proof',
                'package_id' => $package->id,
                'document' => $documentFile(),
            ])
            ->assertRedirect();

        $document = CommandeDocument::query()->firstOrFail();
        $this->assertSame($package->id, $document->package_id);
        $this->assertSame($boutique->id, $document->boutique_id);
        $this->assertTrue(Storage::disk('private')->exists($document->storage_path));
    }

    public function test_admin_can_configure_the_platform_commission_without_tax_defaults(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->patch(route('admin.facturation-expeditions.configuration.update'), [
                'platform_fee_percent' => 12.5,
                'legal_name' => 'Raison sociale configurée',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('facturation_settings', [
            'id' => 1,
            'platform_fee_percent' => 12.5,
            'legal_name' => 'Raison sociale configurée',
            'vat_number' => null,
        ]);
        $this->assertSame(
            12.5,
            app(CommissionService::class)->calculer(100)['commission_plateforme']
        );
    }

    public function test_finance_view_exposes_transfer_ids_and_failures_only_to_admins(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $merchant = User::factory()->create(['role' => 'commercant']);
        $boutique = Boutique::create([
            'user_id' => $merchant->id,
            'nom' => 'Boutique comptabilité',
            'slug' => 'boutique-'.Str::uuid(),
            'statut' => 'active',
        ]);
        $commande = $this->createOrder();
        $commande->update(['stripe_payment_intent_id' => 'pi_finance_audit']);
        $payment = PaiementBoutique::create([
            'commande_id' => $commande->id,
            'boutique_id' => $boutique->id,
            'montant_brut' => 100,
            'commission_plateforme' => 10,
            'montant_net' => 90,
            'statut_paiement' => 'paye',
            'stripe_transfer_id' => 'tr_finance_audit',
            'stripe_transfer_status' => 'erreur',
            'stripe_transfer_error' => 'Transfer temporarily unavailable.',
        ]);
        $record = StripeFinancialRecord::create([
            'stripe_object_id' => 're_finance_audit',
            'stripe_event_id' => 'evt_finance_audit',
            'stripe_event_created' => now()->timestamp,
            'object_type' => 'refund',
            'commande_id' => $commande->id,
            'stripe_payment_intent_id' => 'pi_finance_audit',
            'stripe_charge_id' => 'ch_finance_audit',
            'amount_cents' => 1000,
            'currency' => 'eur',
            'status' => 'succeeded',
        ]);
        StripeFinancialAllocation::create([
            'stripe_financial_record_id' => $record->id,
            'paiement_boutique_id' => $payment->id,
            'gross_cents' => 1000,
            'commission_cents' => 100,
            'net_cents' => 900,
            'reversal_status' => 'error',
            'reversal_error' => 'Stripe reversal unavailable.',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.facturation-expeditions.index'))
            ->assertOk()
            ->assertSee('pi_finance_audit')
            ->assertSee('tr_finance_audit')
            ->assertSee('Transfer temporarily unavailable.')
            ->assertSee('Remboursements et litiges Stripe')
            ->assertSee('re_finance_audit')
            ->assertSee('evt_finance_audit')
            ->assertSee('Stripe reversal unavailable.')
            ->assertSee('Classification vérifiée des boutiques')
            ->assertSee('Frais et opérations de solde Stripe')
            ->assertSee('Frais Stripe confirmés depuis les Balance Transactions');

        $this->actingAs($merchant)
            ->get(route('admin.facturation-expeditions.index'))
            ->assertForbidden();
    }

    public function test_admin_classifies_a_shop_with_persistent_evidence_and_audit_history(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $merchant = User::factory()->create(['role' => 'commercant']);
        $boutique = Boutique::create([
            'user_id' => $merchant->id,
            'nom' => 'Boutique à classer',
            'slug' => 'boutique-'.Str::uuid(),
            'statut' => 'active',
        ]);
        $payload = [
            'classification' => 'independent',
            'evidence' => 'Contrat commerçant signé et identité vérifiée.',
        ];

        $this->actingAs($merchant)
            ->patch(route('admin.facturation-expeditions.boutiques.classification.update', $boutique), $payload)
            ->assertForbidden();

        $this->actingAs($admin)
            ->patch(route('admin.facturation-expeditions.boutiques.classification.update', $boutique), $payload)
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('boutiques', [
            'id' => $boutique->id,
            'stripe_payout_classification' => 'independent',
            'stripe_payout_classification_evidence' => $payload['evidence'],
            'stripe_payout_classified_by' => $admin->id,
        ]);
        $this->assertDatabaseHas('stripe_payout_classification_events', [
            'boutique_id' => $boutique->id,
            'classification' => 'independent',
            'evidence' => $payload['evidence'],
            'actor_id' => $admin->id,
            'actor_label' => $admin->name,
        ]);
    }

    public function test_shop_classification_rejects_missing_evidence_without_writing_audit(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $merchant = User::factory()->create(['role' => 'commercant']);
        $boutique = Boutique::create([
            'user_id' => $merchant->id,
            'nom' => 'Boutique sans preuve',
            'slug' => 'boutique-'.Str::uuid(),
            'statut' => 'active',
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.facturation-expeditions.boutiques.classification.update', $boutique), [
                'classification' => 'independent',
                'evidence' => 'court',
            ])
            ->assertSessionHasErrors('evidence');

        $this->assertSame('unverified', $boutique->fresh()->stripe_payout_classification);
        $this->assertDatabaseCount('stripe_payout_classification_events', 0);
    }

    public function test_admin_classification_waits_for_an_in_flight_shop_payout(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $merchant = User::factory()->create(['role' => 'commercant']);
        $boutique = Boutique::create([
            'user_id' => $merchant->id,
            'nom' => 'Boutique versement en cours',
            'slug' => 'boutique-'.Str::uuid(),
            'statut' => 'active',
        ]);
        $lock = Cache::lock('stripe-payout-classification-boutique-'.$boutique->id, 300);
        $this->assertTrue($lock->get());

        try {
            $this->actingAs($admin)
                ->patch(route('admin.facturation-expeditions.boutiques.classification.update', $boutique), [
                    'classification' => 'official',
                    'evidence' => 'Preuve de boutique officielle.',
                ])
                ->assertRedirect()
                ->assertSessionHas('error');
        } finally {
            $lock->release();
        }

        $this->assertSame('unverified', $boutique->fresh()->stripe_payout_classification);
        $this->assertDatabaseCount('stripe_payout_classification_events', 0);
    }

    public function test_admin_can_retry_a_pending_balance_transaction_with_a_mocked_stripe_read(): void
    {
        config([
            'services.stripe.secret' => 'sk_test_admin_reconcile',
            'services.stripe.currency' => 'eur',
        ]);
        $admin = User::factory()->create(['role' => 'admin']);
        $commande = $this->createOrder();
        $commande->update(['stripe_payment_intent_id' => 'pi_balance_retry']);
        StripeBalanceTransaction::create([
            'source_reference' => hash('sha256', 'balance|txn_admin_retry'),
            'stripe_source_type' => 'charge',
            'stripe_source_id' => 'ch_admin_retry',
            'commande_id' => $commande->id,
            'stripe_balance_transaction_id' => 'txn_admin_retry',
            'stripe_event_id' => 'evt_admin_retry',
            'stripe_event_created' => now()->timestamp,
            'sync_status' => 'error',
            'error_message' => 'Previous Stripe read failed.',
        ]);
        $stripeClient = \Mockery::mock(\Stripe\HttpClient\ClientInterface::class);
        $stripeClient->shouldReceive('request')
            ->once()
            ->andReturn([
                json_encode([
                    'id' => 'txn_admin_retry',
                    'object' => 'balance_transaction',
                    'amount' => 2700,
                    'fee' => 100,
                    'net' => 2600,
                    'currency' => 'eur',
                    'status' => 'available',
                    'source' => 'ch_admin_retry',
                ], JSON_THROW_ON_ERROR),
                200,
                ['content-type' => 'application/json'],
            ]);
        \Stripe\ApiRequestor::setHttpClient($stripeClient);

        try {
            $this->actingAs($admin)
                ->post(route('admin.facturation-expeditions.balance-transactions.reconcile', $commande))
                ->assertRedirect()
                ->assertSessionHas('success');
        } finally {
            \Stripe\ApiRequestor::setHttpClient(null);
        }

        $this->assertDatabaseHas('stripe_balance_transactions', [
            'stripe_balance_transaction_id' => 'txn_admin_retry',
            'fee_cents' => 100,
            'net_cents' => 2600,
            'sync_status' => 'synced',
        ]);
    }

    private function createOrder(): Commande
    {
        return Commande::create([
            'numero' => 'CMD-'.Str::upper(Str::random(10)),
            'customer_email' => 'client@example.test',
            'total' => 27.00,
            'items_subtotal' => 27.00,
            'delivery_fee' => 0,
            'currency' => 'eur',
            'statut' => 'en_attente',
            'statut_paiement' => 'en_attente',
            'stock_restitue' => false,
        ]);
    }
}
