<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Boutique;
use App\Models\Categorie;
use App\Models\CjOfficialStoreClassificationEvent;
use App\Models\CjSupplierOrderApproval;
use App\Models\Produit;
use App\Models\StripePayoutClassificationEvent;
use App\Services\CjApiException;
use App\Services\CjdropshippingService;
use App\Services\CjProductCatalogService;
use App\Services\CjSupplierOrderApprovalService;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use JsonException;

class ProduitCjController extends Controller
{
    public function index(
        Request $request,
        CjdropshippingService $cjService
    ): View {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:200'],
            'catalog_page' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);
        $keyword = trim($validated['q'] ?? '');
        $resultatsRecherche = null;
        $erreurRecherche = null;

        if ($keyword !== '') {
            try {
                $resultatsRecherche = $cjService->searchProducts(
                    $keyword,
                    (int) ($validated['catalog_page'] ?? 1)
                );
            } catch (CjApiException|InvalidArgumentException) {
                $erreurRecherche = 'La recherche catalogue CJ est indisponible. Vérifiez la connexion API et réessayez.';
            }
        }

        $boutiqueOfficielle = Boutique::query()
            ->where('official_cj_key', Boutique::OFFICIAL_CJ_KEY)
            ->first();
        $boutiqueOfficiellePrete = $boutiqueOfficielle?->isOfficialCj() ?? false;
        $boutiquesCandidates = Boutique::query()
            ->whereNull('user_id')
            ->where('type_boutique', 'cj')
            ->where('stripe_payout_classification', 'official')
            ->whereNull('stripe_account_id')
            ->whereNull('official_cj_key')
            ->orderBy('nom')
            ->orderBy('id')
            ->get();
        $boutiquesAvecMarqueur = Boutique::query()
            ->whereNotNull('official_cj_key')
            ->with('officialCjClassificationEvents.actor')
            ->orderBy('id')
            ->get();
        $approbationsFournisseur = CjSupplierOrderApproval::query()
            ->with(['commande', 'ligneCommande', 'produit', 'boutique', 'reviewer', 'events'])
            ->latest('id')
            ->limit(100)
            ->get();
        $produits = Produit::cjPlatformProducts()
            ->with('boutique')
            ->with(['syncLogs' => fn ($query) => $query->latest()->limit(5)])
            ->orderBy('nom')
            ->orderBy('id')
            ->paginate(25);
        $baseProduits = Produit::cjPlatformProducts();
        $metrics = [
            'total' => (clone $baseProduits)->count(),
            'publies' => (clone $baseProduits)->where('actif', true)->count(),
            'brouillons' => (clone $baseProduits)->where('actif', false)->count(),
            'ruptureFournisseur' => (clone $baseProduits)->where('cj_stock', 0)->count(),
            'misEnAvant' => (clone $baseProduits)->where('mis_en_avant', true)->count(),
        ];

