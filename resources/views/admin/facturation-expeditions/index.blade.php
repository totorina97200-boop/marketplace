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
            @if($errors->any())
                <div style="background:#481f1f;padding:12px;border-radius:8px;">
                    @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
                </div>
            @endif

            <section style="background:#2b2418;border:1px solid #725a34;border-radius:12px;padding:18px;color:#f3d58b;">
                <strong>Intégration CJdropshipping : non opérationnelle.</strong>
                Aucun appel fournisseur, aucune transmission d’adresse, commande, étiquette, déclaration ou suivi CJ n’est activé dans cette version. Les documents ci-dessous n’existent que s’ils ont été émis par un vendeur, un transporteur ou ajoutés manuellement par un administrateur.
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
                                <p style="color:#ccc;">{{ $ligne->produit?->nom ?? 'Produit indisponible' }} × {{ $ligne->quantite }}</p>
                            @endforeach
                        </section>
                    @endforeach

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
