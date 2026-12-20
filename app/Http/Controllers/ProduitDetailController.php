<?php

namespace App\Http\Controllers;

use App\Models\Produit;

class ProduitDetailController extends Controller
{
    public function show(Produit $produit)
    {
        abort_unless($produit->isPubliclyAvailable(), 404);

        // Charger le produit, sa boutique, sa catégorie et ses avis
        $produit->load([
            'boutique',
            'categorie.parent',
            'avisValides.utilisateur',
            'variantesActives',
        ]);

        // Calculer la moyenne des notes
        $noteMoyenne = $produit->avisValides()->avg('note') ?? 0;

        // Compter les avis
        $totalAvis = $produit->avisValides()->count();

        // Récupérer les produits similaires
        $produitsSimilaires = Produit::with(['boutique', 'categorie.parent'])
            ->where('boutique_id', $produit->boutique_id)
            ->publiclyAvailable()
            ->where('id', '!=', $produit->id)
            ->latest()
            ->take(4)
            ->get();

        $estFavori = auth()->check()
            && auth()->user()->favoris()
                ->where('produits.id', $produit->id)
                ->exists();

        return view('produits.show', compact(
            'produit',
            'produitsSimilaires',
            'noteMoyenne',
            'totalAvis',
            'estFavori'
        ));
    }
}