        return view('admin.produits-cj.index', [
            'produits' => $produits,
            'boutiqueOfficielle' => $boutiqueOfficielle,
            'boutiqueOfficiellePrete' => $boutiqueOfficiellePrete,
            'boutiquesCandidates' => $boutiquesCandidates,
            'boutiquesAvecMarqueur' => $boutiquesAvecMarqueur,
            'approbationsFournisseur' => $approbationsFournisseur,
            'metrics' => $metrics,
            'keyword' => $keyword,
            'resultatsRecherche' => $resultatsRecherche,
            'erreurRecherche' => $erreurRecherche,
        ]);
    }

    public function updatePrice(Request $request, Produit $produit): RedirectResponse
    {
        $produit = Produit::cjPlatformProducts()->findOrFail($produit->getKey());

        $donnees = $request->validate([
            'prix' => ['required', 'numeric', 'gt:0'],
        ]);
        if ((int) round((float) $donnees['prix'] * 100) < 1) {
            throw ValidationException::withMessages([
                'prix' => 'Le prix public doit être supérieur à zéro centime.',
            ]);
        }

        if (
            $produit->prix_promotionnel !== null &&
            (int) round((float) $produit->prix_promotionnel * 100) >= (int) round((float) $donnees['prix'] * 100)
        ) {
            throw ValidationException::withMessages([
                'prix' => 'Le prix normal doit rester supérieur au prix promotionnel configuré.',
            ]);
        }

        $produit->prix = number_format(round((float) $donnees['prix'], 2), 2, '.', '');
        $produit->save();

        return redirect()
            ->route('admin.produits-cj.index')
            ->with('success', 'Le prix de vente public a été enregistré.');
    }

    public function editProduct(Produit $produit): View
    {
        $produit = Produit::cjPlatformProducts()
            ->with(['boutique', 'categorie'])
            ->findOrFail($produit->getKey());
        $categories = Categorie::selectable()->orderBy('nom')->get();

        return view('admin.produits-cj.edit', compact('produit', 'categories'));
    }

    public function updateProduct(Request $request, Produit $produit): RedirectResponse
    {
        $produit = Produit::cjPlatformProducts()->findOrFail($produit->getKey());
        $donnees = $request->validate([
            'nom' => ['required', 'string', 'max:255'],
            'slug' => [
                'required',
                'string',
                'max:255',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('produits', 'slug')->ignore($produit->id),
            ],
            'description' => ['nullable', 'string', 'max:20000'],
            'description_courte' => ['nullable', 'string', 'max:500'],
            'prix' => ['required', 'numeric', 'gt:0'],
            'prix_promotionnel' => ['nullable', 'numeric', 'gt:0', 'lt:prix'],
            'categorie_id' => [
                'nullable',
                'integer',
                Rule::exists('categories', 'id')->where(fn ($query) => $query->where('active', true)),
            ],
            'sku_public' => ['nullable', 'string', 'max:100'],
            'variante_publique' => ['nullable', 'string', 'max:255'],
            'couleur_publique' => ['nullable', 'string', 'max:100'],
            'taille_publique' => ['nullable', 'string', 'max:100'],
            'stock' => ['required', 'integer', 'min:0', 'max:1000000'],
            'actif' => ['required', 'boolean'],
            'mis_en_avant' => ['required', 'boolean'],
            'seo_title' => ['nullable', 'string', 'max:255'],
            'seo_description' => ['nullable', 'string', 'max:320'],
            'images_publiques_text' => ['nullable', 'string', 'max:20000'],
            'specifications_json' => ['nullable', 'string', 'max:20000'],
            'gallery_uploads' => ['nullable', 'array', 'max:12'],
            'gallery_uploads.*' => ['image', 'mimes:jpeg,png,jpg,webp', 'max:5120'],
        ]);

        $images = $this->publicImages($donnees['images_publiques_text'] ?? '');
        $specifications = $this->specificationsFromJson($donnees['specifications_json'] ?? '');
        $uploads = $request->file('gallery_uploads', []);

        if (count($images) + count($uploads) > 12) {
            throw ValidationException::withMessages([
                'images_publiques_text' => 'La galerie ne peut pas contenir plus de 12 images.',
            ]);
        }

        foreach ($uploads as $upload) {
            $images[] = $upload->store('produits/cj', 'public');
        }

        $prix = number_format(round((float) $donnees['prix'], 2), 2, '.', '');
        $prixPromotionnel = isset($donnees['prix_promotionnel'])
            ? number_format(round((float) $donnees['prix_promotionnel'], 2), 2, '.', '')
            : null;

        if ((int) round((float) $prix * 100) < 1 || ($prixPromotionnel !== null && (int) round((float) $prixPromotionnel * 100) < 1)) {
            throw ValidationException::withMessages([
                'prix' => 'Le prix public et le prix promotionnel doivent être supérieurs à zéro centime.',
            ]);
        }

        DB::transaction(function () use ($produit, $donnees, $images, $specifications, $prix, $prixPromotionnel): void {
            $produit = Produit::cjPlatformProducts()
                ->lockForUpdate()
                ->findOrFail($produit->getKey());

            if ((bool) $donnees['actif'] && $produit->availableStock() < 1) {
                throw ValidationException::withMessages([
                    'actif' => 'Synchronisez un stock fournisseur positif avant de publier cette fiche.',
                ]);
            }

            $produit->forceFill([
                'nom' => trim($donnees['nom']),
                'slug' => $donnees['slug'],
                'description' => $donnees['description'] ?? null,
                'description_courte' => $this->nullableTrim($donnees['description_courte'] ?? null),
                'categorie_id' => $donnees['categorie_id'] ?? null,
                'prix' => $prix,
                'prix_promotionnel' => $prixPromotionnel,
                'stock' => (int) $donnees['stock'],
                'sku_public' => $this->nullableTrim($donnees['sku_public'] ?? null),
                'variante_publique' => $this->nullableTrim($donnees['variante_publique'] ?? null),
                'couleur_publique' => $this->nullableTrim($donnees['couleur_publique'] ?? null),
                'taille_publique' => $this->nullableTrim($donnees['taille_publique'] ?? null),
                'images_publiques' => $images,
                'image' => $images[0] ?? null,
                'specifications' => $specifications,
                'actif' => (bool) $donnees['actif'],
                'mis_en_avant' => (bool) $donnees['mis_en_avant'],
                'seo_title' => $this->nullableTrim($donnees['seo_title'] ?? null),
                'seo_description' => $this->nullableTrim($donnees['seo_description'] ?? null),
            ])->save();
        });

        return redirect()
            ->route('admin.produits-cj.index')
            ->with('success', 'La fiche commerciale CJ a été enregistrée. Les données fournisseur restent séparées.');
    }

    public function updatePublication(Request $request, Produit $produit): RedirectResponse
    {
        $produit = Produit::cjPlatformProducts()->findOrFail($produit->getKey());
        $donnees = $request->validate([
            'actif' => ['required', 'boolean'],
        ]);
        $actif = (bool) $donnees['actif'];

        DB::transaction(function () use ($produit, $actif): void {
            $produit = Produit::cjPlatformProducts()
                ->lockForUpdate()
                ->findOrFail($produit->getKey());

            if ($actif && $produit->availableStock() < 1) {
                throw ValidationException::withMessages([
                    'actif' => 'Synchronisez un stock fournisseur positif avant de publier cette fiche.',
                ]);
            }

            $produit->forceFill(['actif' => $actif])->save();
        });

        return redirect()
            ->route('admin.produits-cj.index')
            ->with('success', $actif
                ? 'Produit publié sur la boutique Le Grand Marché.'
                : 'Produit retiré de la boutique Le Grand Marché.');
    }

    public function createOfficialStore(Request $request): RedirectResponse
    {
        $donnees = $request->validate([
            'nom' => ['required', 'string', 'max:255'],
            'slug' => [
                'required',
                'string',
                'max:255',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('boutiques', 'slug'),
            ],
            'description' => ['nullable', 'string', 'max:5000'],
            'evidence' => ['required', 'string', 'min:20', 'max:5000'],
        ]);

        $admin = $request->user();
        $boutique = DB::transaction(function () use ($donnees, $admin): Boutique {
            if (Boutique::query()->whereNotNull('official_cj_key')->exists()) {
                throw ValidationException::withMessages([
                    'official_cj_key' => 'Une boutique CJ est déjà marquée ou porte un marqueur incohérent. Vérifiez-la avant d’en créer une autre.',
                ]);
            }

            $boutique = Boutique::query()->create([
                'user_id' => null,
                'nom' => trim($donnees['nom']),
                'slug' => $donnees['slug'],
                'description' => $donnees['description'] ?? null,
                'statut' => 'inactive',
                'type_boutique' => 'cj',
            ]);
            $boutique->forceFill([
                'official_cj_key' => Boutique::OFFICIAL_CJ_KEY,
                'stripe_payout_classification' => 'official',
                'stripe_payout_classification_evidence' => trim($donnees['evidence']),
                'stripe_payout_classified_by' => $admin->getAuthIdentifier(),
                'stripe_payout_classified_at' => now(),
            ])->save();

            StripePayoutClassificationEvent::query()->forceCreate([
                'boutique_id' => $boutique->id,
                'classification' => 'official',
                'evidence' => trim($donnees['evidence']),
                'actor_id' => $admin->getAuthIdentifier(),
                'actor_label' => $admin->name,
                'created_at' => now(),
            ]);
            CjOfficialStoreClassificationEvent::query()->create([
                'boutique_id' => $boutique->id,
                'action' => 'created',
                'evidence' => trim($donnees['evidence']),
                'actor_id' => $admin->getAuthIdentifier(),
                'actor_label' => $admin->name,
                'created_at' => now(),
            ]);

            return $boutique;
        });

        return redirect()
            ->route('admin.produits-cj.index')
            ->with('success', 'La boutique a été créée inactive et explicitement classée comme officielle CJ. Activez-la séparément après vérification.');
    }

    public function classifyOfficialStore(Request $request): RedirectResponse
    {
        $donnees = $request->validate([
            'boutique_id' => ['required', 'integer', 'exists:boutiques,id'],
            'evidence' => ['required', 'string', 'min:20', 'max:5000'],
        ]);
        $admin = $request->user();

        DB::transaction(function () use ($donnees, $admin): void {
            if (Boutique::query()->whereNotNull('official_cj_key')->exists()) {
                throw ValidationException::withMessages([
                    'boutique_id' => 'Une boutique CJ est déjà marquée ou porte un marqueur incohérent.',
                ]);
            }

            $boutique = Boutique::query()
                ->lockForUpdate()
                ->findOrFail($donnees['boutique_id']);

            if (
                $boutique->user_id !== null ||
                $boutique->type_boutique !== 'cj' ||
                $boutique->stripe_payout_classification !== 'official' ||
                $boutique->stripe_account_id !== null
            ) {
                throw ValidationException::withMessages([
                    'boutique_id' => 'Seule une boutique système CJ, déjà classée officiellement et sans compte Connect, peut recevoir ce marqueur.',
                ]);
            }

            $boutique->forceFill([
                'official_cj_key' => Boutique::OFFICIAL_CJ_KEY,
            ])->save();

            CjOfficialStoreClassificationEvent::query()->create([
                'boutique_id' => $boutique->id,
                'action' => 'designated',
                'evidence' => trim($donnees['evidence']),
                'actor_id' => $admin->getAuthIdentifier(),
                'actor_label' => $admin->name,
                'created_at' => now(),
            ]);
        });

        return redirect()
            ->route('admin.produits-cj.index')
            ->with('success', 'La boutique choisie est explicitement marquée comme boutique officielle CJ.');
    }

    public function removeOfficialStoreClassification(
        Request $request,
        Boutique $boutique
    ): RedirectResponse {
        $donnees = $request->validate([
            'evidence' => ['required', 'string', 'min:20', 'max:5000'],
        ]);
        $admin = $request->user();

        DB::transaction(function () use ($boutique, $donnees, $admin): void {
            $boutique = Boutique::query()->lockForUpdate()->findOrFail($boutique->getKey());

            if ($boutique->official_cj_key === null) {
                throw ValidationException::withMessages([
                    'boutique' => 'Cette boutique ne porte aucun marqueur CJ à retirer.',
                ]);
            }

            $boutique->forceFill(['official_cj_key' => null])->save();
            CjOfficialStoreClassificationEvent::query()->create([
                'boutique_id' => $boutique->id,
                'action' => 'removed',
                'evidence' => trim($donnees['evidence']),
                'actor_id' => $admin->getAuthIdentifier(),
                'actor_label' => $admin->name,
                'created_at' => now(),
            ]);
        });

        return redirect()
            ->route('admin.produits-cj.index')
            ->with('success', 'Le marqueur CJ officiel a été retiré; les produits associés ne sont plus éligibles à la vente ou à la synchronisation.');
    }

    public function updateOfficialStore(Request $request): RedirectResponse
    {
        $boutique = Boutique::officialCj()->firstOrFail();
        $donnees = $request->validate([
            'nom' => ['required', 'string', 'max:255'],
            'slug' => [
                'required',
                'string',
                'max:255',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('boutiques', 'slug')->ignore($boutique->id),
            ],
            'description' => ['nullable', 'string', 'max:5000'],
            'statut' => ['required', Rule::in(['active', 'inactive'])],
            'logo_upload' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
        ]);

        if ($request->hasFile('logo_upload')) {
            $donnees['logo'] = $request->file('logo_upload')->store('boutiques', 'public');
        }

        DB::transaction(function () use ($boutique, $donnees): void {
            $boutique->forceFill([
                'nom' => trim($donnees['nom']),
                'slug' => $donnees['slug'],
                'description' => $donnees['description'] ?? null,
                'statut' => $donnees['statut'],
                'logo' => $donnees['logo'] ?? $boutique->logo,
            ])->save();
        });

        return redirect()
            ->route('admin.produits-cj.index')
            ->with('success', 'La boutique officielle Le Grand Marché a été mise à jour.');
    }

    public function showCatalogProduct(
        string $productId,
        CjdropshippingService $cjService
    ): View|RedirectResponse {
        try {
            $details = $cjService->productDetails($productId);
        } catch (CjApiException|InvalidArgumentException) {
            return redirect()
                ->route('admin.produits-cj.index')
                ->with('error', 'Les détails du produit CJ sont indisponibles. Vérifiez la connexion API.');
        }

        $variantIds = array_column($details['variants'], 'id');
        $importedVariantIds = Produit::query()
            ->whereIn('cj_variant_id', $variantIds)
            ->pluck('cj_variant_id')
            ->all();

        return view('admin.produits-cj.catalogue-detail', [
            'details' => $details,
            'importedVariantIds' => $importedVariantIds,
        ]);
    }

    public function importVariant(
        Request $request,
        CjProductCatalogService $catalogue
    ): RedirectResponse {
        $donnees = $request->validate([
            'product_id' => ['required', 'string', 'max:200', 'regex:/^[A-Za-z0-9-]+$/'],
            'variant_id' => ['required', 'string', 'max:200', 'regex:/^[A-Za-z0-9-]+$/'],
            'prix' => ['required', 'numeric', 'gt:0'],
        ]);
        if ((int) round((float) $donnees['prix'] * 100) < 1) {
            throw ValidationException::withMessages([
                'prix' => 'Le prix public doit être supérieur à zéro centime.',
            ]);
        }

        try {
            $produit = $catalogue->importVariant(
                $donnees['product_id'],
                $donnees['variant_id'],
                $donnees['prix']
            );
        } catch (CjApiException) {
            return back()->withInput()->with(
                'error',
                'L’import CJ a échoué. Vérifiez l’état du produit, la variante et la connexion API.'
            );
        } catch (DomainException) {
            return back()->withInput()->with(
                'error',
                'Cette variante CJ est déjà associée à une autre fiche ou boutique.'
            );
        }

        return redirect()
            ->route('admin.produits-cj.index')
            ->with('success', $produit->wasRecentlyCreated
                ? 'La variante a été importée en brouillon. Son prix public reste celui saisi.'
                : 'Cette variante est déjà importée. Aucun prix ni stock manuel n’a été remplacé.');
    }

    public function synchroniseProduct(
        Produit $produit,
        CjProductCatalogService $catalogue
    ): RedirectResponse {
        $produit = Produit::cjCatalogManaged()->findOrFail($produit->getKey());

        try {
            $catalogue->synchroniseProduct($produit);
        } catch (CjApiException) {
            return back()->with(
                'error',
                'La synchronisation CJ a échoué. La fiche et son prix de vente public ont été conservés.'
            );
        }

        return back()->with(
            'success',
            'Le coût fournisseur et le stock CJ ont été synchronisés. Le prix de vente public n’a pas changé.'
        );
    }

    public function approveSupplierOrder(
        Request $request,
        CjSupplierOrderApproval $approval,
        CjSupplierOrderApprovalService $approvalService
    ): RedirectResponse {
        $donnees = $request->validate([
            'evidence' => ['required', 'string', 'min:20', 'max:5000'],
        ]);

        $approvalService->approveForManualOrder(
            (int) $approval->getKey(),
            $request->user(),
            $donnees['evidence']
        );

        return redirect()
            ->route('admin.produits-cj.index')
            ->with('success', 'Revue CJ approuvée. Aucun ordre fournisseur n’a été envoyé; la commande externe doit être effectuée manuellement.');
    }

    public function freightQuote(
        Request $request,
        string $productId,
        CjProductCatalogService $catalogue
    ): RedirectResponse {
        $donnees = $request->validate([
            'variant_id' => ['required', 'string', 'max:200', 'regex:/^[A-Za-z0-9-]+$/'],
            'start_country_code' => ['required', 'string', 'regex:/^[A-Za-z]{2}$/'],
            'end_country_code' => ['required', 'string', 'regex:/^[A-Za-z]{2}$/'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100'],
        ]);

        try {
            $devis = $catalogue->freightQuotesForVariant(
                $productId,
                $donnees['variant_id'],
                strtoupper($donnees['start_country_code']),
                strtoupper($donnees['end_country_code']),
                (int) $donnees['quantity']
            );
        } catch (CjApiException|InvalidArgumentException) {
            return back()->withInput()->with(
                'error',
                'Le calcul logistique CJ est indisponible pour ces paramètres.'
            );
        }

        return redirect()
            ->route('admin.produits-cj.catalogue.detail', $productId)
            ->with('freight_quote', [
                'variant_id' => $donnees['variant_id'],
                'quotes' => $devis,
            ]);
    }

    public function testConnection(CjdropshippingService $cjService): RedirectResponse
    {
        try {
            $cjService->testConnection();
        } catch (CjApiException) {
            return back()->with(
                'error',
                'Connexion CJ impossible. Vérifiez que l’API est activée et que sa clé est configurée.'
            );
        }

        return back()->with(
            'success',
            'Connexion à l’API officielle CJ réussie. Les jetons restent stockés côté serveur.'
        );
    }

    private static function enCentimes(float|int|string $montant): int
    {
        return (int) round((float) $montant * 100);
    }

    /**
     * @return list<string>
     */
    private function publicImages(string $lines): array
    {
        $images = array_values(array_unique(array_filter(array_map(
            'trim',
            preg_split('/\R/u', $lines) ?: []
        ))));

        if (count($images) > 12) {
            throw ValidationException::withMessages([
                'images_publiques_text' => 'La galerie ne peut pas contenir plus de 12 images.',
            ]);
        }

        foreach ($images as $image) {
            if ($this->isTrustedImageReference($image)) {
                continue;
            }

            throw ValidationException::withMessages([
                'images_publiques_text' => 'Chaque image doit être une URL HTTPS CJ autorisée ou un chemin de stockage produits valide.',
            ]);
        }

        return $images;
    }

    private function isTrustedImageReference(string $image): bool
    {
        if (
            preg_match('/^produits\/[A-Za-z0-9._\/-]+$/D', $image) === 1 &&
            ! str_contains($image, '..')
        ) {
            return true;
        }

        $parts = parse_url($image);
        $host = is_array($parts) ? strtolower($parts['host'] ?? '') : '';
        $allowedHosts = array_map('strtolower', config('services.cj.image_hosts', []));

        return filter_var($image, FILTER_VALIDATE_URL) !== false
            && is_array($parts)
            && strtolower($parts['scheme'] ?? '') === 'https'
            && ! isset($parts['user'])
            && ! isset($parts['pass'])
            && in_array($host, $allowedHosts, true);
    }

    /**
     * @return array<string, string>
     */
    private function specificationsFromJson(string $json): array
    {
        if (trim($json) === '') {
            return [];
        }

        try {
            $specifications = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw ValidationException::withMessages([
                'specifications_json' => 'Les spécifications doivent être un objet JSON valide.',
            ]);
        }

        if (! is_array($specifications) || (array_is_list($specifications) && $specifications !== [])) {
            throw ValidationException::withMessages([
                'specifications_json' => 'Les spécifications doivent être un objet JSON (libellé : valeur).',
            ]);
        }

        if (count($specifications) > 30) {
            throw ValidationException::withMessages([
                'specifications_json' => 'Une fiche peut contenir au maximum 30 spécifications.',
            ]);
        }

        foreach ($specifications as $label => $value) {
            if (
                ! is_string($label) ||
                trim($label) === '' ||
                mb_strlen($label) > 100 ||
                (! is_string($value) && ! is_numeric($value) && ! is_bool($value)) ||
                mb_strlen((string) $value) > 1000
            ) {
                throw ValidationException::withMessages([
                    'specifications_json' => 'Chaque spécification doit avoir un libellé et une valeur de taille valide.',
                ]);
            }
        }

        return array_map(static fn ($value): string => (string) $value, $specifications);
    }

    private function nullableTrim(?string $value): ?string
    {
        $value = trim($value ?? '');

        return $value === '' ? null : $value;
    }
}
