<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold text-white">Prévisualisation — {{ $version->document->title }} v{{ $version->version_number }}</h2>
    </x-slot>

    <main class="px-4 py-8">
        <article class="mx-auto max-w-4xl rounded-xl border border-gray-700 bg-gray-900 p-6">
            <p class="text-sm text-amber-200">Prévisualisation admin · statut {{ $version->status }}</p>
            @if(trim((string) $version->content) === '')
                <p class="mt-4 rounded border border-amber-700 p-4 text-amber-100">Brouillon vide. Il ne peut pas être publié.</p>
            @else
                <div class="mt-6 whitespace-pre-wrap break-words">{{ $version->content }}</div>
            @endif
            <a class="mt-6 inline-block underline" href="{{ route('admin.legal.index') }}">Retour au Centre juridique</a>
        </article>
    </main>
</x-app-layout>
