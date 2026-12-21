<?php

namespace Tests\Feature;

use App\Models\Boutique;
use App\Models\Categorie;
use App\Models\DemandeCommercant;
use App\Models\LegalAcceptance;
use App\Models\Produit;
use App\Models\User;
use Database\Seeders\CategorieSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;
use Tests\Support\CreatesPublishedLegalDocuments;

class CategoryMarketplaceTest extends TestCase
{
    use RefreshDatabase;
    use CreatesPublishedLegalDocuments;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(CategorieSeeder::class);
    }

    public function test_catalog_seeder_is_repeatable_and_creates_parent_child_hierarchy(): void
    {
        $count = Categorie::count();
        $this->seed(CategorieSeeder::class);

        $this->assertSame($count, Categorie::count());
        $this->assertSame(12, Categorie::whereNull('parent_id')->count());
        $this->assertSame(88, $count);
        $parent = Categorie::where('nom', 'Mode et accessoires')->firstOrFail();
        $this->assertNull($parent->parent_id);
        $this->assertSame(
            'Mode et accessoires',
            $parent->sousCategories()->where('nom', 'Vêtements femme')->firstOrFail()->parent->nom
        );
        $parent->update(['active' => false]);
        $this->seed(CategorieSeeder::class);
        $this->assertFalse($parent->fresh()->active);
    }

    public function test_homepage_parent_filter_includes_its_children_and_child_filter_is_specific(): void
    {
        $parent = Categorie::where('nom', 'Mode et accessoires')->firstOrFail();
        $femme = $parent->sousCategories()->where('nom', 'Vêtements femme')->firstOrFail();
        $homme = $parent->sousCategories()->where('nom', 'Vêtements homme')->firstOrFail();
        $boutique = $this->createBoutique();
        $this->createProduct($boutique, $femme, 'Robe');
        $this->createProduct($boutique, $homme, 'Chemise');

        $this->get(route('accueil', ['categorie' => $parent->id]))
            ->assertOk()
            ->assertSee('Robe')
            ->assertSee('Chemise');

        $this->get(route('accueil', ['categorie' => $femme->id]))
            ->assertOk()
            ->assertSee('Robe')
            ->assertDontSee('Chemise');

        $this->get(route('produits.show', Produit::where('nom', 'Robe')->firstOrFail()))
            ->assertOk()
            ->assertSee('Mode et accessoires')
            ->assertSee('Vêtements femme');
    }

    public function test_merchant_product_categories_are_active_children_of_selected_active_parent(): void
    {
        $merchant = User::factory()->create(['role' => 'commercant']);
        $this->createBoutique($merchant);
        $parent = Categorie::where('nom', 'Mode et accessoires')->firstOrFail();
        $child = $parent->sousCategories()->where('nom', 'Vêtements femme')->firstOrFail();
        $otherChild = Categorie::where('nom', 'Livres')->firstOrFail();

        $this->actingAs($merchant)
            ->get(route('commercant.categories.sous-categories', $parent))
            ->assertOk()
            ->assertJsonFragment(['id' => $child->id, 'nom' => $child->nom]);

        $this->actingAs($merchant)
            ->post(route('commercant.produits.store'), [
                'nom' => 'Produit classé',
                'categorie_parent_id' => $parent->id,
                'categorie_id' => $child->id,
                'prix' => 12.50,
                'stock' => 2,
                'express_enabled' => '0',
                'preparation_delay' => '24h',
                'weight' => '1.250',
                'weight_unit' => 'kg',
                'length_cm' => 10,
                'width_cm' => 10,
                'height_cm' => 10,
            ])
            ->assertRedirect(route('commercant.produits.index'));

        $this->assertDatabaseHas('produits', [
            'nom' => 'Produit classé',
            'categorie_id' => $child->id,
            'weight_grams' => 1250,
        ]);

        $this->actingAs($merchant)
            ->post(route('commercant.produits.store'), [
                'nom' => 'Produit en grammes',
                'categorie_parent_id' => $parent->id,
                'categorie_id' => $child->id,
                'prix' => 12.50,
                'stock' => 2,
                'express_enabled' => '0',
                'preparation_delay' => '24h',
                'weight' => '1250',
                'weight_unit' => 'g',
                'length_cm' => 10,
                'width_cm' => 10,
                'height_cm' => 10,
            ])
            ->assertRedirect(route('commercant.produits.index'));

        $this->assertDatabaseHas('produits', [
            'nom' => 'Produit en grammes',
            'weight_grams' => 1250,
        ]);

        $this->actingAs($merchant)
            ->from(route('commercant.produits.create'))
            ->post(route('commercant.produits.store'), [
                'nom' => 'Produit catégorie incorrecte',
                'categorie_parent_id' => $parent->id,
                'categorie_id' => $otherChild->id,
                'prix' => 12.50,
                'stock' => 2,
                'express_enabled' => '0',
                'preparation_delay' => '24h',
                'weight' => '1000',
                'weight_unit' => 'g',
                'length_cm' => 10,
                'width_cm' => 10,
                'height_cm' => 10,
            ])
            ->assertSessionHasErrors('categorie_id');

        $this->actingAs($merchant)
            ->from(route('commercant.produits.create'))
            ->post(route('commercant.produits.store'), [
                'nom' => 'Poids invalide',
                'categorie_parent_id' => $parent->id,
                'categorie_id' => $child->id,
                'prix' => 12.50,
                'stock' => 2,
                'express_enabled' => '0',
                'preparation_delay' => '24h',
                'weight' => '1.5',
                'weight_unit' => 'g',
                'length_cm' => 10,
                'width_cm' => 10,
                'height_cm' => 10,
            ])
            ->assertSessionHasErrors('weight');
        $this->assertDatabaseMissing('produits', ['nom' => 'Poids invalide']);

        $child->update(['active' => false]);
        $this->actingAs($merchant)
            ->get(route('commercant.categories.sous-categories', $parent))
            ->assertJsonMissing(['id' => $child->id, 'nom' => $child->nom]);
    }

    public function test_merchant_cannot_create_a_supplier_cost_without_a_currency(): void
    {
        $merchant = User::factory()->create(['role' => 'commercant']);
        $this->createBoutique($merchant);
        $parent = Categorie::where('nom', 'Mode et accessoires')->firstOrFail();
        $child = $parent->sousCategories()->where('nom', 'Vêtements femme')->firstOrFail();

        $this->actingAs($merchant)
            ->from(route('commercant.produits.create'))
            ->post(route('commercant.produits.store'), [
                'nom' => 'Produit coût sans devise',
                'categorie_parent_id' => $parent->id,
                'categorie_id' => $child->id,
                'prix' => 25,
                'stock' => 1,
                'express_enabled' => false,
                'preparation_delay' => 'immediate',
                'weight' => 500,
                'weight_unit' => 'g',
                'length_cm' => 10,
                'width_cm' => 10,
                'height_cm' => 10,
                'variantes' => [[
                    'nom' => 'Standard',
                    'supplier_cost' => 12.50,
                    'stock' => 1,
                    'actif' => 1,
                ]],
            ])
            ->assertRedirect(route('commercant.produits.create'))
            ->assertSessionHasErrors('variantes.0.supplier_cost_currency');

        $this->assertDatabaseMissing('produits', ['nom' => 'Produit coût sans devise']);
    }

    public function test_shop_application_and_approval_preserve_type_category_and_specialties(): void
    {
        $user = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $specialite = Categorie::where('nom', 'Vêtements femme')->firstOrFail();
        $merchantTerms = $this->publishLegalDocument('merchant_terms');

        $this->actingAs($user)
            ->post(route('commercant.demande.store'), [
                'nom_boutique' => 'Atelier test',
                'address_line_1' => '1 rue des Tests',
                'address_postal_code' => '97200',
                'address_city' => 'Fort-de-France',
                'address_country' => 'Martinique',
                'type_boutique' => 'artisan',
                'categorie_boutique' => 'Mode et accessoires',
                'specialites' => [$specialite->id],
                'merchant_terms_accepted' => '1',
                'merchant_terms_version_id' => $merchantTerms->id,
            ])
            ->assertRedirect(route('commercant.demande'));

        $demande = DemandeCommercant::where('user_id', $user->id)->firstOrFail();
        $this->assertSame([$specialite->id], $demande->specialites()->pluck('categories.id')->all());
        $acceptance = LegalAcceptance::query()->sole();
        $this->assertSame($merchantTerms->id, $acceptance->legal_document_version_id);
        $this->assertSame($user->id, $acceptance->user_id);
        $this->assertSame('merchant_application', $acceptance->purpose);
        $this->assertNotNull($acceptance->accepted_at);

        $this->actingAs($admin)
            ->post(route('admin.demandes.accepter', $demande), [
                'type_boutique' => 'artisan',
                'categorie_boutique' => 'Mode et accessoires',
                'specialites' => [$specialite->id],
            ])
            ->assertRedirect();

        $boutique = Boutique::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('artisan', $boutique->type_boutique);
        $this->assertSame('Mode et accessoires', $boutique->categorie_boutique);
        $this->assertSame('1 rue des Tests', $boutique->address_line_1);
        $this->assertSame('Fort-de-France', $boutique->address_city);
        $this->assertFalse($boutique->address_public);
        $this->assertTrue($boutique->specialites->contains($specialite));
    }

    public function test_shop_owner_can_edit_specialties_and_admin_can_filter_shops(): void
    {
        $merchant = User::factory()->create(['role' => 'commercant']);
        $boutique = $this->createBoutique($merchant);
        $first = Categorie::where('nom', 'Vêtements femme')->firstOrFail();
        $second = Categorie::where('nom', 'Livres')->firstOrFail();
        $boutique->update([
            'type_boutique' => 'commercant',
            'categorie_boutique' => 'Mode et accessoires',
        ]);
        $boutique->specialites()->sync([$first->id]);

        $this->actingAs($merchant)
            ->get(route('commercant.boutique.edit'))
            ->assertOk()
            ->assertSee('Classification de la boutique');

        $this->actingAs($merchant)
            ->patch(route('commercant.boutique.update'), [
                'type_boutique' => 'artisan',
                'categorie_boutique' => 'Artisanat et créations',
                'specialites' => [$second->id],
                'address_line_1' => '2 rue de la Boutique',
                'address_postal_code' => '97200',
                'address_city' => 'Fort-de-France',
                'address_country' => 'Martinique',
            ])
            ->assertRedirect();
        $this->assertTrue($boutique->fresh()->specialites->contains($second));
        $this->assertFalse($boutique->fresh()->specialites->contains($first));

        $this->get(route('boutiques.show', $boutique->slug))
            ->assertOk()
            ->assertSee('Artisanat et créations')
            ->assertSee('Livres');

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)
            ->get(route('admin.boutiques.index', ['categorie' => 'Artisanat et créations']))
            ->assertOk()
            ->assertSee($boutique->nom);
    }

    public function test_admin_cannot_delete_a_category_with_products_but_can_delete_an_unused_category(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $parent = Categorie::where('nom', 'Mode et accessoires')->firstOrFail();
        $child = $parent->sousCategories()->where('nom', 'Chaussures')->firstOrFail();
        $boutique = $this->createBoutique();
        $product = $this->createProduct($boutique, $child, 'Chaussures test');
        $this->assertDatabaseHas('produits', ['id' => $product->id, 'categorie_id' => $child->id]);
        $this->assertTrue($child->fresh()->produits()->exists());

        $this->actingAs($admin)
            ->from(route('admin.categories.index'))
            ->delete(route('admin.categories.destroy', $child))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('categories', ['id' => $child->id]);
        $this->assertDatabaseHas('categories', ['id' => $child->id]);

        $unused = Categorie::create([
            'nom' => 'Catégorie temporaire',
            'slug' => 'categorie-temporaire-'.Str::uuid(),
            'active' => true,
        ]);
        $this->actingAs($admin)
            ->delete(route('admin.categories.destroy', $unused))
            ->assertRedirect(route('admin.categories.index'));
        $this->assertDatabaseMissing('categories', ['id' => $unused->id]);
    }

    public function test_admin_can_create_update_and_activate_a_subcategory_and_merchant_forms_render(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $parent = Categorie::where('nom', 'Mode et accessoires')->firstOrFail();

        $this->actingAs($admin)
            ->get(route('admin.categories.index'))
            ->assertOk()
            ->assertSee('Gestion des catégories')
            ->assertSee('Vêtements femme');

        $this->actingAs($admin)
            ->post(route('admin.categories.store'), [
                'nom' => 'Sacs de plage',
                'parent_id' => $parent->id,
                'active' => '1',
            ])
            ->assertRedirect(route('admin.categories.index'));
        $child = Categorie::where('nom', 'Sacs de plage')->firstOrFail();
        $this->assertSame($parent->id, $child->parent_id);

        $this->actingAs($admin)
            ->put(route('admin.categories.update', $child), [
                'nom' => 'Sacs de plage',
                'parent_id' => $parent->id,
                'active' => '0',
            ])
            ->assertRedirect(route('admin.categories.index'));
        $this->assertFalse($child->fresh()->active);

        $merchant = User::factory()->create(['role' => 'commercant']);
        $this->createBoutique($merchant);
        $this->actingAs($merchant)
            ->get(route('commercant.produits.create'))
            ->assertOk()
            ->assertSee('Catégorie principale')
            ->assertSee('Sous-catégorie');
        $this->actingAs($admin)
            ->get(route('admin.categories.edit', $parent))
            ->assertOk()
            ->assertSee('Catégorie parente');
    }

    public function test_merchant_cannot_edit_another_shops_classification(): void
    {
        $owner = User::factory()->create(['role' => 'commercant']);
        $this->createBoutique($owner);
        $otherMerchant = User::factory()->create(['role' => 'commercant']);

        $this->actingAs($otherMerchant)
            ->get(route('commercant.boutique.edit'))
            ->assertForbidden();

        $this->actingAs(User::factory()->create())
            ->get(route('admin.categories.index'))
            ->assertForbidden();
    }

    private function createBoutique(?User $merchant = null): Boutique
    {
        $merchant ??= User::factory()->create(['role' => 'commercant']);

        return Boutique::create([
            'user_id' => $merchant->id,
            'nom' => 'Boutique '.Str::random(6),
            'slug' => 'boutique-'.Str::uuid(),
            'statut' => 'active',
        ]);
    }

    private function createProduct(Boutique $boutique, Categorie $categorie, string $nom): Produit
    {
        return $boutique->produits()->create([
            'categorie_id' => $categorie->id,
            'nom' => $nom,
            'slug' => Str::slug($nom).'-'.Str::uuid(),
            'prix' => 10,
            'stock' => 5,
            'actif' => true,
        ]);
    }
}
