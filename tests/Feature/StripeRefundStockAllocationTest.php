<?php

namespace Tests\Feature;

use App\Models\Boutique;
use App\Models\Commande;
use App\Models\LigneCommande;
use App\Models\Produit;
use App\Models\ProduitVariante;
use App\Models\StripeFinancialRecord;
use App\Models\User;
use App\Services\StripeRefundStockAllocationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StripeRefundStockAllocationTest extends TestCase
{
    use RefreshDatabase;

    public function test_stock_is_not_restored_before_stripe_confirms_the_refund(): void
    {
        [$order, $product, $variant, $line, $admin] = $this->createRefundFixture();
        $pendingRefund = $this->createRefund($order, 2000, 'pending');

        try {
            app(StripeRefundStockAllocationService::class)->allocate(
                $pendingRefund,
                $admin,
                [$line->id => 1],
                'Retour reçu: RET-1001'
            );
            self::fail('Pending refunds must not restore stock.');
        } catch (ValidationException) {
            $this->assertSame(0, $product->fresh()->stock);
            $this->assertSame(0, $variant->fresh()->stock);
            $this->assertSame(0, $line->fresh()->stock_restored_quantity);
            $this->assertDatabaseCount('stripe_refund_stock_allocations', 0);
        }
    }

    public function test_partial_refunds_restore_only_allocated_units_and_are_idempotent(): void
    {
        [$order, $product, $variant, $line, $admin] = $this->createRefundFixture();
        $service = app(StripeRefundStockAllocationService::class);
        $firstRefund = $this->createRefund($order, 2000, 'succeeded');
        $secondRefund = $this->createRefund($order, 2000, 'succeeded');

        $this->assertTrue($service->allocate(
            $firstRefund,
            $admin,
            [$line->id => 1],
            'Retour reçu: RET-1002'
        ));
        $this->assertFalse($service->allocate(
            $firstRefund,
            $admin,
            [$line->id => 1],
            'Retour reçu: RET-1002'
        ));
        $this->assertTrue($service->allocate(
            $secondRefund,
            $admin,
            [$line->id => 1],
            'Retour reçu: RET-1003'
        ));

        $this->assertSame(2, $product->fresh()->stock);
        $this->assertSame(2, $variant->fresh()->stock);
        $this->assertSame(2, $line->fresh()->stock_restored_quantity);
        $this->assertDatabaseCount('stripe_refund_stock_allocations', 2);

        $excessRefund = $this->createRefund($order, 2000, 'succeeded');

        try {
            $service->allocate($excessRefund, $admin, [$line->id => 1], 'Retour reçu: RET-1004');
            self::fail('A refund must not restore more units than were ordered.');
        } catch (ValidationException) {
            $this->assertSame(2, $product->fresh()->stock);
            $this->assertSame(2, $line->fresh()->stock_restored_quantity);
            $this->assertDatabaseCount('stripe_refund_stock_allocations', 2);
        }
    }

    public function test_one_refund_can_restore_lines_from_multiple_stores_and_reject_oversized_allocation(): void
    {
        [$order, $firstProduct, $firstVariant, $firstLine, $admin] = $this->createRefundFixture();
        $secondStore = Boutique::create([
            'nom' => 'Deuxième boutique',
            'slug' => 'refund-second-'.Str::uuid(),
            'statut' => 'active',
        ]);
        $secondProduct = $secondStore->produits()->create([
            'nom' => 'Produit remboursé 2',
            'slug' => 'refund-product-second-'.Str::uuid(),
            'prix' => 20,
            'stock' => 0,
            'actif' => true,
        ]);
        $secondVariant = $secondProduct->variantes()->create([
            'nom' => 'Variante 2',
            'sku' => 'REFUND-'.Str::upper(Str::random(8)),
            'stock' => 0,
            'actif' => true,
        ]);
        $secondLine = LigneCommande::create([
            'commande_id' => $order->id,
            'produit_id' => $secondProduct->id,
            'produit_variante_id' => $secondVariant->id,
            'boutique_id' => $secondStore->id,
            'quantite' => 1,
            'prix_unitaire' => 20,
        ]);
        $service = app(StripeRefundStockAllocationService::class);
        $underfundedRefund = $this->createRefund($order, 3999, 'succeeded');

        try {
            $service->allocate(
                $underfundedRefund,
                $admin,
                [$firstLine->id => 1, $secondLine->id => 1],
                'Retours reçus: RET-2001'
            );
            self::fail('Line allocations must not exceed the confirmed refund amount.');
        } catch (ValidationException) {
            $this->assertSame(0, $firstProduct->fresh()->stock);
            $this->assertSame(0, $secondProduct->fresh()->stock);
        }

        $refund = $this->createRefund($order, 4000, 'succeeded');
        $this->assertTrue($service->allocate(
            $refund,
            $admin,
            [$firstLine->id => 1, $secondLine->id => 1],
            'Retours reçus: RET-2002'
        ));

        $this->assertSame(1, $firstProduct->fresh()->stock);
        $this->assertSame(1, $firstVariant->fresh()->stock);
        $this->assertSame(1, $secondProduct->fresh()->stock);
        $this->assertSame(1, $secondVariant->fresh()->stock);
        $this->assertSame(1, $firstLine->fresh()->stock_restored_quantity);
        $this->assertSame(1, $secondLine->fresh()->stock_restored_quantity);
        $this->assertDatabaseCount('stripe_refund_stock_allocations', 2);
    }

    public function test_refund_stock_allocation_is_available_only_to_admins(): void
    {
        [$order, $product, $variant, $line, $admin] = $this->createRefundFixture();
        $refund = $this->createRefund($order, 2000, 'succeeded');
        $url = route('admin.facturation-expeditions.refunds.stock-allocations.store', $refund);
        $payload = [
            'allocations' => [
                ['ligne_commande_id' => $line->id, 'quantity' => 1],
            ],
            'evidence' => 'Retour reçu: RET-3001',
        ];

        $this->actingAs(User::factory()->create(['role' => 'client']))
            ->post($url, $payload)
            ->assertForbidden();

        $this->actingAs($admin)
            ->post($url, $payload)
            ->assertRedirect(route('admin.facturation-expeditions.index'));

        $this->assertSame(1, $product->fresh()->stock);
        $this->assertSame(1, $variant->fresh()->stock);
        $this->assertDatabaseHas('stripe_refund_stock_allocations', [
            'stripe_financial_record_id' => $refund->id,
            'ligne_commande_id' => $line->id,
            'quantity' => 1,
            'actor_id' => $admin->id,
        ]);
    }

    /**
     * @return array{Commande, Produit, ProduitVariante, LigneCommande, User}
     */
    private function createRefundFixture(): array
    {
        $store = Boutique::create([
            'nom' => 'Boutique remboursement',
            'slug' => 'refund-'.Str::uuid(),
            'statut' => 'active',
        ]);
        $product = $store->produits()->create([
            'nom' => 'Produit remboursé',
            'slug' => 'refund-product-'.Str::uuid(),
            'prix' => 20,
            'stock' => 0,
            'actif' => true,
        ]);
        $variant = $product->variantes()->create([
            'nom' => 'Variante remboursée',
            'sku' => 'REFUND-'.Str::upper(Str::random(8)),
            'stock' => 0,
            'actif' => true,
        ]);
        $order = Commande::create([
            'numero' => 'CMD-REFUND-'.Str::upper(Str::random(8)),
            'tracking_token' => Str::random(64),
            'tracking_token_hash' => hash('sha256', Str::random(64)),
            'total' => 40,
            'currency' => 'eur',
            'statut' => 'en_preparation',
            'statut_paiement' => 'remboursement_en_cours',
            'stock_restitue' => false,
        ]);
        $line = LigneCommande::create([
            'commande_id' => $order->id,
            'produit_id' => $product->id,
            'produit_variante_id' => $variant->id,
            'boutique_id' => $store->id,
            'quantite' => 2,
            'prix_unitaire' => 20,
        ]);

        return [$order, $product, $variant, $line, User::factory()->create(['role' => 'admin'])];
    }

    private function createRefund(Commande $order, int $amountCents, string $status): StripeFinancialRecord
    {
        return StripeFinancialRecord::create([
            'stripe_object_id' => 're_'.Str::random(20),
            'stripe_event_id' => 'evt_'.Str::random(20),
            'stripe_event_created' => now()->timestamp,
            'object_type' => 'refund',
            'commande_id' => $order->id,
            'stripe_payment_intent_id' => 'pi_'.Str::random(20),
            'amount_cents' => $amountCents,
            'currency' => 'eur',
            'status' => $status,
        ]);
    }
}
