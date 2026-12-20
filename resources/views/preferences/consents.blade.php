<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold text-white">Historique et préférences</h2>
    </x-slot>

    <main class="px-4 py-10">
        <div class="mx-auto grid max-w-4xl gap-6">
            @if(session('success'))
                <p class="rounded bg-green-900 p-4 text-green-100">{{ session('success') }}</p>
            @endif
            <section class="rounded-xl border border-gray-700 bg-gray-900 p-6">
                <h1 class="text-xl font-bold">Communications marketing</h1>
                <p class="mt-2 text-sm text-gray-300">Ce choix est distinct des conditions obligatoires et peut être modifié ici.</p>
                <form method="POST" action="{{ route('preferences.marketing-consent.update') }}" class="mt-4 flex flex-wrap items-center gap-4">
                    @csrf
                    <input type="hidden" name="granted" value="{{ $marketingGranted ? '0' : '1' }}">
                    <button class="rounded border border-amber-500 px-4 py-2 text-amber-100">
                        {{ $marketingGranted ? 'Retirer mon accord marketing' : 'Donner mon accord marketing' }}
                    </button>
                    <span class="text-sm text-gray-400">Choix actuel : {{ $marketingGranted ? 'accordé' : 'non accordé' }}</span>
                </form>
                <ol class="mt-4 grid gap-2 text-sm text-gray-300">
                    @forelse($marketingConsents as $consent)
                        <li>{{ $consent->occurred_at->format('d/m/Y H:i:s') }} · {{ $consent->granted ? 'accordé' : 'retiré/refusé' }} · {{ $consent->source }}</li>
                    @empty
                        <li>Aucun choix enregistré.</li>
                    @endforelse
                </ol>
            </section>

            <section class="rounded-xl border border-gray-700 bg-gray-900 p-6">
                <h2 class="text-xl font-bold">Acceptations de documents</h2>
                @forelse($acceptances as $acceptance)
                    <p class="mt-3 text-sm text-gray-300">
                        {{ $acceptance->accepted_at->format('d/m/Y H:i:s') }}
                        · {{ $acceptance->version->document->title }} v{{ $acceptance->version->version_number }}
                        · {{ $acceptance->purpose }}
                        <a class="underline" href="{{ route('legal.versions.show', [
                            'slug' => $acceptance->version->document->slug,
                            'version' => $acceptance->version->version_number,
                        ]) }}">Consulter la version</a>
                    </p>
                @empty
                    <p class="mt-3 text-sm text-gray-400">Aucune acceptation enregistrée.</p>
                @endforelse
            </section>

            <section class="rounded-xl border border-gray-700 bg-gray-900 p-6">
                <h2 class="text-xl font-bold">Préférences cookies enregistrées</h2>
                @forelse($cookieConsents as $consent)
                    <p class="mt-3 text-sm text-gray-300">
                        {{ $consent->created_at->format('d/m/Y H:i:s') }}
                        · {{ $consent->decision }}
                        · essentiels oui
                        · analytiques {{ $consent->preferences['analytics'] ? 'oui' : 'non' }}
                        · marketing {{ $consent->preferences['marketing'] ? 'oui' : 'non' }}
                    </p>
                @empty
                    <p class="mt-3 text-sm text-gray-400">Aucun choix cookies associé à ce compte.</p>
                @endforelse
                <a class="mt-4 inline-block underline" href="{{ route('legal.data-requests.create') }}">Soumettre une demande relative aux données</a>
            </section>
        </div>
    </main>
</x-app-layout>
