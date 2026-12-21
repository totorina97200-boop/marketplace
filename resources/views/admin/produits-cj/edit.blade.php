<x-app-layout>
    <x-slot name="header">
        <div>
            <p style="font-size:11px;letter-spacing:2px;color:#9b713f;font-weight:bold;">{{ config('app.name') }} · Catalogue CJ</p>
            <h2 style="font-size:22px;font-weight:bold;">Modifier la fiche produit</h2>
        </div>
    </x-slot>

    @php
        $galleryImages = $produit->images_publiques ?: ($produit->image ? [$produit->image] : []);
        $galleryText = old('images_publiques_text', implode("\n", $galleryImages));
        $specificationsJson = old('specifications_json', json_encode(
            $produit->specifications ?? [],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        ));
    @endphp

    <div style="max-width:1100px;margin:30px auto;padding:0 18px 50px;">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:18px;">
            <a href="{{ route('admin.produits-cj.index') }}" style="color:#f0c77b;">← Retour à la boutique CJ</a>
            @if($produit->isPubliclyAvailable())
                <a href="{{ route('produits.show', $produit->slug) }}" target="_blank" rel="noopener" style="color:#f0c77b;">
                    Voir la fiche publique
                </a>
            @endif
        </div>

        @if($errors->any())
            <div role="alert" style="padding:14px 18px;margin-bottom:18px;background:#452421;border:1px solid #79423d;border-radius:8px;color:#ff9a91;">
                @foreach($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <section style="padding:18px 20px;margin-bottom:20px;border:1px solid #6f5930;border-radius:10px;background:#1c1c1c;">
            <h3 style="font-size:18px;font-weight:bold;">Données fournisseur CJ (lecture seule)</h3>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:12px;margin-top:12px;color:#ccc;">
                <p>Identifiant produit CJ : {{ $produit->cj_product_id }}</p>
                <p>Identifiant variante CJ : {{ $produit->cj_variant_id }}</p>
                <p>SKU fournisseur : {{ $produit->cj_variant_sku ?: '—' }}</p>
                <p>Dernier coût CJ : {{ $produit->cj_supplier_price_usd ?? '—' }} USD</p>
                <p>Stock fournisseur CJ : {{ $produit->cj_stock === null ? 'Non synchronisé' : $produit->cj_stock }}</p>
                <p>Dernière synchro : {{ $produit->cj_supplier_price_synced_at?->format('d/m/Y H:i') ?? 'Jamais' }}</p>
            </div>
            <p style="margin-top:10px;color:#aaa;">La synchronisation met à jour uniquement les données fournisseur. Les champs commerciaux ci-dessous restent sous votre contrôle.</p>
        </section>

        <form method="POST" action="{{ route('admin.produits-cj.produits.update', $produit) }}" enctype="multipart/form-data"
              style="display:grid;gap:20px;">
            @csrf
            @method('PATCH')

            <section style="display:grid;gap:14px;padding:20px;border:1px solid #333;border-radius:10px;background:#1c1c1c;">
                <h3 style="font-size:18px;font-weight:bold;color:#f0c77b;">Informations commerciales</h3>
                <label style="display:grid;gap:6px;">
                    <span>Titre public *</span>
                    <input name="nom" maxlength="255" required value="{{ old('nom', $produit->nom) }}"
                           style="padding:10px;border:1px solid #444;border-radius:6px;background:#111;color:#fff;">
                </label>
                <label style="display:grid;gap:6px;">
                    <span>Slug public *</span>
                    <input name="slug" maxlength="255" pattern="[a-z0-9]+(?:-[a-z0-9]+)*" required value="{{ old('slug', $produit->slug) }}"
                           style="padding:10px;border:1px solid #444;border-radius:6px;background:#111;color:#fff;">
                    <small style="color:#aaa;">Le lien public utilisera ce slug; les anciens liens par identifiant restent valides.</small>
                </label>
                <label style="display:grid;gap:6px;">
                    <span>Résumé public (description courte)</span>
                    <textarea name="description_courte" rows="3" maxlength="500"
                              style="padding:10px;border:1px solid #444;border-radius:6px;background:#111;color:#fff;">{{ old('description_courte', $produit->description_courte) }}</textarea>
                </label>
                <label style="display:grid;gap:6px;">
                    <span>Description publique</span>
                    <textarea name="description" rows="6" maxlength="20000"
                              style="padding:10px;border:1px solid #444;border-radius:6px;background:#111;color:#fff;">{{ old('description', $produit->description) }}</textarea>
                </label>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px;">
                    <label style="display:grid;gap:6px;">
                        <span>Prix normal (€) *</span>
                        <input name="prix" type="number" min="0.01" step="0.01" inputmode="decimal" required value="{{ old('prix', $produit->prix) }}"
                               style="padding:10px;border:1px solid #444;border-radius:6px;background:#111;color:#fff;">
                    </label>
                    <label style="display:grid;gap:6px;">
                        <span>Prix promotionnel (€)</span>
                        <input name="prix_promotionnel" type="number" min="0.01" step="0.01" inputmode="decimal"
                               value="{{ old('prix_promotionnel', $produit->prix_promotionnel) }}"
                               style="padding:10px;border:1px solid #444;border-radius:6px;background:#111;color:#fff;">
                        <small style="color:#aaa;">Laissez vide pour désactiver la promotion; le prix promo doit être inférieur au prix normal.</small>
                    </label>
                    <label style="display:grid;gap:6px;">
                        <span>SKU public</span>
                        <input name="sku_public" maxlength="100" value="{{ old('sku_public', $produit->sku_public) }}"
                               style="padding:10px;border:1px solid #444;border-radius:6px;background:#111;color:#fff;">
                    </label>
                    <label style="display:grid;gap:6px;">
                        <span>Variante affichée</span>
                        <input name="variante_publique" maxlength="255" value="{{ old('variante_publique', $produit->variante_publique) }}"
                               style="padding:10px;border:1px solid #444;border-radius:6px;background:#111;color:#fff;">
                    </label>
                    <label style="display:grid;gap:6px;">
                        <span>Couleur publique</span>
                        <input name="couleur_publique" maxlength="100" value="{{ old('couleur_publique', $produit->couleur_publique) }}"
                               style="padding:10px;border:1px solid #444;border-radius:6px;background:#111;color:#fff;">
                    </label>
                    <label style="display:grid;gap:6px;">
                        <span>Taille publique</span>
                        <input name="taille_publique" maxlength="100" value="{{ old('taille_publique', $produit->taille_publique) }}"
                               style="padding:10px;border:1px solid #444;border-radius:6px;background:#111;color:#fff;">
                    </label>
                    <label style="display:grid;gap:6px;">
                        <span>Stock commercial manuel *</span>
                        <input name="stock" type="number" min="0" max="1000000" step="1" required value="{{ old('stock', $produit->stock) }}"
                               style="padding:10px;border:1px solid #444;border-radius:6px;background:#111;color:#fff;">
                    </label>
                    <label style="display:grid;gap:6px;">
                        <span>Catégorie</span>
                        <select name="categorie_id" style="padding:10px;border:1px solid #444;border-radius:6px;background:#111;color:#fff;">
                            <option value="">Sans catégorie</option>
                            @foreach($categories as $categorie)
                                <option value="{{ $categorie->id }}" @selected((string) old('categorie_id', $produit->categorie_id) === (string) $categorie->id)>
                                    {{ $categorie->parent?->nom ? $categorie->parent->nom.' › ' : '' }}{{ $categorie->nom }}
                                </option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <div style="display:flex;gap:20px;flex-wrap:wrap;">
                    <label style="display:flex;align-items:center;gap:8px;">
                        <input type="hidden" name="actif" value="0">
                        <input type="checkbox" name="actif" value="1" @checked((bool) old('actif', $produit->actif))>
                        <span>Publié sur la boutique publique</span>
                    </label>
                    <label style="display:flex;align-items:center;gap:8px;">
                        <input type="hidden" name="mis_en_avant" value="0">
                        <input type="checkbox" name="mis_en_avant" value="1" @checked((bool) old('mis_en_avant', $produit->mis_en_avant))>
                        <span>Mettre en avant</span>
                    </label>
                </div>
            </section>

            <section style="display:grid;gap:12px;padding:20px;border:1px solid #333;border-radius:10px;background:#1c1c1c;">
                <h3 style="font-size:18px;font-weight:bold;color:#f0c77b;">Images publiques et ordre d’affichage</h3>
                <p style="color:#aaa;">Une image par ligne. Les URL doivent utiliser un CDN CJ autorisé; les chemins stockés sous produits/ sont acceptés. La première image devient l’image principale.</p>
                @if($produit->images_publiques_urls)
                    <div style="display:flex;gap:8px;flex-wrap:wrap;">
                        @foreach($produit->images_publiques_urls as $imageUrl)
                            <img src="{{ $imageUrl }}" alt="" style="width:76px;height:76px;object-fit:contain;background:#fff;border-radius:6px;">
                        @endforeach
                    </div>
                @endif
                <label style="display:grid;gap:6px;">
                    <span>Galerie, dans l’ordre souhaité</span>
                    <textarea name="images_publiques_text" rows="6" maxlength="20000"
                              style="padding:10px;border:1px solid #444;border-radius:6px;background:#111;color:#fff;">{{ $galleryText }}</textarea>
                </label>
                <label style="display:grid;gap:6px;">
                    <span>Ajouter des images (JPEG, PNG ou WebP, max. 5 Mo chacune, 12 images au total)</span>
                    <input type="file" name="gallery_uploads[]" multiple accept="image/jpeg,image/png,image/webp">
                </label>
            </section>

            <section style="display:grid;gap:12px;padding:20px;border:1px solid #333;border-radius:10px;background:#1c1c1c;">
                <h3 style="font-size:18px;font-weight:bold;color:#f0c77b;">Spécifications publiques</h3>
                <p style="color:#aaa;">Saisissez un objet JSON avec les libellés comme clés, par exemple : {"Matière":"Coton","Taille":"Unique"}.</p>
                <label style="display:grid;gap:6px;">
                    <span>Spécifications (JSON, 30 entrées maximum)</span>
                    <textarea name="specifications_json" rows="8" maxlength="20000"
                              style="padding:10px;border:1px solid #444;border-radius:6px;background:#111;color:#fff;">{{ $specificationsJson }}</textarea>
                </label>
            </section>

            <section style="display:grid;gap:12px;padding:20px;border:1px solid #333;border-radius:10px;background:#1c1c1c;">
                <h3 style="font-size:18px;font-weight:bold;color:#f0c77b;">Référencement</h3>
                <label style="display:grid;gap:6px;">
                    <span>Titre SEO</span>
                    <input name="seo_title" maxlength="255" value="{{ old('seo_title', $produit->seo_title) }}"
                           style="padding:10px;border:1px solid #444;border-radius:6px;background:#111;color:#fff;">
                </label>
                <label style="display:grid;gap:6px;">
                    <span>Description SEO (320 caractères maximum)</span>
                    <textarea name="seo_description" rows="3" maxlength="320"
                              style="padding:10px;border:1px solid #444;border-radius:6px;background:#111;color:#fff;">{{ old('seo_description', $produit->seo_description) }}</textarea>
                </label>
            </section>

            <div style="display:flex;gap:12px;flex-wrap:wrap;">
                <button type="submit" class="bouton-enregistrer" style="padding:12px 18px;border:0;border-radius:6px;font-weight:bold;">
                    Enregistrer la fiche complète
                </button>
                <a href="{{ route('admin.produits-cj.index') }}" style="padding:12px 18px;border:1px solid #555;border-radius:6px;color:#ddd;">
                    Annuler
                </a>
            </div>
        </form>
    </div>
</x-app-layout>
