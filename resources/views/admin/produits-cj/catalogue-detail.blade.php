<x-app-layout>
    <x-slot name="header">
        <div>
            <p style="font-size:11px;letter-spacing:2px;color:#9b713f;font-weight:bold;">{{ config('app.name') }} · CJdropshipping</p>
            <h2 style="font-size:22px;font-weight:bold;">Détails du produit fournisseur</h2>
        </div>
    </x-slot>

    <div style="max-width:1200px;margin:30px auto;padding:0 18px 50px;">
        <a href="{{ route('admin.produits-cj.index') }}" style="display:inline-block;margin-bottom:18px;color:#f0c77b;">
            Retour au catalogue CJ
        </a>

        @if(session('error'))
            <div role="alert" style="padding:14px 18px;margin-bottom:18px;background:#452421;border:1px solid #79423d;border-radius:8px;color:#ff9a91;">
                {{ session('error') }}
            </div>
        @endif

        <section style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:22px;margin-bottom:24px;padding:22px;border:1px solid #333;border-radius:12px;background:#1c1c1c;">
            @if($details['images'])
                <div style="display:flex;gap:10px;overflow-x:auto;">
                    @foreach($details['images'] as $image)
                        <img src="{{ $image }}" alt="" style="width:160px;height:160px;flex:0 0 auto;object-fit:contain;background:#fff;border-radius:8px;">
                    @endforeach
                </div>
            @endif
            <div>
                <h3 style="font-size:20px;font-weight:bold;">{{ $details['name'] ?: 'Produit CJ sans nom' }}</h3>
                <p style="margin-top:7px;color:#afafaf;">SKU fournisseur : {{ $details['sku'] ?: '—' }}</p>
                <p style="color:#afafaf;">Identifiant CJ : {{ $details['id'] }}</p>
                <p style="margin-top:10px;">État catalogue : {{ $details['sale_status'] === '3' ? 'en vente chez CJ' : 'non disponible à l’import' }}</p>
                @if($details['delivery_cycle'])
                    <p style="margin-top:6px;color:#afafaf;">Cycle fournisseur indiqué par CJ : {{ $details['delivery_cycle'] }}</p>
                @endif
                @if($details['free_shipping'])
                    <p style="margin-top:6px;color:#afafaf;">CJ signale une option de livraison gratuite.</p>
                @endif
                @if($details['exclude_countries'])
                    <p style="margin-top:6px;color:#afafaf;">Pays exclus selon CJ : {{ implode(', ', $details['exclude_countries']) }}</p>
                @endif
                @if($details['description'])
                    <p style="margin-top:14px;white-space:pre-line;">{{ $details['description'] }}</p>
                @endif
            </div>
        </section>

        <h3 style="font-size:19px;font-weight:bold;margin-bottom:12px;">Variantes, prix fournisseur et disponibilité</h3>

        @forelse($details['variants'] as $variant)
            @php($alreadyImported = in_array($variant['id'], $importedVariantIds, true))
            @php($originCountries = collect($variant['inventories'])->pluck('country_code')->unique()->values())

            <section style="margin-bottom:18px;padding:20px;border:1px solid #333;border-radius:12px;background:#1c1c1c;">
                <div style="display:flex;align-items:flex-start;gap:18px;flex-wrap:wrap;">
                    @if($variant['image'])
                        <img src="{{ $variant['image'] }}" alt="" style="width:110px;height:110px;object-fit:contain;background:#fff;border-radius:8px;">
                    @endif
                    <div style="flex:1;min-width:220px;">
                        <h4 style="font-size:17px;font-weight:bold;">{{ $variant['name'] ?: $variant['variant_key'] ?: 'Variante' }}</h4>
                        <p style="color:#afafaf;">SKU : {{ $variant['sku'] ?: '—' }} · ID variante : {{ $variant['id'] }}</p>
                        <p style="margin-top:6px;">Prix fournisseur CJ : {{ $variant['supplier_price_usd'] ?? 'indisponible' }} USD</p>
                        <p>Stock CJ réel : {{ $variant['stock'] }} unité(s)</p>
                        @if($variant['inventories'])
                            <ul style="display:grid;gap:4px;margin-top:8px;color:#afafaf;">
                                @foreach($variant['inventories'] as $inventory)
                                    <li>{{ $inventory['country_code'] }} : {{ $inventory['stock'] }} ·
                                        {{ $inventory['verified'] === 1 ? 'entrepôt vérifié' : 'inventaire non vérifié' }}</li>
                                @endforeach
                            </ul>
                        @else
                            <p style="color:#afafaf;">Aucun stock CJ déclaré pour cette variante.</p>
                        @endif
                    </div>
                </div>

                @if($alreadyImported)
                    <p style="margin-top:14px;color:#8fd5a4;">Cette variante est déjà importée. Une nouvelle demande ne modifiera pas son prix de vente.</p>
                @elseif($details['sale_status'] === '3' && $variant['supplier_price_usd'] !== null)
                    <form method="POST" action="{{ route('admin.produits-cj.catalogue.importer') }}" style="display:flex;gap:10px;align-items:end;flex-wrap:wrap;margin-top:16px;">
                        @csrf
                        <input type="hidden" name="product_id" value="{{ $details['id'] }}">
                        <input type="hidden" name="variant_id" value="{{ $variant['id'] }}">
                        <label style="display:grid;gap:6px;">
                            <span>Prix de vente public (EUR)</span>
                            <input name="prix" type="number" min="0.01" step="0.01" required
                                   value="{{ old('variant_id') === $variant['id'] ? old('prix') : '' }}"
                                   style="max-width:220px;padding:10px;border:1px solid #444;border-radius:6px;background:#111;color:#fff;">
                        </label>
                        <button type="submit" class="bouton-enregistrer" style="padding:11px 16px;border:0;border-radius:6px;font-weight:bold;">
                            Importer en brouillon
                        </button>
                    </form>
                    @if(old('variant_id') === $variant['id'])
                        @error('prix')
                            <p role="alert" style="margin-top:7px;color:#ff9a91;">{{ $message }}</p>
                        @enderror
                    @endif
                @endif

                @if($originCountries->isNotEmpty())
                    <form method="POST" action="{{ route('admin.produits-cj.catalogue.fret', $details['id']) }}"
                          style="display:flex;gap:10px;align-items:end;flex-wrap:wrap;margin-top:18px;padding-top:16px;border-top:1px solid #333;">
                        @csrf
                        <input type="hidden" name="variant_id" value="{{ $variant['id'] }}">
                        <label style="display:grid;gap:6px;">
                            <span>Pays d’origine CJ</span>
                            <select name="start_country_code" required style="padding:10px;border:1px solid #444;border-radius:6px;background:#111;color:#fff;">
                                @foreach($originCountries as $countryCode)
                                    <option value="{{ $countryCode }}">{{ $countryCode }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label style="display:grid;gap:6px;">
                            <span>Destination</span>
                            <input name="end_country_code" value="{{ old('variant_id') === $variant['id'] ? old('end_country_code', 'FR') : 'FR' }}"
                                   pattern="[A-Za-z]{2}" maxlength="2" required
                                   style="width:100px;padding:10px;border:1px solid #444;border-radius:6px;background:#111;color:#fff;">
                        </label>
                        <label style="display:grid;gap:6px;">
                            <span>Quantité</span>
                            <input name="quantity" type="number" min="1" max="100" value="{{ old('variant_id') === $variant['id'] ? old('quantity', 1) : 1 }}" required
                                   style="width:100px;padding:10px;border:1px solid #444;border-radius:6px;background:#111;color:#fff;">
                        </label>
                        <button type="submit" style="padding:11px 14px;border:1px solid #8b6a3d;border-radius:6px;background:transparent;color:#f0c77b;">
                            Estimer le transport CJ
                        </button>
                    </form>

                    @if(session('freight_quote.variant_id') === $variant['id'])
                        <div role="status" style="margin-top:14px;padding:12px;background:#151515;border-radius:8px;">
                            <strong>Estimation CJ indicative (USD), sans effet sur la livraison marketplace</strong>
                            @forelse(session('freight_quote.quotes', []) as $quote)
                                <p>{{ $quote['name'] ?: 'Transporteur CJ' }} · {{ $quote['price_usd'] }} USD · {{ $quote['delivery_time'] ?: 'délai non communiqué' }}</p>
                            @empty
                                <p>Aucune option de transport renvoyée par CJ.</p>
                            @endforelse
                        </div>
                    @endif
                @endif
            </section>
        @empty
            <p style="padding:18px;border:1px solid #333;border-radius:10px;background:#1c1c1c;">CJ n’a renvoyé aucune variante.</p>
        @endforelse
    </div>
</x-app-layout>
