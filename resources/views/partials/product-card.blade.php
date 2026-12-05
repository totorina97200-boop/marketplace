<article class="product-card">
    <div class="product-image-wrap">
        @if($produit->image)
            <img
                src="{{ asset('storage/' . $produit->image) }}"
                alt="{{ $produit->nom }}"
                class="product-image"
            >
        @else
            <div class="product-placeholder" aria-hidden="true">◇</div>
        @endif
    </div>

    <div class="product-info">
        <div class="product-category">
            @if($produit->categorie?->parent)
                {{ $produit->categorie->parent->nom }} ›
            @endif
            {{ $produit->categorie->nom ?? 'Collection' }}
        </div>

        <h3 class="product-name">{{ $produit->nom }}</h3>

        <p class="product-description">
            {{ $produit->description ?: 'Découvrez ce produit dans notre marketplace.' }}
        </p>

        <div class="product-price">
            {{ number_format((float) $produit->prix, 2, ',', ' ') }} €
        </div>

        <div class="product-shop">
            Boutique : {{ $produit->boutique->nom ?? 'Boutique partenaire' }}
        </div>

        <a href="{{ route('produits.show', $produit->id) }}" class="product-link">
            Découvrir le produit
        </a>

        @auth
            <form action="{{ route('panier.ajouter', $produit->id) }}" method="POST">
                @csrf
                <button type="submit" class="product-add" @if($produit->stock < 1) disabled @endif>
                    @if($produit->stock > 0)
                        Ajouter au panier
                    @else
                        Rupture de stock
                    @endif
                </button>
            </form>
        @else
            <a href="{{ route('login') }}" class="product-login">
                Se connecter pour acheter
            </a>
        @endauth
    </div>
</article>
