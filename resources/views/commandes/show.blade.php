
<x-app-layout>

    <x-slot name="header">
        <h2 class="font-semibold text-xl leading-tight" style="color: #bd984e;">
            📦 Détail de ma commande
        </h2>
    </x-slot>

    @php
        $deviseCommande = strtoupper($commande->currency ?: config('services.stripe.currency', 'eur'));
    @endphp

    <div class="py-12 px-4" style="background: #111111; min-height: 80vh;">
        <div class="max-w-4xl mx-auto">

            <div class="rounded-2xl shadow-xl p-6 sm:p-8"
                 style="background: #1c1c1c; border: 1px solid #333333;">

                <h1 class="text-2xl font-bold mb-3" style="color: #ffffff;">
                    Commande {{ $commande->numero }}
                </h1>

                <p class="mb-6" style="color: #aaaaaa;">
                    Passée le {{ $commande->created_at?->format('d/m/Y à H:i') }}
                </p>

                @if (session('success'))
                    <div class="p-4 rounded-xl mb-5"
                         style="background: #173d29; color: #8ee0a9;">
                        {{ session('success') }}
                    </div>
                @endif

                @if (session('error'))
                    <div class="p-4 rounded-xl mb-5"
                         style="background: #481f1f; color: #ffaaaa;">
                        {{ session('error') }}
                    </div>
                @endif

                @if (session('info'))
                    <div class="p-4 rounded-xl mb-5"
                         style="background: #252d38; color: #c5d9f0;">
                        {{ session('info') }}
                    </div>
                @endif

                @if (request()->query('paiement') === 'retour')
                    @if ($commande->statut_paiement === 'paye')
                        <div class="p-4 rounded-xl mb-5" style="background:#173d29;color:#8ee0a9;">
                            Paiement confirmé par Stripe. Cette commande est payée.
                        </div>
                    @elseif ($commande->statut_paiement === 'en_attente')
                        <div class="p-4 rounded-xl mb-5" style="background:#252d38;color:#c5d9f0;">
                            Retour Stripe reçu : le paiement reste en attente de confirmation. La commande ne sera marquée payée qu’après validation du webhook Stripe signé.
                        </div>
                    @else
                        <div class="p-4 rounded-xl mb-5" style="background:#42351d;color:#f3d58b;">
                            Le retour Stripe ne confirme pas le paiement. Statut actuel : {{ str_replace('_', ' ', $commande->statut_paiement) }}.
                        </div>
                    @endif
                @endif

                @if($guestTracking)
                    <section class="rounded-xl p-5 mb-7" style="background:#252525;border:1px solid #444;">
                        <h2 class="text-lg font-bold mb-3" style="color:#bd984e;">Coordonnées de livraison</h2>
                        <p style="color:#fff;">{{ $commande->customer_first_name }} {{ $commande->customer_last_name }}</p>
                        <p class="mt-1" style="color:#ccc;">{{ $commande->customer_email }}</p>
                        @if($commande->adresseLivraison)
                            <p class="mt-1" style="color:#ccc;">{{ $commande->adresseLivraison->telephone }}</p>
                            <p class="mt-2" style="color:#ccc;">{{ $commande->adresseLivraison->adresse }}</p>
                            @if($commande->adresseLivraison->complement_adresse)
                                <p style="color:#ccc;">{{ $commande->adresseLivraison->complement_adresse }}</p>
                            @endif
                            <p style="color:#ccc;">
                                {{ $commande->adresseLivraison->code_postal }} {{ $commande->adresseLivraison->ville }},
                                {{ $commande->adresseLivraison->pays }}
                            </p>
                        @endif
                    </section>
                @endif

                {{-- STATUT DE LA COMMANDE --}}

                @php
                    $etapes = [
                        [
                            'titre' => 'Commande créée',
                            'date' => $commande->created_at,
                            'terminee' => true,
                        ],
                        [
                            'titre' => 'Paiement confirmé',
                            'date' => $commande->paid_at,
                            'terminee' => $commande->statut_paiement === 'paye',
                        ],
                        [
                            'titre' => 'Préparation',
                            'date' => $commande->preparation_started_at,
                            'terminee' => $commande->preparation_started_at
                                || in_array($commande->statut, ['en_preparation', 'expediee', 'livree']),
                        ],
                        [
                            'titre' => 'Expédition',
                            'date' => $commande->shipped_at,
                            'terminee' => $commande->shipped_at
                                || in_array($commande->statut, ['expediee', 'livree']),
                        ],
                        [
                            'titre' => 'Livraison',
                            'date' => $commande->livraison_confirmee_le,
                            'terminee' => $commande->livraison_confirmee,
                        ],
                    ];
                @endphp

                <section class="rounded-xl p-5 mb-7"
                         style="background:#1c1c1c;border:1px solid #bd984e;">
                    <h2 class="text-lg font-bold mb-5" style="color:#bd984e;">Suivi de la commande</h2>
                    <ol style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:14px;">
                        @foreach($etapes as $etape)
                            <li style="padding:14px;background:#252525;border:1px solid {{ $etape['terminee'] ? '#725a34' : '#383838' }};">
                                <strong style="color:{{ $etape['terminee'] ? '#bd984e' : '#aaa' }};">
                                    {{ $etape['terminee'] ? '✓' : '○' }} {{ $etape['titre'] }}
                                </strong>
                                <p style="margin-top:8px;color:#aaa;font-size:13px;">
                                    @if($etape['date'])
                                        {{ $etape['date']->format('d/m/Y à H:i') }}
                                    @elseif($etape['terminee'])
                                        Confirmée
                                    @else
                                        À venir
                                    @endif
                                </p>
                            </li>
                        @endforeach
                    </ol>
                </section>

                @if($commande->delivery_mode)
                    <section class="rounded-xl p-5 mb-7" style="background:#252525;border:1px solid #444;">
                        <h2 class="text-lg font-bold mb-3" style="color:#bd984e;">Livraison centralisée</h2>
                        <p style="color:#ddd;">
                            Mode {{ $commande->delivery_mode === 'express' ? 'express' : 'normal' }} ·
                            {{ $commande->deliveryDestination?->name }} ·
                            délai estimé {{ $commande->delivery_estimate_min_days }}–{{ $commande->delivery_estimate_max_days }} jours
                        </p>
                        <p style="color:#aaa;margin-top:6px;">
                            @if($commande->delivery_carrier_name)
                                Devis {{ $commande->delivery_carrier_name }}
                                @if($commande->delivery_service_name) · {{ $commande->delivery_service_name }}@endif
                            @else
                                {{ $commande->deliveryRate?->label }} — tarif manuel Marketplace
                            @endif
                            @if($commande->delivery_estimate_at)
                                · livraison estimée le {{ $commande->delivery_estimate_at->format('d/m/Y') }}
                            @endif
                            Les droits de douane et taxes éventuels ne sont pas inclus.
                        </p>
                        @php
                            $totalColis = $commande->deliveryPackages->count();
                            $colisPrets = $commande->deliveryPackages->whereIn('status', ['ready_for_pickup', 'picked_up'])->count();
                            $colisRecuperes = $commande->deliveryPackages->where('status', 'picked_up')->count();
                        @endphp
                        <p style="color:#ccc;margin-top:8px;">
                            Progression de la collecte : {{ $colisPrets }}/{{ $totalColis }} colis prêts ou récupérés ·
                            {{ $colisRecuperes }}/{{ $totalColis }} récupérés par la Marketplace.
                        </p>
                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px;margin-top:14px;">
                            @forelse($commande->deliveryPackages as $package)
                                <article style="padding:12px;background:#1c1c1c;border:1px solid #383838;border-radius:8px;">
                                    <strong style="color:#fff;">{{ $package->boutique?->nom }} — Colis #{{ $package->id }}</strong>
                                    <p style="color:#bd984e;margin-top:5px;">{{ str_replace('_', ' ', $package->status) }}</p>
                                    @if($package->carrier_name)
                                        <p style="color:#ccc;">Transporteur : {{ $package->carrier_name }}</p>
                                    @endif
                                    @if($package->tracking_number)
                                        <p style="color:#ccc;">Suivi : {{ $package->tracking_number }}</p>
                                    @endif
                                    @if($package->tracking_url)
                                        <a href="{{ $package->tracking_url }}" rel="noopener noreferrer" target="_blank" style="color:#bd984e;">Ouvrir le suivi</a>
                                    @endif
                                </article>
                            @empty
                                <p style="color:#aaa;">Les colis seront suivis ici après confirmation du paiement.</p>
                            @endforelse
                        </div>
                        <ol style="margin-top:16px;border-top:1px solid #444;padding-top:12px;">
                            @foreach($commande->deliveryEvents as $event)
                                <li style="color:#ccc;margin:6px 0;">
                                    {{ $event->occurred_at->format('d/m/Y à H:i') }} — {{ $event->eventType?->label ?? str_replace('_', ' ', $event->stage) }}
                                    @if($event->details)<span style="color:#999;"> · {{ $event->details }}</span>@endif
                                </li>
                            @endforeach
                        </ol>
                    </section>
                @endif

                <div class="rounded-xl p-5 mb-7"
                     style="background: #252525; border: 1px solid #444444;">

                    <p style="color: #cccccc;">
                        <strong style="color: #bd984e;">Statut :</strong>
                        {{ str_replace('_', ' ', ucfirst($commande->statut)) }}
                    </p>

                    <p class="mt-3" style="color: #cccccc;">
                        <strong style="color: #bd984e;">Paiement :</strong>
                        @switch($commande->statut_paiement)
                            @case('paye')
                                Payé — confirmé par Stripe
                                @break
                            @case('en_attente')
                                En attente — aucun paiement confirmé
                                @break
                            @case('expire')
                                Expiré — aucun paiement confirmé
                                @break
                            @case('remboursement_en_cours')
                                Remboursement en cours
                                @break
                            @case('remboursement_echoue')
                                Remboursement échoué — vérification nécessaire
                                @break
                            @case('rembourse')
                                Remboursé
                                @break
                            @default
                                {{ str_replace('_', ' ', ucfirst($commande->statut_paiement)) }}
                        @endswitch
                    </p>

                    <p class="mt-3" style="color: #cccccc;">
                        <strong style="color: #bd984e;">Livraison :</strong>
                        {{ $commande->livraison_confirmee ? 'Réception confirmée' : 'En attente de confirmation' }}
                    </p>

                </div>

                @if($commande->factures->isNotEmpty())
                    <section class="rounded-xl p-5 mb-7" style="background:#252525;border:1px solid #bd984e;">
                        <h2 class="text-lg font-bold mb-3" style="color:#bd984e;">Factures des vendeurs</h2>
                        @foreach($commande->factures as $facture)
                            <div class="flex flex-wrap items-center justify-between gap-3 py-3"
                                 style="border-top:1px solid #444;">
                                <div>
                                    <p style="color:#fff;font-weight:bold;">{{ $facture->boutique?->nom ?? 'Vendeur' }}</p>
                                    @if($facture->status === 'issued')
                                        <p style="color:#aaa;">{{ $facture->numero }} · émise le {{ $facture->issued_at?->format('d/m/Y') }}</p>
                                    @else
                                        <p style="color:#aaa;">Facture non disponible : informations légales du vendeur à compléter.</p>
                                    @endif
                                </div>
                                @if($facture->status === 'issued')
                                    @if($guestTracking)
                                        <a href="{{ route('commandes.tracking.factures.download', [$trackingToken, $facture]) }}"
                                           style="color:#bd984e;font-weight:bold;">Télécharger le PDF</a>
                                    @else
                                        <a href="{{ route('factures.download', $facture) }}"
                                           style="color:#bd984e;font-weight:bold;">Télécharger le PDF</a>
                                    @endif
                                @endif
                            </div>
                        @endforeach
                    </section>
                @endif

                {{-- PRODUITS COMMANDÉS --}}

                <h2 class="text-lg font-bold mb-4" style="color: #ffffff;">
                    🛍️ Produits commandés
                </h2>

                @forelse ($commande->lignes as $ligne)

                    <div class="flex justify-between items-center rounded-xl p-4 mb-3 gap-4"
                         style="background: #252525; border: 1px solid #383838;">

                        <div>
                            <p class="font-semibold" style="color: #ffffff;">
                                {{ $ligne->produit?->nom ?? 'Produit indisponible' }}
                            </p>

                            <p class="text-sm mt-1" style="color: #aaaaaa;">
                                Quantité : {{ $ligne->quantite }}
                            </p>
                        </div>

                        <p class="font-bold whitespace-nowrap" style="color: #bd984e;">
                            {{ number_format((float) $ligne->prix_unitaire * $ligne->quantite, 2, ',', ' ') }} {{ $deviseCommande }}
                        </p>

                    </div>

                @empty

                    <p style="color: #aaaaaa;">
                        Aucun produit enregistré dans cette commande.
                    </p>

                @endforelse

                {{-- TOTAL --}}

                <div class="flex justify-between items-center mt-6 pt-5 gap-4"
                     style="border-top: 1px solid #444444;">

                    <span class="text-lg font-bold" style="color: #ffffff;">
                        Total de la commande (produits + livraison)
                    </span>

                    <span class="text-2xl font-bold" style="color: #bd984e;">
                        {{ number_format((float) $commande->total, 2, ',', ' ') }} {{ $deviseCommande }}
                    </span>

                </div>

                {{-- CONFIRMATION DE LIVRAISON --}}

                <div class="mt-8 rounded-xl p-5"
                     style="background: #252525; border: 1px solid #bd984e;">

                    <h2 class="text-lg font-bold mb-4" style="color: #bd984e;">
                        🚚 Confirmation de réception
                    </h2>

                    @if ($commande->livraison_confirmee)

                        <div class="p-4 rounded-xl mb-4"
                             style="background: #173d29; color: #8ee0a9;">

                            <strong>✓ Livraison confirmée</strong>

                            @if ($commande->livraison_confirmee_le)
                                <p class="mt-2">
                                    Le {{ $commande->livraison_confirmee_le->format('d/m/Y à H:i') }}
                                </p>
                            @endif

                            <p class="mt-2">
                                Confirmée par :
                                {{ $commande->livraison_confirmee_par === 'admin' ? 'L’administrateur' : 'Le client' }}
                            </p>

                        </div>

                        @if ($commande->paiementsBoutiques->contains(fn ($paiement) => $paiement->statut_paiement !== 'transfere'))

                            <p class="mb-4" style="color: #cccccc;">
                                Certains transferts aux boutiques restent à traiter.
                            </p>

                            <form method="POST"
                                  action="{{ $guestTracking
                                      ? route('commandes.tracking.confirm-delivery', $trackingToken)
                                      : route('commandes.confirmer-livraison', $commande) }}"
                                  onsubmit="return confirm('Relancer le traitement des transferts ?');">
                                @csrf

                                <button
                                    type="submit"
                                    class="px-6 py-3 rounded-xl font-bold transition"
                                    style="background: #bd984e; color: #111111;">
                                    Relancer les transferts
                                </button>
                            </form>

                        @else

                            <p style="color: #8ee0a9;">
                                Tous les transferts sont enregistrés comme effectués.
                            </p>

                        @endif

                    @elseif ($commande->statut_paiement === 'paye')

                        <p class="mb-4" style="color: #cccccc;">
                            Lorsque tu as reçu ta commande, confirme sa réception
                            pour déclencher le traitement des transferts aux boutiques.
                        </p>

                        <form method="POST"
                              action="{{ $guestTracking
                                  ? route('commandes.tracking.confirm-delivery', $trackingToken)
                                  : route('commandes.confirmer-livraison', $commande) }}"
                              onsubmit="return confirm('Confirmer que tu as bien reçu cette commande ?');">
                            @csrf

                            <button
                                type="submit"
                                class="px-6 py-3 rounded-xl font-bold transition"
                                style="background: #bd984e; color: #111111;">
                                Confirmer la réception
                            </button>
                        </form>

                    @else

                        <p style="color: #aaaaaa;">
                            La confirmation sera disponible lorsque ton paiement sera validé.
                        </p>

                    @endif

                </div>

                {{-- NAVIGATION --}}

                <div class="mt-8 flex flex-wrap gap-3">

                    @unless($guestTracking)
                        <a href="{{ route('commandes.index') }}"
                           class="inline-flex items-center px-5 py-3 rounded-xl font-semibold transition"
                           style="background: #bd984e; color: #111111;">
                            ← Mes commandes
                        </a>
                    @endunless

                    <a href="{{ route('accueil') }}"
                       class="inline-flex items-center px-5 py-3 rounded-xl font-semibold transition"
                       style="background: #333333; color: #ffffff; border: 1px solid #555555;">
                        Continuer mes achats
                    </a>

                </div>

            </div>
        </div>
    </div>

</x-app-layout>
