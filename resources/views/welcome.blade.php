
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>LeGrandMarché</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@400;500&display=swap" rel="stylesheet">

    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        html { scroll-behavior: smooth; }

        body {
            background: #111111;
            color: #ffffff;
            font-family: 'DM Sans', sans-serif;
        }

        a { text-decoration: none; }

        .page-wrapper {
            width: 100%;
            max-width: 1800px;
            margin: auto;
            padding: 35px 3.5%;
            background: #111111;
        }

        /* GRANDE BANNIÈRE AVEC TON IMAGE */

        .hero {
            position: relative;
            min-height: 700px;
            overflow: hidden;
            border: none;
            border-radius: 0;
            background:
                radial-gradient(ellipse at 76% 34%, rgba(189,152,78,.30), transparent 31%),
                linear-gradient(100deg, rgba(12,11,10,.97) 0%, rgba(12,11,10,.78) 44%, rgba(12,11,10,.32) 100%),
                linear-gradient(145deg, #171412 0%, #332817 55%, #111111 100%);
            color: white;
            display: flex;
            flex-direction: column;
            box-shadow: 0 25px 55px rgba(0,0,0,.4);
        }

        /* NAVIGATION */

        .hero-nav {
            min-height: 105px;
            padding: 0 5%;
            display: grid;
            grid-template-columns: minmax(100px, 1fr) auto minmax(220px, 320px) minmax(100px, 1fr);
            align-items: center;
            gap: 20px;
            position: relative;
            z-index: 3;
            border-bottom: 1px solid rgba(255,255,255,.13);
        }

        .nav-left, .nav-right {
            display: flex;
            align-items: center;
            gap: 42px;
        }

        .nav-right { justify-content: flex-end; }

        .hero-nav a {
            color: rgba(255,255,255,.85);
            font-size: 13px;
            font-weight: 400;
            transition: .25s;
        }

        .hero-nav a:hover { color: #bd984e; }

        .brand {
            color: #bd984e !important;
            font-family: 'Playfair Display', serif;
            font-size: 35px !important;
            font-weight: 400;
            letter-spacing: 2px;
            white-space: nowrap;
        }

        .hero-search {
            display: flex;
            min-width: 0;
            height: 44px;
            border: 1px solid rgba(255,255,255,.2);
            border-radius: 999px;
            background: rgba(22,22,22,.86);
            overflow: hidden;
        }

        .hero-search input {
            flex: 1;
            min-width: 0;
            padding: 0 16px;
            border: 0;
            outline: 0;
            background: transparent;
            color: #ffffff;
            font: inherit;
            font-size: 12px;
        }

        .hero-search input::placeholder { color: #afafaf; }

        .hero-search button {
            width: 48px;
            border: 0;
            background: #bd984e;
            color: #111111;
            font-size: 20px;
            cursor: pointer;
            transition: .2s;
        }

        .hero-search button:hover { background: #d6b36a; }

        /* TEXTE PRINCIPAL */

        .hero-content {
            flex: 1;
            display: flex;
            align-items: center;
            padding: 70px 5% 110px;
            position: relative;
            z-index: 2;
        }

        .hero-text { max-width: 690px; }

        .hero-kicker {
            color: #bd984e;
            text-transform: uppercase;
            letter-spacing: 4px;
            font-size: 11px;
            font-weight: 600;
            margin-bottom: 30px;
        }

        .hero-content h1 {
            font-family: 'DM Sans', sans-serif;
            font-weight: 500;
            font-size: clamp(48px, 5.2vw, 78px);
            line-height: 1.13;
            letter-spacing: -3px;
            margin-bottom: 28px;
            color: #ffffff;
        }

        .hero-content h1 span { color: #bd984e; }

        .hero-description {
            max-width: 510px;
            color: rgba(255,255,255,.82);
            font-size: 17px;
            line-height: 1.85;
            margin-bottom: 38px;
        }

        .hero-button {
            display: inline-flex;
            align-items: center;
            gap: 28px;
            padding: 18px 27px;
            background: #bd984e;
            color: #111111;
            border: 1px solid #bd984e;
            font-size: 13px;
            font-weight: 700;
            border-radius: 5px;
            transition: .3s;
        }

        .hero-button:hover {
            background: #ffffff;
            border-color: #ffffff;
            color: #111111;
            transform: translateY(-3px);
        }

        .hero-button span { font-size: 20px; }

        .hero-bottom {
            position: absolute;
            bottom: 35px;
            left: 5%;
            color: rgba(255,255,255,.65);
            font-size: 10px;
            letter-spacing: 4px;
            text-transform: uppercase;
        }

        /* BOUTIQUES */

        .shops-section {
            padding: 48px 2% 20px;
        }

        .shops-heading {
            text-align: center;
            margin-bottom: 25px;
        }

        .shops-label {
            color: #bd984e;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 4px;
            text-transform: uppercase;
            margin-bottom: 10px;
        }

        .shops-title {
            color: #ffffff;
            font-family: 'Playfair Display', serif;
            font-size: 29px;
            font-weight: 400;
        }

        .shops-list {
            display: flex;
            align-items: center;
            gap: 13px;
            overflow-x: auto;
            padding: 8px 3px 18px;
            scrollbar-width: thin;
            scrollbar-color: #bd984e #1c1c1c;
        }

        .shop-pill {
            flex: 0 0 auto;
            display: inline-flex;
            align-items: center;
            gap: 11px;
            padding: 14px 23px;
            border: 1px solid #444444;
            border-radius: 30px;
            color: #eeeeee;
            background: #1c1c1c;
            font-size: 12px;
            font-weight: 600;
            transition: .3s;
            white-space: nowrap;
        }

        .shop-pill:hover {
            color: #111111;
            background: #bd984e;
            border-color: #bd984e;
            transform: translateY(-3px);
        }

        .shop-icon {
            color: #bd984e;
            font-size: 16px;
            transition: .3s;
        }

        .shop-logo-image {
            width: 34px;
            height: 34px;
            flex-shrink: 0;
            border: 1px solid #444444;
            border-radius: 50%;
            object-fit: cover;
        }

        .shop-pill:hover .shop-icon {
            color: #111111;
        }

        .shop-count {
            color: #999999;
            font-size: 10px;
            font-weight: 400;
        }

        .shop-pill:hover .shop-count {
            color: #333333;
        }

        .no-shops {
            text-align: center;
            color: #999999;
            font-size: 13px;
            padding: 15px;
        }

        /* INTRODUCTION */

        .intro {
            text-align: center;
            padding: 75px 20px 65px;
        }

        .intro-label {
            color: #bd984e;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 4px;
            text-transform: uppercase;
            margin-bottom: 18px;
        }

        .intro h2, .section-title {
            font-family: 'Playfair Display', serif;
            font-size: clamp(34px, 4vw, 48px);
            font-weight: 400;
            color: #ffffff;
        }

        .intro p {
            color: #b7b7b7;
            font-size: 14px;
            line-height: 1.8;
            margin-top: 17px;
        }

        /* PRODUITS */

        .products-section {
            max-width: 1450px;
            margin: auto;
            padding: 35px 2% 100px;
        }

        .section-top {
            display: flex;
            justify-content: space-between;
            align-items: end;
            gap: 25px;
            margin-bottom: 38px;
        }

        .section-label {
            color: #bd984e;
            font-size: 10px;
            letter-spacing: 3px;
            font-weight: 700;
            text-transform: uppercase;
            margin-bottom: 13px;
        }

        .section-subtitle {
            color: #b7b7b7;
            font-size: 13px;
            margin-top: 12px;
        }

        .search-form {
            display: flex;
            width: min(390px, 100%);
            border-bottom: 1px solid #bd984e;
        }

        .search-form input {
            flex: 1;
            min-width: 0;
            border: 0;
            outline: 0;
            background: transparent;
            color: #ffffff;
            padding: 13px 5px;
            font-family: inherit;
            font-size: 13px;
        }

        .search-form input::placeholder { color: #999999; }

        .search-form button {
            border: 0;
            background: transparent;
            cursor: pointer;
            color: #bd984e;
            font-weight: 700;
            padding: 0 10px;
        }

        .category-list {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(230px, 1fr));
            gap: 14px;
            margin: 30px 0 38px;
        }

        .category-group {
            padding: 16px;
            border: 1px solid #333333;
            border-radius: 11px;
            background: #1c1c1c;
        }

        .category-parent-link {
            display: block;
            margin-bottom: 12px;
            color: #bd984e;
            font-size: 13px;
            font-weight: 700;
        }

        .category-all,
        .category-subpill {
            display: inline-block;
            margin: 4px 4px 0 0;
            padding: 6px 9px;
            border: 1px solid #3b3b3b;
            border-radius: 999px;
            color: #ddd;
            font-size: 11px;
            transition: .2s;
        }

        .category-all {
            margin-bottom: 12px;
            border-color: #bd984e;
        }

        .category-all.active,
        .category-subpill.active,
        .category-subpill:hover,
        .category-parent-link.active {
            color: #bd984e;
        }

        .category-subpill:hover,
        .category-all:hover {
            border-color: #bd984e;
        }

        @media (max-width: 600px) {
            .category-list { grid-template-columns: 1fr; }
        }

        .category-pill {
            display: flex;
            flex: 0 0 145px;
            min-height: 118px;
            flex-direction: column;
            align-items: flex-start;
            justify-content: center;
            gap: 10px;
            border: 1px solid #333333;
            border-radius: 11px;
            color: #dddddd;
            background: #202020;
            padding: 15px 17px;
            font-size: 11px;
            transition: .25s;
        }

        .category-pill::before {
            content: "✦";
            color: #bd984e;
            font-size: 21px;
        }

        .category-pill:hover,
        .category-pill.active {
            background: #bd984e;
            border-color: #bd984e;
            color: #111111;
        }

        .category-pill:hover::before,
        .category-pill.active::before {
            color: #111111;
        }

        .products-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 25px;
        }

        .best-sellers-section {
            max-width: 1450px;
            margin: 0 auto;
            padding: 20px 2% 55px;
        }

        .best-sellers-heading {
            display: flex;
            justify-content: space-between;
            align-items: end;
            gap: 20px;
            margin-bottom: 25px;
        }

        .best-sellers-caption {
            color: #b7b7b7;
            font-size: 13px;
            margin-top: 12px;
        }

        .best-sellers-controls {
            display: flex;
            flex-shrink: 0;
            gap: 10px;
        }

        .best-sellers-control {
            display: grid;
            width: 42px;
            height: 42px;
            place-items: center;
            border: 1px solid #bd984e;
            border-radius: 50%;
            background: #1c1c1c;
            color: #bd984e;
            font-size: 20px;
            cursor: pointer;
        }

        .best-sellers-control:hover:not(:disabled) {
            background: #bd984e;
            color: #111111;
        }

        .best-sellers-control:focus-visible,
        .best-sellers-track:focus-visible,
        .best-sellers-track a:focus-visible {
            outline: 3px solid #ffffff;
            outline-offset: 3px;
        }

        .best-sellers-control:disabled {
            opacity: .4;
            cursor: not-allowed;
        }

        .best-sellers-track {
            display: flex;
            gap: 25px;
            overflow-x: auto;
            padding: 8px 4px 20px;
            list-style: none;
            scroll-snap-type: x mandatory;
            scrollbar-color: #bd984e #1c1c1c;
            overscroll-behavior-inline: contain;
        }

        .best-seller-item {
            flex: 0 0 calc((100% - 75px) / 4);
            min-width: 230px;
            scroll-snap-align: start;
        }

        .best-seller-empty {
            padding: 30px 20px;
            border: 1px solid #333333;
            border-radius: 7px;
            background: #1c1c1c;
            color: #b7b7b7;
            text-align: center;
        }

        .product-card {
            background: #202020;
            border: 1px solid #303030;
            overflow: hidden;
            border-radius: 7px;
            transition: .3s;
        }

        .product-card:hover {
            transform: translateY(-6px);
            border-color: #bd984e;
            box-shadow: 0 18px 40px rgba(0,0,0,.4);
        }

        .product-image-wrap {
            height: 290px;
            overflow: hidden;
            background: #252525;
        }

        .product-image {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform .6s;
        }

        .product-card:hover .product-image {
            transform: scale(1.05);
        }

        .product-placeholder {
            height: 100%;
            display: grid;
            place-items: center;
            color: #bd984e;
            font-size: 45px;
        }

        .product-info { padding: 21px; }

        .product-category {
            color: #bd984e;
            font-size: 10px;
            letter-spacing: 2px;
            text-transform: uppercase;
            margin-bottom: 11px;
        }

        .product-name {
            font-family: 'Playfair Display', serif;
            font-size: 20px;
            font-weight: 500;
            color: #ffffff;
            margin-bottom: 10px;
        }

        .product-description {
            color: #b7b7b7;
            font-size: 12px;
            line-height: 1.7;
            min-height: 40px;
            margin-bottom: 15px;
        }

        .product-price {
            color: #bd984e;
            font-size: 19px;
            font-weight: 700;
            margin-bottom: 8px;
        }

        .product-shop {
            color: #aaaaaa;
            font-size: 11px;
            margin-bottom: 18px;
        }

        .product-link,
        .product-add,
        .product-login {
            display: block;
            width: 100%;
            text-align: center;
            padding: 13px 10px;
            font-family: inherit;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 1px;
            text-transform: uppercase;
            border-radius: 5px;
            cursor: pointer;
            transition: .25s;
        }

        .product-link {
            color: #bd984e;
            border: 1px solid #bd984e;
            margin-bottom: 9px;
        }

        .product-link:hover {
            background: #bd984e;
            color: #111111;
        }

        .product-add,
        .product-login {
            background: #bd984e;
            color: #111111;
            border: 1px solid #bd984e;
        }

        .product-add:hover,
        .product-login:hover {
            background: #ffffff;
            border-color: #ffffff;
            color: #111111;
        }

        .product-add:disabled {
            background: #444444;
            border-color: #444444;
            color: #aaaaaa;
            cursor: not-allowed;
        }

        /* MESSAGES */

        .alert {
            padding: 15px 20px;
            margin-bottom: 20px;
            background: #202b21;
            border: 1px solid #3c7042;
            color: #a9e3af;
            font-size: 13px;
            border-radius: 5px;
        }

        .alert.error {
            background: #301c1c;
            border-color: #713c3c;
            color: #ffaaaa;
        }

        .empty-state {
            text-align: center;
            padding: 65px 20px;
            background: #1c1c1c;
            border: 1px solid #333333;
            border-radius: 7px;
        }

        .empty-state h3 {
            font-family: 'Playfair Display', serif;
            font-size: 27px;
            color: #ffffff;
            margin-bottom: 12px;
        }

        .empty-state p {
            color: #b7b7b7;
            font-size: 13px;
        }

        /* PIED DE PAGE */

        .site-footer {
            background: #1c1c1c;
            border: 1px solid #333333;
            color: white;
            padding: 55px 6% 30px;
            text-align: center;
            border-radius: 9px;
        }

        .footer-brand {
            font-family: 'Playfair Display', serif;
            color: #bd984e;
            font-size: 29px;
            letter-spacing: 3px;
            margin-bottom: 12px;
        }

        .site-footer p {
            color: #b7b7b7;
            font-size: 12px;
            line-height: 1.8;
        }

        .footer-bottom {
            border-top: 1px solid #ffffff20;
            margin-top: 30px;
            padding-top: 20px;
            color: #888888;
            font-size: 10px;
        }

        /* TABLETTE ET MOBILE */

        @media (max-width: 1000px) {
            .products-grid { grid-template-columns: repeat(3, 1fr); }
            .best-seller-item { flex-basis: calc((100% - 50px) / 3); }
            .hero { min-height: 720px; }
            .nav-left, .nav-right { gap: 18px; }
            .hero-nav {
                grid-template-columns: minmax(0, 1fr) auto minmax(180px, 220px) minmax(0, 1fr);
                gap: 12px;
            }
            .nav-left, .nav-right { gap: 12px; }
            .hero-nav a { font-size: 11px; }
        }

        @media (max-width: 800px) and (min-width: 701px) {
            .hero-nav {
                grid-template-columns: auto minmax(160px, 1fr) auto;
            }

            .nav-left { display: none; }

            .hero-search {
                grid-column: 2;
                grid-row: 1;
            }

            .nav-right { grid-column: 3; }
        }

        @media (max-width: 700px) {
            .page-wrapper { padding: 15px; }

            .hero {
                min-height: 690px;
                border: none;
                border-radius: 0;
                background-position: 62% center;
            }

            .hero-nav {
                min-height: 85px;
                grid-template-columns: 1fr auto;
                padding: 15px 18px;
            }

            .brand {
                font-size: 23px !important;
                grid-column: 1;
            }

            .nav-left { display: none; }

            .nav-right {
                gap: 14px;
                grid-column: 2;
            }

            .nav-right a { font-size: 10px; }
            .nav-right a[href="#categories"] { display: none; }

            .hero-search {
                grid-column: 1 / -1;
                grid-row: 2;
                width: 100%;
            }

            .hero-content {
                padding: 95px 22px 110px;
                background: linear-gradient(90deg, rgba(15,13,12,.7), transparent);
            }

            .hero-content h1 {
                font-size: 43px;
                letter-spacing: -1.5px;
            }

            .hero-description { font-size: 14px; }

            .shops-section { padding: 35px 0 10px; }
            .shops-title { font-size: 25px; }
            .shop-pill { padding: 12px 17px; }

            .section-top {
                align-items: flex-start;
                flex-direction: column;
            }

            .search-form { width: 100%; }

            .products-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 12px;
            }

            .best-sellers-section { padding: 15px 1% 40px; }
            .best-sellers-heading { align-items: flex-start; }
            .best-seller-item { flex-basis: 78%; min-width: 0; }
            .best-sellers-track { gap: 12px; }

            .product-image-wrap { height: 190px; }
            .product-info { padding: 13px; }
            .product-name { font-size: 17px; }
            .product-description { font-size: 11px; }
            .product-price { font-size: 17px; }

            .intro { padding: 65px 15px 40px; }
            .products-section { padding: 25px 1% 65px; }
        }

        @media (max-width: 480px) {
            .hero-nav {
                grid-template-columns: minmax(0, 1fr);
                gap: 12px;
                padding: 14px 12px;
            }

            .brand {
                grid-column: 1;
                grid-row: 1;
                font-size: 21px !important;
                letter-spacing: 1px;
            }

            .nav-right {
                grid-column: 1;
                grid-row: 2;
                justify-content: flex-start;
                gap: 18px;
            }

            .hero-search {
                grid-column: 1;
                grid-row: 3;
            }
        }

        @media (max-width: 390px) {
            .products-grid { grid-template-columns: 1fr; }
            .best-seller-item { flex-basis: 88%; }
            .product-image-wrap { height: 260px; }
        }

        @media (prefers-reduced-motion: reduce) {
            html { scroll-behavior: auto; }
            .best-sellers-track { scroll-behavior: auto; }
        }
    </style>
</head>

<body>
<div class="page-wrapper">

    <section class="hero">

        <nav class="hero-nav">
            <div class="nav-left">
                <a href="{{ route('accueil') }}">Accueil</a>
                <a href="#produits">Collections</a>
            </div>

            <a href="{{ route('accueil') }}" class="brand">
                LeGrandMarché
            </a>

            <form action="{{ route('accueil') }}" method="GET" class="hero-search">
                <input
                    type="search"
                    name="recherche"
                    value="{{ $recherche }}"
                    placeholder="Rechercher un produit..."
                    aria-label="Rechercher un produit"
                >

                @if($categorieId)
                    <input type="hidden" name="categorie" value="{{ $categorieId }}">
                @endif

                <button type="submit" aria-label="Lancer la recherche">⌕</button>
            </form>

            <div class="nav-right">
                <a href="#categories">Catégories</a>
                <a href="{{ route('panier.index') }}">Panier</a>

                @auth
                    <a href="{{ route('dashboard') }}">Mon espace</a>
                @else
                    <a href="{{ route('login') }}">Connexion</a>
                @endauth
            </div>
        </nav>

        <div class="hero-content">
            <div class="hero-text">

                <div class="hero-kicker">L'élégance du shopping</div>

                <h1>
                    Élevez votre style,<br>
                    adoptez <span>l'élégance.</span>
                </h1>

                <p class="hero-description">
                    Découvrez une sélection de produits et de boutiques
                    réunis au même endroit. Trouvez vos coups de cœur et
                    profitez d'une nouvelle expérience shopping sur
                    LeGrandMarché.
                </p>

                <a href="#produits" class="hero-button">
                    Découvrir la collection <span>→</span>
                </a>
            </div>
        </div>

        <div class="hero-bottom">
            LeGrandMarché — L'élégance du shopping
        </div>

    </section>

    <!-- BOUTIQUES -->

    <section class="shops-section">

        <div class="shops-heading">
            <div class="shops-label">Nos partenaires</div>
            <h2 class="shops-title">Découvrez nos boutiques</h2>
        </div>

        @if(isset($boutiques) && $boutiques->isNotEmpty())

            <div class="shops-list">

                @foreach($boutiques as $boutique)

                    @if($boutique->slug)

                        <a
                            href="{{ route('boutiques.show', $boutique->slug) }}"
                            class="shop-pill"
                        >
                            @if($boutique->logo)
                                <img
                                    src="{{ asset('storage/' . $boutique->logo) }}"
                                    alt="Logo {{ $boutique->nom }}"
                                    class="shop-logo-image"
                                >
                            @else
                                <span class="shop-icon">✦</span>
                            @endif
                            <span>{{ $boutique->nom }}</span>

                            <span class="shop-count">
                                {{ $boutique->produits_count }}
                                {{ $boutique->produits_count > 1 ? 'produits' : 'produit' }}
                            </span>
                            @if($boutique->categorie_boutique)
                                <span class="shop-count">{{ $boutique->categorie_boutique }}</span>
                            @endif
                        </a>

                    @else

                        <span class="shop-pill">
                            @if($boutique->logo)
                                <img
                                    src="{{ asset('storage/' . $boutique->logo) }}"
                                    alt="Logo {{ $boutique->nom }}"
                                    class="shop-logo-image"
                                >
                            @else
                                <span class="shop-icon">✦</span>
                            @endif
                            <span>{{ $boutique->nom }}</span>
                        </span>

                    @endif

                @endforeach

            </div>

        @else

            <p class="no-shops">
                Nos boutiques partenaires arrivent bientôt.
            </p>

        @endif

    </section>

    <!-- INTRODUCTION -->

    <section class="intro">
        <div class="intro-label">L'univers LeGrandMarché</div>
        <h2>Le goût des belles découvertes.</h2>
        <p>
            Plusieurs boutiques, une seule destination.
            Découvrez les produits de nos commerçants partenaires.
        </p>
    </section>

    <section class="best-sellers-section" aria-labelledby="best-sellers-title" aria-roledescription="carrousel">
        <div class="best-sellers-heading">
            <div>
                <div class="section-label">Choisies par nos clients</div>
                <h2 class="section-title" id="best-sellers-title">Meilleures ventes</h2>
                <p class="best-sellers-caption">
                    Classement selon les quantités de produits vendues dans les commandes payées.
                </p>
            </div>
            @if($meilleuresVentes->isNotEmpty())
                <div class="best-sellers-controls" aria-label="Navigation des meilleures ventes">
                    <button class="best-sellers-control" type="button" data-carousel-direction="-1"
                            aria-label="Afficher les produits précédents" aria-controls="best-sellers-track">
                        <span aria-hidden="true">‹</span>
                    </button>
                    <button class="best-sellers-control" type="button" data-carousel-direction="1"
                            aria-label="Afficher les produits suivants" aria-controls="best-sellers-track">
                        <span aria-hidden="true">›</span>
                    </button>
                </div>
            @endif
        </div>

        @if($meilleuresVentes->isNotEmpty())
            <ol class="best-sellers-track" id="best-sellers-track" tabindex="0"
                aria-label="Meilleures ventes, faites défiler horizontalement pour parcourir les produits">
                @foreach($meilleuresVentes as $produit)
                    <li class="best-seller-item">
                        @include('partials.product-card', ['produit' => $produit])
                    </li>
                @endforeach
            </ol>
        @else
            <p class="best-seller-empty">
                Les premières ventes apparaîtront ici dès qu’une commande sera payée.
            </p>
        @endif
    </section>

    <!-- PRODUITS -->

    <section class="products-section" id="produits">

        <div class="section-top">
            <div>
                <div class="section-label">Notre sélection</div>
                <h2 class="section-title">Les collections</h2>
                <p class="section-subtitle">
                    Découvrez les produits proposés par nos boutiques.
                </p>
            </div>

            <form action="{{ route('accueil') }}" method="GET" class="search-form">
                <input
                    type="text"
                    name="recherche"
                    placeholder="Rechercher un produit..."
                    value="{{ request('recherche') }}"
                >

                @if(request('categorie'))
                    <input type="hidden" name="categorie" value="{{ request('categorie') }}">
                @endif

                <button type="submit">Rechercher →</button>
            </form>
        </div>

        @if(request('recherche'))
            <p style="font-size:13px; margin-bottom:20px; color:#b7b7b7;">
                Résultats pour :
                <strong style="color:#ffffff;">{{ request('recherche') }}</strong>
                <a href="{{ route('accueil') }}" style="color:#bd984e; margin-left:10px;">
                    Effacer la recherche
                </a>
            </p>
        @endif

        @if(session('success'))
            <div class="alert">{{ session('success') }}</div>
        @endif

        @if(session('erreur'))
            <div class="alert error">{{ session('erreur') }}</div>
        @endif

        <div class="category-list" id="categories">

            <div class="category-group">
                <a
                    href="{{ route('accueil', ['recherche' => request('recherche')]) }}"
                    class="category-all {{ !$categorieId ? 'active' : '' }}"
                >Toutes les catégories</a>
            </div>

            @foreach($categories as $categorie)
                <div class="category-group">
                    <a
                        href="{{ route('accueil', ['categorie' => $categorie->id, 'recherche' => request('recherche')]) }}"
                        class="category-parent-link {{ $categorieId == $categorie->id ? 'active' : '' }}"
                    >{{ $categorie->nom }}</a>
                    @foreach($categorie->sousCategories as $sousCategorie)
                        <a
                            href="{{ route('accueil', ['categorie' => $sousCategorie->id, 'recherche' => request('recherche')]) }}"
                            class="category-subpill {{ $categorieId == $sousCategorie->id ? 'active' : '' }}"
                        >{{ $sousCategorie->nom }}</a>
                    @endforeach
                </div>
            @endforeach

        </div>

        @if($produits->isNotEmpty())

            <div class="products-grid">

                @foreach($produits as $produit)
                    @include('partials.product-card', ['produit' => $produit])

                @endforeach

            </div>

        @else

            <div class="empty-state">
                <h3>Aucun produit trouvé</h3>

                <p>
                    Essaie avec un autre nom de produit ou une autre catégorie.
                </p>

                <a
                    href="{{ route('accueil') }}"
                    class="product-link"
                    style="max-width:220px; margin:25px auto 0;"
                >
                    Voir tous les produits
                </a>
            </div>

        @endif

    </section>

    <!-- PIED DE PAGE -->

    <footer class="site-footer">

        <div class="footer-brand">LeGrandMarché</div>

        <p>
            L'élégance du shopping.<br>
            Découvrez, explorez et commandez auprès de nos boutiques partenaires.
        </p>

        <div class="footer-bottom">
            © {{ date('Y') }} LeGrandMarché — Tous droits réservés.
        </div>

    </footer>

</div>
<script>
    (() => {
        const track = document.getElementById('best-sellers-track');
        if (!track) return;

        const controls = document.querySelectorAll('[data-carousel-direction]');
        const updateControls = () => {
            const maxScroll = track.scrollWidth - track.clientWidth;
            controls.forEach((button) => {
                const direction = Number(button.dataset.carouselDirection);
                button.disabled = direction < 0
                    ? track.scrollLeft <= 1
                    : track.scrollLeft >= maxScroll - 1;
            });
        };

        controls.forEach((button) => {
            button.addEventListener('click', () => {
                const firstCard = track.querySelector('.best-seller-item');
                const gap = Number.parseFloat(getComputedStyle(track).columnGap) || 0;
                const amount = (firstCard?.getBoundingClientRect().width || track.clientWidth) + gap;
                track.scrollBy({
                    left: amount * Number(button.dataset.carouselDirection),
                    behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth'
                });
            });
        });

        track.addEventListener('scroll', updateControls, { passive: true });
        window.addEventListener('resize', updateControls);
        updateControls();
    })();
</script>
</body>
</html>
