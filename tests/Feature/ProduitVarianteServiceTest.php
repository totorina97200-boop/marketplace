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
