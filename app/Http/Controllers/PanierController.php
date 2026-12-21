<?php

namespace App\Http\Controllers;

use App\Models\Produit;
use App\Models\ProduitVariante;
use App\Support\PanierArticleKey;
use Illuminate\Http\Request;

class PanierController extends Controller
{
    // Afficher le panier
    public function index()
    {
        $panier = session()->get('panier', []);
        $lignesParsees = [];

        foreach ($panier as $key => $article) {
            $identifiants = PanierArticleKey::parse($key);

            if ($identifiants === null) {
                unset($panier[$key]);

                continue;
            }

            $lignesParsees[$key] = $identifiants;
        }

        $produits = Produit::query()
            ->with(['boutique', 'variantes', 'variantesActives'])
            ->whereIn('id', collect($lignesParsees)->pluck('produit_id')->unique())
            ->get()
            ->keyBy('id');
        $totalCentimes = 0;
        $panierValide = true;

        foreach ($panier as $id => $article) {
            $identifiants = $lignesParsees[$id];
            $produit = $produits->get($identifiants['produit_id']);

            if (! $produit) {
                unset($panier[$id]);

                continue;
            }

            $quantite = (int) ($article['quantite'] ?? 0);
            $variante = $identifiants['variante_id'] === null
                ? null
                : $produit->variantesActives->firstWhere('id', $identifiants['variante_id']);
            $varianteRequise = $produit->hasActiveVariants();
            $variantesCjNonMappees = $produit->hasUnmappedCjVariants();
            $choixInvalide = $variantesCjNonMappees
                || ($varianteRequise && ! $variante)
                || (! $varianteRequise && $identifiants['variante_id'] !== null);
            $prix = $variante
                ? $variante->effectivePriceCents((float) $produit->prix_actuel) / 100
                : (float) $produit->prix_actuel;
            $stock = $variante?->stock ?? ($varianteRequise ? 0 : $produit->availableStock());
            $disponible = $produit->isPubliclyAvailable()
                && ! $choixInvalide
                && $quantite >= 1
                && $quantite <= 99
                && $quantite <= $stock;

            if (! $disponible) {
                $panierValide = false;
            }

            $panier[$id] = array_merge($article, [
                'id' => $produit->id,
                'variante_id' => $variante?->id,
                'variante_nom' => $variante?->nom,
                'variante_sku' => $variante?->sku,
                'basket_key' => (string) $id,
                'nom' => $produit->nom,
                'prix' => $choixInvalide ? null : (float) $prix,
                'quantite' => $quantite,
                'image' => $produit->image_url,
                'stock' => (int) $stock,
                'variante_requise' => $varianteRequise && ! $variantesCjNonMappees,
                'disponible' => $disponible,
            ]);

            if (! $choixInvalide) {
                $totalCentimes += (int) round((float) $prix * 100) * $quantite;
            }
        }

        session()->put('panier', $panier);
        $total = $totalCentimes / 100;

        return view('panier.index', compact('panier', 'total', 'panierValide'));
    }

    // Ajouter un produit au panier
    public function ajouter(Request $request, Produit $produit)
    {
        $donnees = $request->validate([
            'quantite' => ['nullable', 'integer', 'min:1', 'max:99'],
            'variante_id' => ['nullable', 'integer', 'min:1'],
            'personnalisation' => ['nullable', 'string', 'max:2000'],
        ]);
        $quantiteDemandee = $donnees['quantite'] ?? 1;
        $produit->load(['boutique', 'variantes', 'variantesActives']);
        $variante = $this->varianteSelectionnee(
            $produit,
            isset($donnees['variante_id']) ? (int) $donnees['variante_id'] : null
        );

        if (! $produit->isPubliclyAvailable()) {
            return back()->with('erreur', 'Ce produit n’est pas disponible.');
        }

        $personnalisation = trim((string) ($donnees['personnalisation'] ?? ''));
        if ($produit->personnalisation_active && $personnalisation === '') {
            return back()->with('erreur', 'Une personnalisation est requise pour ce produit.');
        }

        if ($produit->hasUnmappedCjVariants()) {
            return back()->with('erreur', 'Les variantes fournisseur de ce produit ne sont pas correctement mappées.');
        }

        if ($produit->hasActiveVariants() && ! isset($donnees['variante_id'])) {
            return back()->with('erreur', 'Choisis une option du produit avant de l’ajouter.');
        }

        if (
            ($produit->hasActiveVariants() && ! $variante) ||
            (! $produit->hasActiveVariants() && isset($donnees['variante_id']))
        ) {
            return back()->with('erreur', 'Cette variante n’est pas disponible.');
        }

        if ($variante && $variante->stock < 1) {
            return back()->with('erreur', 'Cette variante est en rupture de stock.');
        }

        if (! $variante && $produit->availableStock() < 1) {
            return back()->with('erreur', 'Ce produit n’est pas disponible.');
        }

        $panier = session()->get('panier', []);
        $key = PanierArticleKey::make(
            $produit->id,
            $variante?->id,
            $produit->personnalisation_active ? $personnalisation : null
        );
        $quantiteLignesProduit = 0;

        foreach ($panier as $articleKey => $article) {
            $identifiantsLigne = PanierArticleKey::parse($articleKey);

            if ($identifiantsLigne && $identifiantsLigne['produit_id'] === $produit->id) {
                $quantiteLignesProduit += (int) ($article['quantite'] ?? 0);
            }
        }

        $quantiteTotale = (int) ($panier[$key]['quantite'] ?? 0) + $quantiteDemandee;
        $stockDisponible = (int) ($variante?->stock ?? $produit->availableStock());

        if (
            $quantiteLignesProduit + $quantiteDemandee > 99 ||
            $quantiteTotale > $stockDisponible
        ) {
            return back()->with('erreur', 'La quantité demandée dépasse la limite par produit ou le stock disponible.');
        }

        $panier[$key] = [
            'id' => $produit->id,
            'variante_id' => $variante?->id,
            'nom' => $produit->nom,
            'variante_nom' => $variante?->nom,
            'variante_sku' => $variante?->sku,
            'personnalisation' => $personnalisation !== '' ? $personnalisation : null,
            'prix' => $variante
                ? $variante->effectivePriceCents((float) $produit->prix_actuel) / 100
                : (float) $produit->prix_actuel,
            'quantite' => $quantiteTotale,
            'image' => $produit->image_url,
            'stock' => $stockDisponible,
        ];

        session()->put('panier', $panier);

        return back()->with('success', 'Produit ajouté au panier !');
    }

