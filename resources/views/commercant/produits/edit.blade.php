
<x-app-layout>

    <x-slot name="header">
        <div>
            <p style="font-size:11px;letter-spacing:2px;color:#9b713f;font-weight:bold;">
                {{ config('app.name') }}
            </p>
            <h2 style="font-size:22px;font-weight:bold;color:#29251f;">
                ✏️ Modifier un produit
            </h2>
        </div>
    </x-slot>

    <style>
        .ajout-page {
            background: #111;
            min-height: 80vh;
            padding: 35px 15px 60px;
        }

        .ajout-container {
            max-width: 800px;
            margin: auto;
        }

        .ajout-intro {
            background: linear-gradient(120deg, #1c1c1c, #292116);
            padding: 27px;
            border-radius: 14px;
            margin-bottom: 25px;
        }

        .ajout-intro h1 {
            font-size: 25px;
            font-weight: bold;
            color: #fff;
            margin-bottom: 8px;
        }

        .ajout-intro p {
            color: #bbb;
        }

        .formulaire {
            background: #1c1c1c;
            padding: 30px;
            border-radius: 13px;
            box-shadow: 0 4px 18px #00000009;
        }

        .champ {
            margin-bottom: 22px;
        }

        .champ label {
            display: block;
            color: #fff;
            font-weight: bold;
            margin-bottom: 8px;
        }

        .champ input,
        .champ textarea,
        .champ select {
            width: 100%;
            border: 1px solid #444;
            border-radius: 8px;
            padding: 12px 14px;
            color: #fff;
            background: #111;
            outline: none;
        }

        .champ input:focus,
        .champ textarea:focus,
        .champ select:focus {
            border-color: #bd984e;
            box-shadow: 0 0 0 2px #bd984e20;
        }

        .champ textarea {
            min-height: 120px;
            resize: vertical;
        }

        .aide {
            font-size: 13px;
            color: #aaa;
            margin-top: 6px;
        }

        .erreur {
            color: #b42318;
            font-size: 13px;
            margin-top: 6px;
        }

        .actions-formulaire {
            display: flex;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
            margin-top: 30px;
        }

        .bouton-enregistrer {
            background: #bd984e;
            color: #111;
            color: white;
            padding: 13px 21px;
            border: none;
            border-radius: 7px;
            font-weight: bold;
            cursor: pointer;
        }

        .bouton-enregistrer:hover {
            background: #76532d;
        }

        .bouton-annuler {
            color: #bd984e;
            text-decoration: none;
            font-weight: bold;
        }

        .bouton-annuler:hover {
            text-decoration: underline;
        }

        @media(max-width: 600px) {
            .formulaire {
                padding: 20px;
            }

            .ajout-intro h1 {
                font-size: 22px;
            }

            .bouton-enregistrer {
                width: 100%;
            }
        }
    </style>

    <div class="ajout-page">
        <div class="ajout-container">

            <div class="ajout-intro">
                <h1>Modifie ton produit 🛍️</h1>
                <p>
                    Mets à jour les informations de ton produit
                    pour présenter au mieux ton offre aux clients.
                </p>
            </div>

            <div class="formulaire">

                <form action="{{ route('commercant.produits.update', $produit) }}"
                      method="POST"
                      enctype="multipart/form-data">

                    @csrf
                    @method('PUT')

                    <div class="champ">
                        <label for="nom">Nom du produit *</label>

                        <input type="text"
                               id="nom"
                               name="nom"
                               value="{{ old('nom', $produit->nom) }}"
                               required>

                        @error('nom')
                            <p class="erreur">{{ $message }}</p>
                        @enderror
                    </div>

                    @include('commercant.produits._category-fields', [
                        'selectedParentId' => old('categorie_parent_id', $produit->categorie?->parent_id ?? ''),
                        'selectedChildId' => old('categorie_id', $produit->categorie_id),
                    ])

                    <div class="champ">
                        <label for="description">Description</label>

                        <textarea id="description"
                                  name="description">{{ old('description', $produit->description) }}</textarea>

                        @error('description')
                            <p class="erreur">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="champ">
                        <label for="prix">Prix (€) *</label>

                        <input type="number"
                               id="prix"
                               name="prix"
                               value="{{ old('prix', $produit->prix) }}"
                               step="0.01"
                               min="0.01"
                               max="999999.99"
                               required>

                        @error('prix')
                            <p class="erreur">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="champ">
                        <label for="stock">Quantité en stock *</label>

                        <input type="number"
                               id="stock"
                               name="stock"
                               value="{{ old('stock', $produit->stock) }}"
                               min="0"
                               required>

                        @error('stock')
                            <p class="erreur">{{ $message }}</p>
                        @enderror
                    </div>

                    @include('commercant.produits._variantes-fields', ['produit' => $produit])

                    @include('commercant.produits._delivery-fields')

                    <div class="champ">
                        <label for="image">Photo du produit</label>

                        @if($produit->image)
                            <p class="aide">Photo actuelle :</p>
                            <img src="{{ asset('storage/' . $produit->image) }}"
                                 alt="Photo actuelle du produit"
                                 style="width:150px;height:150px;object-fit:cover;border-radius:10px;margin-bottom:12px;">
                        @endif

                        <input type="file"
                               id="image"
                               name="image"
                               accept="image/*">

                        <p class="aide">
                            Laisse vide pour conserver la photo actuelle.
                        </p>

                        @error('image')
                            <p class="erreur">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="actions-formulaire">

                        <button type="submit" class="bouton-enregistrer">
                            💾 Enregistrer les modifications
                        </button>

                        <a href="{{ route('commercant.produits.index') }}"
                           class="bouton-annuler">
                            Annuler
                        </a>

                    </div>

                </form>

            </div>
        </div>
    </div>

</x-app-layout>
