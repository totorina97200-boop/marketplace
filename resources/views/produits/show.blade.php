<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>{{ $produit->nom }} - {{ config('app.name') }}</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        html {
            scroll-behavior: smooth;
        }

        body {
            font-family: 'DM Sans', sans-serif;
            background: #111111;
            color: #ffffff;
        }

        a {
            text-decoration: none;
        }

        button, input, select, textarea {
            font-family: inherit;
        }

        :root {
            --gold: #bd984e;
            --black: #111111;
            --card: #202020;
            --muted: #aaaaaa;
            --border: #333333;
        }

        /* NAVIGATION */

        header {
            min-height: 90px;
            padding: 20px 6%;
            background: #151515;
            border-bottom: 1px solid #292929;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 25px;
        }

        .logo {
            color: var(--gold);
            font-family: 'Playfair Display', serif;
            font-size: 29px;
            letter-spacing: 2px;
            white-space: nowrap;
        }

        nav {
            display: flex;
            gap: 30px;
            align-items: center;
        }

        nav a {
            color: #eeeeee;
            font-size: 13px;
            transition: .3s;
        }

        nav a:hover {
            color: var(--gold);
        }

        nav .panier {
            padding: 12px 20px;
            background: var(--gold);
            color: #111111;
            font-weight: 700;
        }

        .panier-count {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 18px;
            height: 18px;
            margin-left: 6px;
            padding: 0 5px;
            border-radius: 999px;
            background: #111111;
            color: #ffffff;
            font-size: 10px;
            line-height: 1;
            vertical-align: middle;
        }

        /* CONTENEUR */

        .conteneur {
            max-width: 1450px;
            margin: 0 auto;
            padding: 45px 4%;
        }

        .retour {
            display: inline-block;
            color: var(--gold);
            margin-bottom: 30px;
            font-size: 13px;
            font-weight: 600;
            transition: .3s;
        }

        .retour:hover {
            color: white;
        }

        /* MESSAGES */

        .message-avis {
            margin: 15px 0;
            padding: 15px 18px;
            background: #252116;
            border: 1px solid #725c32;
            color: #e4c47d;
            font-size: 13px;
            line-height: 1.7;
        }

        /* FICHE PRODUIT */

        .fiche {
            display: grid;
            grid-template-columns: minmax(0, 1.05fr) minmax(0, .95fr);
            gap: 65px;
            padding: 35px;
            background: var(--card);
            border: 1px solid var(--border);
        }

        .image-conteneur {
            width: 100%;
            min-width: 0;
        }

        .image-principale {
            display: block;
            width: 100%;
            height: 560px;
            object-fit: contain;
            background: #252525;
        }

        .image-vide {
            width: 100%;
            height: 560px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #252525;
            color: var(--gold);
            font-size: 90px;
        }

        .informations {
            display: flex;
            flex-direction: column;
            justify-content: center;
            min-width: 0;
        }

        .categorie {
            display: inline-flex;
            align-self: flex-start;
            padding: 9px 15px;
            border: 1px solid #6f5930;
            color: var(--gold);
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 2px;
            text-transform: uppercase;
            margin-bottom: 25px;
        }

        .informations h1 {
            font-family: 'Playfair Display', serif;
            font-size: clamp(32px, 4vw, 48px);
            font-weight: 400;
            line-height: 1.2;
            color: white;
        }

        .prix {
            color: var(--gold);
            font-size: 32px;
            font-weight: 700;
            margin: 25px 0;
        }

        .description {
            color: #b7b7b7;
            font-size: 14px;
            line-height: 1.9;
            margin-bottom: 30px;
            white-space: pre-line;
        }

        .detail {
            margin-bottom: 17px;
            color: #bbbbbb;
            font-size: 13px;
        }

        .detail strong {
            color: white;
            margin-right: 5px;
        }

        .ajouter {
            display: block;
            width: 100%;
            margin-top: 30px;
            padding: 17px;
            background: var(--gold);
            color: #111111;
            border: 1px solid var(--gold);
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 1px;
            text-transform: uppercase;
            cursor: pointer;
            transition: .3s;
        }

        .ajouter:hover {
            background: white;
            border-color: white;
        }

        .acheter-maintenant {
            display: block;
            width: 100%;
            margin-top: 12px;
            padding: 17px;
            background: transparent;
            color: var(--gold);
            border: 1px solid var(--gold);
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 1px;
            text-transform: uppercase;
            text-align: center;
            cursor: pointer;
            transition: .3s;
        }

        .acheter-maintenant:hover {
            background: white;
            color: #111111;
            border-color: white;
        }

        .acheter-maintenant:disabled {
            background: #444444;
            border-color: #444444;
            color: #aaaaaa;
            cursor: not-allowed;
        }

        .ajouter:disabled {
            background: #444444;
            border-color: #444444;
            color: #aaaaaa;
            cursor: not-allowed;
        }

        .connexion {
            display: block;
            margin-top: 30px;
            padding: 17px;
            text-align: center;
            background: transparent;
            color: var(--gold);
            border: 1px solid var(--gold);
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 1px;
            text-transform: uppercase;
            transition: .3s;
        }

        .connexion:hover {
            background: var(--gold);
            color: #111111;
        }

        .boutique {
            margin-top: 30px;
            padding: 22px;
            background: #242424;
            border-left: 2px solid var(--gold);
        }

        .boutique strong {
            color: var(--gold);
            font-size: 13px;
        }

        .boutique p {
            margin-top: 10px;
            color: #aaaaaa;
            font-size: 12px;
            line-height: 1.8;
        }

        /* AVIS CLIENTS */

        .section-avis {
            margin-top: 65px;
            padding: 35px;
            background: var(--card);
            border: 1px solid var(--border);
        }

        .section-avis h2,
        .similaires h2 {
            font-family: 'Playfair Display', serif;
            font-size: 34px;
            font-weight: 400;
            margin-bottom: 25px;
        }

        .note-moyenne {
            color: var(--gold);
            font-size: 27px;
            font-weight: 700;
            margin-bottom: 30px;
        }

        .etoiles {
            color: var(--gold);
            font-size: 21px;
            letter-spacing: 3px;
        }

        .avis-carte {
            padding: 22px 0;
            border-bottom: 1px solid #383838;
        }

        .avis-carte strong {
            color: white;
            font-size: 14px;
        }

        .avis-carte p {
            margin: 12px 0;
            line-height: 1.8;
            color: #b7b7b7;
            font-size: 13px;
        }

        .form-avis {
            margin-top: 35px;
            padding: 28px;
            background: #242424;
            border: 1px solid #383838;
        }

        .form-avis h3 {
            font-family: 'Playfair Display', serif;
            font-size: 25px;
            font-weight: 400;
            margin-bottom: 12px;
        }

        .form-avis > p {
            color: #aaaaaa;
            font-size: 12px;
            line-height: 1.8;
        }

        .form-avis label {
            display: block;
            color: white;
            font-size: 13px;
            font-weight: 600;
            margin-top: 20px;
        }

        .form-avis select,
        .form-avis textarea {
            display: block;
            width: 100%;
            padding: 14px;
            margin-top: 10px;
            background: #151515;
            border: 1px solid #444444;
            color: white;
            font-size: 13px;
            outline: none;
        }

        .form-avis select:focus,
        .form-avis textarea:focus {
            border-color: var(--gold);
        }

        .form-avis textarea {
            min-height: 130px;
            resize: vertical;
        }

        .form-avis button {
            padding: 15px 25px;
            margin-top: 18px;
            background: var(--gold);
            color: #111111;
            border: 1px solid var(--gold);
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 1px;
            text-transform: uppercase;
            cursor: pointer;
            transition: .3s;
        }

        .form-avis button:hover {
            background: white;
            border-color: white;
        }

        .connexion-avis {
            color: var(--gold);
            font-weight: 700;
        }

        /* PRODUITS SIMILAIRES */

        .similaires {
            margin-top: 75px;
        }

        .grille {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
            gap: 23px;
        }

        .carte {
            background: var(--card);
            border: 1px solid var(--border);
            overflow: hidden;
            color: white;
            transition: .3s;
        }

        .carte:hover {
            transform: translateY(-5px);
            border-color: var(--gold);
        }

        .carte img {
            display: block;
            width: 100%;
            height: 250px;
            object-fit: cover;
            background: #252525;
        }

        .carte .image-vide {
            height: 250px;
            font-size: 50px;
        }

        .carte-info {
            padding: 20px;
        }

        .carte-info h3 {
            color: white;
            font-family: 'Playfair Display', serif;
            font-size: 19px;
            font-weight: 400;
            margin-bottom: 13px;
        }

        .carte-prix {
            color: var(--gold);
            font-weight: 700;
            font-size: 18px;
        }

        /* PIED DE PAGE */

        footer {
            background: #191919;
            color: #888888;
            text-align: center;
            padding: 35px 20px;
            margin-top: 75px;
            border-top: 1px solid #333333;
            font-size: 11px;
            letter-spacing: 1px;
        }

        /* RESPONSIVE */

        @media(max-width: 900px) {
            .fiche {
                gap: 30px;
                padding: 25px;
            }

            .image-principale,
            .image-vide {
                height: 430px;
            }
        }

        @media(max-width: 750px) {
            header {
                flex-direction: column;
                gap: 18px;
                padding: 22px 5%;
            }

            .logo {
                font-size: 24px;
            }

            nav {
                gap: 20px;
                flex-wrap: wrap;
                justify-content: center;
            }

            .conteneur {
                padding: 30px 4%;
            }

            .fiche {
                grid-template-columns: 1fr;
                padding: 20px;
                gap: 30px;
            }

            .image-principale,
            .image-vide {
                height: 360px;
            }

            .informations h1 {
                font-size: 32px;
            }

            .section-avis {
                padding: 22px;
            }

            .form-avis {
                padding: 20px;
            }

            .section-avis h2,
            .similaires h2 {
                font-size: 29px;
            }
        }

        @media(max-width: 420px) {
            .image-principale,
            .image-vide {
                height: 290px;
            }

            .grille {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 12px;
            }

            .carte img,
            .carte .image-vide {
                height: 175px;
            }

            .carte-info {
                padding: 13px;
            }

            .carte-info h3 {
                font-size: 16px;
            }
        }

        body {
            font-family: "Segoe UI", Arial, sans-serif;
        }

        .logo,
        .informations h1,
        .section-avis h2,
        .similaires h2,
        .form-avis h3,
        .carte-info h3 {
            font-family: inherit;
        }
    </style>
