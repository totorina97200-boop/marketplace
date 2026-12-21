
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ config('app.name') }}</title>

    <!-- Styles Laravel -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <style>
        :root {
            --ma-black: #111111;
            --ma-dark: #1c1c1c;
            --ma-card: #202020;
            --ma-gold: #bd984e;
            --ma-gold-hover: #d6b36a;
            --ma-white: #ffffff;
            --ma-muted: #afafaf;
            --ma-border: #333333;
        }

        html, body {
            background: var(--ma-black) !important;
            color: var(--ma-white);
            font-family: "Segoe UI", Arial, sans-serif;
        }

        body {
            margin: 0;
        }

        .ma-site-shell {
            min-height: 100vh;
            background: var(--ma-black) !important;
            color: var(--ma-white);
        }

        .ma-page-header {
            background: var(--ma-black) !important;
            border-bottom: 1px solid var(--ma-border) !important;
            color: var(--ma-white) !important;
        }

        .ma-page-header * {
            color: var(--ma-white);
        }

        main {
            min-height: 70vh;
            background: var(--ma-black);
            color: var(--ma-white);
        }

        /* Surfaces et cartes */
        main .bg-white,
        main .card,
        main .dashboard-section,
        main .notification-item,
        main .categories-card,
        main .category-card,
        main .formulaire {
            background: var(--ma-card) !important;
            color: var(--ma-white) !important;
            border-color: var(--ma-border) !important;
        }

        main h1,
        main h2,
        main h3,
        main h4,
        main h5,
        main label,
        main p,
        main li,
        main td,
        main th,
        main strong {
            color: var(--ma-white);
        }

        main h1,
        main h2,
        main h3,
        main h4,
        main h5,
        main h6 {
            font-family: "Segoe UI", Arial, sans-serif !important;
        }

        main .text-gray-500,
        main .text-gray-600,
        main .text-gray-700,
        main .text-gray-800,
        main .text-gray-900 {
            color: var(--ma-muted) !important;
        }

        main a {
            transition: .2s ease;
        }

        main a:not(.dashboard-button):not([class*="bg-"]) {
            color: var(--ma-gold);
        }

        main a:hover {
            color: var(--ma-gold-hover);
        }

        main input:not([type="checkbox"]),
        main select,
        main textarea {
            background: #151515 !important;
            color: white !important;
            border: 1px solid var(--ma-border) !important;
        }

        main input[type="checkbox"] {
            appearance: auto !important;
            accent-color: var(--ma-gold);
            width: 1rem;
            height: 1rem;
            cursor: pointer;
        }

        main input::placeholder,
        main textarea::placeholder {
            color: var(--ma-muted) !important;
        }

        main option {
            background: #151515;
            color: white;
        }

        main table {
            color: white;
            border-color: var(--ma-border);
        }

        main th,
        main td {
            border-color: var(--ma-border);
        }

        main hr {
            border-color: var(--ma-border);
        }

        .ma-footer {
            background: #0b0b0b;
            color: white;
            border-top: 1px solid var(--ma-border);
            margin-top: 50px;
        }

        .ma-footer h2 {
            color: var(--ma-gold);
            font-family: "Segoe UI", Arial, sans-serif;
            letter-spacing: 2px;
        }

        .ma-footer p {
            color: #bdbdbd;
        }

        .ma-footer-links {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 12px;
            max-width: 64rem;
            margin: 20px auto 0;
        }

        .ma-footer-links a {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            max-width: 100%;
            padding: 10px 16px;
            border: 1px solid #55452e;
            border-radius: 9999px;
            background: #161616;
            color: var(--ma-gold) !important;
            text-align: center;
            text-decoration: none;
            overflow-wrap: anywhere;
            transition: background-color 150ms ease, border-color 150ms ease, color 150ms ease;
        }

        .ma-footer-links a:hover,
        .ma-footer-links a:focus-visible {
            border-color: var(--ma-gold);
            background: #292116;
            color: var(--ma-gold-hover) !important;
        }

        .ma-footer .copyright {
            color: #777777;
            font-size: 11px;
            margin-top: 20px;
        }

        @media (max-width: 640px) {
            .ma-footer-links a {
                flex: 1 1 100%;
            }
        }

        main .dashboard-page,
        main .categories-page,
        main .category-page,
        main .produits-page,
        main .ajout-page,
        main [style*="background:#faf8f5"],
        main [style*="background: #faf8f5"],
        main [style*="background:#f5f0e8"],
        main [style*="background: #f5f0e8"],
        main [style*="background-color: #f5f0e8"],
        main [style*="background: #f7f6f3"] {
            background: var(--ma-black) !important;
            color: var(--ma-white) !important;
        }

        main .dashboard-section,
        main .category-card,
        main .categories-card,
        main .produit-card,
        main .produits-vide,
        main .formulaire,
        main [style*="background:white"],
        main [style*="background: white"],
        main [style*="background: #fff"],
        main [style*="background:#fff"] {
            background: var(--ma-card) !important;
            color: var(--ma-white) !important;
            border-color: var(--ma-border) !important;
        }

        main .produits-intro,
        main .ajout-intro {
            background: linear-gradient(120deg, #1c1c1c, #292116) !important;
            border: 1px solid #55452e;
        }

        main .produits-intro h1,
        main .produits-intro p,
        main .ajout-intro h1,
        main .ajout-intro p,
        main .category-title,
        main .categories-title,
        main .produits-entete h3,
        main .produit-contenu h4,
        main .champ label,
        main .form-group label,
        main [style*="color:#44352b"],
        main [style*="color: #44352b"],
        main [style*="color:#29251f"],
        main [style*="color: #29251f"],
        main [style*="color:#51402c"],
        main [style*="color: #51402c"],
        main [class*="text-[#44352b]"],
        main [class*="text-[#76533b]"],
        main [class*="text-[#29251f]"] {
            color: var(--ma-white) !important;
        }

        main .category-description,
        main .categories-description,
        main .section-description,
        main .produits-intro p,
        main .ajout-intro p,
        main .champ .aide,
        main .form-group .category-description {
            color: var(--ma-muted) !important;
        }

        main .dashboard-header span,
        main .dashboard-header h2,
        main .dashboard-section h3,
        main .section-icon,
        main .notification-link,
        main .produit-prix,
        main .produit-stock,
        main .categories-page .edit-button,
        main .category-page .back-button,
        main .bouton-annuler,
        main [style*="color:#76533b"],
        main [style*="color: #76533b"],
        main [style*="color:#76533b;"],
        main [style*="color: #76533b;"],
        main [style*="color:#9b713f"],
        main [style*="color: #9b713f"],
        main [class*="text-[#76533b]"],
        main [class*="text-[#9b713f]"] {
            color: var(--ma-gold) !important;
        }

        main .dashboard-button,
        main .button-gold,
        main .bouton-ajouter,
        main .bouton-enregistrer,
        main .save-button,
        main .add-button,
        main [style*="background:#76533b"],
        main [style*="background: #76533b"],
        main [style*="background:#9b713f"],
        main [style*="background: #9b713f"],
        main [style*="background-color: #76533b"],
        main [style*="background-color:#76533b"] {
            background: var(--ma-gold) !important;
            border-color: var(--ma-gold) !important;
            color: #111111 !important;
        }

        main .dashboard-button:hover,
        main .bouton-ajouter:hover,
        main .bouton-enregistrer:hover,
        main .save-button:hover,
        main [style*="background:#76533b"]:hover,
        main [style*="background: #76533b"]:hover {
            background: var(--ma-gold-hover) !important;
            border-color: var(--ma-gold-hover) !important;
            color: #111111 !important;
        }

        main .admin-section {
            background: var(--ma-surface) !important;
            border-color: var(--ma-border) !important;
        }

        main .admin-section h3 {
            color: var(--ma-white) !important;
        }

        main .section-icon {
            background: #332a1b !important;
        }

        main .notification-item,
        main .notification-item.unread {
            background: var(--ma-card) !important;
            border-color: var(--ma-border) !important;
        }

        main .notification-item.unread {
            border-left-color: var(--ma-gold) !important;
        }

        main .notification-item strong,
        main .notification-item p {
            color: var(--ma-white) !important;
        }

        main .produits-grille .produit-card,
        main .produits-vide,
        main .category-card,
        main .categories-card,
        main .formulaire {
            border: 1px solid var(--ma-border) !important;
            box-shadow: 0 16px 38px #00000030 !important;
        }

        main .produit-photo,
        main .photo-vide {
            background: #252525 !important;
        }

        main .produit-stock {
            background: #332a1b !important;
        }

        main .bouton-modifier {
            background: #29251f !important;
            color: var(--ma-white) !important;
        }

        main .bouton-modifier:hover {
            background: var(--ma-gold) !important;
            color: #111111 !important;
        }

        main .bouton-supprimer {
            background: #592a28 !important;
            color: #ffd1ce !important;
        }

        main .categories-table th {
            background: #292116 !important;
            color: var(--ma-gold-hover) !important;
        }

        main [class*="bg-[#76533b]"] {
            background: var(--ma-gold) !important;
        }

        main [style*="background:#fff3cd"],
        main [style*="background: #fff3cd"] {
            background: #332a1b !important;
            color: var(--ma-gold-hover) !important;
            border: 1px solid #6f5930;
        }

        main [style*="background:#252525"],
        main [style*="background: #252525"] {
            background: var(--ma-card) !important;
        }

        main [style*="color:#856404"],
        main [style*="color: #856404"] {
            color: var(--ma-gold-hover) !important;
        }

        main .categories-table td,
        main .categories-table th {
            border-color: var(--ma-border) !important;
        }

        main .categories-table tr:hover,
        main .categories-table tr:hover td {
            background: #292929 !important;
        }

        main .category-page .back-button {
            background: #292929 !important;
            color: var(--ma-white) !important;
        }

        main .category-page .back-button:hover {
            border-color: var(--ma-gold) !important;
            color: var(--ma-gold) !important;
        }

        main .produits-vide h3,
        main .produits-vide p,
        main .categories-page .empty-message {
            color: var(--ma-muted) !important;
        }

        main .produits-vide h3 {
            color: var(--ma-white) !important;
        }

        main [style*="background:#f3eadf"],
        main [style*="background: #f3eadf"],
        main [style*="background: #f8f3ed"],
        main [style*="background:#f8f3ed"],
        main [style*="background: #fffdfa"] {
            background: #252525 !important;
            color: var(--ma-white) !important;
        }

        main [style*="border-bottom:1px solid #eee"],
        main [style*="border-top:1px solid #eee"] {
            border-color: var(--ma-border) !important;
        }

        main [style*="color:#76533b"],
        main [style*="color: #76533b"],
        main [style*="color:#76533b;"],
        main [style*="color: #76533b;"],
        main [style*="color:#9b713f"],
        main [style*="color: #9b713f"],
        main [class*="text-[#76533b]"],
        main [class*="text-[#9b713f]"] {
            color: var(--ma-gold) !important;
        }

        main [style*="color:#aaaaaa"],
        main [style*="color: #aaaaaa"],
        main [style*="color:#555"],
        main [style*="color: #555"],
        main [style*="color:#777"],
        main [style*="color: #777"],
        main [style*="color:#b7b7b7"],
        main [style*="color: #b7b7b7"] {
            color: var(--ma-muted) !important;
        }

        main .overflow-x-auto {
            max-width: 100%;
        }

        [x-cloak] {
            display: none !important;
        }

        @media (max-width: 700px) {
            main .categories-card,
            main .category-card,
            main .formulaire {
                padding: 20px !important;
            }

            main table {
                min-width: 620px;
            }

            main .flex.justify-between {
                flex-wrap: wrap;
            }

            main [style*="display:flex; justify-content:space-between; gap:15px;"],
            main [style*="display:flex; justify-content:space-between; align-items:center; gap:15px;"],
            main [style*="display:flex; justify-content:space-between; gap:10px;"] {
                flex-wrap: wrap;
                align-items: flex-start;
            }

            main .whitespace-nowrap,
            main p[style*="white-space:nowrap"],
            main p[style*="white-space: nowrap"] {
                white-space: normal !important;
            }
        }
    </style>
</head>

<body>

    <div class="ma-site-shell">

        <!-- Navigation -->
        @include('layouts.navigation')

        <!-- En-tête -->
        @isset($header)
            <header class="ma-page-header">
                <div class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8">
                    {{ $header }}
                </div>
            </header>
        @endisset

        <!-- Contenu -->
        <main>
            {{ $slot }}
        </main>

        <!-- Pied de page -->
        <footer class="ma-footer">
            <div class="max-w-7xl mx-auto px-6 py-10 text-center">

                <h2 class="text-xl font-bold mb-3">
                    {{ config('app.name') }}
                </h2>

                <p class="text-sm">
                    @if($siteConfiguration?->description)
                        {{ $siteConfiguration->description }}
                    @else
                        Votre marketplace, vos commerces, vos envies.
                    @endif
                </p>

                <a href="{{ route('contact.show') }}" class="inline-block mt-4 text-sm font-semibold">
                    Contact
                </a>
                <nav class="ma-footer-links" aria-label="Informations juridiques">
                    <a href="{{ route('legal.index') }}">Informations juridiques</a>
                    @foreach($publishedLegalDocuments as $legalDocument)
                        <a href="{{ route('legal.show', $legalDocument->slug) }}">{{ $legalDocument->title }}</a>
                    @endforeach
                    <a href="{{ route('legal.data-requests.create') }}">Demandes relatives aux données</a>
                    <a href="{{ route('preferences.cookies') }}">Préférences cookies</a>
                    @auth
                        <a href="{{ route('preferences.consents') }}">Historique des consentements</a>
                    @endauth
                </nav>

                <p class="copyright">
                    © {{ date('Y') }} {{ config('app.name') }}. Tous droits réservés.
                </p>

            </div>
        </footer>

    </div>

    @include('components.cookie-consent-banner')

</body>
</html>
