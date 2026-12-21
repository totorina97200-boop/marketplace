
<nav x-data="{ open: false }" class="ma-navigation">
    @php
        $nombreArticlesPanier = collect(session('panier', []))->sum('quantite');
    @endphp
    @auth
        @php
            $nombreMessagesNonLus = \App\Models\Message::query()
                ->whereNull('read_at')
                ->where('sender_id', '!=', auth()->id())
                ->whereHas('conversation', function ($query) {
                    $query->where('client_id', auth()->id())
                        ->orWhereHas('boutique', fn ($boutique) => $boutique
                            ->where('user_id', auth()->id()));
                })
                ->count();
            $nombreNotificationsNonLues = auth()->user()->unreadNotifications()->count();
        @endphp
    @endauth

    <style>
        .ma-navigation {
            position: relative;
            z-index: 50;
            font-family: "Segoe UI", Arial, sans-serif;
        }

        .ma-topbar {
            background: #171717;
            color: #d4b574;
            text-align: center;
            padding: 9px 15px;
            font-size: 10px;
            letter-spacing: 2px;
            text-transform: uppercase;
        }

        .ma-nav-main {
            background: #fff;
            border-bottom: 1px solid #eae7e0;
        }

        .ma-nav-inner {
            max-width: 1400px;
            min-height: 100px;
            margin: auto;
            padding: 0 35px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 30px;
        }

        .ma-logo {
            display: flex;
            flex-direction: column;
            text-decoration: none;
            flex-shrink: 0;
        }

        .ma-logo-main {
            color: #171717;
            font-family: "Segoe UI", Arial, sans-serif;
            font-size: 25px;
            font-weight: 700;
            letter-spacing: 2px;
        }

        .ma-logo-main span {
            color: #b18b4b;
        }

        .ma-logo-sub {
            color: #999;
            font-size: 9px;
            letter-spacing: 3px;
            text-transform: uppercase;
            margin-top: 5px;
        }

        .ma-desktop-menu {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 23px;
        }

        .ma-nav-link {
            color: #292929;
            font-size: 12px;
            font-weight: 600;
            text-decoration: none;
            white-space: nowrap;
            transition: .2s;
        }

        .ma-nav-link:hover {
            color: #b18b4b;
        }

        .ma-nav-cta {
            background: #171717;
            color: white !important;
            padding: 13px 19px;
            font-size: 10px;
            letter-spacing: 1px;
            text-transform: uppercase;
            text-decoration: none;
            transition: .25s;
            white-space: nowrap;
        }

        .ma-nav-cta:hover {
            background: #b18b4b;
        }

        .ma-profile {
            display: flex;
            align-items: center;
            gap: 14px;
            border-left: 1px solid #e7e4dd;
            padding-left: 20px;
        }

        .ma-logout {
            background: transparent;
            border: 1px solid #d8d3c9;
            color: #333;
            padding: 11px 14px;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 1px;
            text-transform: uppercase;
            cursor: pointer;
            transition: .2s;
        }

        .ma-logout:hover {
            background: #171717;
            color: white;
            border-color: #171717;
        }

        .ma-cart {
            display: flex;
            align-items: center;
            gap: 7px;
        }

        .ma-cart-count,
        .ma-message-count {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 18px;
            height: 18px;
            padding: 0 5px;
            border-radius: 999px;
            background: #bd984e;
            color: #111111;
            font-size: 10px;
            font-weight: 700;
            line-height: 1;
            vertical-align: middle;
        }

        .ma-notification {
            position: relative;
            display: inline-flex;
            align-items: center;
            color: #292929;
            text-decoration: none;
        }

        .ma-notification-count {
            position: absolute;
            top: -9px;
            right: -10px;
            min-width: 18px;
            height: 18px;
            border-radius: 50%;
            background: #b18b4b;
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 10px;
            font-weight: 700;
            padding: 0 4px;
        }

        .ma-mobile-button {
            display: none;
            background: white;
            border: 1px solid #dedbd4;
            color: #171717;
            padding: 10px;
            cursor: pointer;
        }

        .ma-mobile-menu {
            display: none;
            background: white;
            border-top: 1px solid #eee;
            padding: 22px 25px;
            box-shadow: 0 12px 25px #00000012;
        }

        .ma-mobile-menu a {
            display: block;
            padding: 13px 0;
            color: #252525;
            text-decoration: none;
            font-size: 13px;
            font-weight: 600;
            border-bottom: 1px solid #f0eee9;
        }

        .ma-mobile-menu a:hover {
            color: #b18b4b;
        }

        .ma-mobile-menu .ma-mobile-cta {
            background: #171717;
            color: white;
            text-align: center;
            margin-top: 15px;
            padding: 14px;
            border: 0;
        }

        .ma-mobile-menu form {
            margin-top: 15px;
        }

        .ma-mobile-menu form button {
            width: 100%;
            padding: 14px;
            background: #171717;
            color: white;
            border: 0;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 1px;
            text-transform: uppercase;
            cursor: pointer;
        }

        [x-cloak] {
            display: none !important;
        }

        @media(max-width: 1100px) {
            .ma-nav-inner {
                padding: 0 22px;
            }

            .ma-desktop-menu {
                gap: 13px;
            }

            .ma-nav-link {
                font-size: 11px;
            }

            .ma-profile {
                padding-left: 12px;
                gap: 9px;
            }
        }

        @media(max-width: 900px) {
            .ma-nav-inner {
                min-height: 82px;
            }

            .ma-desktop-menu {
                display: none;
            }

            .ma-mobile-button {
                display: block;
            }

            .ma-mobile-menu {
                display: block;
            }
        }

        @media(max-width: 500px) {
            .ma-topbar {
                font-size: 8px;
                letter-spacing: 1px;
            }

            .ma-nav-inner {
                min-height: 75px;
                padding: 0 17px;
            }

            .ma-logo-main {
                font-size: 19px;
            }

            .ma-logo-sub {
                font-size: 8px;
                letter-spacing: 2px;
            }
        }

        .ma-topbar {
            background: #0b0b0b;
            color: #d6b36a;
        }

        .ma-nav-main,
        .ma-mobile-menu {
            background: #111111;
            border-color: #333333;
        }

        .ma-nav-inner {
            min-height: 82px;
        }

        .ma-logo-main,
        .ma-nav-link,
        .ma-notification,
        .ma-mobile-menu a {
            color: #ffffff;
        }

        .ma-logo-main span,
        .ma-logo-sub {
            color: #bd984e;
        }

        .ma-nav-link:hover,
        .ma-mobile-menu a:hover {
            color: #d6b36a;
        }

        .ma-nav-cta,
        .ma-mobile-menu .ma-mobile-cta,
        .ma-mobile-menu form button {
            background: #bd984e;
            color: #111111 !important;
        }

        .ma-nav-cta:hover,
        .ma-mobile-menu .ma-mobile-cta:hover,
        .ma-mobile-menu form button:hover {
            background: #d6b36a;
            color: #111111 !important;
        }

        .ma-profile {
            border-color: #333333;
        }

        .ma-logout,
        .ma-mobile-button {
            background: #202020;
            border-color: #333333;
            color: #ffffff;
        }

        .ma-logout:hover {
            background: #bd984e;
            border-color: #bd984e;
            color: #111111;
        }

        .ma-mobile-menu a {
            border-color: #333333;
        }

        .ma-nav-search {
            display: flex;
            align-items: center;
            width: min(280px, 26vw);
            min-width: 180px;
            height: 42px;
            border: 1px solid #333333;
            border-radius: 999px;
            background: #202020;
            overflow: hidden;
        }

        .ma-nav-search input {
            min-width: 0;
            flex: 1;
            border: 0 !important;
            outline: 0;
            padding: 0 14px;
            background: transparent !important;
            color: #ffffff !important;
            font: inherit;
            font-size: 12px;
        }

        .ma-nav-search input::placeholder {
            color: #afafaf;
        }

        .ma-nav-search button {
            align-self: stretch;
            padding: 0 15px;
            border: 0;
            background: #bd984e;
            color: #111111;
            font-weight: 700;
            cursor: pointer;
        }

        .ma-nav-search button:hover {
            background: #d6b36a;
        }

        .ma-mobile-search {
            width: 100%;
            margin: 0 0 10px;
        }

        @media(max-width: 1100px) and (min-width: 901px) {
            .ma-nav-search {
                min-width: 145px;
                width: 19vw;
            }
        }

        @media(max-width: 1100px) and (min-width: 901px) {
            .ma-nav-inner {
                min-height: 78px;
            }

            .ma-desktop-menu {
                display: none;
            }

            .ma-mobile-button {
                display: block;
            }

            .ma-nav-search:not(.ma-mobile-search) {
                display: none;
            }
        }

        @media(max-width: 900px) {
            .ma-nav-inner {
                min-height: 78px;
            }

            .ma-nav-search:not(.ma-mobile-search) {
                display: none;
            }
        }
    </style>

    <!-- BANDEAU NOIR -->
    <div class="ma-topbar">
        Bienvenue chez {{ config('app.name') }} — Découvrez nos boutiques
    </div>

    <!-- NAVIGATION PRINCIPALE -->
    <div class="ma-nav-main">

        <div class="ma-nav-inner">

            <!-- LOGO -->
            <a href="{{ route('accueil') }}" class="ma-logo">
                @if($siteLogoUrl)
                    <img src="{{ $siteLogoUrl }}" alt="{{ config('app.name') }}" class="ma-logo-main max-h-12 max-w-48 object-contain">
                @else
                    <span class="ma-logo-main">{{ config('app.name') }}</span>
                @endif

                <span class="ma-logo-sub">
                    L'élégance du shopping
                </span>
            </a>

            <form action="{{ route('accueil') }}" method="GET" class="ma-nav-search">
                <input
                    type="search"
                    name="recherche"
                    value="{{ request('recherche') }}"
                    placeholder="Rechercher un produit..."
                    aria-label="Rechercher un produit"
                >
                <button type="submit" aria-label="Lancer la recherche">⌕</button>
            </form>

            <!-- MENU ORDINATEUR -->
            <div class="ma-desktop-menu">

                <a href="{{ route('accueil') }}" class="ma-nav-link">
                    Accueil
                </a>

                <a href="{{ route('contact.show') }}" class="ma-nav-link">
                    Contact
                </a>

                @auth

                    <a href="{{ route('dashboard') }}" class="ma-nav-link">
                        Mon espace
                    </a>

                    <a href="{{ route('panier.index') }}" class="ma-nav-link ma-cart">
                        <svg width="19" height="19" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"
                                  d="M3 3h2l2.4 12.2a2 2 0 002 1.6h8.8a2 2 0 002-1.6L22 7H6"/>
                            <circle cx="10" cy="20" r="1"/>
                            <circle cx="18" cy="20" r="1"/>
                        </svg>
                        @if($nombreArticlesPanier > 0)
                            <span class="ma-cart-count">{{ $nombreArticlesPanier }}</span>
                        @endif
                        Panier
                    </a>

                    <a href="{{ route('commandes.index') }}" class="ma-nav-link">
                        Mes commandes
                    </a>

                    <a href="{{ route('favoris.index') }}" class="ma-nav-link">
                        Favoris
                    </a>

                    <a href="{{ route('messages.index') }}" class="ma-nav-link" title="Messagerie privée">
                        Messages
                        @if($nombreMessagesNonLus > 0)
                            <span class="ma-message-count">{{ $nombreMessagesNonLus }}</span>
                        @endif
                    </a>

                    <a href="{{ route('dashboard') }}#notifications"
                       class="ma-notification"
                       title="Notifications">

                        <svg width="21" height="21" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"
                                  d="M18 8a6 6 0 00-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/>
                            <path stroke-width="1.6" stroke-linecap="round" d="M10 21h4"/>
                        </svg>

                        @if($nombreNotificationsNonLues > 0)
                            <span class="ma-notification-count">{{ $nombreNotificationsNonLues }}</span>
                        @endif
                    </a>

                    @if(auth()->user()->role === 'admin')

                        <a href="{{ route('admin.site-configuration.index') }}" class="ma-nav-link">
                            Configuration générale
                        </a>
                        <a href="{{ route('admin.legal.index') }}" class="ma-nav-link">
                            Gestion juridique
                        </a>
                        <a href="{{ route('admin.users.index') }}" class="ma-nav-link">
                            Gestion des utilisateurs
                        </a>
                        <a href="{{ route('admin.notifications.email-templates.index') }}" class="ma-nav-link">
                            Modèles de courriels
                        </a>
                        <a href="{{ route('admin.demandes') }}" class="ma-nav-link">
                            Administration
                        </a>
                        <a href="{{ route('admin.carousel.index') }}" class="ma-nav-link">
                            Carrousel
                        </a>
                        <a href="{{ route('admin.contact.index') }}" class="ma-nav-link">
                            Gestion de la page Contact
                        </a>
                        <a href="{{ route('admin.produits.index') }}" class="ma-nav-link">
                            Produits et variantes
                        </a>
                        <a href="{{ route('admin.livraisons.index') }}" class="ma-nav-link">
                            Livraisons
                        </a>
                        <a href="{{ route('admin.livraisons.configuration') }}" class="ma-nav-link">
                            Tarifs livraison
                        </a>

                    @elseif(auth()->user()->role !== 'commercant')

                        <a href="{{ route('commercant.demande') }}" class="ma-nav-link">
                            Devenir commerçant
                        </a>

                    @endif

                    <div class="ma-profile">

                        <a href="{{ route('profile.edit') }}" class="ma-nav-link">
                            {{ auth()->user()->name }}
                        </a>

                        <form method="POST" action="{{ route('logout') }}">
                            @csrf

                            <button type="submit" class="ma-logout">
                                Déconnexion
                            </button>
                        </form>

                    </div>

                @else

                    <a href="{{ route('login') }}" class="ma-nav-link">
                        Connexion
                    </a>

                    <a href="{{ route('register') }}" class="ma-nav-cta">
                        Créer un compte
                    </a>

                @endauth

            </div>

            <!-- BOUTON MOBILE -->
            <button @click="open = !open"
                    type="button"
                    class="ma-mobile-button"
                    aria-label="Ouvrir le menu">

                <svg x-show="!open" width="25" height="25" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-width="1.7" stroke-linecap="round"
                          d="M4 6h16M4 12h16M4 18h16"/>
                </svg>

                <svg x-show="open" x-cloak width="25" height="25" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-width="1.7" stroke-linecap="round"
                          d="M6 18L18 6M6 6l12 12"/>
                </svg>

            </button>

        </div>

    </div>

    <!-- MENU MOBILE -->
    <div x-show="open"
         x-cloak
         x-transition
         @click.outside="open = false"
         class="ma-mobile-menu">

        <a @click="open = false" href="{{ route('accueil') }}">
            Accueil
        </a>

        <a @click="open = false" href="{{ route('contact.show') }}">
            Contact
        </a>

        <form action="{{ route('accueil') }}" method="GET" class="ma-nav-search ma-mobile-search">
            <input
                type="search"
                name="recherche"
                value="{{ request('recherche') }}"
                placeholder="Rechercher un produit..."
                aria-label="Rechercher un produit"
            >
            <button type="submit" aria-label="Lancer la recherche">⌕</button>
        </form>

        @auth

            <a @click="open = false" href="{{ route('dashboard') }}">
                Mon espace
            </a>

            <a @click="open = false" href="{{ route('panier.index') }}">
                Mon panier
                @if($nombreArticlesPanier > 0)
                    <span class="ma-cart-count">{{ $nombreArticlesPanier }}</span>
                @endif
            </a>

            <a @click="open = false" href="{{ route('commandes.index') }}">
                Mes commandes
            </a>

            <a @click="open = false" href="{{ route('favoris.index') }}">
                Mes favoris
            </a>

            <a @click="open = false" href="{{ route('messages.index') }}">
                Messages
                @if($nombreMessagesNonLus > 0)
                    <span class="ma-message-count" style="margin-left:7px;">
                        {{ $nombreMessagesNonLus }}
                    </span>
                @endif
            </a>

            <a @click="open = false" href="{{ route('dashboard') }}#notifications">
                Notifications

                @if($nombreNotificationsNonLues > 0)
                    <span class="ma-notification-count" style="position:static;display:inline-flex;margin-left:7px;">{{ $nombreNotificationsNonLues }}</span>
                @endif
            </a>

            @if(auth()->user()->role === 'admin')

                <a @click="open = false" href="{{ route('admin.site-configuration.index') }}">
                    Configuration générale
                </a>
                <a @click="open = false" href="{{ route('admin.legal.index') }}">
                    Gestion juridique
                </a>
                <a @click="open = false" href="{{ route('admin.users.index') }}">
                    Gestion des utilisateurs
                </a>
                <a @click="open = false" href="{{ route('admin.notifications.email-templates.index') }}">
                    Modèles de courriels
                </a>
                <a @click="open = false" href="{{ route('admin.demandes') }}">
                    Administration
                </a>
                <a @click="open = false" href="{{ route('admin.carousel.index') }}">
                    Carrousel
                </a>
                <a @click="open = false" href="{{ route('admin.contact.index') }}">
                    Gestion de la page Contact
                </a>
                <a @click="open = false" href="{{ route('admin.produits.index') }}">
                    Produits et variantes
                </a>
                <a @click="open = false" href="{{ route('admin.livraisons.index') }}">
                    Collectes et colis
                </a>
                <a @click="open = false" href="{{ route('admin.livraisons.configuration') }}">
                    Zones et tarifs
                </a>

            @elseif(auth()->user()->role !== 'commercant')

                <a @click="open = false" href="{{ route('commercant.demande') }}">
                    Devenir commerçant
                </a>

            @endif

            <a @click="open = false" href="{{ route('profile.edit') }}">
                Mon profil — {{ auth()->user()->name }}
            </a>

            <form method="POST" action="{{ route('logout') }}">
                @csrf

                <button type="submit">
                    Déconnexion
                </button>
            </form>

        @else

            <a @click="open = false" href="{{ route('login') }}">
                Connexion
            </a>

            <a @click="open = false"
               href="{{ route('register') }}"
               class="ma-mobile-cta">
                Créer un compte
            </a>

        @endauth

    </div>

</nav>
