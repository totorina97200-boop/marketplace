<?php

namespace Tests\Feature;

use App\Models\Boutique;
use App\Models\Commande;
use App\Models\LigneCommande;
use App\Models\Produit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class HomepagePopularProductsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_homepage_ranks_active_products_by_paid_quantities_and_excludes_invalid_orders(): void
    {
        $client = User::factory()->create();
        $boutique = $this->createBoutique();
        $bestSeller = $this->createProduct($boutique, 'Produit meilleure vente');
        $runnerUp = $this->createProduct($boutique, 'Produit deuxième');
        $pendingProduct = $this->createProduct($boutique, 'Produit commande en attente');
        $cancelledProduct = $this->createProduct($boutique, 'Produit commande annulée');
        $refundedProduct = $this->createProduct($boutique, 'Produit remboursé');
        $restockedProduct = $this->createProduct($boutique, 'Produit stock restitué');
        $inactiveProduct = $this->createProduct($boutique, 'Produit inactif', ['actif' => false]);

        $this->addOrderLine($client, $boutique, $bestSeller, 2, 'paye');
        $this->addOrderLine($client, $boutique, $bestSeller, 3, 'paye');
        $this->addOrderLine($client, $boutique, $runnerUp, 4, 'paye');
        $this->addOrderLine($client, $boutique, $pendingProduct, 20, 'en_attente');
        $this->addOrderLine($client, $boutique, $cancelledProduct, 30, 'paye', 'annulee');
        $this->addOrderLine($client, $boutique, $refundedProduct, 40, 'rembourse');
        $this->addOrderLine($client, $boutique, $restockedProduct, 50, 'paye', 'livree', true);
        $this->addOrderLine($client, $boutique, $inactiveProduct, 60, 'paye');

        $response = $this->get(route('accueil'));

        $response->assertOk()
            ->assertViewHas('meilleuresVentes', function ($products) use ($bestSeller, $runnerUp): bool {
                return $products->pluck('id')->all() === [$bestSeller->id, $runnerUp->id]
                    && (int) $products->first()->quantite_vendue === 5;
            })
            ->assertSee('Meilleures ventes')
            ->assertSee('Classement selon les quantités de produits vendues dans les commandes payées.')
            ->assertSee(route('produits.show', $bestSeller->id))
            ->assertSee('best-sellers-track')
            ->assertSee('Afficher les produits suivants');
    }

    public function test_homepage_shows_a_clean_empty_state_when_no_paid_sales_exist(): void
    {
        $response = $this->get(route('accueil'));

        $response->assertOk()
            ->assertSee('Meilleures ventes')
            ->assertSee('Les premières ventes apparaîtront ici dès qu’une commande sera payée.')
            ->assertDontSee('<ol class="best-sellers-track"', false)
            ->assertDontSee('<button class="best-sellers-control"', false);
    }

    private function createBoutique(): Boutique
    {
        $merchant = User::factory()->create(['role' => 'commercant']);

        return Boutique::create([
            'user_id' => $merchant->id,
            'nom' => 'Boutique populaire',
            'slug' => 'boutique-'.Str::uuid(),
            'statut' => 'active',
        ]);
    }

    private function createProduct(Boutique $boutique, string $name, array $attributes = []): Produit
    {
        return $boutique->produits()->create(array_merge([
            'nom' => $name,
            'slug' => Str::slug($name).'-'.Str::uuid(),
            'prix' => 12.50,
            'stock' => 10,
            'actif' => true,
        ], $attributes));
    }

    private function addOrderLine(
        User $client,
        Boutique $boutique,
        Produit $product,
        int $quantity,
        string $paymentStatus,
        string $orderStatus = 'confirmee',
        bool $stockRestitue = false
    ): void {
        $order = Commande::create([
            'user_id' => $client->id,
            'numero' => 'CMD-'.Str::upper(Str::random(10)),
            'total' => $product->prix * $quantity,
            'statut' => $orderStatus,
            'statut_paiement' => $paymentStatus,
            'stock_restitue' => $stockRestitue,
        ]);

        LigneCommande::create([
            'commande_id' => $order->id,
            'produit_id' => $product->id,
            'boutique_id' => $boutique->id,
            'quantite' => $quantity,
            'prix_unitaire' => $product->prix,
        ]);
    }
}
