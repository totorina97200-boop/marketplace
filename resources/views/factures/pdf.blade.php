<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Facture {{ $facture->numero }}</title>
    <style>
        body { color: #242424; font-family: DejaVu Sans, sans-serif; font-size: 11px; }
        h1 { color: #8e6e2f; font-size: 25px; margin-bottom: 4px; }
        h2 { font-size: 13px; margin: 0 0 8px; }
        .muted { color: #666; }
        .columns { width: 100%; margin: 22px 0; }
        .columns td { vertical-align: top; width: 50%; padding: 10px; border: 1px solid #ddd; }
        table.items { width: 100%; border-collapse: collapse; margin-top: 20px; }
        .items th, .items td { border: 1px solid #ccc; padding: 8px; text-align: left; }
        .items th { background: #f3efe7; }
        .amount { text-align: right !important; white-space: nowrap; }
        .total { text-align: right; font-size: 16px; font-weight: bold; color: #8e6e2f; margin-top: 18px; }
        .notice { margin-top: 18px; padding: 10px; background: #f6f2e9; }
    </style>
</head>
<body>
    <h1>FACTURE</h1>
    <p class="muted">N° {{ $facture->numero }} · émise le {{ $facture->issued_at?->format('d/m/Y') }}</p>
    <p class="muted">Commande {{ $facture->commande->numero }} · paiement confirmé le {{ $facture->paid_at?->format('d/m/Y') }}</p>

    <table class="columns">
        <tr>
            <td>
                <h2>Vendeur</h2>
                <strong>{{ $facture->seller_snapshot['legal_name'] }}</strong><br>
                @if($facture->seller_snapshot['commercial_name'])
                    {{ $facture->seller_snapshot['commercial_name'] }}<br>
                @endif
                {{ $facture->seller_snapshot['address_line_1'] }}<br>
                @if($facture->seller_snapshot['address_line_2'])
                    {{ $facture->seller_snapshot['address_line_2'] }}<br>
                @endif
                {{ $facture->seller_snapshot['postal_code'] }} {{ $facture->seller_snapshot['city'] }}<br>
                {{ $facture->seller_snapshot['country'] }}<br>
                @if($facture->seller_snapshot['email']){{ $facture->seller_snapshot['email'] }}<br>@endif
                @if($facture->seller_snapshot['telephone']){{ $facture->seller_snapshot['telephone'] }}<br>@endif
                Identifiant légal : {{ $facture->seller_snapshot['legal_identifier'] ?: 'Non renseigné' }}<br>
                Identifiant TVA : {{ $facture->seller_snapshot['vat_number'] ?: 'Non renseigné' }}<br>
                Régime fiscal : {{ $facture->seller_snapshot['tax_regime'] ?: 'Non renseigné' }}
            </td>
            <td>
                <h2>Client</h2>
                {{ $facture->customer_snapshot['name'] ?: 'Non renseigné' }}<br>
                {{ $facture->customer_snapshot['email'] ?: 'Non renseigné' }}<br>
                {{ $facture->customer_snapshot['address'] ?: '' }}<br>
                @if($facture->customer_snapshot['address_line_2'])
                    {{ $facture->customer_snapshot['address_line_2'] }}<br>
                @endif
                {{ $facture->customer_snapshot['postal_code'] }} {{ $facture->customer_snapshot['city'] }}<br>
                {{ $facture->customer_snapshot['country'] }}
            </td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th>Désignation</th>
                <th>Quantité</th>
                <th class="amount">Prix unitaire</th>
                <th class="amount">Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach($facture->line_items as $line)
                <tr>
                    <td>{{ $line['name'] }}</td>
                    <td>{{ $line['quantity'] }}</td>
                    <td class="amount">{{ number_format((float) $line['unit_price'], 2, ',', ' ') }} {{ strtoupper($facture->currency) }}</td>
                    <td class="amount">{{ number_format((float) $line['total'], 2, ',', ' ') }} {{ strtoupper($facture->currency) }}</td>
                </tr>
            @endforeach
            <tr>
                <td colspan="3">Sous-total des produits</td>
                <td class="amount">{{ number_format((float) $facture->items_subtotal, 2, ',', ' ') }} {{ strtoupper($facture->currency) }}</td>
            </tr>
            <tr>
                <td colspan="3">Part des frais de livraison attribuée à ces produits</td>
                <td class="amount">{{ number_format((float) $facture->delivery_fee, 2, ',', ' ') }} {{ strtoupper($facture->currency) }}</td>
            </tr>
        </tbody>
    </table>

    <p class="total">Total payé : {{ number_format((float) $facture->total, 2, ',', ' ') }} {{ strtoupper($facture->currency) }}</p>
    <div class="notice">
        Les informations fiscales et les taux de taxe applicables n’ont pas été configurés par le vendeur.
        Aucun montant de taxe n’a été inventé ni calculé séparément par ce document.
    </div>
    @if($facture->seller_snapshot['legal_notices'])
        <p>{{ $facture->seller_snapshot['legal_notices'] }}</p>
    @endif
</body>
</html>
