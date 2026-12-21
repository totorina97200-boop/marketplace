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
                        'prix_promotionnel' => null,
                        'options' => '{"taille":"S"}',
                        'supplier_variant_id' => null,
                        'supplier_cost' => null,
                        'stock' => 3,
                        'actif' => 1,
                    ],
                    [
                        'nom' => 'Grand',
                        'sku' => 'LARGE-'.Str::upper(Str::random(8)),
                        'prix' => 35.00,
                        'prix_promotionnel' => 29.99,
                        'options' => '{"taille":"L","couleur":"Noir"}',
                        'supplier_variant_id' => 'SUP-L',
                        'supplier_cost' => 18.50,
                        'supplier_cost_currency' => 'eur',
                        'stock' => 4,
                        'actif' => 1,
                    ],
                ],
            ])
            ->assertRedirect(route('admin.produits.variantes.edit', $product))
            ->assertSessionHasNoErrors();

        $this->assertSame(7, $product->fresh()->stock);
        $this->assertDatabaseCount('produit_variantes', 2);
        $this->assertDatabaseHas('produit_variantes', [
            'produit_id' => $product->id,
            'nom' => 'Grand',
            'prix_promotionnel' => 29.99,
            'supplier_variant_id' => 'SUP-L',
            'supplier_cost_currency' => 'EUR',
        ]);
    }

    public function test_admin_variant_update_requires_a_currency_for_supplier_cost(): void
    {
        $product = $this->createProduct();
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->from(route('admin.produits.variantes.edit', $product))
            ->put(route('admin.produits.variantes.update', $product), [
                'variantes' => [
                    [
                        'nom' => 'Coût sans devise',
                        'sku' => 'COST-'.Str::upper(Str::random(8)),
                        'supplier_cost' => 12.50,
                        'stock' => 1,
                        'actif' => 1,
                    ],
                ],
            ])
            ->assertRedirect(route('admin.produits.variantes.edit', $product))
            ->assertSessionHasErrors('variantes.0.supplier_cost_currency');

        $this->assertDatabaseCount('produit_variantes', 0);
        $this->assertSame(5, $product->fresh()->stock);
    }

    public function test_admin_variant_update_rejects_currency_without_cost_before_updating_product(): void
    {
        $product = $this->createProduct();
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->from(route('admin.produits.variantes.edit', $product))
            ->put(route('admin.produits.variantes.update', $product), [
                'option_groups' => '{"Taille":["M"]}',
                'variantes' => [[
                    'nom' => 'Devise sans coût',
                    'sku' => 'CURRENCY-'.Str::upper(Str::random(8)),
                    'supplier_cost_currency' => 'EUR',
                    'stock' => 1,
                    'actif' => 1,
                ]],
            ])
            ->assertRedirect(route('admin.produits.variantes.edit', $product))
            ->assertSessionHasErrors('variantes.0.supplier_cost_currency');

        $this->assertNull($product->fresh()->option_groups);
        $this->assertDatabaseCount('produit_variantes', 0);
    }

    public function test_variant_form_marks_legacy_supplier_cost_currency_as_unconfirmed(): void
    {
        $product = $this->createProduct();
        $product->variantes()->create([
            'nom' => 'Coût historique',
            'sku' => 'LEGACY-COST',
            'supplier_cost' => 12.50,
            'stock' => 1,
            'actif' => true,
        ]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.produits.variantes.edit', $product))
            ->assertOk()
            ->assertSeeText('Coût historique : devise à confirmer. Aucune conversion n’a été appliquée.')
            ->assertSee('name="variantes[0][supplier_cost_currency]"', false);
    }

    public function test_admin_variant_form_exposes_option_combination_generation(): void
    {
        $product = $this->createProduct();
        $product->update([
            'option_groups' => ['Taille' => ['S', 'M'], 'Couleur' => ['Noir', 'Doré']],
        ]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.produits.variantes.edit', $product))
            ->assertOk()
            ->assertSee('id="groupes-options"', false)
            ->assertSee('id="generer-variantes"', false)
            ->assertSee('200 combinaisons par génération');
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

    public function test_merchant_cannot_edit_a_variant_from_another_store(): void
    {
        $merchant = User::factory()->create(['role' => 'commercant']);
        $ownStore = Boutique::create([
            'user_id' => $merchant->id,
            'nom' => 'Ma boutique',
            'slug' => 'ma-boutique-'.Str::uuid(),
            'statut' => 'active',
        ]);
        $otherStore = Boutique::create([
            'user_id' => User::factory()->create(['role' => 'commercant'])->id,
            'nom' => 'Autre boutique',
            'slug' => 'autre-boutique-'.Str::uuid(),
            'statut' => 'active',
        ]);
        $ownProduct = $ownStore->produits()->create([
            'nom' => 'Mon produit',
            'slug' => 'mon-produit-'.Str::uuid(),
            'prix' => 20,
            'stock' => 5,
            'actif' => true,
        ]);
        $otherProduct = $otherStore->produits()->create([
            'nom' => 'Produit autre',
            'slug' => 'produit-autre-'.Str::uuid(),
            'prix' => 30,
            'stock' => 5,
            'actif' => true,
        ]);

        $this->actingAs($merchant)
            ->get(route('commercant.produits.edit', $otherProduct))
            ->assertNotFound();

        $this->actingAs($merchant)
            ->put(route('commercant.produits.update', $otherProduct), [
                'nom' => 'Modification interdite',
                'categorie_parent_id' => 1,
                'categorie_id' => 1,
            ])
            ->assertNotFound();

        $this->assertSame('Produit autre', $otherProduct->fresh()->nom);
        $this->assertSame(5, $ownProduct->fresh()->stock);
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
