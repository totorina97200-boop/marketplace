<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl" style="color:#bd984e;">Catalogue produits et variantes</h2>
    </x-slot>

    <main class="mx-auto max-w-6xl px-4 py-10" style="background:#111;color:#fff;min-height:75vh;">
        <h1 class="mb-6 text-2xl font-bold">Gestion des variantes</h1>

        @if(session('success'))
            <p class="mb-4 rounded-lg p-3" style="background:#173d29;color:#8ee0a9;">{{ session('success') }}</p>
        @endif

        <div class="space-y-3">
            @foreach($produits as $produit)
                <article class="flex flex-wrap items-center justify-between gap-4 rounded-xl p-4"
                         style="background:#1c1c1c;border:1px solid #383838;">
                    <div>
                        <h3 class="font-bold">{{ $produit->nom }}</h3>
                        <p class="mt-1 text-sm" style="color:#aaa;">
                            {{ $produit->boutique?->nom ?? 'Boutique inconnue' }}
                            · {{ $produit->variantes->where('actif', true)->count() }} variante(s) active(s)
                        </p>
                    </div>
                    <a href="{{ route('admin.produits.variantes.edit', $produit) }}"
                       class="rounded-lg px-4 py-2 font-semibold"
                       style="background:#bd984e;color:#111;">
                        Gérer les variantes
                    </a>
                </article>
            @endforeach
        </div>

        <div class="mt-6">{{ $produits->links() }}</div>
    </main>
</x-app-layout>
