<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-xl" style="color:#bd984e;">Facturation et expéditions</h2>
            <a href="{{ route('admin.livraisons.index') }}" style="color:#bd984e;">Suivi des colis</a>
        </div>
    </x-slot>

    <main style="background:#111;min-height:80vh;padding:28px 16px;color:#fff;">
        <div style="max-width:1280px;margin:auto;display:grid;gap:18px;">
            @if(session('success'))
                <p style="background:#173d29;padding:12px;border-radius:8px;">{{ session('success') }}</p>
            @endif
            @if(session('error'))
                <p style="background:#481f1f;padding:12px;border-radius:8px;">{{ session('error') }}</p>
            @endif
            @if($errors->any())
                <div style="background:#481f1f;padding:12px;border-radius:8px;">
                    @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
                </div>
            @endif

            <section style="background:#2b2418;border:1px solid #725a34;border-radius:12px;padding:18px;color:#f3d58b;">
                <strong>Intégration CJdropshipping : non opérationnelle.</strong>
                Aucun appel fournisseur, aucune transmission d’adresse, commande, étiquette, déclaration ou suivi CJ n’est activé dans cette version. Les documents ci-dessous n’existent que s’ils ont été émis par un vendeur, un transporteur ou ajoutés manuellement par un administrateur.
            </section>

            <section style="background:#1c1c1c;border:1px solid #383838;border-radius:12px;padding:18px;">
                <h3 style="color:#bd984e;font-weight:bold;">Synthèse financière Stripe</h3>
                <p style="color:#ccc;">
                    Frais Stripe confirmés depuis les Balance Transactions :
                    {{ number_format($confirmedStripeFeeCents / 100, 2, ',', ' ') }}
                    {{ strtoupper(config('services.stripe.currency', 'eur')) }}.
                    Aucun frais n’est imputé au vendeur; la règle contractuelle d’ajustement reste à définir.
                </p>
                <p style="color:#aaa;">
                    Balance Transactions enregistrées : {{ $balanceTransactionCount }}
                    · En suspense ou incohérentes : {{ $balanceTransactionSuspenseCount }}
                </p>
                <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
                    @foreach($classificationTotals as $summary)
                        <article style="border:1px solid #383838;border-radius:8px;padding:12px;">
                            <strong style="color:#bd984e;">
                                {{ match($summary->classification) {
                                    'official' => 'Boutique officielle — revenus plateforme',
                                    'independent' => 'Commerçants indépendants',
                                    default => 'Boutiques non vérifiées — transferts bloqués',
                                } }}
                            </strong>
                            <p>{{ $summary->payment_count }} allocations suivies</p>
                            <p>Brut initial : {{ number_format((float) $summary->gross_amount, 2, ',', ' ') }}</p>
                            <p>Commission initiale : {{ number_format((float) $summary->commission_amount, 2, ',', ' ') }}</p>
                            <p>Net vendeur initial : {{ number_format((float) $summary->initial_seller_net, 2, ',', ' ') }}</p>
                            <p>Transferts confirmés : {{ number_format($summary->transfer_cents / 100, 2, ',', ' ') }}</p>
                            <p>Inversions confirmées : {{ number_format($summary->reversed_cents / 100, 2, ',', ' ') }}</p>
                        </article>
                    @endforeach
                </div>
                <p style="color:#aaa;margin-top:8px;">
                    Ces allocations sont les montants initiaux; les remboursements, litiges, inversions et écarts restent détaillés par opération ci-dessous.
                </p>
            </section>

            <section style="background:#1c1c1c;border:1px solid #383838;border-radius:12px;padding:18px;">
                <h3 style="color:#bd984e;font-weight:bold;">Classification vérifiée des boutiques</h3>
                <p style="color:#ccc;">
                    Une classification officielle conserve les recettes sur la plateforme et interdit tout transfert Connect.
                    Seule une classification indépendante vérifiée par un administrateur autorise le transfert. Le type ou le nom de boutique ne sert jamais de preuve.
                </p>
                @foreach($classificationBoutiques as $boutique)
                    <article style="border-top:1px solid #383838;padding:12px 0;">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <strong>{{ $boutique->nom }}</strong>
                                <p style="color:#aaa;">
                                    Classement : {{ $boutique->stripe_payout_classification ?: 'unverified' }}
                                    · Compte Connect : {{ $boutique->stripe_account_id ?: 'aucun' }}
                                </p>
                                @if(
                                    $boutique->stripe_payout_classification === 'official' &&
                                    ($boutique->stripe_account_id || $boutique->stripe_charges_enabled || $boutique->stripe_payouts_enabled)
                                )
                                    <p style="color:#fca5a5;">Incohérence : boutique officielle avec un compte ou des capacités Stripe Connect.</p>
                                @elseif(
                                    $boutique->stripe_payout_classification === 'independent' &&
                                    (
                                        !$boutique->stripe_payout_classified_at ||
                                        !$boutique->stripePayoutClassifier ||
                                        $boutique->stripePayoutClassifier->role !== 'admin' ||
                                        !$boutique->stripe_payout_classification_evidence
                                    )
                                )
                                    <p style="color:#fca5a5;">Incohérence : la preuve ou l’audit administrateur du classement indépendant est incomplet; transfert bloqué.</p>
                                @endif
                            </div>
                            @if($boutique->stripe_payout_classified_at)
                                <p style="color:#aaa;">
                                    Vérifié le {{ $boutique->stripe_payout_classified_at->format('d/m/Y H:i') }}
                                    par {{ $boutique->stripePayoutClassifier?->name ?? 'administrateur supprimé' }}
                                </p>
                            @else
                                <p style="color:#fca5a5;">Non vérifiée — aucun transfert autorisé.</p>
                            @endif
                        </div>
                        @if($boutique->stripe_payout_classification_evidence)
                            <p style="color:#ccc;">Preuve actuelle : {{ $boutique->stripe_payout_classification_evidence }}</p>
                        @endif
                        @if($boutique->stripePayoutClassificationEvents->isNotEmpty())
                            <details style="color:#aaa;margin-top:6px;">
                                <summary style="cursor:pointer;">Historique de classification</summary>
                                @foreach($boutique->stripePayoutClassificationEvents as $event)
                                    <p>
                                        {{ $event->created_at?->format('d/m/Y H:i') }}
                                        · {{ $event->classification }}
                                        · {{ $event->actor_label ?: $event->actor?->name ?: 'acteur supprimé' }}
                                        · {{ $event->evidence }}
                                    </p>
                                @endforeach
                            </details>
                        @endif
                        <form method="POST"
                              action="{{ route('admin.facturation-expeditions.boutiques.classification.update', $boutique) }}"
                              class="grid grid-cols-1 items-end gap-3 md:grid-cols-3"
                              style="margin-top:10px;">
                            @csrf
                            @method('PATCH')
                            <label>Classement
                                <select name="classification" required style="display:block;width:100%;background:#111;color:#fff;padding:8px;">
                                    <option value="unverified" @selected($boutique->stripe_payout_classification === 'unverified')>Non vérifiée — transfert bloqué</option>
                                    <option value="official" @selected($boutique->stripe_payout_classification === 'official')>Officielle — revenus plateforme</option>
                                    <option value="independent" @selected($boutique->stripe_payout_classification === 'independent')>Indépendante — transfert Connect possible</option>
                                </select>
                            </label>
                            <label class="md:col-span-2">Source / preuve du classement
                                <textarea name="evidence" required minlength="8" maxlength="2000" rows="2"
                                          style="display:block;width:100%;background:#111;color:#fff;padding:8px;"></textarea>
                            </label>
                            <button style="background:#bd984e;color:#111;padding:10px 14px;border-radius:8px;font-weight:bold;">
                                Enregistrer le classement
                            </button>
                        </form>
                    </article>
                @endforeach
                {{ $classificationBoutiques->links() }}
            </section>

            <details style="background:#1c1c1c;border:1px solid #383838;border-radius:12px;padding:18px;">
                <summary style="color:#bd984e;font-weight:bold;cursor:pointer;">Configuration légale et commission de la plateforme</summary>
                <form method="POST" action="{{ route('admin.facturation-expeditions.configuration.update') }}"
                      style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;margin-top:18px;">
                    @csrf
                    @method('PATCH')
                    <label>Nom commercial<input name="commercial_name" value="{{ old('commercial_name', $settings->commercial_name) }}" maxlength="150" style="display:block;width:100%;background:#111;color:#fff;padding:8px;"></label>
                    <label>Raison sociale<input name="legal_name" value="{{ old('legal_name', $settings->legal_name) }}" maxlength="180" style="display:block;width:100%;background:#111;color:#fff;padding:8px;"></label>
                    <label>Identifiant légal<input name="legal_identifier" value="{{ old('legal_identifier', $settings->legal_identifier) }}" maxlength="120" style="display:block;width:100%;background:#111;color:#fff;padding:8px;"></label>
                    <label>Identifiant TVA<input name="vat_number" value="{{ old('vat_number', $settings->vat_number) }}" maxlength="80" style="display:block;width:100%;background:#111;color:#fff;padding:8px;"></label>
                    <label>Régime fiscal<input name="tax_regime" value="{{ old('tax_regime', $settings->tax_regime) }}" maxlength="120" style="display:block;width:100%;background:#111;color:#fff;padding:8px;"></label>
                    <label>Email de contact<input type="email" name="contact_email" value="{{ old('contact_email', $settings->contact_email) }}" maxlength="255" style="display:block;width:100%;background:#111;color:#fff;padding:8px;"></label>
                    <label>Téléphone<input name="contact_phone" value="{{ old('contact_phone', $settings->contact_phone) }}" maxlength="50" style="display:block;width:100%;background:#111;color:#fff;padding:8px;"></label>
                    <label>Commission plateforme (%)<input required type="number" step="0.01" min="0" max="100" name="platform_fee_percent" value="{{ old('platform_fee_percent', $settings->platform_fee_percent) }}" style="display:block;width:100%;background:#111;color:#fff;padding:8px;"></label>
                    <label class="md:col-span-2">Adresse professionnelle<textarea name="professional_address" rows="3" maxlength="2000" style="display:block;width:100%;background:#111;color:#fff;padding:8px;">{{ old('professional_address', $settings->professional_address) }}</textarea></label>
                    <label class="md:col-span-2">Mentions légales<textarea name="legal_notices" rows="3" maxlength="5000" style="display:block;width:100%;background:#111;color:#fff;padding:8px;">{{ old('legal_notices', $settings->legal_notices) }}</textarea></label>
                    <button style="background:#bd984e;color:#111;padding:10px 14px;border-radius:8px;font-weight:bold;">Enregistrer</button>
                </form>
                <p style="color:#aaa;margin-top:10px;">Les champs d’identification et de fiscalité restent vides tant qu’ils ne sont pas vérifiés et saisis. Cette configuration plateforme ne remplace pas les informations du vendeur inscrites sur chaque facture.</p>
            </details>

            <form method="GET" style="background:#1c1c1c;border:1px solid #383838;border-radius:12px;padding:18px;display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:10px;">
                <label>Du<input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" style="display:block;width:100%;background:#111;color:#fff;padding:8px;"></label>
                <label>Au<input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" style="display:block;width:100%;background:#111;color:#fff;padding:8px;"></label>
                <label>Commande<input name="order_number" value="{{ $filters['order_number'] ?? '' }}" style="display:block;width:100%;background:#111;color:#fff;padding:8px;"></label>
                <label>Client (nom/email)<input name="customer" value="{{ $filters['customer'] ?? '' }}" style="display:block;width:100%;background:#111;color:#fff;padding:8px;"></label>
                <label>Commerçant
                    <select name="boutique_id" style="display:block;width:100%;background:#111;color:#fff;padding:8px;">
                        <option value="">Tous</option>
                        @foreach($boutiques as $boutique)
                            <option value="{{ $boutique->id }}" @selected((string) ($filters['boutique_id'] ?? '') === (string) $boutique->id)>{{ $boutique->nom }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Fournisseur / transporteur<input name="provider" value="{{ $filters['provider'] ?? '' }}" placeholder="Valeur enregistrée" style="display:block;width:100%;background:#111;color:#fff;padding:8px;"></label>
                <label>Paiement
                    <select name="payment_status" style="display:block;width:100%;background:#111;color:#fff;padding:8px;">
                        <option value="">Tous</option>
                        @foreach(['en_attente', 'paye', 'expire', 'remboursement_en_cours', 'remboursement_echoue', 'rembourse'] as $status)
                            <option value="{{ $status }}" @selected(($filters['payment_status'] ?? '') === $status)>{{ str_replace('_', ' ', $status) }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Expédition
                    <select name="shipment_status" style="display:block;width:100%;background:#111;color:#fff;padding:8px;">
                        <option value="">Tous</option>
                        @foreach(['waiting', 'preparing', 'ready_for_pickup', 'picked_up', 'packed', 'handed_to_carrier', 'in_transit', 'delivered', 'incident', 'returned'] as $status)
                            <option value="{{ $status }}" @selected(($filters['shipment_status'] ?? '') === $status)>{{ str_replace('_', ' ', $status) }}</option>
                        @endforeach
                    </select>
                </label>
                <button style="align-self:end;background:#bd984e;color:#111;padding:10px;border-radius:8px;font-weight:bold;">Filtrer</button>
            </form>

            @forelse($commandes as $commande)
                <article style="background:#1c1c1c;border:1px solid #383838;border-radius:12px;padding:18px;display:grid;gap:12px;">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h2 style="font-weight:bold;color:#bd984e;">Commande {{ $commande->numero }}</h2>
                            <p>{{ $commande->customer_first_name }} {{ $commande->customer_last_name }} · {{ $commande->customer_email }}</p>
                            <p style="color:#aaa;">
                                {{ $commande->adresseLivraison?->adresse }},
                                {{ $commande->adresseLivraison?->code_postal }} {{ $commande->adresseLivraison?->ville }}
                                {{ $commande->adresseLivraison?->pays }}
                            </p>
                            <p style="color:#aaa;">
                                PaymentIntent Stripe :
                                {{ $commande->stripe_payment_intent_id ?: 'Non renseigné' }}
                            </p>
                        </div>
                        <div style="text-align:right;color:#ddd;">
                            <p>{{ number_format((float) $commande->total, 2, ',', ' ') }} {{ strtoupper($commande->currency ?: 'eur') }}</p>
                            <p>Paiement : {{ str_replace('_', ' ', $commande->statut_paiement) }}</p>
                            <p>Payée le : {{ $commande->paid_at?->format('d/m/Y H:i') ?? 'Non confirmée' }}</p>
                            <p>Fournisseur : {{ $commande->delivery_provider ?: 'Non renseigné' }}</p>
                        </div>
                    </div>

                    @foreach($commande->lignes->groupBy('boutique_id') as $lignesBoutique)
                        <section style="border-top:1px solid #383838;padding-top:10px;">
                            <h3 style="color:#bd984e;font-weight:bold;">{{ $lignesBoutique->first()->boutique?->nom ?? 'Vendeur non disponible' }}</h3>
                            @foreach($lignesBoutique as $ligne)
                                <p style="color:#ccc;">{{ $ligne->designation() }} × {{ $ligne->quantite }}</p>
                            @endforeach
                        </section>
                    @endforeach

                    <section style="border-top:1px solid #383838;padding-top:10px;">
                        <h3 style="color:#bd984e;font-weight:bold;">Rapprochement des transferts</h3>
                        @forelse($commande->paiementsBoutiques as $paiement)
                            <div style="border-top:1px solid #383838;padding:10px 0;">
                                <p style="font-weight:bold;">
                                    {{ $paiement->boutique?->nom ?? 'Boutique indisponible' }}
                                    · {{ str_replace('_', ' ', $paiement->statut_paiement) }}
                                </p>
                                <p style="color:#ccc;">
                                    Brut {{ number_format((float) $paiement->montant_brut, 2, ',', ' ') }}
                                    · Commission {{ number_format((float) $paiement->commission_plateforme, 2, ',', ' ') }}
                                    · Net prévu {{ number_format((float) $paiement->montant_net, 2, ',', ' ') }}
                                    {{ strtoupper($commande->currency ?: 'eur') }}
                                </p>
                                <p style="color:#aaa;">
                                    Transfert {{ $paiement->stripe_transfer_status ?: 'non lancé' }}
                                    @if($paiement->stripe_transfer_id)
                                        · ID Stripe {{ $paiement->stripe_transfer_id }}
                                    @endif
                                    @if($paiement->stripe_transfer_amount_cents !== null)
                                        · {{ number_format($paiement->stripe_transfer_amount_cents / 100, 2, ',', ' ') }} {{ strtoupper($commande->currency ?: 'eur') }} confirmé
                                    @endif
                                    @if($paiement->stripe_transfer_reversed_cents)
                                        · {{ number_format($paiement->stripe_transfer_reversed_cents / 100, 2, ',', ' ') }} inversé
                                    @endif
                                </p>
                                @php
                                    $payoutClassification = $paiement->boutique?->stripe_payout_classification ?? 'unverified';
                                    $financialDeductions = $paiement->financialAllocations
                                        ->filter(function ($allocation) {
                                            $record = $allocation->financialRecord;

                                            return $record && (
                                                ($record->object_type === 'refund' && in_array($record->status, ['pending', 'requires_action', 'succeeded'], true)) ||
                                                ($record->object_type === 'dispute' && $record->status !== 'won')
                                            );
                                        })
                                        ->sum('net_cents');
                                    $netAmountCents = (int) round((float) $paiement->montant_net * 100);
                                    $paidNetCents = max(
                                        0,
                                        (int) ($paiement->stripe_transfer_amount_cents ?? 0) -
                                            (int) ($paiement->stripe_transfer_reversed_cents ?? 0)
                                    );
                                    $settlementDifferenceCents = $netAmountCents -
                                        (int) $financialDeductions -
                                        $paidNetCents;
                                    $independentClassificationVerified =
                                        $payoutClassification === 'independent' &&
                                        $paiement->boutique?->stripe_payout_classification_evidence &&
                                        $paiement->boutique?->stripe_payout_classified_at &&
                                        $paiement->boutique?->stripePayoutClassifier?->role === 'admin';
                                @endphp
                                @if($payoutClassification === 'official')
                                    <p style="color:#f3d58b;">
                                        Boutique officielle : les recettes restent sur la plateforme; aucun transfert Connect.
                                        Brut initial suivi : {{ number_format((float) $paiement->montant_brut, 2, ',', ' ') }}
                                        {{ strtoupper($commande->currency ?: 'eur') }}.
                                    </p>
                                    @if($paiement->stripe_transfer_id)
                                        <p style="color:#fca5a5;">Alerte : un transfert historique existe malgré le classement officiel; rapprochement manuel requis.</p>
                                    @endif
                                @elseif($independentClassificationVerified)
                                    @if($settlementDifferenceCents >= 0)
                                        <p style="color:#ccc;">
                                            Solde calculé à verser : {{ number_format($settlementDifferenceCents / 100, 2, ',', ' ') }}
                                            {{ strtoupper($commande->currency ?: 'eur') }}
                                            avant frais Stripe et ajustements contractuels documentés.
                                        </p>
                                    @else
                                        <p style="color:#fca5a5;">
                                            Écart calculé à rapprocher :
                                            {{ number_format(abs($settlementDifferenceCents) / 100, 2, ',', ' ') }}
                                            {{ strtoupper($commande->currency ?: 'eur') }}.
                                            Aucun montant n’est imputé comme dette vendeur sans règle contractuelle.
                                        </p>
                                    @endif
                                    @if($paiement->stripe_transfer_error || $paiement->stripe_transfer_status === 'erreur')
                                        <p style="color:#fca5a5;">Transfert indépendant en erreur ou incertain; vérifier son ID Stripe avant toute relance.</p>
                                    @endif
                                @else
                                    <p style="color:#fca5a5;">
                                        Classement absent, incomplet ou non indépendant : aucun transfert autorisé.
                                    </p>
                                @endif
                                @if($paiement->stripe_transfer_error)
                                    <p style="color:#fca5a5;">Erreur transfert : {{ $paiement->stripe_transfer_error }}</p>
                                @endif
                            </div>
                        @empty
                            <p style="color:#aaa;">Aucune allocation commerçant enregistrée.</p>
                        @endforelse
                        <h4 style="color:#bd984e;font-weight:bold;margin-top:12px;">Frais et opérations de solde Stripe</h4>
                        @forelse($commande->stripeBalanceTransactions as $balanceTransaction)
                            <div style="border-top:1px solid #383838;padding:10px 0;">
                                <p>
                                    {{ str_replace('_', ' ', $balanceTransaction->stripe_source_type) }}
                                    · source {{ $balanceTransaction->stripe_source_id }}
                                    · état {{ $balanceTransaction->sync_status }}
                                    @if($balanceTransaction->stripe_balance_transaction_id)
                                        · Balance Transaction {{ $balanceTransaction->stripe_balance_transaction_id }}
                                    @endif
                                    @if($balanceTransaction->stripe_event_id)
                                        · événement {{ $balanceTransaction->stripe_event_id }}
                                    @endif
                                </p>
                                @if($balanceTransaction->sync_status === 'synced')
                                    <p style="color:#ccc;">
                                        Montant {{ number_format($balanceTransaction->amount_cents / 100, 2, ',', ' ') }}
                                        · frais Stripe confirmés {{ number_format($balanceTransaction->fee_cents / 100, 2, ',', ' ') }}
                                        · net Stripe {{ number_format($balanceTransaction->net_cents / 100, 2, ',', ' ') }}
                                        {{ strtoupper($balanceTransaction->currency) }}
                                        · statut solde {{ $balanceTransaction->balance_status }}
                                    </p>
                                @else
                                    <p style="color:#fca5a5;">
                                        Frais non rapprochés et non estimés.
                                        @if($balanceTransaction->fee_cents !== null)
                                            Valeur de frais reçue mais non validée :
                                            {{ number_format($balanceTransaction->fee_cents / 100, 2, ',', ' ') }}
                                        @endif
                                    </p>
                                @endif
                                @if($balanceTransaction->fee_details)
                                    @foreach($balanceTransaction->fee_details as $feeDetail)
                                        <p style="color:#aaa;">
                                            {{ $feeDetail['type'] ?? 'Frais Stripe' }}
                                            · {{ $feeDetail['description'] ?? 'Détail Stripe' }}
                                            @if(isset($feeDetail['amount']))
                                                · {{ number_format($feeDetail['amount'] / 100, 2, ',', ' ') }}
                                                {{ strtoupper($feeDetail['currency'] ?? $balanceTransaction->currency ?? '') }}
                                            @endif
                                        </p>
                                    @endforeach
                                @endif
                                @if($balanceTransaction->error_message)
                                    <p style="color:#fca5a5;">{{ $balanceTransaction->error_message }}</p>
                                @endif
                            </div>
                        @empty
                            <p style="color:#aaa;">Aucune Balance Transaction disponible; les frais ne sont pas estimés.</p>
                        @endforelse
                        @if($commande->stripeBalanceTransactions->whereNotIn('sync_status', ['synced', 'not_applicable'])->isNotEmpty())
                            <form method="POST" action="{{ route('admin.facturation-expeditions.balance-transactions.reconcile', $commande) }}">
                                @csrf
                                <button style="background:#bd984e;color:#111;padding:8px 12px;border-radius:8px;font-weight:bold;">
                                    Relancer le rapprochement Stripe
                                </button>
                            </form>
                        @endif
                        <h4 style="color:#bd984e;font-weight:bold;margin-top:12px;">Remboursements et litiges Stripe</h4>
                        @forelse($commande->stripeFinancialRecords as $record)
                            <div style="border-top:1px solid #383838;padding:10px 0;">
                                <p>
                                    {{ ucfirst($record->object_type) }} {{ $record->status }}
                                    · {{ number_format($record->amount_cents / 100, 2, ',', ' ') }} {{ strtoupper($record->currency) }}
                                    · Stripe {{ $record->stripe_object_id }}
                                    · événement {{ $record->stripe_event_id }}
                                </p>
                                @if($record->manual_reconciliation_required)
                                    <p style="color:#fca5a5;">Rapprochement manuel requis.</p>
                                @endif
                                @if($record->error_message)
                                    <p style="color:#fca5a5;">{{ $record->error_message }}</p>
                                @endif
                                @foreach($record->allocations as $allocation)
                                    <p style="color:#aaa;">
                                        {{ $allocation->paiementBoutique?->boutique?->nom ?? 'Boutique indisponible' }}
                                        · brut affecté {{ number_format($allocation->gross_cents / 100, 2, ',', ' ') }}
                                        · commission {{ number_format($allocation->commission_cents / 100, 2, ',', ' ') }}
                                        · net {{ number_format($allocation->net_cents / 100, 2, ',', ' ') }}
                                        · inversion {{ $allocation->reversal_status }}
                                        @if($allocation->stripe_transfer_reversal_id)
                                            · ID Stripe {{ $allocation->stripe_transfer_reversal_id }}
                                        @endif
                                        @if($allocation->reversal_error)
                                            · erreur {{ $allocation->reversal_error }}
                                        @endif
                                    </p>
                                @endforeach
                                @foreach($record->stockAllocations as $stockAllocation)
                                    <p style="color:#aaa;">
                                        Stock restitué · {{ $stockAllocation->ligneCommande?->designation() ?? 'Ligne indisponible' }}
                                        · quantité {{ $stockAllocation->quantity }}
                                        · preuve {{ $stockAllocation->evidence }}
                                        · admin {{ $stockAllocation->actor?->name ?? 'compte supprimé' }}
                                        · {{ $stockAllocation->stock_restored_at?->format('d/m/Y H:i') }}
                                    </p>
                                @endforeach
                                @if($record->object_type === 'refund' && $record->status === 'succeeded')
                                    <form method="POST" action="{{ route('admin.facturation-expeditions.refunds.stock-allocations.store', $record) }}" style="margin-top:10px;padding:10px;background:#111;border-radius:8px;">
                                        @csrf
                                        <strong>Restituer le stock lié à ce remboursement confirmé</strong>
                                        @foreach($commande->lignes as $lineIndex => $line)
                                            @php
                                                $existingStockAllocation = $record->stockAllocations->firstWhere('ligne_commande_id', $line->id);
                                                $remainingStockQuantity = (int) $line->quantite - (int) $line->stock_restored_quantity;
                                            @endphp
                                            <div style="display:flex;gap:8px;align-items:center;margin-top:8px;">
                                                <input type="hidden" name="allocations[{{ $lineIndex }}][ligne_commande_id]" value="{{ $line->id }}">
                                                <label style="flex:1;">
                                                    {{ $line->designation() }} · restant {{ $remainingStockQuantity }}
                                                    <input
                                                        type="number"
                                                        name="allocations[{{ $lineIndex }}][quantity]"
                                                        min="0"
                                                        max="{{ $existingStockAllocation?->quantity ?? $remainingStockQuantity }}"
                                                        value="{{ $existingStockAllocation?->quantity ?? 0 }}"
                                                        style="display:block;width:100%;background:#222;color:#fff;padding:6px;"
                                                    >
                                                </label>
                                            </div>
                                        @endforeach
                                        <label style="display:block;margin-top:8px;">
                                            Référence de preuve de retour ou destruction
                                            <input name="evidence" required maxlength="2000" style="display:block;width:100%;background:#222;color:#fff;padding:6px;">
                                        </label>
                                        <button style="margin-top:8px;background:#bd984e;color:#111;padding:8px 12px;border-radius:8px;font-weight:bold;">
                                            Enregistrer l’allocation auditée
                                        </button>
                                    </form>
                                @endif
                            </div>
                        @empty
                            <p style="color:#aaa;">Aucun remboursement ou litige rapproché.</p>
                        @endforelse
                    </section>

                    <section style="border-top:1px solid #383838;padding-top:10px;">
                        <h3 style="color:#bd984e;font-weight:bold;">Factures vendeurs</h3>
                        @forelse($commande->factures as $facture)
                            <p style="color:#ccc;">
                                {{ $facture->boutique?->nom }} ·
                                {{ $facture->numero ?? 'En attente des informations légales vendeur' }} ·
                                {{ $facture->status === 'issued' ? 'PDF disponible' : 'Aucun PDF définitif' }}
                                @if($facture->status === 'issued')
                                    · <a href="{{ route('factures.download', $facture) }}" style="color:#bd984e;">Télécharger</a>
                                @endif
                            </p>
                        @empty
                            <p style="color:#aaa;">Aucune facture émise (paiement non confirmé ou informations du vendeur manquantes).</p>
                        @endforelse
                    </section>

                    <section style="border-top:1px solid #383838;padding-top:10px;">
                        <h3 style="color:#bd984e;font-weight:bold;">Documents d’expédition disponibles</h3>
                        @forelse($commande->documents as $document)
                            <p style="color:#ccc;">
                                {{ str_replace('_', ' ', $document->document_type) }} · {{ $document->source }}
                                @if($document->package_id) · Colis #{{ $document->package_id }}@endif
                                @if($document->provider) · {{ $document->provider }}@endif
                                · {{ $document->document_date?->format('d/m/Y') ?? 'date non renseignée' }}
                                · <a href="{{ route('admin.facturation-expeditions.documents.download', $document) }}" style="color:#bd984e;">{{ $document->original_file_name }}</a>
                            </p>
                        @empty
                            <p style="color:#aaa;">Aucun document ajouté pour cette commande.</p>
                        @endforelse
                        <form method="POST" enctype="multipart/form-data"
                              action="{{ route('admin.facturation-expeditions.documents.store', $commande) }}"
                              style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:10px;margin-top:12px;">
                            @csrf
                            <label>Type
                                <select required name="document_type" style="display:block;width:100%;background:#111;color:#fff;padding:8px;">
                                    <option value="commercial_invoice">Facture commerciale</option>
                                    <option value="proforma">Facture pro forma</option>
                                    <option value="customs_declaration">Déclaration douanière (fournie)</option>
                                    <option value="shipping_label">Étiquette d’expédition (fournie)</option>
                                    <option value="transport_document">Document de transport (fourni)</option>
                                    <option value="supporting_document">Justificatif complémentaire</option>
                                    <option value="delivery_proof">Preuve de livraison (obligatoire pour le transfert)</option>
                                </select>
                            </label>
                            <label>Colis (obligatoire pour une preuve de livraison)
                                <select name="package_id" style="display:block;width:100%;background:#111;color:#fff;padding:8px;">
                                    <option value="">Aucun colis</option>
                                    @foreach($commande->deliveryPackages as $package)
                                        <option value="{{ $package->id }}">
                                            Colis #{{ $package->id }} · {{ $package->boutique?->nom }}
                                        </option>
                                    @endforeach
                                </select>
                            </label>
                            <label>Boutique (facultatif)
                                <select name="boutique_id" style="display:block;width:100%;background:#111;color:#fff;padding:8px;">
                                    <option value="">Commande entière</option>
                                    @foreach($commande->lignes->pluck('boutique')->unique('id')->filter() as $boutique)
                                        <option value="{{ $boutique->id }}">{{ $boutique->nom }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label>Fournisseur ou transporteur<input name="provider" maxlength="80" style="display:block;width:100%;background:#111;color:#fff;padding:8px;"></label>
                            <label>Date du document<input type="date" name="document_date" style="display:block;width:100%;background:#111;color:#fff;padding:8px;"></label>
                            <label>Fichier (PDF ou image, max. 20 Mo)<input required type="file" name="document" accept=".pdf,.png,.jpg,.jpeg" style="display:block;width:100%;color:#fff;padding:8px;"></label>
                            <button style="align-self:end;background:#bd984e;color:#111;padding:9px;border-radius:8px;font-weight:bold;">Ajouter le document</button>
                        </form>
                    </section>

                    <section style="border-top:1px solid #383838;padding-top:10px;">
                        <h3 style="color:#bd984e;font-weight:bold;">Expédition</h3>
                        @forelse($commande->deliveryPackages as $package)
                            <p style="color:#ccc;">
                                {{ $package->boutique?->nom }} · {{ str_replace('_', ' ', $package->status) }}
                                · {{ $package->carrier_name ?: 'Transporteur non renseigné' }}
                                · {{ $package->tracking_number ?: 'Suivi non disponible' }}
                            </p>
                        @empty
                            <p style="color:#aaa;">Aucun colis enregistré.</p>
                        @endforelse
                    </section>
                </article>
            @empty
                <p style="color:#aaa;">Aucune commande ne correspond aux filtres.</p>
            @endforelse

            {{ $commandes->links() }}
        </div>
    </main>
</x-app-layout>
