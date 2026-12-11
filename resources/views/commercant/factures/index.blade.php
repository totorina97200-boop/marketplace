<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl" style="color:#bd984e;">Mes factures et reversements</h2>
    </x-slot>

    <main style="background:#111;min-height:80vh;padding:32px 16px;color:#fff;">
        <div style="max-width:1050px;margin:auto;display:grid;gap:16px;">
            <section style="background:#1c1c1c;border:1px solid #383838;border-radius:12px;padding:24px;">
                <h1 style="font-size:25px;font-weight:bold;">Documents de vente de {{ $factures->first()?->boutique?->nom ?? 'ma boutique' }}</h1>
                <p style="color:#aaa;margin-top:8px;">
                    La facture du client reste émise par la boutique vendeuse. La commission et le statut du reversement sont affichés séparément ci-dessous.
                </p>
            </section>

            @forelse($factures as $facture)
                @php($paiement = $paiements->get($facture->commande_id))
                <article style="background:#1c1c1c;border:1px solid #383838;border-radius:12px;padding:20px;display:grid;gap:12px;">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 style="font-weight:bold;color:#bd984e;">
                                {{ $facture->numero ?? 'Facture en préparation' }} · commande {{ $facture->commande->numero }}
                            </h2>
                            <p style="color:#aaa;margin-top:5px;">
                                {{ $facture->issued_at?->format('d/m/Y') ?? 'En attente des informations légales' }}
                                · vente {{ number_format((float) $paiement?->montant_brut, 2, ',', ' ') }} {{ strtoupper($facture->currency) }}
                            </p>
                        </div>
                        @if($facture->status === 'issued')
                            <a href="{{ route('factures.download', $facture) }}"
                               style="background:#bd984e;color:#111;padding:10px 14px;border-radius:8px;font-weight:bold;">
                                Télécharger la facture client
                            </a>
                        @endif
                    </div>
                    <div style="border-top:1px solid #383838;padding-top:12px;color:#ddd;">
                        <p>Commission de la plateforme : {{ number_format((float) $paiement?->commission_plateforme, 2, ',', ' ') }} {{ strtoupper($facture->currency) }}</p>
                        <p>Montant net vendeur : {{ number_format((float) $paiement?->montant_net, 2, ',', ' ') }} {{ strtoupper($facture->currency) }}</p>
                        <p>Statut du reversement : {{ $paiement?->stripe_transfer_status ?: $paiement?->statut_paiement ?: 'Non disponible' }}</p>
                    </div>
                </article>
            @empty
                <p style="color:#aaa;background:#1c1c1c;border:1px solid #383838;border-radius:12px;padding:24px;">
                    Aucune facture de vente n’est disponible pour le moment.
                </p>
            @endforelse

            {{ $factures->links() }}
        </div>
    </main>
</x-app-layout>
