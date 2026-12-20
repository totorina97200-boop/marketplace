@php
    $variantesFormulaire = old('variantes');

    if ($variantesFormulaire === null) {
        $variantesFormulaire = isset($produit) && $produit
            ? $produit->variantes->map(fn ($variante) => $variante->only([
                'id',
                'nom',
                'sku',
                'prix',
                'stock',
                'actif',
            ]))->all()
            : [];
    }
@endphp

<fieldset style="margin:24px 0;padding:18px;border:1px solid #555;border-radius:10px;">
    <legend style="padding:0 8px;color:#bd984e;font-weight:bold;">Options et variantes</legend>
    <p class="aide">
        Sans variante, le produit conserve son prix et son stock habituels. Si tu ajoutes des variantes,
        chaque ligne possède son propre SKU, prix facultatif et stock. Le stock global est recalculé.
    </p>

    <div id="variantes-list" data-next-index="{{ count($variantesFormulaire) }}">
        @foreach($variantesFormulaire as $index => $variante)
            <div class="variante-row" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px;margin-top:14px;padding:12px;background:#151515;border:1px solid #444;border-radius:8px;">
                @if(data_get($variante, 'id'))
                    <input type="hidden" name="variantes[{{ $index }}][id]" value="{{ data_get($variante, 'id') }}">
                @endif
                <label style="color:#ddd;">
                    Option / combinaison *
                    <input name="variantes[{{ $index }}][nom]" value="{{ data_get($variante, 'nom') }}" required maxlength="255"
                           style="display:block;width:100%;margin-top:5px;padding:8px;background:#111;color:#fff;border:1px solid #555;">
                </label>
                <label style="color:#ddd;">
                    SKU (facultatif)
                    <input name="variantes[{{ $index }}][sku]" value="{{ data_get($variante, 'sku') }}" maxlength="100"
                           style="display:block;width:100%;margin-top:5px;padding:8px;background:#111;color:#fff;border:1px solid #555;">
                </label>
                <label style="color:#ddd;">
                    Prix (€), vide = prix produit
                    <input type="number" name="variantes[{{ $index }}][prix]" value="{{ data_get($variante, 'prix') }}" min="0.01" max="999999.99" step="0.01"
                           style="display:block;width:100%;margin-top:5px;padding:8px;background:#111;color:#fff;border:1px solid #555;">
                </label>
                <label style="color:#ddd;">
                    Stock *
                    <input type="number" name="variantes[{{ $index }}][stock]" value="{{ data_get($variante, 'stock', 0) }}" min="0" max="1000000" required
                           style="display:block;width:100%;margin-top:5px;padding:8px;background:#111;color:#fff;border:1px solid #555;">
                </label>
                <label style="display:flex;align-items:center;gap:8px;color:#ddd;">
                    <input type="hidden" name="variantes[{{ $index }}][actif]" value="0">
                    <input type="checkbox" name="variantes[{{ $index }}][actif]" value="1" @checked((bool) data_get($variante, 'actif', true))>
                    Variante active
                </label>
                <button type="button" data-remove-variante
                        style="align-self:end;padding:9px;background:#562828;color:#fff;border:0;border-radius:6px;">
                    Retirer cette variante
                </button>
            </div>
        @endforeach
    </div>

    <template id="variante-template">
        <div class="variante-row" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px;margin-top:14px;padding:12px;background:#151515;border:1px solid #444;border-radius:8px;">
            <label style="color:#ddd;">
                Option / combinaison *
                <input name="variantes[__INDEX__][nom]" required maxlength="255"
                       style="display:block;width:100%;margin-top:5px;padding:8px;background:#111;color:#fff;border:1px solid #555;">
            </label>
            <label style="color:#ddd;">
                SKU (facultatif)
                <input name="variantes[__INDEX__][sku]" maxlength="100"
                       style="display:block;width:100%;margin-top:5px;padding:8px;background:#111;color:#fff;border:1px solid #555;">
            </label>
            <label style="color:#ddd;">
                Prix (€), vide = prix produit
                <input type="number" name="variantes[__INDEX__][prix]" min="0.01" max="999999.99" step="0.01"
                       style="display:block;width:100%;margin-top:5px;padding:8px;background:#111;color:#fff;border:1px solid #555;">
            </label>
            <label style="color:#ddd;">
                Stock *
                <input type="number" name="variantes[__INDEX__][stock]" value="0" min="0" max="1000000" required
                       style="display:block;width:100%;margin-top:5px;padding:8px;background:#111;color:#fff;border:1px solid #555;">
            </label>
            <label style="display:flex;align-items:center;gap:8px;color:#ddd;">
                <input type="hidden" name="variantes[__INDEX__][actif]" value="0">
                <input type="checkbox" name="variantes[__INDEX__][actif]" value="1" checked>
                Variante active
            </label>
            <button type="button" data-remove-variante
                    style="align-self:end;padding:9px;background:#562828;color:#fff;border:0;border-radius:6px;">
                Retirer cette variante
            </button>
        </div>
    </template>

    <button id="ajouter-variante" type="button"
            style="margin-top:14px;padding:10px 14px;background:#bd984e;color:#111;border:0;border-radius:6px;font-weight:bold;">
        Ajouter une variante
    </button>
    @error('variantes')
        <p class="erreur">{{ $message }}</p>
    @enderror
</fieldset>

<script>
    (() => {
        const list = document.getElementById('variantes-list');
        const template = document.getElementById('variante-template');
        const addButton = document.getElementById('ajouter-variante');

        if (!list || !template || !addButton) {
            return;
        }

        let nextIndex = Number(list.dataset.nextIndex || 0);

        addButton.addEventListener('click', () => {
            const html = template.innerHTML.replaceAll('__INDEX__', String(nextIndex++));
            list.insertAdjacentHTML('beforeend', html);
        });

        list.addEventListener('click', (event) => {
            const removeButton = event.target.closest('[data-remove-variante]');

            if (removeButton) {
                removeButton.closest('.variante-row').remove();
            }
        });
    })();
</script>
