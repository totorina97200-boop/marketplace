<?php

namespace Tests\Feature;

use App\Models\Boutique;
use App\Models\Produit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminCjOfficialStoreTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('c', 32))]);
    }

    public function test_admin_can_create_an_inactive_official_store_with_audited_classification(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post(route('admin.produits-cj.boutique.create'), [
                'nom' => 'Marché officiel',
                'slug' => 'marche-officiel',
                'description' => 'Catalogue géré directement par la plateforme.',
                'evidence' => 'Décision interne documentée pour la boutique officielle.',
            ])
            ->assertRedirect(route('admin.produits-cj.index'))
            ->assertSessionHasNoErrors();

        $store = Boutique::query()->where('slug', 'marche-officiel')->firstOrFail();
        $this->assertModelExists($store);
        $this->assertSame(Boutique::OFFICIAL_CJ_KEY, $store->official_cj_key);
        $this->assertSame('official', $store->stripe_payout_classification);
        $this->assertSame('inactive', $store->statut);
        $this->assertNull($store->stripe_account_id);
        $this->assertDatabaseHas('stripe_payout_classification_events', [
            'boutique_id' => $store->id,
            'classification' => 'official',
            'actor_id' => $admin->id,
        ]);
        $this->assertDatabaseHas('cj_official_store_classification_events', [
            'boutique_id' => $store->id,
            'action' => 'created',
            'actor_id' => $admin->id,
        ]);
    }

    public function test_admin_index_renders_classification_setup_without_an_existing_store(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.produits-cj.index'))
            ->assertOk()
            ->assertSeeText('Créer une boutique officielle inactive');
    }

    public function test_non_admin_cannot_create_an_official_store(): void
    {
        $merchant = User::factory()->create(['role' => 'commercant']);

        $this->actingAs($merchant)
            ->post(route('admin.produits-cj.boutique.create'), [
                'nom' => 'Boutique interdite',
                'slug' => 'boutique-interdite',
                'evidence' => 'Une justification suffisamment longue.',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('boutiques', ['slug' => 'boutique-interdite']);
        $this->assertDatabaseCount('cj_official_store_classification_events', 0);
    }

    public function test_admin_can_designate_an_unmarked_system_store_with_financial_classification(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $store = $this->createStore([
            'type_boutique' => 'cj',
            'stripe_payout_classification' => 'official',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.produits-cj.boutique.classification'), [
                'boutique_id' => $store->id,
                'evidence' => 'Preuve administrateur de classification officielle.',
            ])
            ->assertRedirect(route('admin.produits-cj.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame(Boutique::OFFICIAL_CJ_KEY, $store->fresh()->official_cj_key);
        $this->assertDatabaseHas('cj_official_store_classification_events', [
            'boutique_id' => $store->id,
            'action' => 'designated',
            'actor_id' => $admin->id,
        ]);
    }

    public function test_classification_refuses_a_merchant_owned_cj_store(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $merchant = User::factory()->create(['role' => 'commercant']);
        $store = $this->createStore([
            'user_id' => $merchant->id,
            'type_boutique' => 'cj',
            'stripe_payout_classification' => 'official',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.produits-cj.boutique.classification'), [
                'boutique_id' => $store->id,
                'evidence' => 'Cette boutique ne remplit pas les critères système.',
            ])
            ->assertSessionHasErrors([
                'boutique_id' => 'Seule une boutique système CJ, déjà classée officiellement et sans compte Connect, peut recevoir ce marqueur.',
            ]);

        $this->assertNull($store->fresh()->official_cj_key);
        $this->assertDatabaseCount('cj_official_store_classification_events', 0);
    }

    public function test_admin_can_remove_an_incoherent_marker_with_audit_evidence(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $store = $this->createStore(['official_cj_key' => 'unexpected-marker']);

        $this->actingAs($admin)
            ->delete(route('admin.produits-cj.boutique.classification.remove', $store), [
                'evidence' => 'Correction de marqueur incohérent après vérification.',
            ])
            ->assertRedirect(route('admin.produits-cj.index'))
            ->assertSessionHasNoErrors();

        $this->assertNull($store->fresh()->official_cj_key);
        $this->assertDatabaseHas('cj_official_store_classification_events', [
            'boutique_id' => $store->id,
            'action' => 'removed',
            'actor_id' => $admin->id,
        ]);
    }

    public function test_cj_product_with_unverified_store_identity_is_not_publicly_visible(): void
    {
        $store = $this->createStore([
            'official_cj_key' => Boutique::OFFICIAL_CJ_KEY,
            'type_boutique' => 'cj',
            'stripe_payout_classification' => 'official',
            'stripe_account_id' => 'acct_inconsistent',
        ]);
        $product = $store->produits()->create([
            'nom' => 'Produit non vérifié',
            'slug' => 'produit-non-verifie',
            'prix' => 10,
            'stock' => 2,
            'actif' => true,
        ]);
        $product->forceFill([
            'origine' => Produit::ORIGINE_CJ,
            'cj_product_id' => 'product-cj-1',
            'cj_variant_id' => 'variant-cj-1',
        ])->save();

        $this->get(route('produits.show', $product))
            ->assertNotFound();
    }

    public function test_admin_cannot_publish_cj_product_with_unknown_supplier_stock(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $store = $this->createStore([
            'official_cj_key' => Boutique::OFFICIAL_CJ_KEY,
            'type_boutique' => 'cj',
            'stripe_payout_classification' => 'official',
        ]);
        $product = $this->createCjProduct($store, null);

        $this->actingAs($admin)
            ->patch(route('admin.produits-cj.publication.update', $product), [
                'actif' => 1,
            ])
            ->assertSessionHasErrors([
                'actif' => 'Synchronisez un stock fournisseur positif avant de publier cette fiche.',
            ]);

        $this->assertFalse($product->fresh()->actif);
    }

    public function test_product_edit_cannot_bypass_the_cj_supplier_stock_publication_gate(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $store = $this->createStore([
            'official_cj_key' => Boutique::OFFICIAL_CJ_KEY,
            'type_boutique' => 'cj',
            'stripe_payout_classification' => 'official',
        ]);
        $product = $this->createCjProduct($store, 0);

        $this->actingAs($admin)
            ->patch(route('admin.produits-cj.produits.update', $product), [
                'nom' => $product->nom,
                'slug' => $product->slug,
                'prix' => 10,
                'stock' => 1,
                'actif' => 1,
                'mis_en_avant' => 0,
                'specifications_json' => '{}',
            ])
            ->assertSessionHasErrors([
                'actif' => 'Synchronisez un stock fournisseur positif avant de publier cette fiche.',
            ]);

        $this->assertFalse($product->fresh()->actif);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createStore(array $attributes = []): Boutique
    {
        $defaults = [
            'user_id' => null,
            'nom' => 'Boutique '.Str::random(8),
            'slug' => 'boutique-'.Str::uuid(),
            'statut' => 'inactive',
        ];

        return Boutique::forceCreate([...$defaults, ...$attributes]);
    }

    private function createCjProduct(Boutique $store, ?int $supplierStock): Produit
    {
        $product = $store->produits()->create([
            'nom' => 'Produit catalogue CJ',
            'slug' => 'produit-cj-'.Str::uuid(),
            'prix' => 10,
            'stock' => 1,
            'actif' => false,
        ]);
        $product->forceFill([
            'origine' => Produit::ORIGINE_CJ,
            'cj_product_id' => 'product-cj-'.Str::uuid(),
            'cj_variant_id' => 'variant-cj-'.Str::uuid(),
            'cj_stock' => $supplierStock,
        ])->save();

        return $product;
    }
}
