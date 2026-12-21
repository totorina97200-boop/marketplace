<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold text-white">Préférences cookies</h2>
    </x-slot>

    <main class="px-4 py-10">
        <div class="mx-auto max-w-3xl rounded-xl border border-gray-700 bg-gray-900 p-6">
            @if(session('success'))
                <p class="mb-4 rounded bg-green-900 p-4 text-green-100">{{ session('success') }}</p>
            @endif
            <p class="text-sm text-gray-300">
                Les choix sont enregistrés pour permettre leur consultation et modification. La sélection ne prouve pas qu’un outil de suivi facultatif est configuré ou activé.
            </p>
            @if($cookieConsent)
                <p class="mt-4 text-sm text-gray-300">
                    Dernier choix : {{ $cookieConsent->decision }} ·
                    analytiques {{ $cookieConsent->preferences['analytics'] ? 'oui' : 'non' }} ·
                    marketing {{ $cookieConsent->preferences['marketing'] ? 'oui' : 'non' }}
                </p>
            @else
                <p class="mt-4 text-sm text-gray-400">Aucun choix n’est associé à ce navigateur.</p>
            @endif
            <div class="mt-6 flex flex-wrap gap-3">
                @foreach([
                    'accept_all' => 'Tout accepter',
                    'reject_optional' => 'Tout refuser',
                ] as $choice => $label)
                    <form method="POST" action="{{ route('cookie-consent.store') }}">
                        @csrf
                        <input type="hidden" name="choice" value="{{ $choice }}">
                        <button class="rounded border border-amber-500 px-4 py-2 text-amber-100">{{ $label }}</button>
                    </form>
                @endforeach
            </div>
            <form method="POST" action="{{ route('cookie-consent.store') }}" class="mt-6 grid gap-3">
                @csrf
                <input type="hidden" name="choice" value="customize">
                <label class="flex gap-2">
                    <input type="hidden" name="analytics" value="0">
                    <input type="checkbox" name="analytics" value="1" @checked($cookieConsent?->preferences['analytics'] ?? false)>
                    <span>Catégorie analytique facultative</span>
                </label>
                <label class="flex gap-2">
                    <input type="hidden" name="marketing" value="0">
                    <input type="checkbox" name="marketing" value="1" @checked($cookieConsent?->preferences['marketing'] ?? false)>
                    <span>Catégorie marketing facultative (distincte des communications marketing)</span>
                </label>
                <button class="w-fit rounded bg-amber-500 px-4 py-2 font-semibold text-black">Enregistrer mes choix</button>
            </form>
            <a class="mt-6 inline-block underline" href="{{ route('legal.index') }}">Documents juridiques publiés</a>
        </div>
    </main>
</x-app-layout>
