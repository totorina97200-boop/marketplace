<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl leading-tight" style="color: #bd984e;">
            🛒 Mon panier
        </h2>
    </x-slot>

    <div class="py-12" style="background: #111111; min-height: 80vh;">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">

            <div class="rounded-2xl shadow-xl p-6 sm:p-8"
                 style="background: #1c1c1c; border: 1px solid #333333;">

                <div class="flex flex-wrap justify-between items-center gap-3 mb-8">
                    <div>
                        <h1 class="text-2xl font-bold" style="color: #ffffff;">
                            Mon panier
                        </h1>
                        <p class="mt-1" style="color: #aaaaaa;">
                            Vérifie tes articles avant de commander.
                        </p>
                    </div>

                    <a href="{{ route('accueil') }}"
                       class="px-4 py-2 rounded-xl font-semibold transition"
                       style="background: #bd984e; color: #111111;">
                        ← Continuer mes achats
                    </a>
                </div>

                @if(session('success'))
                    <div class="p-4 mb-4 rounded-xl"
                         style="background: #173d29; color: #8ee0a9;">
                        {{ session('success') }}
                    </div>
                @endif

                @if(session('erreur'))
                    <div class="p-4 mb-4 rounded-xl"
                         style="background: #481f1f; color: #ffaaaa;">
                        {{ session('erreur') }}
                    </div>
                @endif

                @if(session('error'))
                    <div class="p-4 mb-4 rounded-xl"
                         style="background: #481f1f; color: #ffaaaa;">
                        {{ session('error') }}
                    </div>
                @endif

                @if(count($panier) > 0)

                    <div class="space-y-4">
                        @foreach($panier as $article)
                            <div class="rounded-2xl p-5 flex flex-col lg:flex-row lg:justify-between lg:items-center gap-5"
                                 style="background: #252525; border: 1px solid #3a3a3a;">

                                <div>
                                    <h3 class="text-lg font-bold" style="color: #ffffff;">
                                        {{ $article['nom'] }}
                                        @if($article['variante_nom'])
                                            — {{ $article['variante_nom'] }}
                                        @endif
                                    </h3>
                                    @if($article['variante_sku'])
                                        <p class="mt-1 text-sm" style="color:#aaa;">SKU : {{ $article['variante_sku'] }}</p>
                                    @endif
                                    @if(!empty($article['personnalisation'] ?? null))
                                        <p class="mt-1 text-sm" style="color:#aaa;">
                                            Personnalisation : {{ $article['personnalisation'] }}
                                        </p>
                                    @endif

                                    <p class="mt-2" style="color: #bbbbbb;">
                                        Prix unitaire :
                                        @if($article['prix'] !== null)
                                            {{ number_format($article['prix'], 2, ',', ' ') }} €
                                        @else
                                            À sélectionner
                                        @endif
                                    </p>

                                    <p style="color: #bbbbbb;">
                                        Quantité : {{ $article['quantite'] }}
                                    </p>

                                    <p class="font-bold mt-2" style="color: #bd984e;">
                                        Sous-total :
                                        @if($article['prix'] !== null)
                                            {{ number_format($article['prix'] * $article['quantite'], 2, ',', ' ') }} €
                                        @else
                                            —
                                        @endif
                                    </p>
                                    @if($article['variante_requise'])
                                        <p class="mt-2 text-sm" style="color:#f3d58b;">
                                            Choisis une variante sur la fiche produit avant de commander.
                                        </p>
                                        <a href="{{ route('produits.show', $article['id']) }}" style="color:#bd984e;">
                                            Choisir une variante
                                        </a>
                                    @elseif(!$article['disponible'])
                                        <p class="mt-2 text-sm" style="color:#ffaaaa;">
                                            Stock insuffisant ou produit indisponible.
                                        </p>
                                    @endif
                                </div>

                                <div class="flex flex-wrap items-center gap-3">

                                    <form action="{{ route('panier.modifier', $article['basket_key']) }}"
                                          method="POST"
                                          class="flex items-center gap-2">
                                        @csrf
                                        @method('PATCH')

                                        <input
                                            type="number"
                                            name="quantite"
                                            value="{{ $article['quantite'] }}"
                                            min="1"
                                            max="{{ min(99, max(1, (int) $article['stock'])) }}"
                                            required
                                            @disabled($article['variante_requise'])
                                            class="w-20 rounded-lg"
                                            style="background: #111111; color: #ffffff; border: 1px solid #555555;"
                                        >

                                        <button type="submit"
                                                class="px-4 py-2 rounded-lg font-semibold transition"
                                                style="background: #bd984e; color: #111111;">
                                            Modifier
                                        </button>
                                    </form>

                                    <form action="{{ route('panier.supprimer', $article['basket_key']) }}"
                                          method="POST"
                                          onsubmit="return confirm('Veux-tu vraiment supprimer ce produit du panier ?')">
                                        @csrf
                                        @method('DELETE')

                                        <button type="submit"
                                                class="px-4 py-2 rounded-lg font-semibold transition"
                                                style="background: #8f3030; color: #ffffff;">
                                            Supprimer
                                        </button>
                                    </form>

                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div class="mt-8 rounded-2xl p-6 text-right"
                         style="background: #252525; border: 1px solid #bd984e;">

                        <p class="mb-2" style="color: #bbbbbb;">
                            Total de ton panier
                        </p>

                        <p class="text-3xl font-bold" style="color: #bd984e;">
                            {{ number_format($total, 2, ',', ' ') }} €
                        </p>

                        <p class="text-sm mt-2" style="color: #aaaaaa;">
                            Vérifie ton panier avant de confirmer ta commande.
                        </p>

                        @if($panierValide)
                            <a href="{{ route('commandes.create', ['source' => 'cart']) }}"
                               class="inline-block mt-5 px-7 py-3 rounded-xl font-bold transition"
                               style="background: #bd984e; color: #111111;">
                                Passer commande →
                            </a>
                        @else
                            <p class="mt-5 text-sm" style="color:#f3d58b;">
                                Corrige les options et disponibilités avant de continuer.
                            </p>
                        @endif
                    </div>

                @else

                    <div class="text-center py-12 px-4 rounded-2xl"
                         style="background: #252525; border: 1px solid #333333;">

                        <div class="text-5xl mb-4">🛒</div>

                        <h2 class="text-xl font-bold" style="color: #ffffff;">
                            Ton panier est vide
                        </h2>

                        <p class="mt-2" style="color: #aaaaaa;">
                            Découvre les produits disponibles sur notre marketplace.
                        </p>

                        <a href="{{ route('accueil') }}"
                           class="inline-block mt-6 px-6 py-3 rounded-xl font-semibold"
                           style="background: #bd984e; color: #111111;">
                            Découvrir les produits
                        </a>
                    </div>

                @endif

            </div>
        </div>
    </div>
</x-app-layout>
