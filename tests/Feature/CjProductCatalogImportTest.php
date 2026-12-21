<?php

namespace Tests\Feature;

use App\Models\Boutique;
use App\Models\Produit;
use App\Services\CjProductCatalogService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class CjProductCatalogImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('c', 32)),
            'services.cj.enabled' => true,
            'services.cj.api_key' => 'test-only-key',
            'services.cj.base_url' => 'https://developers.cjdropshipping.com/api2.0/v1',
        ]);
    }

    public function test_import_and_sync_preserve_independent_commercial_data_with_fake_supplier_responses(): void
    {
        $store = Boutique::forceCreate([
            'user_id' => null,
            'nom' => 'Marché officiel',
            'slug' => 'marche-officiel',
            'statut' => 'active',
            'type_boutique' => 'cj',
            'official_cj_key' => Boutique::OFFICIAL_CJ_KEY,
            'stripe_payout_classification' => 'official',
            'stripe_account_id' => null,
        ]);

        Http::preventStrayRequests();
        Cache::put('cj-api-last-request-at', microtime(true) - 2, now()->addMinute());
        Http::fake([
            'https://developers.cjdropshipping.com/api2.0/v1/authentication/getAccessToken' => Http::response([
                'code' => 200,
                'result' => true,
                'data' => [
                    'accessToken' => 'test-access-token',
                    'refreshToken' => 'test-refresh-token',
                    'accessTokenExpiryDate' => now()->addHours(1)->toIso8601String(),
                    'refreshTokenExpiryDate' => now()->addDays(1)->toIso8601String(),
                ],
            ]),
            'https://developers.cjdropshipping.com/api2.0/v1/product/productDetail/query' => Http::response([
                'code' => 200,
                'result' => true,
                'data' => [
                    'id' => 'cj-product-1',
                    'nameen' => 'Supplier title',
                    'sku' => 'CJ-PRODUCT',
                    'description' => 'Supplier description',
                    'saleStatus' => '3',
                    'bigimg' => 'https://cf.cjdropshipping.com/catalog.jpg',
                    'stanProducts' => [[
                        'id' => 'cj-variant-1',
                        'sku' => 'CJ-VARIANT',
                        'nameen' => 'Supplier option',
                        'variantkey' => 'Color Blue',
                        'sellprice' => '2.25',
                        'img' => 'https://cf.cjdropshipping.com/variant.jpg',
                    ]],
                    'variantInventory' => [[
                        'vid' => 'cj-variant-1',
                        'inventory' => [[
                            'countryCode' => 'US',
                            'totalInventory' => 12,
                            'verifiedWarehouse' => 1,
                        ]],
                    ]],
                ],
            ]),
        ]);

        $catalog = app(CjProductCatalogService::class);
        $product = $catalog->importVariant('cj-product-1', 'cj-variant-1', 59.90);
        $product->forceFill([
            'nom' => 'Commercial title',
            'description' => 'Commercial description',
            'prix' => '64.50',
            'stock' => 4,
            'image' => 'produits/manual-image.jpg',
            'actif' => true,
        ])->save();
        $catalog->synchroniseProduct($product);

        $product = $product->fresh();
        $this->assertSame('Commercial title', $product->nom);
        $this->assertSame('Commercial description', $product->description);
        $this->assertSame('64.50', $product->prix);
        $this->assertSame(4, $product->stock);
        $this->assertSame('produits/manual-image.jpg', $product->image);
        $this->assertTrue($product->actif);
        $this->assertSame('2.25', $product->cj_supplier_price_usd);
        $this->assertSame(12, $product->cj_stock);
        $this->assertSame('cj-variant-1', $product->cj_variant_id);
        $this->assertDatabaseCount('cj_product_sync_logs', 2);
        Http::assertSentCount(3);
    }

    public function test_import_without_verified_official_store_does_not_send_supplier_requests(): void
    {
        Http::preventStrayRequests();

        $this->expectException(\App\Services\CjApiException::class);

        app(CjProductCatalogService::class)
            ->importVariant('cj-product-1', 'cj-variant-1', 59.90);
    }
}
