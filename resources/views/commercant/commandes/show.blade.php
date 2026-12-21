
<x-app-layout>

    <x-slot name="header">
        <h2 class="font-semibold text-xl text-[#44352b]">
            📦 Détail de ma vente
        </h2>
    </x-slot>

    <div style="background:#111; min-height:80vh; padding:35px 20px;color:#fff;">
        <div style="max-width:1000px; margin:auto;">

            <!-- INFORMATIONS COMMANDE -->

            <div style="background:#1c1c1c; padding:28px; border-radius:13px; margin-bottom:22px;border:1px solid #383838;">

                <h1 style="font-size:25px; font-weight:bold; color:#44352b;">
                    Commande {{ $commande->numero }}
                </h1>

                <p style="color:#aaa; margin-top:8px;">
                    Passée le {{ $commande->created_at?->format('d/m/Y à H:i') }}
                </p>

                <p style="margin-top:15px; color:#bd984e;">
                    <strong>Statut :</strong>
                    {{ str_replace('_', ' ', ucfirst($commande->statut)) }}
                </p>

                <p style="color:#bd984e; margin-top:5px;">
                    <strong>Paiement :</strong>
                    {{ str_replace('_', ' ', ucfirst($commande->statut_paiement)) }}
                </p>

                @if(session('success'))
                    <p style="margin-top:14px;color:#8ee0a9;">{{ session('success') }}</p>
                @endif
            </div>

            <div style="background:#1c1c1c; padding:25px; border-radius:13px; margin-bottom:22px;border:1px solid #bd984e;">
                <h2 style="font-size:19px;font-weight:bold;color:#bd984e;margin-bottom:15px;">Préparation des colis de ta boutique</h2>
                <p style="color:#aaa;margin-bottom:14px;">La Marketplace organise la collecte. Ne remets pas le colis au client et ne confirme pas de récupération physique.</p>
                @forelse($commande->deliveryPackages as $package)
                    <article style="padding:14px;background:#252525;border:1px solid #383838;margin-bottom:10px;">
                        <strong style="color:#fff;">Colis #{{ $package->id }}</strong>
                        <p style="color:#bd984e;margin-top:5px;">{{ str_replace('_', ' ', $package->status) }}</p>
                        @foreach($package->lignes as $packageLine)
                            <p style="color:#ccc;">{{ $packageLine->ligneCommande->produit->nom }} × {{ $packageLine->quantity }}</p>
                        @endforeach
                        @if($commande->statut_paiement === 'paye' && $package->status === 'waiting')
                            <form method="POST" action="{{ route('commercant.colis.updateStatut', $package) }}" style="margin-top:10px;">
                                @csrf @method('PATCH')
                                <input type="hidden" name="status" value="preparing">
                                <button style="padding:10px 14px;background:#bd984e;color:#111;font-weight:bold;">Commencer la préparation</button>
                            </form>
                        @elseif($commande->statut_paiement === 'paye' && $package->status === 'preparing')
                            <form method="POST" action="{{ route('commercant.colis.updateStatut', $package) }}" style="margin-top:10px;">
                                @csrf @method('PATCH')
                                <input type="hidden" name="status" value="ready_for_pickup">
                                <button style="padding:10px 14px;background:#bd984e;color:#111;font-weight:bold;">Prêt à récupérer par la Marketplace</button>
                            </form>
                        @elseif($package->ready_at)
                            <p style="color:#aaa;">Prêt le {{ $package->ready_at->format('d/m/Y à H:i') }}</p>
                        @endif
                    </article>
                @empty
                    <p style="color:#aaa;">Aucun colis n’est associé à cette boutique.</p>
                @endforelse
            </div>

            <!-- PRODUITS DU COMMERÇANT -->

            <div style="background:#1c1c1c; padding:25px; border-radius:13px; margin-bottom:22px;border:1px solid #383838;">

                <h2 style="font-size:19px; font-weight:bold; color:#bd984e; margin-bottom:18px;">
                    🛍️ Tes produits dans cette commande
                </h2>

                @forelse ($commande->lignes as $ligne)

                    <div style="display:flex; justify-content:space-between; align-items:center; gap:15px; padding:15px 0; border-bottom:1px solid #eee;">

                        <div>
                            <p style="font-weight:bold; color:#44352b;">
                                {{ $ligne->designation() }}
                            </p>

                            <p style="font-size:14px; color:#777; margin-top:5px;">
                                Quantité : {{ $ligne->quantite }}
                            </p>

                            <p style="font-size:14px; color:#777;">
                                Prix unitaire :
                                {{ number_format((float)$ligne->prix_unitaire, 2, ',', ' ') }} €
                            </p>
                        </div>

                        <p style="font-weight:bold; color:#76533b; white-space:nowrap;">
                            {{ number_format((float)$ligne->prix_unitaire * $ligne->quantite, 2, ',', ' ') }} €
                        </p>

                    </div>

                @empty

                    <p style="color:#777;">
                        Aucun produit de ta boutique dans cette commande.
                    </p>

                @endforelse

                <div style="display:flex; justify-content:space-between; gap:10px; margin-top:22px; font-size:19px; font-weight:bold; color:#44352b;">

                    <span>Total de tes produits</span>

                    <span style="color:#76533b;">
                        {{ number_format($commande->lignes->sum(fn($ligne) => (float)$ligne->prix_unitaire * $ligne->quantite), 2, ',', ' ') }} €
                    </span>

                </div>

            </div>

            <!-- RETOUR -->

            <a href="{{ route('commercant.commandes.index') }}"
               style="display:inline-block; background:#76533b; color:white; padding:12px 20px; border-radius:8px; font-weight:bold; text-decoration:none;">
                ← Retour à mes commandes
            </a>

        </div>
    </div>

</x-app-layout>
