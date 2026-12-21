<x-app-layout>
    <x-slot name="header">
        <div>
            <p style="font-size:11px;letter-spacing:2px;color:#9b713f;font-weight:bold;">{{ config('app.name') }}</p>
            <h2 style="font-size:22px;font-weight:bold;">Prix des produits CJdropshipping</h2>
        </div>
    </x-slot>

    <div style="max-width:1200px;margin:30px auto;padding:0 18px 50px;">
        <div style="padding:18px 20px;margin-bottom:22px;border:1px solid #6f5930;background:#332a1b;border-radius:10px;">
            <strong>Catalogue CJ géré par la plateforme.</strong>
            <p style="margin-top:7px;">
                La recherche catalogue est manuelle. Les synchronisations sont disponibles depuis chaque fiche et
                s’exécutent aussi chaque heure lorsque CJ_API_ENABLED est activé. Les variantes importées restent en
                brouillon; les coûts fournisseur restent en USD. Les estimations de livraison CJ sont informatives
                et ne modifient pas la livraison du marketplace.
            </p>
        </div>

        @if(session('success'))
            <div role="status" style="padding:14px 18px;margin-bottom:18px;background:#1f3a2a;border:1px solid #356747;border-radius:8px;">
                {{ session('success') }}
            </div>
        @endif

        @if(session('error'))
            <div role="alert" style="padding:14px 18px;margin-bottom:18px;background:#452421;border:1px solid #79423d;border-radius:8px;">
                {{ session('error') }}
            </div>
        @endif

        @if($errors->any())
            <div role="alert" style="padding:14px 18px;margin-bottom:18px;background:#452421;border:1px solid #79423d;border-radius:8px;color:#ff9a91;">
                @foreach($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        @foreach($boutiquesAvecMarqueur as $boutiqueMarquee)
            <section style="padding:18px 20px;margin-bottom:14px;border:1px solid {{ $boutiqueMarquee->isOfficialCj() ? '#6f5930' : '#9a4038' }};border-radius:10px;background:#1c1c1c;">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap;">
                    <div>
                        <strong>Boutique #{{ $boutiqueMarquee->id }} · {{ $boutiqueMarquee->nom }}</strong>
                        <p style="margin-top:5px;color:{{ $boutiqueMarquee->isOfficialCj() ? '#f0c77b' : '#ff9a91' }};">
                            {{ $boutiqueMarquee->isOfficialCj() ? 'Marqueur officiel CJ vérifié' : 'Marqueur CJ incohérent — ventes et transferts doivent rester bloqués' }}
                        </p>
                    </div>
                    <form method="POST" action="{{ route('admin.produits-cj.boutique.classification.remove', $boutiqueMarquee) }}"
                          onsubmit="return confirm('Retirer ce marqueur CJ ? Cette action est auditée.');">
                        @csrf
                        @method('DELETE')
                        <label style="display:grid;gap:6px;margin-bottom:8px;">
                            <span>Motif documenté</span>
                            <input name="evidence" minlength="20" maxlength="5000" required
                                   style="padding:9px;border:1px solid #444;border-radius:6px;background:#111;color:#fff;">
                        </label>
                        <button type="submit" style="padding:9px 13px;border:1px solid #8b6a3d;border-radius:6px;background:transparent;color:#f0c77b;">
                            Retirer le marqueur
                        </button>
                    </form>
                </div>
                @if($boutiqueMarquee->officialCjClassificationEvents->isNotEmpty())
                    <details style="margin-top:12px;">
                        <summary style="cursor:pointer;font-weight:bold;">Historique de classification</summary>
                        <ol style="display:grid;gap:8px;margin-top:10px;padding-left:22px;">
                            @foreach($boutiqueMarquee->officialCjClassificationEvents as $event)
                                <li>
                                    <strong>{{ $event->action }}</strong>
                                    · {{ $event->created_at?->format('d/m/Y H:i:s') }}
                                    · {{ $event->actor_label ?: 'Administrateur non identifié' }}
                                    <p style="margin-top:4px;color:#c7c7c7;">{{ $event->evidence }}</p>
                                </li>
                            @endforeach
                        </ol>
                    </details>
                @endif
            </section>
        @endforeach

        @if($boutiqueOfficielle && $boutiqueOfficiellePrete)
            <section id="boutique-officielle" style="padding:20px;margin-bottom:22px;border:1px solid #6f5930;border-radius:10px;background:#1c1c1c;">
                <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:14px;flex-wrap:wrap;">
                    <div>
                        <h3 style="font-size:19px;font-weight:bold;">Boutique officielle Le Grand Marché</h3>
                        <p style="margin-top:5px;color:#afafaf;">Identifiant boutique #{{ $boutiqueOfficielle->id }} · {{ $boutiqueOfficielle->statut }}</p>
                        <p style="margin-top:5px;color:#f0c77b;">Les recettes de cette boutique restent sur le compte de la plateforme; aucun versement Connect ne sera créé.</p>
                    </div>
                    @if($boutiqueOfficielle->statut === 'active')
                        <a href="{{ route('boutiques.show', $boutiqueOfficielle->slug) }}" target="_blank" rel="noopener"
                           style="padding:9px 13px;border:1px solid #8b6a3d;border-radius:6px;color:#f0c77b;">
                            Voir la boutique publique
                        </a>
                    @else
                        <span style="color:#f0c77b;">Boutique inactive : ses produits CJ ne sont pas visibles du public.</span>
                    @endif
                </div>

                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:10px;margin:18px 0;">
                    @foreach([
                        'Fiches CJ' => $metrics['total'],
                        'Publiées' => $metrics['publies'],
                        'Brouillons' => $metrics['brouillons'],
                        'Rupture fournisseur' => $metrics['ruptureFournisseur'],
                        'Mises en avant' => $metrics['misEnAvant'],
                    ] as $label => $value)
                        <div style="padding:12px;background:#151515;border-radius:7px;">
                            <strong>{{ $value }}</strong>
                            <p style="color:#afafaf;font-size:12px;">{{ $label }}</p>
                        </div>
                    @endforeach
                </div>

                <details>
                    <summary style="cursor:pointer;font-weight:bold;color:#f0c77b;">Modifier le profil de la boutique officielle</summary>
                    <form method="POST" action="{{ route('admin.produits-cj.boutique.update') }}" enctype="multipart/form-data"
                          style="display:grid;gap:12px;margin-top:14px;">
                        @csrf
                        @method('PATCH')
                        <label style="display:grid;gap:6px;">
                            <span>Nom public</span>
                            <input name="nom" maxlength="255" required value="{{ old('nom', $boutiqueOfficielle->nom) }}"
                                   style="padding:10px;border:1px solid #444;border-radius:6px;background:#111;color:#fff;">
                        </label>
                        <label style="display:grid;gap:6px;">
                            <span>Adresse publique (slug)</span>
                            <input name="slug" maxlength="255" pattern="[a-z0-9]+(?:-[a-z0-9]+)*" required
                                   value="{{ old('slug', $boutiqueOfficielle->slug) }}"
                                   style="padding:10px;border:1px solid #444;border-radius:6px;background:#111;color:#fff;">
                        </label>
                        <label style="display:grid;gap:6px;">
                            <span>Description publique</span>
                            <textarea name="description" rows="4" maxlength="5000"
                                      style="padding:10px;border:1px solid #444;border-radius:6px;background:#111;color:#fff;">{{ old('description', $boutiqueOfficielle->description) }}</textarea>
                        </label>
                        <label style="display:grid;gap:6px;">
                            <span>Logo (JPEG, PNG ou WebP, max. 2 Mo)</span>
                            @if($boutiqueOfficielle->logo_url)
                                <img src="{{ $boutiqueOfficielle->logo_url }}" alt="" style="width:80px;height:80px;object-fit:contain;">
                            @endif
                            <input type="file" name="logo_upload" accept="image/jpeg,image/png,image/webp">
                        </label>
                        <label style="display:grid;gap:6px;">
                            <span>État public</span>
                            <select name="statut" required style="padding:10px;border:1px solid #444;border-radius:6px;background:#111;color:#fff;">
                                <option value="active" @selected(old('statut', $boutiqueOfficielle->statut) === 'active')>Active</option>
                                <option value="inactive" @selected(old('statut', $boutiqueOfficielle->statut) === 'inactive')>Inactive</option>
                            </select>
                        </label>
                        <button type="submit" class="bouton-enregistrer" style="justify-self:start;padding:11px 16px;border:0;border-radius:6px;font-weight:bold;">
                            Enregistrer le profil de la boutique
                        </button>
                    </form>
                </details>
            </section>
        @else
            <section id="boutique-officielle" style="padding:20px;margin-bottom:22px;border:1px solid #9a4038;border-radius:10px;background:#1c1c1c;">
                <h3 style="font-size:19px;font-weight:bold;">Classification de la boutique officielle CJ</h3>
                <p style="margin-top:7px;color:#ffb6ae;">
                    La désignation officielle exige une décision administrateur documentée. Aucun nom, slug ou type de boutique ne suffit à lui seul.
                </p>
                @if($boutiquesCandidates->isNotEmpty())
                    <form method="POST" action="{{ route('admin.produits-cj.boutique.classification') }}" style="display:grid;gap:10px;margin-top:14px;">
                        @csrf
                        <label style="display:grid;gap:6px;">
                            <span>Boutique système déjà classée officiellement dans le registre financier</span>
                            <select name="boutique_id" required style="padding:10px;border:1px solid #444;border-radius:6px;background:#111;color:#fff;">
                                @foreach($boutiquesCandidates as $candidate)
                                    <option value="{{ $candidate->id }}">#{{ $candidate->id }} · {{ $candidate->nom }} ({{ $candidate->slug }})</option>
                                @endforeach
                            </select>
                        </label>
                        <label style="display:grid;gap:6px;">
                            <span>Preuve ou motif de classification (minimum 20 caractères)</span>
                            <textarea name="evidence" minlength="20" maxlength="5000" required rows="3"
                                      style="padding:10px;border:1px solid #444;border-radius:6px;background:#111;color:#fff;"></textarea>
                        </label>
                        <button type="submit" class="bouton-enregistrer" style="justify-self:start;padding:11px 16px;border:0;border-radius:6px;font-weight:bold;">
                            Désigner cette boutique officielle CJ
                        </button>
                    </form>
                @elseif($boutiquesAvecMarqueur->isEmpty())
                    <details style="margin-top:14px;">
                        <summary style="cursor:pointer;font-weight:bold;color:#f0c77b;">Créer une boutique officielle inactive</summary>
                        <form method="POST" action="{{ route('admin.produits-cj.boutique.create') }}" style="display:grid;gap:10px;margin-top:14px;">
                            @csrf
                            <label style="display:grid;gap:6px;">
                                <span>Nom public</span>
                                <input name="nom" maxlength="255" required value="{{ old('nom') }}"
                                       style="padding:10px;border:1px solid #444;border-radius:6px;background:#111;color:#fff;">
                            </label>
                            <label style="display:grid;gap:6px;">
                                <span>Adresse publique (slug)</span>
                                <input name="slug" maxlength="255" pattern="[a-z0-9]+(?:-[a-z0-9]+)*" required value="{{ old('slug') }}"
                                       style="padding:10px;border:1px solid #444;border-radius:6px;background:#111;color:#fff;">
                            </label>
                            <label style="display:grid;gap:6px;">
                                <span>Description</span>
                                <textarea name="description" rows="3" maxlength="5000"
                                          style="padding:10px;border:1px solid #444;border-radius:6px;background:#111;color:#fff;">{{ old('description') }}</textarea>
                            </label>
                            <label style="display:grid;gap:6px;">
                                <span>Preuve ou motif de classification (minimum 20 caractères)</span>
                                <textarea name="evidence" minlength="20" maxlength="5000" required rows="3"
                                          style="padding:10px;border:1px solid #444;border-radius:6px;background:#111;color:#fff;"></textarea>
                            </label>
                            <button type="submit" class="bouton-enregistrer" style="justify-self:start;padding:11px 16px;border:0;border-radius:6px;font-weight:bold;">
                                Créer et classer inactive
                            </button>
                        </form>
                    </details>
                @else
                    <p style="margin-top:10px;color:#ff9a91;">
                        Des marqueurs CJ existent mais aucune classification sûre n’est prête. Corrigez ou retirez les marqueurs incohérents avant de continuer.
                    </p>
                @endif
            </section>
        @endif

        @if($approbationsFournisseur->isNotEmpty())
            <section style="padding:18px 20px;margin-bottom:22px;border:1px solid #333;border-radius:10px;background:#1c1c1c;">
                <h3 style="font-size:18px;font-weight:bold;">Revue administrative des lignes fournisseur CJ</h3>
                <p style="margin-top:7px;color:#ffcf87;">
                    Une approbation autorise uniquement une commande manuelle. L’application n’envoie aucun ordre fournisseur et ne peut pas vérifier une commande passée sur le portail CJ.
                </p>
                <div style="display:grid;gap:14px;margin-top:14px;">
                    @foreach($approbationsFournisseur as $approval)
                        <article style="padding:14px;border:1px solid #3b3b3b;border-radius:8px;background:#151515;">
                            <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;">
                                <div>
                                    <strong>Commande {{ $approval->commande?->numero ?? '#'.$approval->commande_id }}</strong>
                                    <p style="margin-top:5px;color:#afafaf;">
                                        {{ $approval->produit?->nom ?? $approval->ligneCommande?->designation() ?? 'Produit indisponible' }}
                                        · quantité {{ $approval->quantity }}
                                    </p>
                                    <p style="margin-top:4px;color:#afafaf;">
                                        IDs CJ : produit {{ $approval->cj_product_id ?? 'inconnu' }},
                                        variante {{ $approval->cj_variant_id ?? 'inconnue' }}
                                    </p>
                                </div>
                                <span style="color:{{ $approval->status === \App\Models\CjSupplierOrderApproval::STATUS_BLOCKED ? '#ff9a91' : '#f0c77b' }};">
                                    {{ $approval->status }}
                                    @if($approval->block_reason)
                                        · {{ $approval->block_reason }}
                                    @endif
                                </span>
                            </div>

                            @if($approval->status === \App\Models\CjSupplierOrderApproval::STATUS_AWAITING_REVIEW)
                                <form method="POST" action="{{ route('admin.produits-cj.commandes-fournisseur.approbation', $approval) }}"
                                      style="display:grid;gap:8px;margin-top:12px;">
                                    @csrf
                                    <label style="display:grid;gap:6px;">
                                        <span>Éléments vérifiés et décision (minimum 20 caractères)</span>
                                        <textarea name="evidence" minlength="20" maxlength="5000" required rows="2"
                                                  style="padding:9px;border:1px solid #444;border-radius:6px;background:#111;color:#fff;"></textarea>
                                    </label>
                                    <button type="submit" class="bouton-enregistrer" style="justify-self:start;padding:9px 13px;border:0;border-radius:6px;font-weight:bold;">
                                        Approuver le traitement manuel
                                    </button>
                                </form>
                            @endif

                            @if($approval->events->isNotEmpty())
                                <details style="margin-top:10px;">
                                    <summary style="cursor:pointer;color:#afafaf;">Historique de revue</summary>
                                    <ul style="display:grid;gap:4px;margin-top:8px;color:#afafaf;">
                                        @foreach($approval->events as $event)
                                            <li>{{ $event->created_at?->format('d/m/Y H:i') }} · {{ $event->action }} · {{ $event->actor_label ?? 'Système' }} · {{ $event->evidence }}</li>
                                        @endforeach
                                    </ul>
                                </details>
                            @endif
                        </article>
                    @endforeach
                </div>
            </section>
        @endif

        <section style="padding:18px 20px;margin-bottom:22px;border:1px solid #333;border-radius:10px;background:#1c1c1c;">
            <h3 style="font-size:18px;font-weight:bold;">Connexion à l’API officielle CJ</h3>
            <p style="margin-top:7px;color:#afafaf;">
                L’API Key est échangée côté serveur contre les jetons CJ; aucune clé ni aucun jeton n’est affiché.
            </p>
            <p style="margin-top:6px;color:#afafaf;">
                État de la fonctionnalité :
                {{ config('services.cj.enabled') ? 'activée' : 'désactivée' }}
            </p>
            <form method="POST" action="{{ route('admin.produits-cj.test-connexion') }}" style="margin-top:14px;">
                @csrf
                <button type="submit" class="bouton-enregistrer" style="padding:11px 16px;border:0;border-radius:6px;font-weight:bold;">
                    Tester la connexion CJ
                </button>
            </form>
        </section>

        <section style="padding:18px 20px;margin-bottom:22px;border:1px solid #333;border-radius:10px;background:#1c1c1c;">
            <h3 style="font-size:18px;font-weight:bold;">Rechercher dans le catalogue CJ</h3>
            <form method="GET" action="{{ route('admin.produits-cj.index') }}" style="display:flex;gap:10px;align-items:end;flex-wrap:wrap;margin-top:12px;">
                <label style="display:grid;gap:6px;min-width:240px;">
                    <span>Nom du produit ou SKU</span>
                    <input
                        name="q"
                        type="search"
                        maxlength="200"
                        value="{{ $keyword }}"
                        required
                        style="padding:10px;border:1px solid #444;border-radius:6px;background:#111;color:#fff;"
                    >
                </label>
                <button type="submit" class="bouton-enregistrer" style="padding:11px 16px;border:0;border-radius:6px;font-weight:bold;">
                    Rechercher
                </button>
            </form>
            @if($erreurRecherche)
                <p role="alert" style="margin-top:12px;color:#ff9a91;">{{ $erreurRecherche }}</p>
            @endif
        </section>

        @if($resultatsRecherche !== null)
            <section style="margin-bottom:26px;">
                <h3 style="font-size:19px;font-weight:bold;margin-bottom:12px;">Résultats catalogue CJ</h3>
                @forelse($resultatsRecherche['products'] as $resultat)
                    <article style="display:flex;gap:16px;align-items:center;margin-bottom:12px;padding:15px;border:1px solid #333;border-radius:10px;background:#1c1c1c;">
                        @if($resultat['image'])
                            <img src="{{ $resultat['image'] }}" alt="" style="width:76px;height:76px;object-fit:contain;background:#fff;border-radius:6px;">
                        @endif
                        <div style="flex:1;min-width:200px;">
                            <strong>{{ $resultat['name'] ?: 'Produit CJ sans nom' }}</strong>
                            <p style="color:#afafaf;margin-top:4px;">SKU : {{ $resultat['sku'] ?: '—' }}</p>
                            <p style="color:#afafaf;">Prix catalogue : {{ $resultat['supplier_price_usd'] ?? '—' }} USD
                                · Stock catalogue : {{ $resultat['inventory'] === null ? 'non fourni' : $resultat['inventory'] }}</p>
                        </div>
                        <a href="{{ route('admin.produits-cj.catalogue.detail', $resultat['id']) }}" style="padding:10px 14px;border:1px solid #8b6a3d;border-radius:6px;color:#f0c77b;">
                            Voir détails et variantes
                        </a>
                    </article>
                @empty
                    <p style="padding:16px;border:1px solid #333;border-radius:8px;background:#1c1c1c;">Aucun produit trouvé.</p>
                @endforelse

                @if($resultatsRecherche['total_pages'] > 1)
                    <nav aria-label="Pagination du catalogue CJ" style="display:flex;gap:12px;margin-top:12px;">
                        @if($resultatsRecherche['page'] > 1)
                            <a href="{{ route('admin.produits-cj.index', ['q' => $keyword, 'catalog_page' => $resultatsRecherche['page'] - 1]) }}">Page précédente</a>
                        @endif
                        <span>Page {{ $resultatsRecherche['page'] }} sur {{ $resultatsRecherche['total_pages'] }}</span>
                        @if($resultatsRecherche['page'] < $resultatsRecherche['total_pages'])
                            <a href="{{ route('admin.produits-cj.index', ['q' => $keyword, 'catalog_page' => $resultatsRecherche['page'] + 1]) }}">Page suivante</a>
                        @endif
                    </nav>
                @endif
            </section>
        @endif

        @forelse($produits as $produit)
            <section style="margin-bottom:20px;padding:22px;border:1px solid #333;border-radius:12px;background:#1c1c1c;">
                <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:18px;flex-wrap:wrap;">
                    <div>
                        <h3 style="font-size:20px;font-weight:bold;">{{ $produit->nom }}</h3>
                        <p style="color:#afafaf;margin-top:4px;">Boutique associée : {{ $produit->boutique?->nom ?? '—' }}</p>
                    </div>
                    @if($produit->cj_supplier_price_increased)
                        <p role="alert" style="padding:9px 12px;border:1px solid #8a6333;border-radius:8px;background:#332a1b;color:#f0c77b;">
                            Hausse du prix fournisseur CJ détectée
                        </p>
                    @endif
                </div>

                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:13px;margin:20px 0;">
                    <div>
                        <strong>Dernier prix fournisseur CJ, USD</strong>
                        <p>
                            @if($produit->cj_supplier_price_usd !== null)
                                {{ number_format((float) $produit->cj_supplier_price_usd, 2, ',', ' ') }} USD
                            @else
                                Non synchronisé
                            @endif
                        </p>
                    </div>
                    <div>
                        <strong>Dernière synchronisation fournisseur</strong>
                        <p>{{ $produit->cj_supplier_price_synced_at?->format('d/m/Y H:i') ?? 'Jamais' }}</p>
                    </div>
                    <div>
                        <strong>Prix fournisseur précédent</strong>
                        <p>
                            @if($produit->cj_supplier_price_usd_previous !== null)
                                {{ number_format((float) $produit->cj_supplier_price_usd_previous, 2, ',', ' ') }} USD
                            @else
                                —
                            @endif
                        </p>
                    </div>
                    <div>
                        <strong>Stock CJ synchronisé</strong>
                        <p>{{ $produit->cj_stock === null ? 'Non synchronisé' : ($produit->cj_stock > 0 ? $produit->cj_stock.' disponible(s)' : 'Rupture de stock') }}</p>
                    </div>
                    <div>
                        <strong>Stock commercial manuel</strong>
                        <p>{{ $produit->stock }} disponible(s)</p>
                    </div>
                </div>

                <div style="padding:16px;margin-bottom:18px;background:#151515;border-radius:8px;">
                    <strong>Coût fournisseur et stock</strong>
                    <p>Prix public saisi : {{ number_format((float) $produit->prix, 2, ',', ' ') }} €</p>
                    <p>Coût fournisseur : {{ $produit->cj_supplier_price_usd === null ? 'indisponible' : number_format((float) $produit->cj_supplier_price_usd, 2, ',', ' ').' USD' }}.</p>
                    <p>Aucune conversion USD/EUR, marge, commission ni imputation de frais n’est estimée ici.</p>
                    <p>Stock CJ disponible : {{ $produit->cj_stock === null ? 'non synchronisé' : ($produit->cj_stock > 0 ? $produit->cj_stock.' unité(s)' : 'rupture de stock') }}</p>
                    @if($produit->cj_inventories)
                        <p style="margin-top:6px;color:#afafaf;">Stocks par entrepôt :
                            @foreach($produit->cj_inventories as $entrepot)
                                {{ $entrepot['country_code'] }} {{ $entrepot['stock'] }}
                                ({{ $entrepot['verified'] === 1 ? 'vérifié' : 'non vérifié' }}){{ $loop->last ? '' : ' · ' }}
                            @endforeach
                        </p>
                    @endif
                </div>

                @if(! $produit->actif)
                    <p style="margin-bottom:12px;color:#f0c77b;">Brouillon : cette fiche n’est pas publiée sur le marketplace.</p>
                @endif

                <div style="display:flex;gap:12px;flex-wrap:wrap;margin-bottom:16px;">
                    <a href="{{ route('admin.produits-cj.produits.edit', $produit) }}"
                       style="padding:10px 14px;border:1px solid #8b6a3d;border-radius:6px;color:#f0c77b;">
                        Modifier la fiche complète
                    </a>
                    <form method="POST" action="{{ route('admin.produits-cj.publication.update', $produit) }}">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="actif" value="{{ $produit->actif ? '0' : '1' }}">
                        <button type="submit"
                                style="padding:10px 14px;border:1px solid #8b6a3d;border-radius:6px;background:transparent;color:#f0c77b;">
                            {{ $produit->actif ? 'Dépublier le produit' : 'Publier sur la boutique' }}
                        </button>
                    </form>
                    @if($produit->isPubliclyAvailable())
                        <a href="{{ route('produits.show', $produit->slug) }}" target="_blank" rel="noopener"
                           style="padding:10px 14px;border:1px solid #444;border-radius:6px;color:#ddd;">
                            Ouvrir la fiche publique
                        </a>
                    @endif
                </div>

                @if($produit->isCjCatalogManaged())
                    <form method="POST" action="{{ route('admin.produits-cj.synchroniser', $produit) }}" style="margin-bottom:18px;">
                        @csrf
                        <button type="submit" style="padding:10px 14px;border:1px solid #8b6a3d;border-radius:6px;background:transparent;color:#f0c77b;">
                            Synchroniser le coût et le stock CJ
                        </button>
                    </form>
                @endif

                <form method="POST" action="{{ route('admin.produits-cj.prix.update', $produit) }}">
                    @csrf
                    @method('PATCH')
                    <label for="prix-{{ $produit->id }}" style="display:block;font-weight:bold;margin-bottom:8px;">
                        Prix de vente public (€)
                    </label>
                    <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
                        <input
                            id="prix-{{ $produit->id }}"
                            name="prix"
                            type="number"
                            inputmode="decimal"
                            min="0.01"
                            step="0.01"
                            value="{{ old('prix', $produit->prix) }}"
                            required
                            style="max-width:240px;padding:10px;border:1px solid #444;border-radius:6px;background:#111;color:#fff;"
                        >
                        <button type="submit" class="bouton-enregistrer" style="padding:11px 16px;border:0;border-radius:6px;font-weight:bold;">
                            Enregistrer mon prix
                        </button>
                    </div>
                    @error('prix')
                        <p role="alert" style="margin-top:7px;color:#ff9a91;">{{ $message }}</p>
                    @enderror
                </form>

                @if($produit->syncLogs->isNotEmpty())
                    <details style="margin-top:18px;">
                        <summary style="cursor:pointer;font-weight:bold;">Historique de synchronisation</summary>
                        <ul style="display:grid;gap:6px;margin-top:10px;">
                            @foreach($produit->syncLogs as $log)
                                <li>
                                    {{ $log->created_at->format('d/m/Y H:i') }} ·
                                    {{ $log->operation === 'import' ? 'Import' : 'Synchronisation' }} ·
                                    {{ $log->status === 'success' ? 'réussie' : 'échec' }}
                                    @if($log->supplier_price_usd !== null)
                                        · {{ number_format((float) $log->supplier_price_usd, 2, ',', ' ') }} USD
                                    @endif
                                    @if($log->stock_after !== null)
                                        · stock {{ $log->stock_after }}
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </details>
                @endif
            </section>
        @empty
            <section style="padding:24px;border:1px solid #333;border-radius:12px;background:#1c1c1c;">
                <h3 style="font-size:18px;font-weight:bold;">Aucun produit de provenance CJ</h3>
                <p style="margin-top:8px;color:#afafaf;">
                    Aucun produit CJ n’a encore été importé dans la boutique de la plateforme. Recherchez un produit
                    dans le catalogue ci-dessus, choisissez « Voir détails et variantes », puis saisissez le prix public
                    et importez la variante en brouillon. Une connexion API réussie n’importe aucun produit automatiquement.
                </p>
            </section>
        @endforelse

        <div style="margin-top:20px;">{{ $produits->links() }}</div>
    </div>
</x-app-layout>
