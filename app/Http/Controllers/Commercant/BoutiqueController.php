<?php

namespace App\Http\Controllers\Commercant;

use App\Http\Controllers\Controller;
use App\Models\Boutique;
use App\Models\Categorie;
use App\Services\FactureService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BoutiqueController extends Controller
{
    public function edit(Request $request)
    {
        $boutique = $this->boutique($request)->load('specialites');
        $typesBoutique = config('marketplace.store_types');
        $categoriesBoutique = config('marketplace.store_categories');
        $specialites = $this->specialitesDisponibles();

        return view('commercant.boutique.edit', compact(
            'boutique',
            'typesBoutique',
            'categoriesBoutique',
            'specialites'
        ));
    }

    public function update(Request $request, FactureService $factureService)
    {
        $boutique = $this->boutique($request);
        $donnees = $request->validate([
            'type_boutique' => ['required', Rule::in(array_keys(config('marketplace.store_types')))],
            'categorie_boutique' => ['required', Rule::in(config('marketplace.store_categories'))],
            'address_line_1' => ['required', 'string', 'max:255'],
            'address_line_2' => ['nullable', 'string', 'max:255'],
            'address_postal_code' => ['required', 'string', 'max:20'],
            'address_city' => ['required', 'string', 'max:120'],
            'address_country' => ['required', 'string', 'max:120'],
            'address_public' => ['sometimes', 'boolean'],
            'contact_title' => ['nullable', 'string', 'max:150'],
            'contact_instructions' => ['nullable', 'string', 'max:2000'],
            'legal_name' => ['nullable', 'string', 'max:180'],
            'legal_identifier' => ['nullable', 'string', 'max:120'],
            'vat_number' => ['nullable', 'string', 'max:80'],
            'tax_regime' => ['nullable', 'string', 'max:120'],
            'legal_notices' => ['nullable', 'string', 'max:5000'],
            'specialites' => ['required', 'array', 'min:1'],
            'specialites.*' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('categories', 'id')->where('active', true),
            ],
        ]);

        $this->validerSpecialites($donnees['specialites']);
        $boutique->update([
            'type_boutique' => $donnees['type_boutique'],
            'categorie_boutique' => $donnees['categorie_boutique'],
            'address_line_1' => $donnees['address_line_1'],
            'address_line_2' => $donnees['address_line_2'] ?? null,
            'address_postal_code' => $donnees['address_postal_code'],
            'address_city' => $donnees['address_city'],
            'address_country' => $donnees['address_country'],
            'address_public' => $request->boolean('address_public'),
            'contact_title' => $donnees['contact_title'] ?? null,
            'contact_instructions' => $donnees['contact_instructions'] ?? null,
            'legal_name' => $donnees['legal_name'] ?? null,
            'legal_identifier' => $donnees['legal_identifier'] ?? null,
            'vat_number' => $donnees['vat_number'] ?? null,
            'tax_regime' => $donnees['tax_regime'] ?? null,
            'legal_notices' => $donnees['legal_notices'] ?? null,
        ]);
        $boutique->specialites()->sync($donnees['specialites']);
        $factureService->issuePendingForBoutique($boutique);

        return back()->with('success', 'Les informations de la boutique ont été mises à jour.');
    }

    private function boutique(Request $request): Boutique
    {
        return Boutique::where('user_id', $request->user()->id)->firstOrFail();
    }

    private function specialitesDisponibles()
    {
        return Categorie::whereNull('parent_id')
            ->where('active', true)
            ->with(['sousCategories' => function ($query) {
                $query->where('active', true)->orderBy('nom');
            }])
            ->orderBy('nom')
            ->get();
    }

    private function validerSpecialites(array $ids): void
    {
        $count = Categorie::selectable()->whereIn('id', $ids)->count();

        if ($count !== count(array_unique(array_map('intval', $ids)))) {
            throw ValidationException::withMessages([
                'specialites' => 'Choisis uniquement des catégories ou sous-catégories actives.',
            ]);
        }
    }
}
