```blade
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>{{ $boutique->nom }} | {{ config('app.name') }}</title>

    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            background: #111;
            color: #fff;
            font-family: 'DM Sans', sans-serif;
        }

        a {
            text-decoration: none;
        }

        .container {
            max-width: 1500px;
            margin: auto;
            padding: 30px 4%;
        }

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            padding: 20px 0;
            border-bottom: 1px solid #333;
        }

        .brand {
            color: #bd984e;
            font-family: 'Playfair Display', serif;
            font-size: 27px;
            letter-spacing: 2px;
        }

        .top-links {
            display: flex;
            gap: 25px;
        }

        .top-links a {
            color: #ddd;
            font-size: 13px;
            transition: .3s;
        }

        .top-links a:hover {
            color: #bd984e;
        }

        .shop-hero {
            min-height: 350px;
            margin-top: 35px;
            padding: 55px;
            background: linear-gradient(110deg, #1c1c1c, #292116);
            border: 1px solid #393126;
            display: flex;
            align-items: center;
            gap: 35px;
        }

        .shop-logo {
            width: 150px;
            height: 150px;
            flex-shrink: 0;
            border: 1px solid #bd984e;
            background: #111;
            display: grid;
            place-items: center;
            overflow: hidden;
        }

        .shop-logo img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .shop-logo-placeholder {
            color: #bd984e;
            font-family: 'Playfair Display', serif;
            font-size: 55px;
        }

        .shop-label,
        .section-label {
            color: #bd984e;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 4px;
            text-transform: uppercase;
            margin-bottom: 15px;
        }

        .shop-title {
            font-family: 'Playfair Display', serif;
            font-size: clamp(35px, 5vw, 58px);
            font-weight: 400;
            margin-bottom: 18px;
        }

        .shop-description {
            color: #bbb;
            font-size: 14px;
            line-height: 1.8;
            max-width: 650px;
        }

        .shop-address {
            margin-top: 16px;
            color: #ddd;
            font-size: 13px;
            line-height: 1.6;
        }

        .products-section {
            padding: 75px 0;
        }

        .section-title {
            font-family: 'Playfair Display', serif;
            font-size: 42px;
            font-weight: 400;
            margin-bottom: 35px;
        }

        .products-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 28px 22px;
        }

        .product-card {
            min-width: 0;
            transition: .3s;
        }

        .product-card:hover {
            transform: translateY(-3px);
        }

        .product-image-wrap {
            height: 280px;
            background: #252525;
            overflow: hidden;
            border-radius: 10px;
        }

        .product-image {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: .5s;
        }

        .product-card:hover .product-image {
            transform: scale(1.05);
        }

        .placeholder {
            height: 100%;
            display: grid;
            place-items: center;
            color: #bd984e;
            font-size: 45px;
        }

        .product-info {
            padding: 15px 2px 0;
        }

        .product-category {
            color: #bd984e;
            font-size: 10px;
            letter-spacing: 2px;
            text-transform: uppercase;
            margin-bottom: 12px;
        }

        .product-name {
            font-family: 'Playfair Display', serif;
            font-size: 21px;
            font-weight: 400;
            margin-bottom: 12px;
        }

        .product-description {
            color: #aaa;
            font-size: 12px;
            line-height: 1.7;
            min-height: 40px;
            margin-bottom: 15px;
        }

        .product-price {
            color: #bd984e;
            font-size: 20px;
            font-weight: 700;
            margin-bottom: 18px;
        }

        .product-button,
        .add-button,
        .buy-button {
            display: block;
            width: 100%;
            min-height: 44px;
            padding: 14px 10px;
            text-align: center;
            font-family: inherit;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 1px;
            text-transform: uppercase;
            cursor: pointer;
            transition: .3s;
        }

        .product-button {
            border: 1px solid #bd984e;
            color: #bd984e;
            margin-bottom: 10px;
        }

        .product-button:hover {
            background: #bd984e;
            color: #111;
        }

        .add-button {
            background: #bd984e;
            border: 1px solid #bd984e;
            color: #111;
        }

        .add-button:hover {
            background: #fff;
            border-color: #fff;
        }

        .buy-button {
            background: transparent;
            border: 1px solid #bd984e;
            color: #bd984e;
            margin-top: 10px;
        }

        .buy-button:hover {
            background: #bd984e;
            color: #111;
        }

        .add-button:disabled,
        .buy-button:disabled {
            background: #444;
            border-color: #444;
            color: #aaa;
            cursor: not-allowed;
        }

        .empty-state {
            padding: 45px 20px;
            text-align: center;
            border-radius: 10px;
            background: #1c1c1c;
        }

        .empty-state h3 {
            font-family: 'Playfair Display', serif;
            font-size: 27px;
            margin-bottom: 12px;
        }

        .empty-state p {
            color: #aaa;
            font-size: 13px;
        }

        .back-link {
            display: inline-block;
            margin-top: 25px;
            color: #bd984e;
            font-size: 13px;
        }

        footer {
            padding: 35px 0;
            border-top: 1px solid #333;
            text-align: center;
            color: #888;
            font-size: 11px;
        }

        @media (max-width: 1000px) {
            .products-grid {
                grid-template-columns: repeat(3, 1fr);
            }
        }

        @media (max-width: 700px) {
            .container {
                padding: 18px 4%;
            }

            .topbar {
                align-items: flex-start;
                flex-direction: column;
            }

            .top-links {
                gap: 18px;
                flex-wrap: wrap;
            }

            .shop-hero {
                padding: 30px 20px;
                flex-direction: column;
                align-items: flex-start;
            }

            .shop-logo {
                width: 110px;
                height: 110px;
            }

            .section-title {
                font-size: 34px;
            }

            .products-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 26px 14px;
            }

            .product-image-wrap {
                height: 190px;
            }

            .product-info {
                padding: 13px 1px 0;
            }

            .product-name {
                font-size: 17px;
            }
        }

        @media (max-width: 390px) {
            .products-grid {
                grid-template-columns: 1fr;
            }

            .product-image-wrap {
                height: 260px;
            }
        }

        body {
            font-family: "Segoe UI", Arial, sans-serif;
        }

        .brand,
        .shop-logo-placeholder,
        .shop-title,
        .shop-label,
        .section-title,
        .product-name,
        .empty-state h3 {
            font-family: inherit;
        }
    </style>
</head>

<body>

<div class="container">

    <header class="topbar">

        <a href="{{ route('accueil') }}" class="brand">
            @if($siteLogoUrl)
                <img src="{{ $siteLogoUrl }}" alt="{{ config('app.name') }}" class="inline-block max-h-12 max-w-48 object-contain">
            @else
                {{ config('app.name') }}
            @endif
        </a>

        <nav class="top-links">
            <a href="{{ route('accueil') }}">Accueil</a>
            <a href="{{ route('panier.index') }}">Mon panier</a>

            @auth
                <a href="{{ route('dashboard') }}">Mon espace</a>
            @else
                <a href="{{ route('login') }}">Connexion</a>
            @endauth
        </nav>

    </header>

    <!-- PRESENTATION DE LA BOUTIQUE -->

    <section class="shop-hero">

        <div class="shop-logo">

            @if($boutique->logo_url)
                <img
                    src="{{ $boutique->logo_url }}"
                    alt="Logo {{ $boutique->nom }}"
                >
            @else
                <div class="shop-logo-placeholder">✦</div>
            @endif

        </div>

        <div>

            <div class="shop-label">Boutique partenaire</div>

            <h1 class="shop-title">
                {{ $boutique->nom }}
            </h1>

            <p class="shop-description">
                {{ $boutique->description ?: 'Bienvenue dans notre boutique. Découvrez notre sélection de produits.' }}
            </p>

            <p style="margin-top:15px;color:#bd984e;font-size:12px;">
                {{ $boutique->categorie_boutique ?? 'Boutique partenaire' }}
                @if($boutique->type_boutique)
                    · {{ config('marketplace.store_types.'.$boutique->type_boutique) ?? $boutique->type_boutique }}
                @endif
            </p>
            @if($boutique->specialites->isNotEmpty())
                <div style="display:flex;flex-wrap:wrap;gap:7px;margin-top:12px;">
                    @foreach($boutique->specialites as $specialite)
                        <span style="padding:5px 9px;border:1px solid #5a4a2d;border-radius:20px;color:#ddd;font-size:11px;">
                            {{ $specialite->nom }}
                        </span>
                    @endforeach
                </div>
            @endif

            @if($boutique->address_public)
                <address class="shop-address">
                    {{ $boutique->address_line_1 }}
                    @if($boutique->address_line_2), {{ $boutique->address_line_2 }}@endif
                    <br>
                    {{ $boutique->address_postal_code }} {{ $boutique->address_city }},
                    {{ $boutique->address_country }}
                </address>
            @endif

        </div>

    </section>

    <section style="margin-top:24px;padding:25px;background:#1c1c1c;border:1px solid #333;">
        <h2 style="font-size:24px;margin-bottom:12px;">
            {{ $boutique->contact_title ?: 'Contacter la boutique' }}
        </h2>
        @if($boutique->contact_instructions)
            <p style="margin-bottom:14px;color:#aaa;">{{ $boutique->contact_instructions }}</p>
        @endif
        @auth
            @if((int) $boutique->user_id !== (int) auth()->id())
                <form action="{{ route('boutiques.messages.store', $boutique) }}" method="POST">
                    @csrf
                    <label for="message-boutique" style="display:block;color:#bbb;margin-bottom:8px;">
                        Ton message
                    </label>
                    <textarea id="message-boutique" name="body" required maxlength="5000"
                              style="width:100%;min-height:100px;padding:12px;background:#151515;color:white;border:1px solid #444;">{{ old('body') }}</textarea>
                    @error('body')
                        <p role="alert" style="margin-top:6px;color:#ffaaaa;">{{ $message }}</p>
                    @enderror
                    <button type="submit"
                            style="margin-top:12px;padding:12px 18px;background:#bd984e;color:#111;border:0;font-weight:700;cursor:pointer;">
                        Envoyer un message
                    </button>
                </form>
            @else
                <p style="color:#aaa;">C’est ta boutique.</p>
            @endif
        @else
            <a href="{{ route('login') }}" style="color:#bd984e;">Connecte-toi pour écrire à la boutique.</a>
        @endauth
    </section>

    <!-- PRODUITS DE LA BOUTIQUE -->

    <section class="products-section">

        <div class="section-label">Notre sélection</div>

        <h2 class="section-title">
            Les produits de la boutique
        </h2>

        @if($produits->isNotEmpty())

            <div class="products-grid">

                @foreach($produits as $produit)

                    <article class="product-card">

                        <div class="product-image-wrap">

                            @if($produit->image_url)

                                <img
                                    src="{{ $produit->image_url }}"
                                    alt="{{ $produit->nom }}"
                                    class="product-image"
                                >

                            @else

                                <div class="placeholder">◇</div>

                            @endif

                        </div>

                        <div class="product-info">

                            <div class="product-category">
                                @if($produit->categorie?->parent)
                                    {{ $produit->categorie->parent->nom }} ›
                                @endif
                                {{ $produit->categorie->nom ?? 'Collection' }}
                            </div>

                            <h3 class="product-name">
                                {{ $produit->nom }}
                            </h3>

                            <p class="product-description">
                                {{ $produit->description ?: 'Découvrez ce produit dans notre boutique.' }}
                            </p>

                            <div class="product-price">
                                {{ number_format($produit->startingPrice(), 2, ',', ' ') }} €
                            </div>

                            <a
                                href="{{ route('produits.show', $produit->id) }}"
                                class="product-button"
                            >
                                Découvrir le produit
                            </a>

                            @if($produit->availableStock() > 0)

                                @if($produit->hasActiveVariants())
                                    <a href="{{ route('produits.show', $produit) }}" class="add-button">
                                        Choisir une option
                                    </a>
                                @else

                                    @auth

                                    <!-- AJOUTER AU PANIER -->

                                    <form
                                        action="{{ route('panier.ajouter', $produit->id) }}"
                                        method="POST"
                                    >
                                        @csrf

                                        <button type="submit" class="add-button">
                                            Ajouter au panier
                                        </button>
                                    </form>

                                    <!-- ACHAT IMMEDIAT -->

                                    <form
                                        action="{{ route('panier.acheter-direct', $produit->id) }}"
                                        method="POST"
                                    >
                                        @csrf

                                        <button type="submit" class="buy-button">
                                            Acheter maintenant
                                        </button>
                                    </form>

                                    @else

                                    <a
                                        href="{{ route('login') }}"
                                        class="add-button"
                                    >
                                        Se connecter pour acheter
                                    </a>

                                    @endauth
                                @endif

                            @else

                                <button type="button" class="add-button" disabled>
                                    Rupture de stock
                                </button>

                            @endif

                        </div>

                    </article>

                @endforeach

            </div>

        @else

            <div class="empty-state">
                <h3>Cette boutique n'a pas encore de produits</h3>
                <p>Les produits de cette boutique seront bientôt disponibles.</p>
            </div>

        @endif

        <a href="{{ route('accueil') }}" class="back-link">
            ← Retour à toutes les boutiques
        </a>

    </section>

    <footer>
        © {{ date('Y') }} {{ config('app.name') }} — Tous droits réservés.
    </footer>

</div>

</body>
</html>
```