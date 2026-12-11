<?php

namespace Tests\Feature;

use App\Models\Boutique;
use App\Models\Commande;
use App\Models\Facture;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class FactureAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
    }

    public function test_only_the_order_customer_selling_merchant_and_admin_can_download_an_invoice(): void
    {
        Storage::fake('private');
        $customer = User::factory()->create();
        $otherCustomer = User::factory()->create();
        $merchant = User::factory()->create(['role' => 'commercant']);
        $otherMerchant = User::factory()->create(['role' => 'commercant']);
        $admin = User::factory()->create(['role' => 'admin']);
        $boutique = Boutique::create([
            'user_id' => $merchant->id,
            'nom' => 'Boutique vendeur',
            'slug' => 'boutique-'.Str::uuid(),
            'statut' => 'active',
        ]);
        Boutique::create([
            'user_id' => $otherMerchant->id,
            'nom' => 'Autre boutique',
            'slug' => 'boutique-'.Str::uuid(),
            'statut' => 'active',
        ]);
        $commande = $this->createOrder($customer);
        $path = 'invoices/FAC-test.pdf';
        Storage::disk('private')->put($path, '%PDF-1.4 test');
        $facture = Facture::create([
            'commande_id' => $commande->id,
            'boutique_id' => $boutique->id,
            'numero' => 'FAC-test',
            'status' => 'issued',
            'storage_path' => $path,
        ]);

        $this->actingAs($customer)
            ->get(route('factures.download', $facture))
            ->assertOk();
        $this->actingAs($otherCustomer)
            ->get(route('factures.download', $facture))
            ->assertNotFound();
        $this->actingAs($merchant)
            ->get(route('factures.download', $facture))
            ->assertOk();
        $this->actingAs($otherMerchant)
            ->get(route('factures.download', $facture))
            ->assertNotFound();
        $this->actingAs($admin)
            ->get(route('factures.download', $facture))
            ->assertOk();
        $this->assertTrue(Storage::disk('private')->exists($path));
        $this->assertFalse(Storage::disk('public')->exists($path));
    }

    public function test_guest_invoice_download_requires_the_order_tracking_token(): void
    {
        Storage::fake('private');
        $boutiqueOwner = User::factory()->create(['role' => 'commercant']);
        $boutique = Boutique::create([
            'user_id' => $boutiqueOwner->id,
            'nom' => 'Boutique invité',
            'slug' => 'boutique-'.Str::uuid(),
            'statut' => 'active',
        ]);
        $token = Str::random(64);
        $commande = $this->createOrder(null, $token);
        $path = 'invoices/FAC-guest.pdf';
        Storage::disk('private')->put($path, '%PDF-1.4 test');
        $facture = Facture::create([
            'commande_id' => $commande->id,
            'boutique_id' => $boutique->id,
            'numero' => 'FAC-guest',
            'status' => 'issued',
            'storage_path' => $path,
        ]);

        $this->get(route('commandes.tracking.factures.download', [
            'token' => $token,
            'facture' => $facture,
        ]))->assertOk();
        $this->get(route('commandes.tracking.factures.download', [
            'token' => Str::random(64),
            'facture' => $facture,
        ]))->assertNotFound();
    }

    private function createOrder(?User $customer, ?string $trackingToken = null): Commande
    {
        return Commande::create([
            'numero' => 'CMD-'.Str::upper(Str::random(10)),
            'user_id' => $customer?->id,
            'customer_email' => $customer?->email ?? 'invite@example.test',
            'tracking_token' => $trackingToken,
            'tracking_token_hash' => $trackingToken ? hash('sha256', $trackingToken) : null,
            'total' => 27.00,
            'items_subtotal' => 27.00,
            'delivery_fee' => 0,
            'currency' => 'eur',
            'statut' => 'en_attente',
            'statut_paiement' => 'paye',
            'paid_at' => now(),
            'stock_restitue' => false,
        ]);
    }
}
