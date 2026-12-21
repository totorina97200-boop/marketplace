<?php

namespace Tests\Feature;

use App\Models\Boutique;
use App\Models\Commande;
use App\Models\Facture;
use App\Models\LigneCommande;
use App\Models\User;
use App\Services\FactureService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class FactureServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_delivery_fees_keep_their_order_wide_allocation_when_legal_information_is_added_later(): void
    {
        Storage::fake('private');

        $boutiqueSansProfil = $this->createBoutique('Vendeur à compléter', false);
        $boutiqueAvecProfil = $this->createBoutique('Vendeur renseigné');
        $commande = $this->createPaidOrder([
            [$boutiqueSansProfil, 50.00],
            [$boutiqueAvecProfil, 50.00],
        ], 10.00);

        app(FactureService::class)->issueForPaidOrder($commande->id);

        $factureEnAttente = Facture::query()
            ->where('commande_id', $commande->id)
            ->where('boutique_id', $boutiqueSansProfil->id)
            ->firstOrFail();
        $factureEmise = Facture::query()
            ->where('commande_id', $commande->id)
            ->where('boutique_id', $boutiqueAvecProfil->id)
            ->firstOrFail();

        $this->assertSame('pending_legal_information', $factureEnAttente->status);
        $this->assertSame('issued', $factureEmise->status);
        $this->assertSame('5.00', $factureEmise->delivery_fee);
        $this->assertSame('55.00', $factureEmise->total);

        $boutiqueSansProfil->update([
            'legal_name' => 'Vendeur à compléter',
            'address_line_1' => '1 rue du Marché',
            'address_postal_code' => '97200',
            'address_city' => 'Fort-de-France',
            'address_country' => 'Martinique',
        ]);
        app(FactureService::class)->issuePendingForBoutique($boutiqueSansProfil);

        $factureEnAttente->refresh();
        $this->assertSame('issued', $factureEnAttente->status);
        $this->assertSame('5.00', $factureEnAttente->delivery_fee);
        $this->assertSame('55.00', $factureEnAttente->total);
        $this->assertTrue(Storage::disk('private')->exists($factureEnAttente->storage_path));
    }

    public function test_invoice_numbers_are_unique_and_issued_snapshots_do_not_change(): void
    {
        Storage::fake('private');
        $this->travelTo(now()->setDate(2025, 1, 2)->setTime(12, 0));

        $boutique = $this->createBoutique('Nom légal initial');
        $premiereCommande = $this->createPaidOrder([[$boutique, 27.00]], 0);

        app(FactureService::class)->issueForPaidOrder($premiereCommande->id);
        $premiereFacture = Facture::query()->where('commande_id', $premiereCommande->id)->firstOrFail();

        $boutique->update(['legal_name' => 'Nom légal modifié']);
        $deuxiemeCommande = $this->createPaidOrder([[$boutique, 31.00]], 0);
        app(FactureService::class)->issueForPaidOrder($deuxiemeCommande->id);
        $deuxiemeFacture = Facture::query()->where('commande_id', $deuxiemeCommande->id)->firstOrFail();

        $this->assertSame('FAC-2025-B'.$boutique->id.'-000001', $premiereFacture->numero);
        $this->assertSame('FAC-2025-B'.$boutique->id.'-000002', $deuxiemeFacture->numero);
        $this->assertSame(
            'Nom légal initial',
            $premiereFacture->fresh()->seller_snapshot['legal_name']
        );
        $this->assertSame(
            'Nom légal modifié',
            $deuxiemeFacture->seller_snapshot['legal_name']
        );
    }

    public function test_invoice_line_snapshot_includes_the_variant_name(): void
    {
        Storage::fake('private');
        $boutique = $this->createBoutique('Vendeur test');
        $product = $boutique->produits()->firstOrFail();
        $variant = $product->variantes()->create([
            'nom' => 'Grande taille',
            'sku' => 'LARGE-'.Str::upper(Str::random(8)),
            'stock' => 2,
            'actif' => true,
        ]);
        $commande = $this->createPaidOrder([[$boutique, 27.00]], 0);
        $line = $commande->lignes()->firstOrFail();
        $line->update([
            'produit_variante_id' => $variant->id,
            'nom_produit_snapshot' => 'Produit test',
            'nom_variante_snapshot' => 'Grande taille',
            'sku_variante_snapshot' => $variant->sku,
        ]);

        app(FactureService::class)->issueForPaidOrder($commande->id);

        $facture = Facture::query()->where('commande_id', $commande->id)->firstOrFail();
        $this->assertSame('Produit test — Grande taille', $facture->line_items[0]['name']);
    }

    public function test_invoice_line_snapshot_includes_variant_options_and_personalization(): void
    {
        Storage::fake('private');
        $boutique = $this->createBoutique('Vendeur test');
        $commande = $this->createPaidOrder([[$boutique, 27.00]], 0);
        $commande->lignes()->firstOrFail()->update([
            'nom_produit_snapshot' => 'Produit test',
            'nom_variante_snapshot' => 'M — Noir',
            'options_snapshot' => ['Taille' => 'M', 'Couleur' => 'Noir'],
            'personnalisation_snapshot' => 'Gravure A.M.',
        ]);

        app(FactureService::class)->issueForPaidOrder($commande->id);

        $facture = Facture::query()->where('commande_id', $commande->id)->firstOrFail();
        $this->assertSame(
            'Produit test — M — Noir [Taille: M, Couleur: Noir] — Personnalisation : Gravure A.M.',
            $facture->line_items[0]['name']
        );
    }

    private function createBoutique(string $name, bool $legalProfile = true): Boutique
    {
        $merchant = User::factory()->create(['role' => 'commercant']);
        $boutique = Boutique::create([
            'user_id' => $merchant->id,
            'nom' => $name,
            'slug' => 'boutique-'.Str::uuid(),
            'statut' => 'active',
            'legal_name' => $legalProfile ? $name : null,
            'address_line_1' => $legalProfile ? '1 rue du Marché' : null,
            'address_postal_code' => $legalProfile ? '97200' : null,
            'address_city' => $legalProfile ? 'Fort-de-France' : null,
            'address_country' => $legalProfile ? 'Martinique' : null,
        ]);
        $boutique->produits()->create([
            'nom' => 'Produit test',
            'slug' => 'produit-'.Str::uuid(),
            'prix' => 50.00,
            'stock' => 5,
            'actif' => true,
        ]);

        return $boutique;
    }

    /**
     * @param  array<int, array{0: Boutique, 1: float}>  $items
     */
    private function createPaidOrder(array $items, float $deliveryFee): Commande
    {
        $customer = User::factory()->create();
        $itemsSubtotal = array_sum(array_map(
            fn (array $item): float => $item[1],
            $items
        ));
        $commande = Commande::create([
            'numero' => 'CMD-'.Str::upper(Str::random(10)),
            'user_id' => $customer->id,
            'customer_first_name' => 'Client',
            'customer_last_name' => 'Test',
            'customer_email' => $customer->email,
            'total' => $itemsSubtotal + $deliveryFee,
            'items_subtotal' => $itemsSubtotal,
            'delivery_fee' => $deliveryFee,
            'currency' => 'eur',
            'statut' => 'en_attente',
            'statut_paiement' => 'paye',
            'paid_at' => now(),
            'stock_restitue' => false,
        ]);

        foreach ($items as [$boutique, $unitPrice]) {
            $product = $boutique->produits()->firstOrFail();
            LigneCommande::create([
                'commande_id' => $commande->id,
                'produit_id' => $product->id,
                'boutique_id' => $boutique->id,
                'quantite' => 1,
                'prix_unitaire' => $unitPrice,
            ]);
        }

        return $commande;
    }
}
