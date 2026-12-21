<?php

namespace Tests\Feature;

use App\Models\Boutique;
use App\Models\Produit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PanierControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('b', 32))]);
    }

    public function test_cart_displays_current_database_prices_instead_of_stale_session_prices(): void
    {
        $produit = $this->createProduct();

        $response = $this->withSession([
            'panier' => [
                $produit->id => [
                    'id' => $produit->id,
                    'nom' => $produit->nom,
                    'prix' => 1.99,
                    'quantite' => 2,
                    'image' => null,
                    'stock' => 5,
                ],
            ],
        ])->get(route('panier.index'));

        $response->assertOk()
            ->assertSee('12,50')
            ->assertSee('25,00')
            ->assertDontSee('1,99');

        $response->assertSessionHas("panier.{$produit->id}.prix", 12.5);
    }

    public function test_repeated_additions_cannot_exceed_99_units_per_product(): void
    {
        $produit = $this->createProduct(['stock' => 200]);

        $this->post(route('panier.ajouter', $produit), ['quantite' => 99])
            ->assertRedirect();

        $response = $this->from(route('panier.index'))
            ->post(route('panier.ajouter', $produit), ['quantite' => 1])
            ->assertRedirect(route('panier.index'))
            ->assertSessionHas('erreur');

        $response->assertSessionHas("panier.{$produit->id}.quantite", 99);
    }

    public function test_checkout_rejects_existing_cart_lines_above_99_units(): void
    {
        $produit = $this->createProduct(['stock' => 200]);

        $this->withSession([
            'panier' => [
                $produit->id => [
                    'id' => $produit->id,
                    'quantite' => 100,
                ],
            ],
        ])->get(route('commandes.create'))
            ->assertRedirect(route('panier.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseCount('commandes', 0);
    }

    public function test_checkout_rejects_legacy_product_only_cart_lines_after_variants_are_configured(): void
    {
        $product = $this->createProduct();
        $product->variantes()->create([
            'nom' => 'Format standard',
            'sku' => 'STANDARD-'.Str::upper(Str::random(8)),
            'prix' => null,
            'stock' => 5,
            'actif' => true,
        ]);

        $this->withSession([
            'panier' => [
                $product->id => [
                    'id' => $product->id,
                    'quantite' => 1,
                    'prix' => 0.01,
                ],
            ],
        ])->get(route('commandes.create'))
            ->assertRedirect(route('panier.index'))
            ->assertSessionHas('error', 'Une variante sélectionnée n’est plus disponible.');

        $this->assertDatabaseCount('commandes', 0);
    }

    public function test_variant_addition_uses_server_price_and_keeps_each_variant_as_a_cart_line(): void
    {
        $product = $this->createProduct(['stock' => 6]);
        $variant = $product->variantes()->create([
            'nom' => 'Grand format',
            'sku' => 'LARGE-'.Str::upper(Str::random(8)),
            'prix' => 18.75,
            'stock' => 3,
            'actif' => true,
        ]);

        $this->post(route('panier.ajouter', $product), [
            'quantite' => 2,
            'variante_id' => $variant->id,
            'prix' => 0.01,
        ])->assertRedirect()
            ->assertSessionHas("panier.{$product->id}:{$variant->id}.prix", 18.75)
            ->assertSessionHas("panier.{$product->id}:{$variant->id}.quantite", 2);

        $this->get(route('panier.index'))
            ->assertOk()
            ->assertSee('Grand format')
            ->assertSee('37,50');
    }

    public function test_checkout_rejects_a_basket_above_the_stripe_amount_limit(): void
    {
        $produit = $this->createProduct([
            'prix' => 1_000_000,
            'stock' => 1,
        ]);

        $this->withSession([
            'panier' => [
                $produit->id => [
                    'id' => $produit->id,
                    'quantite' => 1,
                ],
            ],
        ])->get(route('commandes.create'))
            ->assertRedirect(route('panier.index'))
            ->assertSessionHas('error', 'Le montant dépasse le plafond pris en charge par Stripe.');
    }

    public function test_delivery_quote_endpoint_rejects_a_basket_above_the_stripe_amount_limit(): void
    {
        $produit = $this->createProduct([
            'prix' => 1_000_000,
            'stock' => 1,
        ]);

        $this->withSession([
            'panier' => [
                $produit->id => [
                    'id' => $produit->id,
                    'quantite' => 1,
                ],
            ],
        ])->postJson(route('commandes.delivery-rates'), [
            'destination_code' => 'MQ',
            'delivery_mode' => 'normal',
            'ville' => 'Fort-de-France',
            'code_postal' => '97200',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('panier');
    }

    public function test_variant_promotion_and_personalization_are_server_price_and_cart_snapshots(): void
    {
        $produit = $this->createProduct();
        $variant = $produit->variantes()->create([
            'nom' => 'M — Noir',
            'sku' => 'M-BLACK',
            'prix' => 30,
            'prix_promotionnel' => 25,
            'options' => ['taille' => 'M', 'couleur' => 'Noir'],
            'stock' => 2,
            'actif' => true,
        ]);
        $produit->update(['personnalisation_active' => true]);

        $this->post(route('panier.ajouter', $produit), [
            'quantite' => 1,
            'variante_id' => $variant->id,
            'personnalisation' => 'Graver A.M.',
            'prix' => 0.01,
        ])->assertRedirect();

        $sessionPanier = session('panier');
        $key = collect(array_keys($sessionPanier))->first(fn (string $cartKey): bool => str_starts_with($cartKey, $produit->id.':'.$variant->id));
        $this->assertIsString($key);
        $this->assertSame(25.0, (float) session("panier.$key.prix"));
        $this->assertSame('Graver A.M.', session("panier.$key.personnalisation"));

        $this->get(route('panier.index'))
            ->assertOk()
            ->assertSee('25,00');
    }

    public function test_variant_without_its_own_price_uses_product_promotion_on_product_page_and_in_cart(): void
    {
        $product = $this->createProduct([
            'prix' => 30,
            'prix_promotionnel' => 20,
        ]);
        $variant = $product->variantes()->create([
            'nom' => 'Taille M',
            'sku' => 'SIZE-M',
            'options' => ['Taille' => 'M', 'Couleur' => 'Noir'],
            'stock' => 2,
            'actif' => true,
        ]);

        $this->get(route('produits.show', $product))
            ->assertOk()
            ->assertSee('Taille: M, Couleur: Noir')
            ->assertSee('20,00 €');

        $this->post(route('panier.ajouter', $product), [
            'quantite' => 1,
            'variante_id' => $variant->id,
        ])->assertRedirect();

        $this->assertSame(20.0, (float) session("panier.{$product->id}:{$variant->id}.prix"));
    }

    public function test_personalization_is_required_when_enabled(): void
    {
        $produit = $this->createProduct(['personnalisation_active' => true]);

        $this->post(route('panier.ajouter', $produit), [
            'quantite' => 1,
        ])->assertRedirect()
            ->assertSessionHas('erreur', 'Une personnalisation est requise pour ce produit.');

        $this->assertArrayNotHasKey((string) $produit->id, session('panier', []));
    }

    private function createProduct(array $attributes = []): Produit
    {
        $boutique = Boutique::create([
            'nom' => 'Boutique test',
            'slug' => 'boutique-'.Str::uuid(),
            'statut' => 'active',
        ]);

        return $boutique->produits()->create(array_merge([
            'nom' => 'Produit test',
            'slug' => 'produit-'.Str::uuid(),
            'prix' => 12.50,
            'stock' => 5,
            'actif' => true,
        ], $attributes));
    }
}
