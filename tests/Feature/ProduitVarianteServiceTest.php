<?php

namespace Tests\Feature;

use App\Models\Boutique;
use App\Models\Produit;
use App\Models\ProduitVariante;
use App\Services\ProduitVarianteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ProduitVarianteServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_variant_stock_is_aggregated_to_product_availability(): void
    {
        $product = $this->createProduct();

        app(ProduitVarianteService::class)->synchroniser($product, [
            ['nom' => 'Petit', 'sku' => 'SMALL-'.Str::upper(Str::random(8)), 'prix' => null, 'stock' => 2],
            ['nom' => 'Grand', 'sku' => 'LARGE-'.Str::upper(Str::random(8)), 'prix' => 35.00, 'stock' => 4],
        ]);

        $this->assertSame(6, $product->fresh()->stock);
        $this->assertDatabaseCount('produit_variantes', 2);
        $this->assertDatabaseHas('produit_variantes', [
            'produit_id' => $product->id,
            'nom' => 'Grand',
            'stock' => 4,
            'actif' => true,
        ]);
    }

    public function test_variant_synchronization_rejects_an_id_owned_by_another_product(): void
    {
        $product = $this->createProduct();
        $otherProduct = $this->createProduct();
        $foreignVariant = $otherProduct->variantes()->create([
            'nom' => 'Autre format',
            'sku' => 'FOREIGN-'.Str::upper(Str::random(8)),
            'stock' => 3,
            'actif' => true,
        ]);

        try {
            app(ProduitVarianteService::class)->synchroniser($product, [
                [
                    'id' => $foreignVariant->id,
                    'nom' => 'Modifié',
                    'stock' => 0,
                    'actif' => true,
                ],
            ]);
            $this->fail('A product must not be able to claim another product’s variant.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('variantes.0.id', $exception->errors());
        }

        $this->assertSame('Autre format', $foreignVariant->fresh()->nom);
        $this->assertSame(3, $foreignVariant->fresh()->stock);
        $this->assertSame(0, $product->variantes()->count());
    }

    public function test_variant_promotion_supplier_fields_and_options_are_preserved(): void
    {
        $product = $this->createProduct();

        app(ProduitVarianteService::class)->synchroniser($product, [
            [
                'nom' => 'Taille M — Noir',
                'sku' => 'M-BLACK',
                'prix' => 30.00,
                'prix_promotionnel' => 25.00,
                'options' => ['taille' => 'M', 'couleur' => 'Noir'],
                'supplier_variant_id' => 'SUP-123',
                'supplier_cost' => 18.50,
                'supplier_cost_currency' => 'usd',
                'stock' => 1,
                'actif' => true,
            ],
        ]);

        $variant = $product->variantes()->firstOrFail();
        $this->assertSame(25.0, (float) $variant->prix_promotionnel);
        $this->assertSame('SUP-123', $variant->supplier_variant_id);
        $this->assertSame(18.5, (float) $variant->supplier_cost);
        $this->assertSame('USD', $variant->supplier_cost_currency);
        $this->assertSame(['taille' => 'M', 'couleur' => 'Noir'], $variant->options);
        $this->assertSame(2500, $variant->effectivePriceCents(30.0));
    }

    public function test_supplier_cost_requires_currency_and_currency_requires_supplier_cost(): void
    {
        $product = $this->createProduct();

        foreach ([
            [
                'supplier_cost' => 12.50,
            ],
            [
                'supplier_cost_currency' => 'EUR',
            ],
        ] as $invalidSupplierCost) {
            try {
                app(ProduitVarianteService::class)->synchroniser($product, [[
                    'nom' => 'Coût invalide',
                    'stock' => 1,
                    ...$invalidSupplierCost,
                ]]);
                $this->fail('Supplier cost and currency must be supplied together.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey(
                    'variantes.0.supplier_cost_currency',
                    $exception->errors()
                );
            }
        }

        $this->assertSame(0, $product->variantes()->count());
    }

    public function test_variant_without_own_price_uses_the_products_current_promotional_price(): void
    {
        $product = $this->createProduct();
        $product->update(['prix_promotionnel' => 15.00]);
        $variant = $product->variantes()->create([
            'nom' => 'Taille standard',
            'sku' => 'STANDARD-'.Str::upper(Str::random(8)),
            'stock' => 1,
            'actif' => true,
        ]);

        $this->assertSame(1500, $variant->effectivePriceCents((float) $product->fresh()->prix_actuel));
        $this->assertSame(15.0, $product->fresh()->startingPrice());
    }

    public function test_variants_without_skus_receive_distinct_generated_skus(): void
    {
        $product = $this->createProduct();

        app(ProduitVarianteService::class)->synchroniser($product, [
            ['nom' => 'Taille S', 'stock' => 1],
            ['nom' => 'Taille M', 'stock' => 1],
        ]);

        $skus = $product->variantes()->orderBy('id')->pluck('sku')->all();
        $this->assertCount(2, $skus);
        $this->assertNotSame('', $skus[0]);
        $this->assertNotSame($skus[0], $skus[1]);
        $this->assertDatabaseCount('produit_variantes', 2);
    }

    public function test_variant_promotion_must_be_lower_than_normal_price(): void
    {
        $product = $this->createProduct();

        try {
            app(ProduitVarianteService::class)->synchroniser($product, [
                [
                    'nom' => 'Invalide',
                    'prix' => 20.00,
                    'prix_promotionnel' => 20.00,
                    'stock' => 1,
                    'actif' => true,
                ],
            ]);
            $this->fail('A promotion cannot equal or exceed the normal variant price.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('variantes.0.prix_promotionnel', $exception->errors());
        }

        $this->assertSame(0, $product->variantes()->count());
    }

    private function createProduct(): Produit
    {
        $boutique = Boutique::create([
            'nom' => 'Boutique test',
            'slug' => 'boutique-'.Str::uuid(),
            'statut' => 'active',
        ]);

        return $boutique->produits()->create([
            'nom' => 'Produit test',
            'slug' => 'produit-'.Str::uuid(),
            'prix' => 20.00,
            'stock' => 5,
            'actif' => true,
        ]);
    }
}
