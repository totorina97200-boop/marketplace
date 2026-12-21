<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Produit;
use App\Services\ProduitVarianteService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProduitVarianteController extends Controller
{
    public function index(): View
    {
        $produits = Produit::query()
            ->with(['boutique', 'variantes'])
            ->latest()
            ->paginate(30);

        return view('admin.produits.index', compact('produits'));
    }

    public function edit(Produit $produit): View
    {
        $produit->load(['boutique', 'variantes']);

        return view('admin.produits.variantes', compact('produit'));
    }

    public function update(
        Request $request,
        Produit $produit,
        ProduitVarianteService $produitVarianteService
    ) {
        $donnees = $request->validate([
            'option_groups' => ['nullable', 'json'],
            'personnalisation_active' => ['nullable', 'boolean'],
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
        ]);

        $optionGroups = $donnees['option_groups'] ?? null;
        $optionGroups = is_string($optionGroups) && trim($optionGroups) !== ''
            ? json_decode($optionGroups, true)
            : null;

        $produit->update([
            'option_groups' => is_array($optionGroups) ? $optionGroups : null,
            'personnalisation_active' => $request->boolean('personnalisation_active'),
        ]);
        $produitVarianteService->synchroniser($produit, $donnees['variantes'] ?? []);

        return redirect()
            ->route('admin.produits.variantes.edit', $produit)
            ->with('success', 'Les variantes du produit ont été mises à jour.');
    }
}
