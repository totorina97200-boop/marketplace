<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold leading-tight" style="color:#bd984e;">
            Configuration générale
        </h2>
    </x-slot>

    <div class="px-4 py-10 sm:px-6 lg:px-8" style="background:#111111;min-height:80vh;color:#ffffff;">
        <div class="mx-auto max-w-6xl space-y-8">
            @if(session('success'))
                <div class="rounded-xl p-4" style="background:#17351f;color:#c4e7cd;" role="status">
                    {{ session('success') }}
                </div>
            @endif

            @if(session('warning'))
                <div class="rounded-xl p-4" style="background:#422f14;color:#f5d58b;" role="status">
                    {{ session('warning') }}
                </div>
            @endif

            @if($errors->any())
                <div class="rounded-xl p-4" style="background:#421f1f;color:#ffc9c9;" role="alert">
                    <ul class="list-disc space-y-1 pl-5">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <section class="rounded-2xl border p-6 sm:p-8" style="background:#1c1c1c;border-color:#333333;">
                <h1 class="text-2xl font-bold" style="color:#bd984e;">Identité et disponibilité du site</h1>
                <p class="mt-2 text-sm text-gray-300">
                    Les changements sont enregistrés avec l’administrateur et les champs modifiés.
                    N’ajoutez que des informations commerciales validées.
                </p>

                <form method="POST" action="{{ route('admin.site-configuration.update') }}"
                      enctype="multipart/form-data" class="mt-6 space-y-6">
                    @csrf
                    @method('PATCH')

                    <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                        <div>
                            <label for="site_name" class="mb-2 block font-semibold" style="color:#e8d5ae;">Nom affiché</label>
                            <input id="site_name" name="site_name" value="{{ old('site_name', $settings->site_name) }}"
                                   required maxlength="150" class="w-full rounded-xl">
                        </div>
                        <div>
                            <label for="logo" class="mb-2 block font-semibold" style="color:#e8d5ae;">Logo public</label>
                            <input id="logo" name="logo" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                                   class="w-full rounded-xl border border-gray-600 p-2">
                            <p class="mt-1 text-xs text-gray-400">Image JPG, PNG ou WebP, 2 Mio maximum.</p>
                        </div>
                    </div>

                    @if($logoUrl)
                        <div class="flex flex-wrap items-center gap-4">
                            <img src="{{ $logoUrl }}" alt="{{ $settings->site_name }}" class="max-h-20 max-w-48 object-contain">
                            <label class="flex items-center gap-2 text-sm">
                                <input name="remove_logo" type="hidden" value="0">
                                <input name="remove_logo" type="checkbox" value="1" class="rounded border-gray-600 bg-gray-900">
                                Retirer le logo actuel
                            </label>
                        </div>
                    @endif

                    <div>
                        <label for="description" class="mb-2 block font-semibold" style="color:#e8d5ae;">Description publique</label>
                        <textarea id="description" name="description" maxlength="2000" rows="4" class="w-full rounded-xl">{{ old('description', $settings->description) }}</textarea>
                    </div>

                    <fieldset class="space-y-3 rounded-xl border border-gray-700 p-4">
                        <legend class="px-2 font-semibold" style="color:#e8d5ae;">Mode maintenance</legend>
                        <input name="maintenance_enabled" type="hidden" value="0">
                        <label for="maintenance_enabled" class="flex items-center gap-3 text-sm">
                            <input id="maintenance_enabled" name="maintenance_enabled" type="checkbox" value="1"
                                   @checked(old('maintenance_enabled', $settings->maintenance_enabled))
                                   class="rounded border-gray-600 bg-gray-900">
                            Bloquer les pages publiques pour les visiteurs
                        </label>
                        <p class="text-xs text-gray-400">
                            Les administrateurs, l’authentification nécessaire et le webhook Stripe restent accessibles.
                        </p>
                        <div>
                            <label for="maintenance_message" class="mb-2 block text-sm">Message affiché (facultatif)</label>
                            <input id="maintenance_message" name="maintenance_message"
                                   value="{{ old('maintenance_message', $settings->maintenance_message) }}"
                                   maxlength="500" class="w-full rounded-xl">
                        </div>
                    </fieldset>

                    <div class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-3">
                        <p class="rounded-xl border border-gray-700 p-4">
                            <span class="block text-gray-400">Langue de l’application</span>
                            <strong>{{ $locale }}</strong> · L’interface est rédigée en français; certains messages standard peuvent utiliser le repli {{ config('app.fallback_locale') }}.
                        </p>
                        <p class="rounded-xl border border-gray-700 p-4">
                            <span class="block text-gray-400">Fuseau horaire</span>
                            <strong>{{ $timezone }}</strong> · Réglage d’exécution géré par l’environnement.
                        </p>
                        <p class="rounded-xl border border-gray-700 p-4">
                            <span class="block text-gray-400">Devise des paiements</span>
                            <strong>{{ $currency }}</strong> · Protégée ici pour éviter une modification financière incohérente.
                        </p>
                    </div>

                    <button type="submit" class="rounded-xl px-5 py-3 font-bold"
                            style="background:#bd984e;color:#111111;">
                        Enregistrer la configuration
                    </button>
                </form>
            </section>

            <section class="rounded-2xl border p-6 sm:p-8" style="background:#1c1c1c;border-color:#333333;">
                <h2 class="text-2xl font-bold" style="color:#bd984e;">Réglages commerciaux existants</h2>
                <p class="mt-2 text-sm text-gray-300">Les domaines restent dans leurs interfaces dédiées et leurs autorisations existantes.</p>
                <nav class="mt-5 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <a class="rounded-xl border border-gray-700 p-4 hover:border-yellow-600" href="{{ route('admin.contact.index') }}">Coordonnées et informations de contact</a>
                    <a class="rounded-xl border border-gray-700 p-4 hover:border-yellow-600" href="{{ route('admin.facturation-expeditions.index') }}">Facturation, commission et paiements</a>
                    <a class="rounded-xl border border-gray-700 p-4 hover:border-yellow-600" href="{{ route('admin.livraisons.configuration') }}">Destinations et tarifs de livraison</a>
                    <a class="rounded-xl border border-gray-700 p-4 hover:border-yellow-600" href="{{ route('admin.produits-cj.index') }}">Catalogue et réglages CJ</a>
                    <a class="rounded-xl border border-gray-700 p-4 hover:border-yellow-600" href="{{ route('admin.legal.index') }}">Documents juridiques et demandes de données</a>
                    <a class="rounded-xl border border-gray-700 p-4 hover:border-yellow-600" href="{{ route('admin.produits.index') }}">Produits et variantes</a>
                </nav>
                <p class="mt-5 text-sm text-gray-400">
                    Les clés Stripe/CJ, le transport e-mail et les paramètres d’hébergement restent dans la configuration sécurisée de l’environnement;
                    ils ne sont ni affichés ni modifiables depuis ce formulaire.
                </p>
            </section>

            <section class="rounded-2xl border p-6 sm:p-8" style="background:#1c1c1c;border-color:#333333;">
                <h2 class="text-2xl font-bold" style="color:#bd984e;">Historique de configuration</h2>
                <div class="mt-5 space-y-3">
                    @forelse($events as $event)
                        <article class="rounded-xl border border-gray-700 p-4">
                            <div class="flex flex-wrap justify-between gap-2 text-sm">
                                <strong>{{ $event->actor?->name ?? 'Compte supprimé' }}</strong>
                                <time>{{ $event->created_at->format('d/m/Y H:i') }}</time>
                            </div>
                            <p class="mt-2 text-sm text-gray-300">
                                Champs modifiés : {{ implode(', ', $event->changed_fields) }}
                            </p>
                        </article>
                    @empty
                        <p class="text-sm text-gray-400">Aucune modification enregistrée.</p>
                    @endforelse
                </div>
            </section>
        </div>
    </div>
</x-app-layout>
