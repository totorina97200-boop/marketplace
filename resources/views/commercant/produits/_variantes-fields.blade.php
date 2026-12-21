@php
    $variantesFormulaire = old('variantes');

    if ($variantesFormulaire === null) {
        $variantesFormulaire = isset($produit) && $produit
            ? $produit->variantes->map(fn ($variante) => $variante->only([
                'id',
                'nom',
                'sku',
                'prix',
                'prix_promotionnel',
                'options',
                'supplier_variant_id',
                'supplier_cost',
                'supplier_cost_currency',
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

    <label style="display:grid;gap:8px;color:#ddd;margin-top:14px;">
        Groupes d’options (JSON facultatif)
        <textarea name="option_groups" rows="3" maxlength="10000"
                  id="groupes-options"
                  placeholder='{"Taille":["36","37"],"Couleur":["Noir","Doré"]}'
                  style="display:block;width:100%;padding:8px;background:#111;color:#fff;border:1px solid #555;">{{ is_string(old('option_groups')) ? old('option_groups') : json_encode($produit->option_groups ?? null, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</textarea>
    </label>
    <p style="color:#aaa;margin-top:6px;">
        Exemples : bagues (taille), vêtements (taille/couleur), chaussures (pointure/couleur),
        téléphones (capacité/couleur) ou toute option libre.
    </p>
    <label style="display:flex;align-items:center;gap:8px;color:#ddd;margin-top:12px;">
        <input type="hidden" name="personnalisation_active" value="0">
        <input type="checkbox" name="personnalisation_active" value="1"
               @checked(old('personnalisation_active', $produit->personnalisation_active ?? false))>
        Autoriser une personnalisation texte/instructions
    </label>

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
                    SKU unique (généré automatiquement si vide)
                    <input name="variantes[{{ $index }}][sku]" value="{{ data_get($variante, 'sku') }}" maxlength="100"
                           style="display:block;width:100%;margin-top:5px;padding:8px;background:#111;color:#fff;border:1px solid #555;">
                </label>
                <label style="color:#ddd;">
                    Prix (€), vide = prix produit
                    <input type="number" name="variantes[{{ $index }}][prix]" value="{{ data_get($variante, 'prix') }}" min="0.01" max="999999.99" step="0.01"
                           style="display:block;width:100%;margin-top:5px;padding:8px;background:#111;color:#fff;border:1px solid #555;">
                </label>
                <label style="color:#ddd;">
                    Prix promotionnel (€)
                    <input type="number" name="variantes[{{ $index }}][prix_promotionnel]" value="{{ data_get($variante, 'prix_promotionnel') }}" min="0.01" max="999999.99" step="0.01"
                           style="display:block;width:100%;margin-top:5px;padding:8px;background:#111;color:#fff;border:1px solid #555;">
                </label>
                <label style="color:#ddd;">
                    Options JSON
                    <textarea name="variantes[{{ $index }}][options]" rows="2" maxlength="10000"
                              placeholder='{"taille":"M","couleur":"Noir"}'
                              style="display:block;width:100%;margin-top:5px;padding:8px;background:#111;color:#fff;border:1px solid #555;">{{ is_string(data_get($variante, 'options')) ? data_get($variante, 'options') : json_encode(data_get($variante, 'options'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</textarea>
                </label>
                <label style="color:#ddd;">
                    Identifiant variante fournisseur
                    <input name="variantes[{{ $index }}][supplier_variant_id]" value="{{ data_get($variante, 'supplier_variant_id') }}" maxlength="191"
                           style="display:block;width:100%;margin-top:5px;padding:8px;background:#111;color:#fff;border:1px solid #555;">
                </label>
                <label style="color:#ddd;">
                    Coût fournisseur (sans conversion)
                    <input type="number" name="variantes[{{ $index }}][supplier_cost]" value="{{ data_get($variante, 'supplier_cost') }}" min="0" max="999999.99" step="0.01"
                           style="display:block;width:100%;margin-top:5px;padding:8px;background:#111;color:#fff;border:1px solid #555;">
                </label>
                <label style="color:#ddd;">
                    Code devise (3 lettres, ex. EUR ou USD)
                    <input type="text" name="variantes[{{ $index }}][supplier_cost_currency]" value="{{ data_get($variante, 'supplier_cost_currency') }}" maxlength="3" pattern="[A-Za-z]{3}" autocapitalize="characters" autocomplete="off"
                           style="display:block;width:100%;margin-top:5px;padding:8px;background:#111;color:#fff;border:1px solid #555;">
                </label>
                @if(data_get($variante, 'supplier_cost') !== null && ! data_get($variante, 'supplier_cost_currency'))
                    <p style="color:#f0c674;">Coût historique : devise à confirmer. Aucune conversion n’a été appliquée.</p>
                @endif
                @error("variantes.$index.supplier_cost_currency")
                    <p class="erreur">{{ $message }}</p>
                @enderror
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
                SKU unique (généré automatiquement si vide)
                <input name="variantes[__INDEX__][sku]" maxlength="100"
                       style="display:block;width:100%;margin-top:5px;padding:8px;background:#111;color:#fff;border:1px solid #555;">
            </label>
            <label style="color:#ddd;">
                Prix (€), vide = prix produit
                <input type="number" name="variantes[__INDEX__][prix]" min="0.01" max="999999.99" step="0.01"
                       style="display:block;width:100%;margin-top:5px;padding:8px;background:#111;color:#fff;border:1px solid #555;">
            </label>
            <label style="color:#ddd;">
                Prix promotionnel (€)
                <input type="number" name="variantes[__INDEX__][prix_promotionnel]" min="0.01" max="999999.99" step="0.01"
                       style="display:block;width:100%;margin-top:5px;padding:8px;background:#111;color:#fff;border:1px solid #555;">
            </label>
            <label style="color:#ddd;">
                Options JSON
                <textarea name="variantes[__INDEX__][options]" rows="2" maxlength="10000"
                          placeholder='{"taille":"M","couleur":"Noir"}'
                          style="display:block;width:100%;margin-top:5px;padding:8px;background:#111;color:#fff;border:1px solid #555;"></textarea>
            </label>
            <label style="color:#ddd;">
                Identifiant variante fournisseur
                <input name="variantes[__INDEX__][supplier_variant_id]" maxlength="191"
                       style="display:block;width:100%;margin-top:5px;padding:8px;background:#111;color:#fff;border:1px solid #555;">
            </label>
            <label style="color:#ddd;">
                Coût fournisseur (sans conversion)
                <input type="number" name="variantes[__INDEX__][supplier_cost]" min="0" max="999999.99" step="0.01"
                       style="display:block;width:100%;margin-top:5px;padding:8px;background:#111;color:#fff;border:1px solid #555;">
            </label>
            <label style="color:#ddd;">
                Code devise (3 lettres, ex. EUR ou USD)
                <input type="text" name="variantes[__INDEX__][supplier_cost_currency]" maxlength="3" pattern="[A-Za-z]{3}" autocapitalize="characters" autocomplete="off"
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
    <button id="generer-variantes" type="button"
            style="margin-top:14px;padding:10px 14px;background:#343434;color:#fff;border:1px solid #777;border-radius:6px;font-weight:bold;">
        Générer les combinaisons
    </button>
    <p id="generation-variantes-message" role="status" style="margin-top:8px;color:#aaa;"></p>
    @error('variantes')
        <p class="erreur">{{ $message }}</p>
    @enderror
</fieldset>

<script>
    (() => {
        const list = document.getElementById('variantes-list');
        const template = document.getElementById('variante-template');
        const addButton = document.getElementById('ajouter-variante');
        const generateButton = document.getElementById('generer-variantes');
        const optionGroupsField = document.getElementById('groupes-options');
        const message = document.getElementById('generation-variantes-message');

        if (!list || !template || !addButton || !generateButton || !optionGroupsField || !message) {
            return;
        }

        let nextIndex = Number(list.dataset.nextIndex || 0);

        const normalizedOptions = (options) => JSON.stringify(
            Object.fromEntries(Object.entries(options).sort(([first], [second]) => first.localeCompare(second)))
        );

        const createVariantRow = (index, options) => {
            const rowTemplate = document.createElement('template');
            rowTemplate.innerHTML = template.innerHTML.replaceAll('__INDEX__', String(index));
            const row = rowTemplate.content.firstElementChild;
            const optionValues = Object.values(options);

            row.querySelector('[name$="[nom]"]').value = optionValues.join(' — ');
            row.querySelector('[name$="[options]"]').value = JSON.stringify(options);

            return row;
        };

        addButton.addEventListener('click', () => {
            const html = template.innerHTML.replaceAll('__INDEX__', String(nextIndex++));
            list.insertAdjacentHTML('beforeend', html);
        });

        generateButton.addEventListener('click', () => {
            message.textContent = '';

            try {
                const groups = JSON.parse(optionGroupsField.value);

                if (!groups || Array.isArray(groups) || typeof groups !== 'object') {
                    throw new Error('Les groupes doivent être un objet JSON.');
                }

                const entries = Object.entries(groups);
                if (entries.length === 0 || entries.some(([name, values]) =>
                    !name.trim()
                    || !Array.isArray(values)
                    || values.length === 0
                    || values.some((value) => !['string', 'number'].includes(typeof value) || String(value).trim() === '')
                )) {
                    throw new Error('Chaque groupe doit contenir au moins une valeur non vide.');
                }

                let combinations = [{}];
                for (const [name, values] of entries) {
                    if (combinations.length * values.length > 200) {
                        throw new Error('Limite de 200 combinaisons par génération.');
                    }

                    combinations = combinations.flatMap((combination) =>
                        values.map((value) => ({ ...combination, [name]: String(value) }))
                    );
                }

                const existingRows = Array.from(list.querySelectorAll('.variante-row'));
                const existingByOptions = new Map();
                for (const row of existingRows) {
                    try {
                        const options = JSON.parse(row.querySelector('[name$="[options]"]').value || '{}');
                        existingByOptions.set(normalizedOptions(options), row);
                    } catch {
                        continue;
                    }
                }

                const generatedRows = combinations.map((options) =>
                    existingByOptions.get(normalizedOptions(options)) || createVariantRow(nextIndex++, options)
                );
                const unmatchedRows = existingRows.filter((row) => !generatedRows.includes(row));

                if (unmatchedRows.length > 0 && !window.confirm(
                    'Les variantes dont la combinaison n’existe plus seront désactivées. Continuer ?'
                )) {
                    return;
                }

                list.replaceChildren(...generatedRows);
                message.textContent = `${generatedRows.length} combinaison(s) générée(s). Les prix, SKU, stocks et coûts fournisseur existants ont été conservés pour les combinaisons inchangées.`;
            } catch (error) {
                message.textContent = error.message;
            }
        });

        list.addEventListener('click', (event) => {
            const removeButton = event.target.closest('[data-remove-variante]');

            if (removeButton) {
                removeButton.closest('.variante-row').remove();
            }
        });
    })();
</script>
