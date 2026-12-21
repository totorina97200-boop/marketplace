<?php

namespace App\Http\Controllers\Commercant;

use App\Http\Controllers\Controller;
use App\Models\Boutique;
use App\Models\Categorie;
use App\Models\Produit;
use App\Services\ProduitVarianteService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProduitController extends Controller
{
    // Récupérer la boutique du commerçant connecté
    private function boutique()
    {
        return Boutique::where('user_id', auth()->id())->firstOrFail();
    }

    // Afficher les produits de sa boutique
    public function index()
    {
        $boutique = $this->boutique();

        $produits = $boutique->produits()
            ->with('categorie')
            ->latest()
            ->get();

        return view('commercant.produits.index', compact('produits'));
    }

    // Afficher le formulaire d'ajout
    public function create()
    {
        $this->boutique();

        $categories = Categorie::whereNull('parent_id')
            ->where('active', true)
            ->with(['sousCategories' => function ($query) {
                $query->where('active', true)->orderBy('nom');
            }])
            ->orderBy('nom')
            ->get();

        return view('commercant.produits.create', compact('categories'));
    }

    public function sousCategories(Categorie $categorie)
    {
        abort_unless($categorie->active && $categorie->parent_id === null, 404);

        return response()->json(
            $categorie->sousCategories()
                ->where('active', true)
                ->orderBy('nom')
                ->get(['id', 'nom'])
        );
    }

    // Enregistrer un produit
    public function store(Request $request, ProduitVarianteService $produitVarianteService)
    {
        $donnees = $request->validate([
            'nom' => 'required|string|max:255',
            'categorie_parent_id' => [
                'required',
                'integer',
                Rule::exists('categories', 'id')->where(function ($query) {
                    $query->whereNull('parent_id')->where('active', true);
                }),
            ],
            'categorie_id' => [
                'required',
                'integer',
                Rule::exists('categories', 'id')->where(function ($query) use ($request) {
                    $query->where('parent_id', $request->input('categorie_parent_id'))
                        ->where('active', true);
                }),
            ],
            'description' => 'nullable|string',
            'prix' => 'required|numeric|min:0.01|max:999999.99',
            'stock' => 'required|integer|min:0',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'express_enabled' => 'required|boolean',
            'preparation_delay' => 'required|in:immediate,under_2h,few_hours,24h,custom',
            'preparation_hours' => 'required_if:preparation_delay,custom|nullable|integer|min:1|max:720',
            'weight' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'weight_unit' => ['required', Rule::in(['g', 'kg'])],
            'length_cm' => 'required|numeric|min:0.1|max:10000',
            'width_cm' => 'required|numeric|min:0.1|max:10000',
            'height_cm' => 'required|numeric|min:0.1|max:10000',
            'option_groups' => ['nullable', 'json'],
            'personnalisation_active' => ['nullable', 'boolean'],
            ...$this->variantRules(),
        ]);
        $donnees['weight_grams'] = $this->weightInGrams(
            $donnees['weight'],
            $donnees['weight_unit']
        );

        $boutique = $this->boutique();

        $produit = DB::transaction(function () use ($boutique, $donnees, $produitVarianteService): Produit {
            $produit = $boutique->produits()->create([
                'categorie_id' => $donnees['categorie_id'],
                'nom' => $donnees['nom'],
                'slug' => Str::slug($donnees['nom']).'-'.Str::uuid(),
                'description' => $donnees['description'] ?? null,
                'prix' => $donnees['prix'],
                'stock' => $donnees['stock'],
                'actif' => true,
                'express_enabled' => $donnees['express_enabled'],
                'preparation_delay' => $donnees['preparation_delay'],
                'preparation_hours' => $donnees['preparation_delay'] === 'custom'
                    ? $donnees['preparation_hours']
                    : null,
                'weight_grams' => $donnees['weight_grams'],
                'length_cm' => $donnees['length_cm'],
                'width_cm' => $donnees['width_cm'],
                'height_cm' => $donnees['height_cm'],
                'option_groups' => $this->decodeOptionGroups($donnees['option_groups'] ?? null),
                'personnalisation_active' => filter_var(
                    $donnees['personnalisation_active'] ?? false,
                    FILTER_VALIDATE_BOOLEAN
                ),
            ]);

            $produitVarianteService->synchroniser($produit, $donnees['variantes'] ?? []);

            return $produit;
        });

        if ($request->hasFile('image')) {
            $produit->update([
                'image' => $request->file('image')->store('produits', 'public'),
            ]);
        }

        return redirect()
            ->route('commercant.produits.index')
            ->with('success', 'Produit ajouté avec succès !');
    }

    // Modifier un produit
    public function edit(Produit $produit)
    {
        $produit = $this->boutique()
            ->produits()
            ->findOrFail($produit->id);

        $categories = Categorie::whereNull('parent_id')
            ->where('active', true)
            ->with(['sousCategories' => function ($query) {
                $query->where('active', true)->orderBy('nom');
            }])
            ->orderBy('nom')
            ->get();

        return view('commercant.produits.edit', compact('produit', 'categories'));
    }

    // Enregistrer les modifications
    public function update(
        Request $request,
        Produit $produit,
        ProduitVarianteService $produitVarianteService
    )
    {
        $produit = $this->boutique()
            ->produits()
            ->findOrFail($produit->id);

        $donnees = $request->validate([
            'nom' => 'required|string|max:255',
            'categorie_parent_id' => [
                'required',
                'integer',
                Rule::exists('categories', 'id')->where(function ($query) {
                    $query->whereNull('parent_id')->where('active', true);
                }),
            ],
            'categorie_id' => [
                'required',
                'integer',
                Rule::exists('categories', 'id')->where(function ($query) use ($request) {
                    $query->where('parent_id', $request->input('categorie_parent_id'))
                        ->where('active', true);
                }),
            ],
            'description' => 'nullable|string',
            'prix' => 'required|numeric|min:0.01|max:999999.99',
            'stock' => 'required|integer|min:0',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'express_enabled' => 'required|boolean',
            'preparation_delay' => 'required|in:immediate,under_2h,few_hours,24h,custom',
            'preparation_hours' => 'required_if:preparation_delay,custom|nullable|integer|min:1|max:720',
            'weight' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'weight_unit' => ['required', Rule::in(['g', 'kg'])],
            'length_cm' => 'required|numeric|min:0.1|max:10000',
            'width_cm' => 'required|numeric|min:0.1|max:10000',
            'height_cm' => 'required|numeric|min:0.1|max:10000',
            'option_groups' => ['nullable', 'json'],
            'personnalisation_active' => ['nullable', 'boolean'],
            ...$this->variantRules(),
        ]);
        $donnees['weight_grams'] = $this->weightInGrams(
            $donnees['weight'],
            $donnees['weight_unit']
        );

        $ancienneImage = $produit->image;

        DB::transaction(function () use (
            $produit,
            $donnees,
            $produitVarianteService
        ): void {
            $produitVerrouille = $this->boutique()
                ->produits()
                ->lockForUpdate()
                ->findOrFail($produit->id);
            $produitVerrouille->update([
                'categorie_id' => $donnees['categorie_id'],
                'nom' => $donnees['nom'],
                'description' => $donnees['description'] ?? null,
                'prix' => $donnees['prix'],
                'stock' => $donnees['stock'],
                'express_enabled' => $donnees['express_enabled'],
                'preparation_delay' => $donnees['preparation_delay'],
                'preparation_hours' => $donnees['preparation_delay'] === 'custom'
                    ? $donnees['preparation_hours']
                    : null,
                'weight_grams' => $donnees['weight_grams'],
                'length_cm' => $donnees['length_cm'],
                'width_cm' => $donnees['width_cm'],
                'height_cm' => $donnees['height_cm'],
                'option_groups' => $this->decodeOptionGroups($donnees['option_groups'] ?? null),
                'personnalisation_active' => filter_var(
                    $donnees['personnalisation_active'] ?? false,
                    FILTER_VALIDATE_BOOLEAN
                ),
            ]);

            $produitVarianteService->synchroniser(
                $produitVerrouille,
                $donnees['variantes'] ?? []
            );
        });

        if ($request->hasFile('image')) {
            $nouvelleImage = $request->file('image')->store('produits', 'public');
            $produit->update(['image' => $nouvelleImage]);

            if ($ancienneImage) {
                Storage::disk('public')->delete($ancienneImage);
            }
        }

        return redirect()
            ->route('commercant.produits.index')
            ->with('success', 'Produit modifié avec succès !');
    }

    // Supprimer un produit
    public function destroy(Produit $produit)
    {
        $produit = $this->boutique()
            ->produits()
            ->findOrFail($produit->id);

        if ($produit->image) {
            Storage::disk('public')->delete($produit->image);
        }

        $produit->delete();

        return redirect()
            ->route('commercant.produits.index')
            ->with('success', 'Produit supprimé avec succès !');
    }

    private function weightInGrams(int|float|string $weight, string $unit): int
    {
        $weightInGrams = (float) $weight * ($unit === 'kg' ? 1000 : 1);
        $roundedWeight = (int) round($weightInGrams);

        if (
            ! is_finite($weightInGrams) ||
            $roundedWeight < 1 ||
            $roundedWeight > 1000000 ||
            abs($weightInGrams - $roundedWeight) > 0.000001 ||
            ($unit === 'g' && (float) $weight !== floor((float) $weight))
        ) {
            throw ValidationException::withMessages([
                'weight' => 'Le poids doit représenter au moins 1 g et être précis au gramme près.',
            ]);
        }

        return $roundedWeight;
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function variantRules(): array
    {
        return [
            'variantes' => ['nullable', 'array', 'max:100'],
            'variantes.*.id' => ['nullable', 'integer'],
            'variantes.*.nom' => ['required', 'string', 'max:255'],
            'variantes.*.sku' => ['nullable', 'string', 'max:100'],
            'variantes.*.prix' => ['nullable', 'numeric', 'gt:0', 'max:999999.99'],
            'variantes.*.prix_promotionnel' => ['nullable', 'numeric', 'gt:0', 'max:999999.99'],
            'variantes.*.options' => ['nullable', 'json'],
            'variantes.*.supplier_variant_id' => ['nullable', 'string', 'max:191'],
            'variantes.*.supplier_cost' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'variantes.*.supplier_cost_currency' => [
                'required_with:variantes.*.supplier_cost',
                'nullable',
                'string',
                'regex:/^[A-Za-z]{3}$/',
                'prohibited_if:variantes.*.supplier_cost,null',
            ],
            'variantes.*.stock' => ['required', 'integer', 'min:0', 'max:1000000'],
            'variantes.*.actif' => ['nullable', 'boolean'],
        ];
    }

    private function decodeOptionGroups(?string $optionGroups): ?array
    {
        if ($optionGroups === null || trim($optionGroups) === '') {
            return null;
        }

        $decoded = json_decode($optionGroups, true);

        return is_array($decoded) ? $decoded : null;
    }
}
