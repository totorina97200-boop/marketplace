
<x-app-layout>

    <x-slot name="header">
        <h2 class="font-semibold text-xl leading-tight" style="color: #bd984e;">
            Paiement de ta commande
        </h2>
    </x-slot>

    @php
        $deviseCommande = strtoupper($commande->currency ?: config('services.stripe.currency', 'eur'));
    @endphp

    <div class="min-h-screen py-10 px-4" style="background: #111111;">

        <div class="max-w-4xl mx-auto">

            <div class="rounded-2xl shadow-xl overflow-hidden"
                 style="background: #1c1c1c; border: 1px solid #333333;">

                <div class="p-6 sm:p-8">

                    @if(session('success'))
                        <div class="p-4 rounded-xl mb-5"
                             style="background: #173d29; color: #8ee0a9;">
                            {{ session('success') }}
                        </div>
                    @endif

                    @if(session('error'))
                        <div class="p-4 rounded-xl mb-5"
                             style="background: #481f1f; color: #ffaaaa;">
                            {{ session('error') }}
                        </div>
                    @endif
                    @if($errors->any())
                        <div class="p-4 rounded-xl mb-5" style="background:#481f1f;color:#ffaaaa;">
                            @foreach($errors->all() as $error)
                                <p>{{ $error }}</p>
                            @endforeach
                        </div>
                    @endif

                    <h1 class="text-2xl font-bold mb-6" style="color: #ffffff;">
                        Récapitulatif de la commande
                    </h1>

                    <div class="rounded-xl p-5 mb-6"
                         style="background: #252525; border: 1px solid #3a3a3a;">

                        <p class="mb-3" style="color: #cccccc;">
                            <strong style="color: #bd984e;">Numéro :</strong>
                            {{ $commande->numero }}
                        </p>

                        <p class="mb-3" style="color: #cccccc;">
                            <strong style="color: #bd984e;">Date :</strong>
                            {{ $commande->created_at->format('d/m/Y à H:i') }}
                        </p>

                        @if($commande->delivery_mode)
                            <p class="mb-3" style="color:#cccccc;">
                                <strong style="color:#bd984e;">Livraison :</strong>
                                {{ $commande->delivery_mode === 'express' ? 'Express' : 'Normale' }}
                                — {{ $commande->deliveryDestination?->name }}
                            </p>
                            <p class="mb-3" style="color:#cccccc;">
                                <strong style="color:#bd984e;">Frais de livraison :</strong>
                                {{ number_format((float) $commande->delivery_fee, 2, ',', ' ') }}
                                {{ strtoupper($commande->currency ?: config('services.stripe.currency', 'eur')) }}
                                <span style="color:#aaa;">
                                    ({{ $commande->delivery_carrier_name
                                        ? 'devis '.$commande->delivery_carrier_name.($commande->delivery_service_name ? ' — '.$commande->delivery_service_name : '')
                                        : 'tarif manuel Marketplace' }}, hors douane et taxes)
                                </span>
                            </p>
                        @endif

                        <p class="mb-3" style="color:#cccccc;">
                            <strong style="color:#bd984e;">Sous-total produits :</strong>
                            {{ number_format((float) $commande->items_subtotal, 2, ',', ' ') }} {{ $deviseCommande }}
                        </p>
                        <p class="mb-3" style="color:#cccccc;">
                            <strong style="color:#bd984e;">Remise :</strong>
                            0,00 {{ $deviseCommande }}
                        </p>
                        <p style="color: #cccccc;">
                            <strong style="color: #bd984e;">Montant total :</strong>
                            {{ number_format($commande->total, 2, ',', ' ') }} {{ $deviseCommande }}
                        </p>
                    </div>

                    @if($commande->adresseLivraison)
                        <section class="rounded-xl p-5 mb-6" style="background:#252525;border:1px solid #3a3a3a;">
                            <h2 class="font-bold" style="color:#bd984e;">Coordonnées de livraison</h2>
                            <p class="mt-3" style="color:#fff;">{{ $commande->customer_first_name }} {{ $commande->customer_last_name }}</p>
                            @if($commande->customer_email)
                                <p class="mt-1" style="color:#ccc;">{{ $commande->customer_email }}</p>
                            @endif
                            <p class="mt-1" style="color:#ccc;">{{ $commande->adresseLivraison->telephone }}</p>
                            <p class="mt-2" style="color:#ccc;">{{ $commande->adresseLivraison->adresse }}</p>
                            @if($commande->adresseLivraison->complement_adresse)
                                <p style="color:#ccc;">{{ $commande->adresseLivraison->complement_adresse }}</p>
                            @endif
                            <p style="color:#ccc;">
                                {{ $commande->adresseLivraison->code_postal }} {{ $commande->adresseLivraison->ville }},
                                {{ $commande->adresseLivraison->pays }}
                            </p>
                            @if($commande->delivery_mode)
                                <p class="mt-2" style="color:#ccc;">
                                    Livraison {{ $commande->delivery_mode === 'express' ? 'express' : 'normale' }}
                                </p>
                            @endif
                        </section>
                    @endif

                    <h2 class="text-lg font-bold mb-4" style="color: #ffffff;">
                        Produits commandés
                    </h2>

                    <div class="space-y-3 mb-6">

                        @foreach($commande->lignes as $ligne)
                            <div class="flex justify-between items-center gap-4 p-4 rounded-xl"
                                 style="background: #252525; border: 1px solid #333333;">

                                <div>
                                    <p class="font-semibold" style="color: #ffffff;">
                                        {{ $ligne->produit->nom ?? 'Produit' }}
                                    </p>

                                    <p class="text-sm mt-1" style="color: #aaaaaa;">
                                        Quantité : {{ $ligne->quantite }}
                                    </p>
                                </div>

                                <span class="font-bold whitespace-nowrap" style="color: #bd984e;">
                                    {{ number_format($ligne->prix_unitaire * $ligne->quantite, 2, ',', ' ') }} {{ $deviseCommande }}
                                </span>

                            </div>
                        @endforeach

                    </div>

                    <div class="rounded-xl p-5 mb-6"
                         style="background: #252525; border: 1px solid #bd984e;">

                        <div class="flex justify-between items-center gap-4">
                            <span class="text-lg font-bold" style="color: #ffffff;">
                                Total à payer — produits et livraison
                            </span>

                            <span class="text-2xl font-bold" style="color: #bd984e;">
                                {{ number_format($commande->total, 2, ',', ' ') }} {{ $deviseCommande }}
                            </span>
                        </div>

                    </div>

                    @if($commande->statut_paiement === 'en_attente')

                        @if(config('services.stripe.secret'))

                            <div class="p-4 rounded-xl mb-5"
                                 style="background: #252d38; color: #c5d9f0;">
                                Tu vas être redirigé vers la page de paiement sécurisée Stripe.
                            </div>

                            <form action="{{ route('paiements.checkout', $commande) }}"
                                  method="POST">
                                @csrf
                                @if($termsVersion)
                                    <input type="hidden" name="legal_terms_version_id" value="{{ $termsVersion->id }}">
                                    <label class="mb-5 flex items-start gap-3 text-sm" style="color:#ddd;">
                                        <input type="checkbox" name="legal_terms_accepted" value="1" required @checked(old('legal_terms_accepted'))>
                                        <span>
                                            J’accepte les
                                            <a href="{{ route('legal.versions.show', [
                                                'slug' => $termsVersion->document->slug,
                                                'version' => $termsVersion->version_number,
                                            ]) }}">
                                                conditions de vente publiées (v{{ $termsVersion->version_number }})
                                            </a>
                                            pour cette commande.
                                        </span>
                                    </label>
                                @else
                                    <p class="mb-5 rounded-xl p-4" style="background:#42351d;color:#f3d58b;">
                                        Aucun document applicable n’est publié. Le paiement est suspendu; aucun document manquant n’est déclaré accepté.
                                    </p>
                                @endif

                                <button type="submit"
                                        @disabled(! $termsVersion)
                                        class="w-full font-bold py-4 px-4 rounded-xl transition"
                                        style="background: #bd984e; color: #111111;">
                                    Confirmer et payer →
                                </button>
                            </form>

                        @else

                            <div class="p-4 rounded-xl mb-5"
                                 style="background: #42351d; color: #f3d58b;">
                                <strong>Stripe n'est pas encore configuré.</strong>
                                <p class="mt-1">
                                    Aucun paiement ne peut être effectué pour le moment.
                                </p>
                            </div>

                            <button type="button"
                                    disabled
                                    class="w-full font-bold py-4 px-4 rounded-xl cursor-not-allowed"
                                    style="background: #555555; color: #aaaaaa;">
                                Paiement bientôt disponible
                            </button>

                        @endif

                    @elseif($commande->statut_paiement === 'paye')

                        <div class="p-4 rounded-xl"
                             style="background: #173d29; color: #8ee0a9;">
                            <strong>✓ Commande déjà payée</strong>
                            <p class="mt-1">
                                Le paiement de cette commande a bien été enregistré.
                            </p>
                        </div>

                    @else

                        <div class="p-4 rounded-xl"
                             style="background: #42351d; color: #f3d58b;">
                            Cette commande ne peut plus être payée.
                        </div>

                    @endif

                    <a href="{{ $commande->user_id === null
                        ? route('commandes.tracking', $commande->tracking_token)
                        : route('commandes.show', $commande) }}"
                       class="inline-block mt-6 px-5 py-3 rounded-xl font-semibold transition"
                       style="border: 1px solid #bd984e; color: #bd984e;">
                        ← Retour au suivi de ma commande
                    </a>

                </div>
            </div>
        </div>
    </div>

</x-app-layout>