</head>

<body>

@php
    $nombreArticlesPanier = collect(session('panier', []))->sum('quantite');
@endphp

<header>

    <a href="{{ route('accueil') }}" class="logo">
        @if($siteLogoUrl)
            <img src="{{ $siteLogoUrl }}" alt="{{ config('app.name') }}" class="inline-block max-h-12 max-w-48 object-contain">
        @else
            {{ config('app.name') }}
        @endif
    </a>

    <nav>
        <a href="{{ route('accueil') }}">Accueil</a>

        <a href="{{ route('panier.index') }}" class="panier">
            🛒 Mon panier
            @if($nombreArticlesPanier > 0)
                <span class="panier-count">{{ $nombreArticlesPanier }}</span>
            @endif
        </a>
        @guest
            <a href="{{ route('login') }}">Connexion</a>
        @endguest
    </nav>

</header>

<div class="conteneur">

    <a href="{{ route('accueil') }}" class="retour">
        ← Retour aux produits
    </a>

    @if(session('success'))
        <div class="message-avis">
            {{ session('success') }}
        </div>
    @endif

    @if(session('error'))
        <div class="message-avis">
            {{ session('error') }}
        </div>
    @endif
    @if(session('erreur'))
        <div class="message-avis">
            {{ session('erreur') }}
        </div>
    @endif

    @if($errors->any())
        <div class="message-avis">
            @foreach($errors->all() as $erreur)
                <p>{{ $erreur }}</p>
            @endforeach
        </div>
    @endif

    <!-- FICHE DU PRODUIT -->

    <div class="fiche">

        <div class="image-conteneur">

            @if($produit->image_url)

                <img
                    src="{{ $produit->image_url }}"
                    alt="{{ $produit->nom }}"
                    class="image-principale"
                >

            @else

                <div class="image-vide">
                    📦
                </div>

            @endif

        </div>

        <div class="informations">

            <div class="categorie">
                @if($produit->categorie?->parent)
                    {{ $produit->categorie->parent->nom }} ›
                @endif
                {{ $produit->categorie->nom ?? 'Non classé' }}
            </div>

            <h1>{{ $produit->nom }}</h1>

            @php
                $variantesActives = $produit->variantesActives;
                $aDesVariantes = $variantesActives->isNotEmpty();
                $hasAvailableVariant = $variantesActives->contains(
                    fn ($variante) => $variante->stock > 0
                );
                $stockDisponible = $produit->availableStock();
            @endphp

            <div id="product-price" class="prix">
                {{ number_format($produit->startingPrice(), 2, ',', ' ') }} €
            </div>

            <p class="description">
                {{ $produit->description ?: 'Aucune description disponible pour ce produit.' }}
            </p>

            <div class="detail">
                📦 <strong>Stock disponible :</strong>
                <span id="product-stock">{{ $stockDisponible }}</span>
            </div>

            <div class="detail">
                🏪 <strong>Boutique :</strong>
                {{ $produit->boutique->nom ?? 'Boutique partenaire' }}
            </div>

            @if($aDesVariantes)
                <div class="detail" style="margin-top:20px;">
                    <label for="variant-choice"><strong>Choisis une option *</strong></label>
                    <select id="variant-choice" required
                            style="display:block;width:100%;margin-top:8px;padding:12px;background:#151515;color:#fff;border:1px solid #444;">
                        <option value="">Choisir une option</option>
                        @foreach($variantesActives as $variante)
                            <option value="{{ $variante->id }}"
                                    data-stock="{{ $variante->stock }}"
                                    data-price="{{ number_format($variante->effectivePriceCents((float) $produit->prix_actuel) / 100, 2, '.', '') }}"
                                    @disabled($variante->stock < 1)>
                                {{ $variante->nom }}
                                @if(is_array($variante->options) && $variante->options !== [])
                                    ({{ collect($variante->options)->map(fn ($value, $key) => ucfirst((string) $key).': '.(string) $value)->implode(', ') }})
                                @endif
                                — {{ number_format($variante->effectivePriceCents((float) $produit->prix_actuel) / 100, 2, ',', ' ') }} €
                                @if($variante->prix_promotionnel !== null)
                                    <small>(promotion)</small>
                                @endif
                                @if($variante->stock < 1) — Rupture de stock @else — {{ $variante->stock }} disponible(s) @endif
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif

            @if($produit->personnalisation_active)
                <div class="detail" style="margin-top:20px;">
                    <label for="personnalisation-produit"><strong>Personnalisation / gravure / instructions *</strong></label>
                    <textarea id="personnalisation-produit" maxlength="2000" required
                              form="add-to-cart-form"
                              name="personnalisation"
                              style="display:block;width:100%;margin-top:8px;padding:12px;background:#151515;color:#fff;border:1px solid #444;"></textarea>
                </div>
            @endif

            <form id="add-to-cart-form" action="{{ route('panier.ajouter', $produit->id) }}" method="POST">
                @csrf
                @if($aDesVariantes)
                    <input type="hidden" name="variante_id" value="">
                @endif
                <label for="quantite-panier" class="detail">Quantité à ajouter</label>
                <input id="quantite-panier" name="quantite" type="number" value="1" min="1"
                       max="{{ max(1, min(99, $stockDisponible)) }}" required
                       @if($stockDisponible < 1 || ($aDesVariantes && ! $hasAvailableVariant)) disabled @endif
                       style="display:block;width:100%;padding:12px;background:#151515;color:#fff;border:1px solid #444;">
                <button type="submit" class="ajouter" @if($stockDisponible < 1) disabled @endif>
                    @if($stockDisponible > 0) 🛒 Ajouter au panier @else Rupture de stock @endif
                </button>
            </form>

            <form id="buy-now-form" action="{{ route('panier.acheter-direct', $produit->id) }}" method="POST">
                @csrf
                @if($produit->personnalisation_active)
                    <input type="hidden" name="personnalisation" value="">
                @endif
                @if($aDesVariantes)
                    <input type="hidden" name="variante_id" value="">
                @endif
                <label for="quantite-directe" class="detail">Quantité pour l'achat direct</label>
                <input id="quantite-directe" name="quantite" type="number" value="1" min="1"
                       max="{{ max(1, min(99, $stockDisponible)) }}" required
                       @if($stockDisponible < 1 || ($aDesVariantes && ! $hasAvailableVariant)) disabled @endif
                       style="display:block;width:100%;padding:12px;background:#151515;color:#fff;border:1px solid #444;">
                <button type="submit" class="acheter-maintenant" @if($stockDisponible < 1) disabled @endif>
                    @if($stockDisponible > 0) Payer maintenant @else Rupture de stock @endif
                </button>
            </form>

            @if($aDesVariantes)
                <script>
                    (() => {
                        const selector = document.getElementById('variant-choice');
                        const price = document.getElementById('product-price');
                        const stockLabel = document.getElementById('product-stock');
                        const forms = [
                            document.getElementById('add-to-cart-form'),
                            document.getElementById('buy-now-form')
                        ];
                        const quantities = [
                            document.getElementById('quantite-panier'),
                            document.getElementById('quantite-directe')
                        ];

                        const refreshVariant = () => {
                            const option = selector.options[selector.selectedIndex];
                            const selected = Boolean(option && option.value);
                            const stock = selected ? Number(option.dataset.stock) : 0;
                            const canBuy = selected && stock > 0;

                            forms.forEach((form) => {
                                form.elements.variante_id.value = selected ? option.value : '';
                                form.querySelector('button[type="submit"]').disabled = !canBuy;
                            });
                            quantities.forEach((input) => {
                                input.max = String(Math.max(1, Math.min(99, stock)));
                                input.disabled = !canBuy;
                                if (canBuy && Number(input.value) > stock) {
                                    input.value = String(stock);
                                }
                            });
                            if (selected) {
                                price.textContent = `${Number(option.dataset.price).toFixed(2).replace('.', ',')} €`;
                                stockLabel.textContent = String(stock);
                            }
                        };

                        selector.addEventListener('change', refreshVariant);
                        refreshVariant();
                    })();
                </script>
            @endif

            @if($produit->personnalisation_active)
                <script>
                    (() => {
                        const source = document.getElementById('personnalisation-produit');
                        const buyNow = document.getElementById('buy-now-form');

                        if (!source || !buyNow) {
                            return;
                        }

                        const sync = () => {
                            buyNow.elements.personnalisation.value = source.value;
                        };

                        source.addEventListener('input', sync);
                        sync();
                    })();
                </script>
            @endif

            @auth
                <form action="{{ $estFavori
                    ? route('favoris.destroy', $produit)
                    : route('favoris.store', $produit) }}"
                    method="POST"
                    style="margin-top:12px;">
                    @csrf
                    @if($estFavori)
                        @method('DELETE')
                    @endif
                    <button type="submit"
                            class="ajouter"
                            style="background:#252525;color:#bd984e;border-color:#bd984e;">
                        {{ $estFavori ? '♥ Retirer des favoris' : '♡ Ajouter aux favoris' }}
                    </button>
                </form>

                @if($produit->boutique && (int) $produit->boutique->user_id !== (int) auth()->id())
                    <form action="{{ route('boutiques.messages.store', $produit->boutique) }}"
                          method="POST"
                          style="margin-top:22px;">
                        @csrf
                        <label for="message-boutique" class="detail">Une question pour la boutique ?</label>
                        <textarea id="message-boutique" name="body" required maxlength="5000"
                                  placeholder="Écris ton message..."
                                  style="display:block;width:100%;min-height:90px;padding:12px;background:#151515;color:white;border:1px solid #444;margin:8px 0;"></textarea>
                        <button type="submit" class="acheter-maintenant">Contacter la boutique</button>
                    </form>
                @endif

            @else

                <a href="{{ route('login') }}" class="connexion" style="margin-top:12px;">
                    Connecte-toi pour ajouter ce produit à tes favoris
                </a>

            @endauth

            <div class="boutique">

                <strong>À propos de la boutique</strong>

                <p>
                    Découvrez les produits proposés par
                    {{ $produit->boutique->nom ?? 'notre commerçant partenaire' }}.
                </p>
                @if($produit->boutique?->categorie_boutique)
                    <p style="margin-top:8px;color:#bd984e;">
                        {{ $produit->boutique->categorie_boutique }}
                        @if($produit->boutique->specialites->isNotEmpty())
                            · {{ $produit->boutique->specialites->pluck('nom')->join(', ') }}
                        @endif
                    </p>
                @endif

            </div>

        </div>

    </div>

    <!-- AVIS CLIENTS -->

    <section class="section-avis">

        <h2>Avis des clients</h2>

        <div class="note-moyenne">

            {{ number_format((float) $noteMoyenne, 1, ',', ' ') }}/5

            <span class="etoiles">★</span>

            <span style="font-size:14px;color:#999;font-weight:400;">
                ({{ $totalAvis }} avis)
            </span>

        </div>

        @forelse($produit->avisValides as $avis)

            <div class="avis-carte">

                <strong>
                    {{ $avis->utilisateur->name ?? 'Client' }}
                </strong>

                <div class="etoiles">

                    @for($i = 1; $i <= 5; $i++)
                        {{ $i <= $avis->note ? '★' : '☆' }}
                    @endfor

                </div>

                <p>
                    {{ $avis->commentaire ?: 'Aucun commentaire.' }}
                </p>

                <small style="color:#888;">
                    {{ $avis->created_at->format('d/m/Y') }}
                </small>

            </div>

        @empty

            <p style="color:#aaaaaa;font-size:13px;">
                Aucun avis pour le moment.
                Sois le premier à donner ton avis !
            </p>

        @endforelse

        <!-- FORMULAIRE AVIS -->

        @auth

            <div class="form-avis">

                <h3>Donner mon avis</h3>

                <p>
                    Tu dois avoir acheté ce produit et avoir un paiement confirmé
                    pour pouvoir publier un avis.
                </p>

                <form
                    action="{{ route('avis.store', $produit->id) }}"
                    method="POST"
                >

                    @csrf

                    <label for="note">
                        Ta note :
                    </label>

                    <select name="note" id="note" required>

                        <option value="">Choisir une note</option>

                        <option value="5" {{ old('note') == 5 ? 'selected' : '' }}>
                            ★★★★★ - Excellent
                        </option>

                        <option value="4" {{ old('note') == 4 ? 'selected' : '' }}>
                            ★★★★ - Très bien
                        </option>

                        <option value="3" {{ old('note') == 3 ? 'selected' : '' }}>
                            ★★★ - Bien
                        </option>

                        <option value="2" {{ old('note') == 2 ? 'selected' : '' }}>
                            ★★ - Moyen
                        </option>

                        <option value="1" {{ old('note') == 1 ? 'selected' : '' }}>
                            ★ - Mauvais
                        </option>

                    </select>

                    <label for="commentaire">
                        Ton commentaire :
                    </label>

                    <textarea
                        name="commentaire"
                        id="commentaire"
                        maxlength="2000"
                        placeholder="Partage ton expérience avec ce produit..."
                    >{{ old('commentaire') }}</textarea>

                    <button type="submit">
                        Publier mon avis
                    </button>

                </form>

            </div>

        @else

            <p style="color:#aaaaaa;font-size:13px;">
                <a href="{{ route('login') }}" class="connexion-avis">
                    Connecte-toi
                </a>
                pour donner ton avis.
            </p>

        @endauth

    </section>

    <!-- PRODUITS SIMILAIRES -->

    @if($produitsSimilaires->isNotEmpty())

        <section class="similaires">

            <h2>Vous aimerez aussi</h2>

            <div class="grille">

                @foreach($produitsSimilaires as $article)

                    <a
                        href="{{ route('produits.show', $article->id) }}"
                        class="carte"
                    >

                        @if($article->image_url)

                            <img
                                src="{{ $article->image_url }}"
                                alt="{{ $article->nom }}"
                            >

                        @else

                            <div class="image-vide">
                                📦
                            </div>

                        @endif

                        <div class="carte-info">

                            <h3>{{ $article->nom }}</h3>

                            <div class="carte-prix">
                                {{ number_format((float) $article->prix, 2, ',', ' ') }} €
                            </div>

                        </div>

                    </a>

                @endforeach

            </div>

        </section>

    @endif

</div>

<footer>
    © {{ date('Y') }} {{ config('app.name') }} — Tous droits réservés.
</footer>

</body>
</html>
