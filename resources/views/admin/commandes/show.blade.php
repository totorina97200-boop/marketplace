
<div class="bg-white rounded-xl shadow-sm p-6">
    <h2 class="text-lg font-bold text-[#44352b] mb-4">
        💶 Confirmation de livraison et paiement des boutiques
    </h2>

    @if ($commande->livraison_confirmee)
        <div class="bg-green-100 text-green-800 p-4 rounded-lg mb-4">
            Livraison confirmée.

            @if ($commande->livraison_confirmee_par)
                <p>Par : {{ $commande->livraison_confirmee_par }}</p>
            @endif
            @if ($commande->livraison_confirmee_par_user_id)
                <p>Compte admin : #{{ $commande->livraison_confirmee_par_user_id }}</p>
            @endif

            @if ($commande->livraison_confirmee_le)
                <p>
                    Le : {{ $commande->livraison_confirmee_le->format('d/m/Y à H:i') }}
                </p>
            @endif
        </div>

        @if ($commande->paiementsBoutiques->contains(fn ($paiement) => $paiement->statut_paiement !== 'transfere'))
            <p class="text-gray-700 mb-4">
                Certains transferts restent à traiter. Les preuves privées et événements de chaque colis seront revérifiés avant toute tentative.
            </p>

            <form method="POST"
                  action="{{ route('admin.commandes.confirmer-livraison', $commande) }}"
                  onsubmit="return confirm('Relancer le traitement des transferts ?');">
                @csrf

                <button
                    type="submit"
                    style="background-color: #287a45; color: white; padding: 12px 20px; border-radius: 8px; font-weight: bold;"
                >
                    Relancer les transferts
                </button>
            </form>
        @else
            <p class="text-green-700">
                Tous les transferts sont enregistrés comme effectués.
            </p>
        @endif

    @elseif ($commande->statut_paiement === 'paye')
        <p class="text-gray-700 mb-4">
            La commande est payée. Confirme seulement après avoir vérifié un événement livré audité et un fichier de preuve privé pour chaque colis.
        </p>

        <form method="POST"
              action="{{ route('admin.commandes.confirmer-livraison', $commande) }}"
              onsubmit="return confirm('Confirmer la livraison de cette commande ?');">
            @csrf

            <button
                type="submit"
                style="background-color: #287a45; color: white; padding: 12px 20px; border-radius: 8px; font-weight: bold;"
            >
                Confirmer la livraison
            </button>
        </form>
    @else
        <p class="text-gray-500">
            La livraison pourra être confirmée lorsque le paiement sera validé.
        </p>
    @endif
</div>
