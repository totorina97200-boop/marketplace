<?php

namespace Tests\Feature;

use App\Models\Boutique;
use App\Models\Commande;
use App\Models\LigneCommande;
use App\Models\Produit;
use App\Models\ProduitVariante;
use App\Services\StockCommandeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StockCommandeServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_expired_order_restores_variant_and_product_stock_once(): void
    {
        [$order, $product, $variant] = $this->createReservedOrder();
        $service = app(StockCommandeService::class);

        $this->assertTrue($service->restituerSiExpiree($order));
        $this->assertFalse($service->restituerSiExpiree($order->fresh()));

        $order->refresh();
        $this->assertSame('expire', $order->statut_paiement);
        $this->assertTrue($order->stock_restitue);
        $this->assertSame('expired', $order->stock_restored_reason);
        $this->assertNotNull($order->stock_restored_at);
        $this->assertSame(3, $product->fresh()->stock);
        $this->assertSame(2, $variant->fresh()->stock);
    }

    public function test_cancelling_a_paid_order_does_not_restore_reserved_stock(): void
    {
        [$order, $product, $variant] = $this->createReservedOrder([
            'statut_paiement' => 'paye',
        ]);
        $service = app(StockCommandeService::class);

        $this->assertFalse($service->restituerCommande($order, 'cancelled'));

        $order->refresh();
        $this->assertFalse($order->stock_restitue);
        $this->assertNull($order->stock_restored_reason);
        $this->assertSame(2, $product->fresh()->stock);
        $this->assertSame(1, $variant->fresh()->stock);
    }

    public function test_refund_reason_alone_never_restores_reserved_stock(): void
    {
        [$order, $product, $variant] = $this->createReservedOrder([
            'statut_paiement' => 'rembourse',
        ]);
        $service = app(StockCommandeService::class);

        $this->assertFalse($service->restituerCommande($order, 'refunded'));
        $this->assertFalse($service->restituerCommande($order->fresh(), 'refunded'));

        $this->assertNull($order->fresh()->stock_restored_reason);
        $this->assertSame(2, $product->fresh()->stock);
        $this->assertSame(1, $variant->fresh()->stock);
    }

    public function test_stock_service_reserves_last_variant_unit_only_once(): void
    {
        [$order, $product, $variant] = $this->createReservedOrder([
            'stock_restitue' => true,
        ]);
        $service = app(StockCommandeService::class);

        $service->reserverStock($product, $variant, 1);

        try {
            $service->reserverStock($product->fresh(), $variant->fresh(), 1);
            self::fail('The last variant unit must not be reserved twice.');
        } catch (ValidationException) {
            $this->assertSame(1, $product->fresh()->stock);
            $this->assertSame(0, $variant->fresh()->stock);
        }

        $this->assertSame(0, $variant->fresh()->stock);
        $this->assertDatabaseHas('ligne_commandes', [
            'commande_id' => $order->id,
            'produit_variante_id' => $variant->id,
            'quantite' => 1,
        ]);
        $this->assertSame(1, $product->fresh()->stock);
    }

    /**
     * @param array<string, mixed> $orderAttributes
     * @return array{Commande, Produit, ProduitVariante}
     */
    private function createReservedOrder(array $orderAttributes = []): array
    {
        $boutique = Boutique::create([
            'nom' => 'Boutique stock test',
            'slug' => 'stock-'.Str::uuid(),
            'statut' => 'active',
        ]);
        $product = $boutique->produits()->create([
            'nom' => 'Produit stock test',
            'slug' => 'produit-stock-'.Str::uuid(),
            'prix' => 20,
            'stock' => 2,
            'actif' => true,
        ]);
        $variant = $product->variantes()->create([
            'nom' => 'Dernière unité',
            'sku' => 'LAST-'.Str::upper(Str::random(8)),
            'stock' => 1,
            'actif' => true,
        ]);
        $order = Commande::create(array_merge([
            'numero' => 'CMD-STOCK-'.Str::upper(Str::random(8)),
            'tracking_token' => Str::random(64),
            'tracking_token_hash' => hash('sha256', Str::random(64)),
            'total' => 20,
            'statut' => 'en_attente',
            'statut_paiement' => 'en_attente',
            'payment_expires_at' => now()->subMinute(),
            'stock_restitue' => false,
        ], $orderAttributes));
        LigneCommande::create([
            'commande_id' => $order->id,
            'produit_id' => $product->id,
            'produit_variante_id' => $variant->id,
            'boutique_id' => $boutique->id,
            'quantite' => 1,
            'prix_unitaire' => 20,
        ]);

        $product->update(['stock' => 2]);
        $variant->update(['stock' => 1]);

        return [$order, $product, $variant];
    }
}
