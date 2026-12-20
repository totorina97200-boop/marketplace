<?php

namespace Tests\Feature;

use App\Models\Boutique;
use App\Models\Produit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminProduitVarianteControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('c', 32))]);
    }

    public function test_admin_can_manage_variants_and_product_stock_is_recalculated(): void
    {
        $product = $this->createProduct();
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->put(route('admin.produits.variantes.update', $product), [
                'variantes' => [
                    [
                        'nom' => 'Petit',
                        'sku' => 'SMALL-'.Str::upper(Str::random(8)),
                        'prix' => null,
                        'stock' => 3,
                        'actif' => 1,
                    ],
                    [
                        'nom' => 'Grand',
                        'sku' => 'LARGE-'.Str::upper(Str::random(8)),
                        'prix' => 35.00,
                        'stock' => 4,
                        'actif' => 1,
                    ],
                ],
            ])
            ->assertRedirect(route('admin.produits.variantes.edit', $product))
            ->assertSessionHasNoErrors();

        $this->assertSame(7, $product->fresh()->stock);
        $this->assertDatabaseCount('produit_variantes', 2);
    }

    public function test_non_admin_cannot_view_or_change_product_variants(): void
    {
        $product = $this->createProduct();
        $merchant = User::factory()->create(['role' => 'commercant']);

        $this->actingAs($merchant)
            ->get(route('admin.produits.index'))
            ->assertForbidden();

        $this->actingAs($merchant)
            ->put(route('admin.produits.variantes.update', $product), [
                'variantes' => [
                    ['nom' => 'Non autorisé', 'stock' => 100, 'actif' => 1],
                ],
            ])
            ->assertForbidden();

        $this->assertSame(0, $product->variantes()->count());
        $this->assertSame(5, $product->fresh()->stock);
    }

    private function createProduct(): Produit
    {
        $merchant = User::factory()->create(['role' => 'commercant']);
        $boutique = Boutique::create([
            'user_id' => $merchant->id,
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