    // Acheter directement un produit
    public function acheterDirect(Request $request, Produit $produit)
    {
        $donnees = $request->validate([
            'quantite' => ['required', 'integer', 'min:1', 'max:99'],
            'variante_id' => ['nullable', 'integer', 'min:1'],
            'personnalisation' => ['nullable', 'string', 'max:2000'],
        ]);
        $quantite = $donnees['quantite'];
        $produit->load(['boutique', 'variantes', 'variantesActives']);
        $varianteId = isset($donnees['variante_id']) ? (int) $donnees['variante_id'] : null;
        $variante = $this->varianteSelectionnee($produit, $varianteId);
        $stockDisponible = (int) ($variante?->stock ?? $produit->availableStock());
        $personnalisation = trim((string) ($donnees['personnalisation'] ?? ''));

        if ($produit->personnalisation_active && $personnalisation === '') {
            return back()->with('erreur', 'Une personnalisation est requise pour ce produit.');
        }

        if (
            ! $produit->isPubliclyAvailable() ||
            $produit->hasUnmappedCjVariants() ||
            ($produit->hasActiveVariants() && ! $variante) ||
            ($varianteId !== null && ! $variante) ||
            $quantite > $stockDisponible
        ) {
            return back()->with('erreur', 'Ce produit n’est pas disponible.');
        }

        session()->put('checkout_source', 'direct');
        session()->put('achat_direct_items', [
            PanierArticleKey::make(
                $produit->id,
                $variante?->id,
                $produit->personnalisation_active ? $personnalisation : null
            ) => [
                'id' => $produit->id,
                'variante_id' => $variante?->id,
                'nom' => $produit->nom,
                'variante_nom' => $variante?->nom,
                'variante_sku' => $variante?->sku,
                'personnalisation' => $personnalisation !== '' ? $personnalisation : null,
                'prix' => $variante
                    ? $variante->effectivePriceCents((float) $produit->prix_actuel) / 100
                    : (float) $produit->prix_actuel,
                'quantite' => $quantite,
                'image' => $produit->image_url,
                'stock' => $stockDisponible,
            ],
        ]);

        session()->forget('delivery_quote');

        return redirect()->route('commandes.create', ['source' => 'direct']);
    }

    // Modifier la quantité
    public function modifier(Request $request, string $id)
    {
        $donnees = $request->validate([
            'quantite' => ['required', 'integer', 'min:1', 'max:99'],
        ]);

        $panier = session()->get('panier', []);

        $identifiants = PanierArticleKey::parse($id);

        if (! isset($panier[$id]) || $identifiants === null) {
            return back();
        }

        $produit = Produit::query()
            ->with(['boutique', 'variantes', 'variantesActives'])
            ->findOrFail($identifiants['produit_id']);
        $variante = $this->varianteSelectionnee($produit, $identifiants['variante_id']);
        $stockDisponible = (int) ($variante?->stock ?? $produit->availableStock());
        $autresQuantites = 0;

        foreach ($panier as $articleKey => $article) {
            $parsedKey = PanierArticleKey::parse($articleKey);

            if ($parsedKey && $parsedKey['produit_id'] === $produit->id && $articleKey !== $id) {
                $autresQuantites += (int) ($article['quantite'] ?? 0);
            }
        }

        if (
            ! $produit->isPubliclyAvailable() ||
            $produit->hasUnmappedCjVariants() ||
            ($produit->hasActiveVariants() && ! $variante) ||
            (! $produit->hasActiveVariants() && $identifiants['variante_id'] !== null) ||
            $donnees['quantite'] + $autresQuantites > 99 ||
            $donnees['quantite'] > $stockDisponible
        ) {
            return back()->with('erreur', 'Stock insuffisant.');
        }

        $panier[$id]['quantite'] = $donnees['quantite'];

        session()->put('panier', $panier);

        return back()->with('success', 'Quantité modifiée.');
    }

    // Supprimer un produit du panier
    public function supprimer(string $id)
    {
        $panier = session()->get('panier', []);

        unset($panier[$id]);

        session()->put('panier', $panier);

        return back()->with('success', 'Produit retiré du panier.');
    }

    private function varianteSelectionnee(Produit $produit, ?int $varianteId): ?ProduitVariante
    {
        if ($varianteId === null) {
            return null;
        }

        return $produit->variantesActives->firstWhere('id', $varianteId);
    }
}
