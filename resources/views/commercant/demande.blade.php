
<x-app-layout>
    <style>
        .marketplace-store-form input:not([type="checkbox"]):not([type="file"]),
        .marketplace-store-form textarea,
        .marketplace-store-form select {
            background: #111 !important;
            border-color: #444 !important;
            color: #fff !important;
        }
    </style>
    <x-slot name="header">
        <h2 class="font-semibold text-xl leading-tight" style="color: #bd984e;">
            🏪 Devenir commerçant
        </h2>
    </x-slot>

    <div class="py-12" style="background: #111; min-height: 80vh;color:#fff;">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8">

            <div class="rounded-2xl shadow-sm p-6 sm:p-8" style="background:#1c1c1c;border:1px solid #333;">

                <div class="text-center mb-8">
                    <div class="text-5xl mb-4">🏪</div>

                    <h1 class="text-2xl font-bold" style="color: #bd984e;">
                        Rejoins notre marketplace !
                    </h1>

                    <p class="text-gray-500 mt-2">
                        Présente-nous ta boutique et propose tes produits à nos clients.
                    </p>
                </div>

                @if(session('success'))
                    <div class="p-4 mb-5 rounded-xl"
                         style="background: #e8f5e9; color: #256029;">
                        {{ session('success') }}
                    </div>
                @endif

                @if(session('error'))
                    <div class="p-4 mb-5 rounded-xl"
                         style="background: #fdecea; color: #a12622;">
                        {{ session('error') }}
                    </div>
                @endif

                @if($demande)

                    <div class="rounded-2xl p-6 text-center"
                         style="background: #151515;border:1px solid #333;">

                        <div class="text-4xl mb-3">📋</div>

                        <h2 class="text-xl font-bold" style="color: #bd984e;">
                            Ta demande a déjà été envoyée
                        </h2>

                        <p class="text-gray-600 mt-3">
                            Nom de la boutique :
                            <strong>{{ $demande->nom_boutique }}</strong>
                        </p>

                        <p class="text-gray-600 mt-3">
                            Type : <strong>{{ $typesBoutique[$demande->type_boutique] ?? 'Non renseigné' }}</strong>
                            · Catégorie : <strong>{{ $demande->categorie_boutique ?? 'Non renseignée' }}</strong>
                        </p>

                        <p class="text-gray-600 mt-2">
                            Spécialités :
                            <strong>{{ $demande->specialites->pluck('nom')->join(', ') ?: 'Non renseignées' }}</strong>
                        </p>

                        <p class="mt-3 text-gray-600">
                            Statut de ta demande :
                        </p>

                        <span class="inline-block mt-2 px-4 py-2 rounded-full font-semibold text-sm"
                              style="background: #fff3cd; color: #856404;">
                            {{ ucfirst($demande->statut) }}
                        </span>

                        <p class="text-sm text-gray-500 mt-4">
                            Tu pourras accéder à ton espace commerçant après validation de ta demande.
                        </p>

                    </div>

                @else

                    @if($errors->any())
                        <div class="p-4 mb-5 rounded-xl"
                             style="background: #fdecea; color: #a12622;">

                            <strong>Attention, vérifie les informations suivantes :</strong>

                            <ul class="list-disc ml-5 mt-2">
                                @foreach($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <form method="POST" action="{{ route('commercant.demande.store') }}" enctype="multipart/form-data" class="marketplace-store-form">
                        @csrf

                        <div class="mb-5">
                            <label for="nom_boutique"
                                   class="block font-semibold mb-2"
                                   style="color: #bd984e;">
                                Nom de ta boutique
                            </label>

                            <input
                                type="text"
                                id="nom_boutique"
                                name="nom_boutique"
                                value="{{ old('nom_boutique') }}"
                                placeholder="Exemple : Ma jolie boutique"
                                required
                                class="w-full rounded-xl border-gray-300 focus:border-amber-700 focus:ring-amber-700"
                            >
                        </div>

                        <div class="mb-5">
                            <label for="description"
                                   class="block font-semibold mb-2"
                                   style="color: #bd984e;">
                                Description de ta boutique
                            </label>

                            <textarea
                                id="description"
                                name="description"
                                rows="5"
                                placeholder="Présente les produits que tu souhaites vendre..."
                                class="w-full rounded-xl border-gray-300 focus:border-amber-700 focus:ring-amber-700"
                            >{{ old('description') }}</textarea>
                        </div>

                        <div class="mb-6">
                            <label for="telephone"
                                   class="block font-semibold mb-2"
                                   style="color: #bd984e;">
                                Téléphone
                            </label>

                            <input
                                type="text"
                                id="telephone"
                                name="telephone"
                                value="{{ old('telephone') }}"
                                placeholder="Exemple : 0696 00 00 00"
                                class="w-full rounded-xl border-gray-300 focus:border-amber-700 focus:ring-amber-700"
                            >
                        </div>

                        <fieldset class="mb-6 rounded-xl border border-gray-700 p-4">
                            <legend class="px-2 font-semibold" style="color:#bd984e;">Adresse de la boutique *</legend>
                            <p class="mb-4 text-sm text-gray-400">
                                Cette adresse est demandée pour la gestion de ta boutique. Elle ne sera pas publiée sans ton accord.
                            </p>
                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div class="sm:col-span-2">
                                    <label for="address_line_1" class="mb-2 block font-semibold">Adresse *</label>
                                    <input id="address_line_1" name="address_line_1" value="{{ old('address_line_1') }}"
                                           maxlength="255" required
                                           class="w-full rounded-xl border-gray-300 focus:border-amber-700 focus:ring-amber-700">
                                    @error('address_line_1')<p class="mt-1 text-sm text-red-400">{{ $message }}</p>@enderror
                                </div>
                                <div class="sm:col-span-2">
                                    <label for="address_line_2" class="mb-2 block font-semibold">Complément d’adresse</label>
                                    <input id="address_line_2" name="address_line_2" value="{{ old('address_line_2') }}"
                                           maxlength="255"
                                           class="w-full rounded-xl border-gray-300 focus:border-amber-700 focus:ring-amber-700">
                                    @error('address_line_2')<p class="mt-1 text-sm text-red-400">{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label for="address_postal_code" class="mb-2 block font-semibold">Code postal *</label>
                                    <input id="address_postal_code" name="address_postal_code" value="{{ old('address_postal_code') }}"
                                           maxlength="20" required
                                           class="w-full rounded-xl border-gray-300 focus:border-amber-700 focus:ring-amber-700">
                                    @error('address_postal_code')<p class="mt-1 text-sm text-red-400">{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label for="address_city" class="mb-2 block font-semibold">Ville *</label>
                                    <input id="address_city" name="address_city" value="{{ old('address_city') }}"
                                           maxlength="120" required
                                           class="w-full rounded-xl border-gray-300 focus:border-amber-700 focus:ring-amber-700">
                                    @error('address_city')<p class="mt-1 text-sm text-red-400">{{ $message }}</p>@enderror
                                </div>
                                <div class="sm:col-span-2">
                                    <label for="address_country" class="mb-2 block font-semibold">Pays ou territoire *</label>
                                    <input id="address_country" name="address_country" value="{{ old('address_country') }}"
                                           maxlength="120" required
                                           class="w-full rounded-xl border-gray-300 focus:border-amber-700 focus:ring-amber-700">
                                    @error('address_country')<p class="mt-1 text-sm text-red-400">{{ $message }}</p>@enderror
                                </div>
                            </div>
                        </fieldset>

                        @include('commercant._classification-boutique', [
                            'selectedSpecialites' => [],
                            'typeBoutique' => '',
                            'categorieBoutiqueSelectionnee' => '',
                        ])

                        <div class="mb-6">
                            <label for="logo"
                                   class="block font-semibold mb-2"
                                   style="color: #bd984e;">
                                Logo de ta boutique (facultatif)
                            </label>

                            <input
                                type="file"
                                id="logo"
                                name="logo"
                                accept="image/jpeg,image/png,image/webp"
                                class="w-full rounded-xl border-gray-300 focus:border-amber-700 focus:ring-amber-700"
                            >

                            <p class="mt-2 text-sm text-gray-500">
                                Image JPG, PNG ou WebP, jusqu’à 2 Mo.
                            </p>
                        </div>

                        <div class="rounded-xl p-4 mb-6"
                             style="background: #151515;">
                            <p class="text-sm" style="color: #bd984e;">
                                💡 Après l'envoi, l'administrateur examinera ta demande. Tu pourras devenir commerçant une fois celle-ci acceptée.
                            </p>
                        </div>

                        @if($merchantTermsVersion)
                            <input type="hidden" name="merchant_terms_version_id" value="{{ $merchantTermsVersion->id }}">
                            <label class="mb-6 flex items-start gap-3 text-sm text-gray-300">
                                <input type="checkbox" name="merchant_terms_accepted" value="1" required @checked(old('merchant_terms_accepted'))>
                                <span>
                                    J’accepte la version publiée des conditions commerçants
                                    <a href="{{ route('legal.versions.show', [
                                        'slug' => $merchantTermsVersion->document->slug,
                                        'version' => $merchantTermsVersion->version_number,
                                    ]) }}">
                                        (v{{ $merchantTermsVersion->version_number }})
                                    </a>.
                                </span>
                            </label>
                        @else
                            <p class="mb-6 rounded-xl border border-amber-700 p-4 text-sm text-amber-200">
                                Cette demande est indisponible : aucune version applicable des conditions commerçants n’a été publiée.
                            </p>
                        @endif

                        <button
                            type="submit"
                            @disabled(! $merchantTermsVersion)
                            class="w-full px-6 py-4 rounded-xl text-white font-bold"
                            style="background: #bd984e;color:#111;">
                            Envoyer ma demande →
                        </button>
                    </form>

                @endif

                <div class="text-center mt-6">
                    <a href="{{ route('dashboard') }}"
                       class="font-semibold"
                       style="color: #bd984e;">
                        ← Retour à mon espace
                    </a>
                </div>

            </div>
        </div>
    </div>
</x-app-layout>
