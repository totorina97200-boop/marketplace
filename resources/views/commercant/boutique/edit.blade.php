<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl leading-tight">Modifier ma boutique</h2>
    </x-slot>

    <div class="py-10" style="background:#111;min-height:80vh;color:#fff;">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="rounded-2xl p-6 sm:p-8" style="background:#1c1c1c;border:1px solid #333;">
                <h1 class="text-2xl font-bold mb-2" style="color:#bd984e;">Classification de la boutique</h1>
                <p class="mb-6" style="color:#aaa;">Modifie le type, la catégorie principale et les spécialités affichés aux clients.</p>

                @if(session('success'))
                    <div class="p-4 mb-5 rounded-xl" style="background:#17351f;color:#b8e3c2;">{{ session('success') }}</div>
                @endif

                @if($errors->any())
                    <div class="p-4 mb-5 rounded-xl" style="background:#421f1f;color:#ffc9c9;">
                        <ul class="list-disc ml-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                    </div>
                @endif

                <form method="POST" action="{{ route('commercant.boutique.update') }}">
                    @csrf
                    @method('PATCH')
                    <fieldset class="mb-6">
                        <legend class="mb-4 text-xl font-bold" style="color:#bd984e;">Adresse de la boutique</legend>
                        <p class="mb-5 text-sm" style="color:#aaa;">
                            Adresse utilisée pour la gestion de la boutique. Elle reste privée, sauf si tu coches l’option de publication.
                        </p>
                        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                            <div class="sm:col-span-2">
                                <label for="address_line_1" class="mb-2 block font-semibold">Adresse *</label>
                                <input id="address_line_1" name="address_line_1" required maxlength="255"
                                       value="{{ old('address_line_1', $boutique->address_line_1) }}"
                                       class="w-full rounded-xl border-gray-600 bg-gray-900 text-white">
                                @error('address_line_1')<p class="mt-1 text-sm text-red-400">{{ $message }}</p>@enderror
                            </div>
                            <div class="sm:col-span-2">
                                <label for="address_line_2" class="mb-2 block font-semibold">Complément d’adresse</label>
                                <input id="address_line_2" name="address_line_2" maxlength="255"
                                       value="{{ old('address_line_2', $boutique->address_line_2) }}"
                                       class="w-full rounded-xl border-gray-600 bg-gray-900 text-white">
                                @error('address_line_2')<p class="mt-1 text-sm text-red-400">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label for="address_postal_code" class="mb-2 block font-semibold">Code postal *</label>
                                <input id="address_postal_code" name="address_postal_code" required maxlength="20"
                                       value="{{ old('address_postal_code', $boutique->address_postal_code) }}"
                                       class="w-full rounded-xl border-gray-600 bg-gray-900 text-white">
                                @error('address_postal_code')<p class="mt-1 text-sm text-red-400">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label for="address_city" class="mb-2 block font-semibold">Ville *</label>
                                <input id="address_city" name="address_city" required maxlength="120"
                                       value="{{ old('address_city', $boutique->address_city) }}"
                                       class="w-full rounded-xl border-gray-600 bg-gray-900 text-white">
                                @error('address_city')<p class="mt-1 text-sm text-red-400">{{ $message }}</p>@enderror
                            </div>
                            <div class="sm:col-span-2">
                                <label for="address_country" class="mb-2 block font-semibold">Pays ou territoire *</label>
                                <input id="address_country" name="address_country" required maxlength="120"
                                       value="{{ old('address_country', $boutique->address_country) }}"
                                       class="w-full rounded-xl border-gray-600 bg-gray-900 text-white">
                                @error('address_country')<p class="mt-1 text-sm text-red-400">{{ $message }}</p>@enderror
                            </div>
                        </div>
                        <label class="mt-5 flex items-start gap-3">
                            <input type="checkbox" name="address_public" value="1"
                                   @checked(old('address_public', $boutique->address_public))
                                   class="mt-1 rounded border-gray-500 text-amber-700 focus:ring-amber-700">
                            <span class="text-sm" style="color:#ddd;">Afficher cette adresse sur ma vitrine publique.</span>
                        </label>
                    </fieldset>

                    <fieldset class="mb-6 border-t border-gray-700 pt-6">
                        <legend class="mb-2 text-xl font-bold" style="color:#bd984e;">Informations légales du vendeur</legend>
                        <p class="mb-5 text-sm" style="color:#aaa;">
                            Ces informations sont utilisées sur tes factures. Aucune facture définitive ne sera émise tant que la raison sociale et l’adresse professionnelle ne sont pas renseignées.
                        </p>
                        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                            <div class="sm:col-span-2">
                                <label for="legal_name" class="mb-2 block font-semibold">Raison sociale</label>
                                <input id="legal_name" name="legal_name" maxlength="180"
                                       value="{{ old('legal_name', $boutique->legal_name) }}"
                                       class="w-full rounded-xl border-gray-600 bg-gray-900 text-white">
                                @error('legal_name')<p class="mt-1 text-sm text-red-400">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label for="legal_identifier" class="mb-2 block font-semibold">Identifiant légal</label>
                                <input id="legal_identifier" name="legal_identifier" maxlength="120"
                                       value="{{ old('legal_identifier', $boutique->legal_identifier) }}"
                                       class="w-full rounded-xl border-gray-600 bg-gray-900 text-white">
                                @error('legal_identifier')<p class="mt-1 text-sm text-red-400">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label for="vat_number" class="mb-2 block font-semibold">Identifiant TVA</label>
                                <input id="vat_number" name="vat_number" maxlength="80"
                                       value="{{ old('vat_number', $boutique->vat_number) }}"
                                       class="w-full rounded-xl border-gray-600 bg-gray-900 text-white">
                                @error('vat_number')<p class="mt-1 text-sm text-red-400">{{ $message }}</p>@enderror
                            </div>
                            <div class="sm:col-span-2">
                                <label for="tax_regime" class="mb-2 block font-semibold">Régime fiscal (facultatif)</label>
                                <input id="tax_regime" name="tax_regime" maxlength="120"
                                       value="{{ old('tax_regime', $boutique->tax_regime) }}"
                                       class="w-full rounded-xl border-gray-600 bg-gray-900 text-white">
                                @error('tax_regime')<p class="mt-1 text-sm text-red-400">{{ $message }}</p>@enderror
                            </div>
                            <div class="sm:col-span-2">
                                <label for="legal_notices" class="mb-2 block font-semibold">Mentions légales à afficher (facultatif)</label>
                                <textarea id="legal_notices" name="legal_notices" maxlength="5000" rows="3"
                                          class="w-full rounded-xl border-gray-600 bg-gray-900 text-white">{{ old('legal_notices', $boutique->legal_notices) }}</textarea>
                                @error('legal_notices')<p class="mt-1 text-sm text-red-400">{{ $message }}</p>@enderror
                            </div>
                        </div>
                    </fieldset>

                    <fieldset class="mb-6 border-t border-gray-700 pt-6">
                        <legend class="mb-4 text-xl font-bold" style="color:#bd984e;">Formulaire de contact de la boutique</legend>
                        <div class="mb-5">
                            <label for="contact_title" class="mb-2 block font-semibold">Titre personnalisé</label>
                            <input id="contact_title" name="contact_title" maxlength="150"
                                   value="{{ old('contact_title', $boutique->contact_title) }}"
                                   class="w-full rounded-xl border-gray-600 bg-gray-900 text-white">
                            @error('contact_title')<p class="mt-1 text-sm text-red-400">{{ $message }}</p>@enderror
                        </div>
                        <div class="mb-5">
                            <label for="contact_instructions" class="mb-2 block font-semibold">Instructions affichées au client</label>
                            <textarea id="contact_instructions" name="contact_instructions" maxlength="2000" rows="3"
                                      class="w-full rounded-xl border-gray-600 bg-gray-900 text-white">{{ old('contact_instructions', $boutique->contact_instructions) }}</textarea>
                            @error('contact_instructions')<p class="mt-1 text-sm text-red-400">{{ $message }}</p>@enderror
                        </div>
                    </fieldset>

                    @include('commercant._classification-boutique', [
                        'selectedSpecialites' => $boutique->specialites->modelKeys(),
                        'typeBoutique' => $boutique->type_boutique,
                        'categorieBoutiqueSelectionnee' => $boutique->categorie_boutique,
                    ])
                    <button type="submit" class="px-6 py-3 rounded-xl font-bold"
                            style="background:#bd984e;color:#111;">Enregistrer les modifications</button>
                </form>

                <a href="{{ route('commercant.dashboard') }}" class="inline-block mt-6" style="color:#bd984e;">
                    ← Retour au tableau de bord
                </a>
            </div>
        </div>
    </div>
</x-app-layout>
