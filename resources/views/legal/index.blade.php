<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold text-white">Informations juridiques publiées</h2>
    </x-slot>

    <main class="px-4 py-10">
        <div class="mx-auto max-w-4xl rounded-xl border border-gray-700 bg-gray-900 p-6">
            <h1 class="text-2xl font-bold">Documents applicables</h1>
            <div class="mt-6 grid gap-4">
                @forelse($documents as $document)
                    @php($version = $document->publicVersions->first())
                    <a class="rounded border border-gray-700 p-4 hover:border-amber-500"
                       href="{{ route('legal.show', $document->slug) }}">
                        <span class="font-semibold">{{ $document->title }}</span>
                        <span class="ml-2 text-sm text-gray-400">version {{ $version->version_number }}</span>
                        <span class="block text-xs text-gray-400">
                            Applicable depuis {{ $version->effective_at->format('d/m/Y') }}
                        </span>
                    </a>
                @empty
                    <p class="rounded border border-amber-700 p-4 text-amber-100">
                        Aucun document n’est publié et applicable. Cette page ne confirme pas la conformité juridique de la plateforme.
                    </p>
                @endforelse
            </div>
            <a class="mt-6 inline-block underline" href="{{ route('legal.data-requests.create') }}">Formulaire de demande relative aux données</a>
        </div>
    </main>
</x-app-layout>
