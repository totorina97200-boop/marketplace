<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl" style="color:#bd984e;">Variantes du produit</h2>
    </x-slot>

    <main class="mx-auto max-w-4xl px-4 py-10" style="background:#111;color:#fff;min-height:75vh;">
        <a href="{{ route('admin.produits.index') }}" style="color:#bd984e;">← Retour au catalogue</a>
        <h1 class="mt-5 text-2xl font-bold">{{ $produit->nom }}</h1>
        <p class="mt-1" style="color:#aaa;">Boutique : {{ $produit->boutique?->nom ?? 'Boutique inconnue' }}</p>

        @if(session('success'))
            <p class="mt-4 rounded-lg p-3" style="background:#173d29;color:#8ee0a9;">{{ session('success') }}</p>
        @endif

        @if($errors->any())
            <div class="mt-4 rounded-lg p-3" style="background:#481f1f;color:#ffaaaa;">
                @foreach($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('admin.produits.variantes.update', $produit) }}"
              class="mt-6 rounded-xl p-5" style="background:#1c1c1c;border:1px solid #383838;">
            @csrf
            @method('PUT')
            @include('commercant.produits._variantes-fields', ['produit' => $produit])
            <button type="submit" class="rounded-lg px-5 py-3 font-bold"
                    style="background:#bd984e;color:#111;">Enregistrer les variantes</button>
        </form>
    </main>
</x-app-layout>
