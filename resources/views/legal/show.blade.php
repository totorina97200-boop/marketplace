<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold text-white">{{ $document->title }} — version {{ $version->version_number }}</h2>
    </x-slot>

    <main class="px-4 py-10">
        <article class="mx-auto max-w-4xl rounded-xl border border-gray-700 bg-gray-900 p-6">
            <p class="text-sm text-gray-400">
                Publié le {{ $version->published_at?->format('d/m/Y H:i') }}
                @if($version->effective_at)
                    · applicable depuis {{ $version->effective_at->format('d/m/Y H:i') }}
                @endif
                @if($version->status === 'archived')
                    · version archivée
                @endif
            </p>
            <div class="mt-6 whitespace-pre-wrap break-words">{{ $version->content }}</div>
            <a class="mt-6 inline-block underline" href="{{ route('legal.index') }}">Tous les documents applicables</a>
        </article>
    </main>
</x-app-layout>
