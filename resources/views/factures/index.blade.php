<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl" style="color:#bd984e;">Mes factures</h2>
    </x-slot>

    <main style="background:#111;min-height:80vh;padding:32px 16px;color:#fff;">
        <div style="max-width:1000px;margin:auto;display:grid;gap:16px;">
            <section style="background:#1c1c1c;border:1px solid #383838;border-radius:12px;padding:24px;">
                <h1 style="font-size:25px;font-weight:bold;">Factures de mes commandes</h1>
                <p style="color:#aaa;margin-top:8px;">
                    Les factures définitives sont émises uniquement après confirmation du paiement par Stripe.
                </p>
            </section>

            @forelse($factures as $facture)
                <article style="background:#1c1c1c;border:1px solid #383838;border-radius:12px;padding:20px;display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;">
                    <div>
                        <h2 style="font-weight:bold;color:#bd984e;">
                            {{ $facture->numero ?? 'Facture en préparation' }}
                        </h2>
                        <p style="color:#ddd;margin-top:5px;">
                            Commande {{ $facture->commande->numero }} · {{ $facture->boutique->nom }}
                        </p>
                        @if($facture->status === 'issued')
                            <p style="color:#aaa;margin-top:4px;">
                                Émise le {{ $facture->issued_at?->format('d/m/Y') }} ·
                                {{ number_format((float) $facture->total, 2, ',', ' ') }}
                                {{ strtoupper($facture->currency) }}
                            </p>
                        @else
                            <p style="color:#f3d58b;margin-top:4px;">
                                En attente des informations légales du vendeur. Aucun PDF définitif n’est disponible.
                            </p>
                        @endif
                    </div>
                    @if($facture->status === 'issued')
                        <a href="{{ route('factures.download', $facture) }}"
                           style="background:#bd984e;color:#111;padding:11px 16px;border-radius:8px;font-weight:bold;">
                            Télécharger ma facture
                        </a>
                    @endif
                </article>
            @empty
                <p style="color:#aaa;background:#1c1c1c;border:1px solid #383838;border-radius:12px;padding:24px;">
                    Aucune facture n’est disponible pour le moment.
                </p>
            @endforelse

            {{ $factures->links() }}
        </div>
    </main>
</x-app-layout>
