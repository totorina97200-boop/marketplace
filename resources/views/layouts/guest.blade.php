
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ config('app.name') }}</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        body.ma-guest-layout {
            background: #111111 !important;
            color: #ffffff;
            font-family: "Segoe UI", Arial, sans-serif;
        }

        .ma-guest-page {
            background:
                radial-gradient(ellipse at top, #292116 0, #111111 48rem) !important;
            color: #ffffff;
        }

        .ma-guest-brand {
            color: #bd984e !important;
        }

        .ma-guest-card {
            background: #202020 !important;
            border: 1px solid #333333;
            box-shadow: 0 24px 70px #00000055 !important;
        }

        .ma-guest-page h2,
        .ma-guest-page label,
        .ma-guest-page .text-\[\#44352b\] {
            color: #ffffff !important;
        }

        .ma-guest-page p,
        .ma-guest-page .text-gray-500,
        .ma-guest-page .text-gray-600 {
            color: #afafaf !important;
        }

        .ma-guest-page a,
        .ma-guest-page .text-\[\#9b713f\] {
            color: #bd984e !important;
        }

        .ma-guest-page input:not([type="checkbox"]) {
            background: #151515 !important;
            border-color: #333333 !important;
            color: #ffffff !important;
        }

        .ma-guest-page input::placeholder {
            color: #afafaf !important;
        }

        .ma-guest-page input[type="checkbox"] {
            accent-color: #bd984e;
        }

        .ma-guest-page .ma-footer-links {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 10px;
            max-width: 48rem;
            margin: 1rem auto 0;
        }

        .ma-guest-page .ma-footer-links a {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 40px;
            max-width: 100%;
            padding: 8px 14px;
            border: 1px solid #55452e;
            border-radius: 9999px;
            background: #161616;
            color: #bd984e !important;
            text-align: center;
            text-decoration: none;
            overflow-wrap: anywhere;
        }

        @media (max-width: 640px) {
            .ma-guest-page .ma-footer-links a {
                flex: 1 1 100%;
            }
        }

        .ma-guest-page button[type="submit"] {
            background: #bd984e !important;
            color: #111111 !important;
        }

        .ma-guest-page button[type="submit"]:hover {
            background: #d6b36a !important;
        }

        .ma-guest-page .border-gray-200 {
            border-color: #333333 !important;
        }
    </style>
</head>

<body class="ma-guest-layout font-sans antialiased">

    <div class="min-h-screen flex flex-col items-center justify-center px-4 py-10 ma-guest-page">

        <!-- Logo et accueil -->
        <div class="mb-8 text-center">
            <a href="{{ route('accueil') }}" class="inline-block">
                @if($siteLogoUrl)
                    <img src="{{ $siteLogoUrl }}" alt="{{ config('app.name') }}" class="mx-auto mb-2 max-h-16 max-w-48 object-contain">
                @else
                    <div class="text-4xl mb-2">🏪</div>
                @endif

                <h1 class="text-2xl font-bold ma-guest-brand">
                    {{ config('app.name') }}
                </h1>
            </a>

            <p class="text-sm mt-2">
                Votre marketplace, vos commerces, vos envies.
            </p>
        </div>

        <!-- Carte principale -->
        <div class="w-full sm:max-w-md shadow-xl rounded-2xl overflow-hidden ma-guest-card">

            <div class="h-1 bg-[#bd984e]"></div>

            <div class="px-6 py-8 sm:px-8">
                {{ $slot }}
            </div>

        </div>

        <!-- Retour à l'accueil -->
        <div class="mt-6 text-center">
            <a href="{{ route('accueil') }}"
               class="text-sm font-semibold">
                ← Retour à l'accueil
            </a>
        </div>

        <!-- Copyright -->
        <p class="text-xs mt-6">
            © {{ date('Y') }} {{ config('app.name') }}. Tous droits réservés.
        </p>
        <nav class="ma-footer-links text-xs" aria-label="Documents juridiques publiés">
            @foreach($publishedLegalDocuments as $legalDocument)
                <a href="{{ route('legal.show', $legalDocument->slug) }}">{{ $legalDocument->title }}</a>
            @endforeach
        </nav>

    </div>

    @include('components.cookie-consent-banner')

</body>
</html>
