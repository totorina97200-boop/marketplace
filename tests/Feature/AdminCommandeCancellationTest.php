<?php

namespace Tests\Feature;

use App\Models\Boutique;
use App\Models\Commande;
use App\Models\LigneCommande;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminCommandeCancellationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_cannot_cancel_a_paid_order_or_restore_its_stock(): void
    {
        $customer = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $boutique = Boutique::create([
            'nom' => 'Boutique annulation',
            'slug' => 'boutique-'.Str::uuid(),
            'statut' => 'active',
        ]);
        $product = $boutique->produits()->create([
            'nom' => 'Produit réservé',
            'slug' => 'produit-'.Str::uuid(),
            'prix' => 20,
            'stock' => 1,
            'actif' => true,
        ]);
        $order = Commande::create([
            'user_id' => $customer->id,
            'numero' => 'CMD-'.Str::upper(Str::random(10)),
            'total' => 20,
            'statut' => 'en_preparation',
            'statut_paiement' => 'paye',
            'stock_restitue' => false,
        ]);
        LigneCommande::create([
            'commande_id' => $order->id,
            'produit_id' => $product->id,
            'boutique_id' => $boutique->id,
            'quantite' => 1,
            'prix_unitaire' => 20,
        ]);

        $this->actingAs($admin)
            ->from(route('admin.commandes.show', $order))
            ->patch(route('admin.commandes.updateStatut', $order), [
                'statut' => 'annulee',
            ])
            ->assertSessionHasErrors([
                'statut' => 'Un paiement confirmé doit être remboursé et confirmé par Stripe avant l’annulation de la commande.',
            ]);

        $this->assertSame('en_preparation', $order->fresh()->statut);
        $this->assertFalse($order->fresh()->stock_restitue);
        $this->assertSame(1, $product->fresh()->stock);
    }
}
