<?php

namespace App\Http\Controllers;

use App\Models\AdresseLivraison;
use App\Models\Commande;
use App\Models\DeliveryDestination;
use App\Models\DeliveryEvent;
use App\Models\DeliveryPackage;
use App\Models\DeliveryPackageLine;
use App\Models\LigneCommande;
use App\Models\Produit;
use App\Models\ProduitVariante;
use App\Models\User;
use App\Services\CommissionService;
use App\Services\DeliveryQuoteService;
use App\Support\PanierArticleKey;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CommandeController extends Controller
{
    /**
     * Afficher le formulaire de commande.
     */
    public function create(Request $request)
    {
        session()->put(
            'checkout_source',
            $request->query('source') === 'direct' ? 'direct' : 'cart'
        );

        $panier = $this->checkoutBasket();

        if (empty($panier)) {
            return redirect()
                ->route('panier.index')
                ->with('error', 'Ton panier est vide.');
        }

        try {
            $articlesResolus = $this->resolveBasketItems($panier);
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first()
                ?? 'Un produit ou une quantité de ton panier n’est plus disponible.';

            return redirect()->route('panier.index')->with('error', $message);
        }
        $articles = [];
        $sousTotalCentimes = 0;

        foreach ($articlesResolus as $article) {
            $sousTotalCentimes += $article['prix_centimes'] * $article['quantite'];
            $articles[] = [
                ...$article,
                'sous_total' => $article['prix_centimes'] * $article['quantite'] / 100,
            ];
        }

        if ($sousTotalCentimes > (int) config('services.stripe.maximum_amount_minor')) {
            return redirect()
                ->route('panier.index')
                ->with('error', 'Le montant dépasse le plafond pris en charge par Stripe.');
        }

        $checkoutAttemptKey = $this->prepareCheckoutAttemptKey();

        $destinations = DeliveryDestination::query()
            ->where('active', true)
            ->whereHas('rates', fn ($query) => $query->where('active', true))
            ->orderBy('region')
            ->orderBy('name')
            ->get();

        $coordonnees = [];

        if ($client = auth()->user()) {
            [$prenom, $nom] = array_pad(
                preg_split('/\s+/', trim($client->name), 2) ?: [],
                2,
                ''
            );
            $derniereCommande = $client->commandes()
                ->with(['adresseLivraison', 'deliveryDestination'])
                ->latest('id')
                ->first();
            $derniereAdresse = $derniereCommande?->adresseLivraison;

            $coordonnees = [
                'first_name' => $prenom,
                'last_name' => $nom,
                'email' => $client->email,
                'telephone' => $derniereAdresse?->telephone,
                'adresse' => $derniereAdresse?->adresse,
                'complement_adresse' => $derniereAdresse?->complement_adresse,
                'code_postal' => $derniereAdresse?->code_postal,
                'ville' => $derniereAdresse?->ville,
                'destination_code' => $derniereCommande?->deliveryDestination?->code,
            ];
        }

        $sousTotal = $sousTotalCentimes / 100;

        return view('commandes.create', compact(
            'articles',
            'destinations',
            'coordonnees',
            'sousTotal',
            'checkoutAttemptKey'
        ));
    }

    public function deliveryRates(Request $request, DeliveryQuoteService $deliveryQuoteService)
    {
        $data = $request->validate([
            'destination_code' => 'nullable|string|max:8',
            'delivery_mode' => 'nullable|in:normal,express',
            'ville' => 'required|string|max:100',
            'code_postal' => 'required|string|max:20',
        ]);

        $destinationCode = $data['destination_code'] ?? null;
        $destinationDetected = false;

        if (! $destinationCode) {
            $matchingDestinations = DeliveryDestination::query()
                ->where('active', true)
                ->with(['rates' => function ($query) {
                    $query->where('active', true)
                        ->where('origin_code', config('services.delivery.origin_code', 'MQ'));
                }])
                ->get()
                ->filter(function (DeliveryDestination $destination) use ($data): bool {
                    $commune = mb_strtolower(trim($data['ville']));

                    return $destination->rates->contains(function ($rate) use ($commune): bool {
                        if ($rate->commune !== null) {
                            return mb_strtolower(trim($rate->commune)) === $commune;
                        }

                        return $rate->communes !== null && in_array(
                            $commune,
                            array_map(
                                static fn (string $name): string => mb_strtolower(trim($name)),
                                $rate->communes
                            ),
                            true
                        );
                    });
                })
                ->pluck('code')
                ->unique()
                ->values();

            if ($matchingDestinations->count() !== 1) {
                throw ValidationException::withMessages([
                    'destination_code' => $matchingDestinations->isEmpty()
                        ? 'La zone ne peut pas être déduite de cette commune. Choisis une destination configurée.'
                        : 'Plusieurs destinations correspondent à cette commune. Choisis ta destination.',
                ]);
            }

            $destinationCode = (string) $matchingDestinations->first();
            $destinationDetected = true;
        }

        $panier = $this->checkoutBasket();
        if (empty($panier)) {
            throw ValidationException::withMessages([
                'panier' => 'Ton panier est vide.',
            ]);
        }

        $items = $this->resolveBasketItems($panier);
        $subtotalCentimes = collect($items)->sum(
            fn (array $item): int => $item['prix_centimes'] * $item['quantite']
        );

        if ($subtotalCentimes > (int) config('services.stripe.maximum_amount_minor')) {
            throw ValidationException::withMessages([
                'panier' => 'Le montant dépasse le plafond pris en charge par Stripe.',
            ]);
        }

        $this->prepareCheckoutAttemptKey();

        $quotes = [];
        $modeErrors = [];

        foreach (['normal', 'express'] as $mode) {
            try {
                $quotes[$mode] = $deliveryQuoteService->quote(
                    $destinationCode,
                    $data['ville'],
                    $mode,
                    $items
                );
            } catch (ValidationException $exception) {
                $modeErrors[$mode] = $exception->errors();
            }
        }

        $selectedMode = $data['delivery_mode'] ?? array_key_first($quotes);

        if ($selectedMode === null) {
            throw ValidationException::withMessages([
                'livraison' => 'La livraison n’est pas disponible pour cette adresse ou ces produits. Aucun tarif actif ne correspond.',
            ]);
        }

        if (! isset($quotes[$selectedMode])) {
            throw ValidationException::withMessages(
                $modeErrors[$selectedMode] ?? [
                    'delivery_mode' => 'Ce mode de livraison n’est pas disponible pour cette adresse.',
                ]
            );
        }

        $quote = $quotes[$selectedMode];
        $subtotal = $subtotalCentimes / 100;
        $feeCentimes = (int) round($quote['fee'] * 100);
        session()->put('delivery_quote', [
            'basket_signature' => $this->basketSignature(
                $destinationCode,
                $selectedMode,
                $data['ville'],
                $items,
                $data['code_postal']
            ),
            'destination_code' => strtoupper($destinationCode),
            'mode' => $selectedMode,
            'commune' => mb_strtolower(trim($data['ville'])),
            'postal_code' => mb_strtolower(trim($data['code_postal'])),
            'rate_id' => $quote['rate']->id,
            'fee_centimes' => $feeCentimes,
            'subtotal_centimes' => $subtotalCentimes,
            'provider' => $quote['provider'],
            'service_code' => $quote['service_code'],
            'provider_quote_id' => $quote['provider_quote_id'],
            'fx' => $quote['fx'],
            'provider_fx' => $quote['provider_fx_rate_to_eur'] ? [
                'rate_to_eur' => $quote['provider_fx_rate_to_eur'],
                'observed_at' => $quote['provider_fx_observed_at'],
            ] : null,
            'carrier_amount' => $quote['provider_amount'],
            'carrier_currency' => $quote['provider_currency'],
            'minimum_days' => $quote['minimum_days'],
            'maximum_days' => $quote['maximum_days'],
            'service_name' => $quote['service_name'],
            'carrier_name' => $quote['carrier_name'],
            'delivery_date' => $quote['delivery_date'],
            'expires_at' => now()->addMinutes(60)->timestamp,
        ]);

        return response()->json([
            'status' => 'quoted',
            'mode' => $selectedMode,
            'items_subtotal' => $subtotal,
            'delivery_fee' => $quote['fee'],
            'total' => round($subtotal + $quote['fee'], 2),
            'currency' => strtoupper((string) config('services.stripe.currency', 'eur')),
            'service' => $quote['service_name'] ?? $quote['rate']->label,
            'minimum_days' => $quote['minimum_days'],
            'maximum_days' => $quote['maximum_days'],
            'destination_code' => strtoupper($destinationCode),
            'destination_name' => $quote['destination']->name,
            'destination_detected' => $destinationDetected,
            'available_modes' => collect($quotes)
                ->map(fn (array $modeQuote, string $mode) => [
                    'mode' => $mode,
                    'label' => $modeQuote['rate']->label,
                    'delivery_fee' => $modeQuote['fee'],
                    'minimum_days' => $modeQuote['minimum_days'],
                    'maximum_days' => $modeQuote['maximum_days'],
                ])
                ->values(),
        ]);
    }

    /**
     * Enregistrer la commande et réserver le stock.
     */
    public function store(
        Request $request,
        CommissionService $commissionService,
        DeliveryQuoteService $deliveryQuoteService
    ) {
        $isAuthenticated = $request->user() !== null;
        $createAccount = ! $isAuthenticated && $request->boolean('create_account');
        $sessionCheckoutKey = (string) session()->get('checkout_attempt_key', '');
        $submittedCheckoutToken = $request->input('checkout_token');

        if (
            $sessionCheckoutKey !== '' &&
            is_string($submittedCheckoutToken) &&
            ! hash_equals($sessionCheckoutKey, $submittedCheckoutToken)
        ) {
            throw ValidationException::withMessages([
                'checkout_token' => 'Cette session de commande a expiré. Vérifie ton panier et réessaie.',
            ]);
        }

        if ($sessionCheckoutKey !== '') {
            $commandeExistante = Commande::query()
                ->where('checkout_idempotency_key', $sessionCheckoutKey)
                ->first();

            if ($commandeExistante) {
                abort_unless(
                    $commandeExistante->user_id === null ||
                    (int) $commandeExistante->user_id === (int) $request->user()?->id,
                    403
                );
                session()->put(
                    'order_access_tokens.'.$commandeExistante->id,
                    $commandeExistante->tracking_token
                );

                return redirect()->route('paiements.create', $commandeExistante);
            }
        }

        $emailRules = [
            $isAuthenticated ? 'nullable' : 'required',
            'email',
            'max:255',
        ];

        if ($createAccount) {
            $emailRules[] = Rule::unique('users', 'email');
        }

        $donnees = $request->validate([
            'first_name' => [$isAuthenticated ? 'nullable' : 'required', 'string', 'max:100'],
            'last_name' => [$isAuthenticated ? 'nullable' : 'required', 'string', 'max:100'],
            'email' => $emailRules,
            'nom_complet' => ['nullable', 'string', 'max:255'],
            'telephone' => ['required', 'string', 'max:30'],
            'adresse' => ['required', 'string', 'max:255'],
            'complement_adresse' => ['nullable', 'string', 'max:255'],
            'code_postal' => ['required', 'string', 'max:20'],
            'ville' => ['required', 'string', 'max:100'],
            'destination_code' => ['required', 'string', 'max:8'],
            'delivery_mode' => ['required', 'in:normal,express'],
            'create_account' => ['sometimes', 'boolean'],
            'password' => [Rule::requiredIf($createAccount), 'nullable', 'string', 'min:8', 'confirmed'],
            'checkout_token' => ['nullable', 'string', 'size:64'],
        ]);

        $panier = $this->checkoutBasket();
        $sourceAchat = session()->get('checkout_source', 'cart');

        if (empty($panier)) {
            return redirect()
                ->route('panier.index')
                ->with('error', 'Ton panier est vide.');
        }

        $checkoutAttemptKey = (string) session()->get('checkout_attempt_key', '');

        if ($checkoutAttemptKey === '') {
            $checkoutAttemptKey = Str::random(64);
            session()->put('checkout_attempt_key', $checkoutAttemptKey);
        }

        if (
            isset($donnees['checkout_token']) &&
            ! hash_equals($checkoutAttemptKey, $donnees['checkout_token'])
        ) {
            throw ValidationException::withMessages([
                'checkout_token' => 'Cette session de commande a expiré. Vérifie ton panier et réessaie.',
            ]);
        }

        $commandeExistante = Commande::query()
            ->where('checkout_idempotency_key', $checkoutAttemptKey)
            ->first();

        if ($commandeExistante) {
            abort_unless(
                $commandeExistante->user_id === null ||
                (int) $commandeExistante->user_id === (int) $request->user()?->id,
                403
            );
            session()->put(
                'order_access_tokens.'.$commandeExistante->id,
                $commandeExistante->tracking_token
            );

            return redirect()->route('paiements.create', $commandeExistante);
        }

        [$prenomProfil, $nomProfil] = array_pad(
            preg_split('/\s+/', trim((string) $request->user()?->name), 2) ?: [],
            2,
            ''
        );
        $donnees['first_name'] = ($donnees['first_name'] ?? null) ?: $prenomProfil;
        $donnees['last_name'] = ($donnees['last_name'] ?? null) ?: $nomProfil;
        $donnees['email'] = $request->user()?->email ?? $donnees['email'];
        $donnees['nom_complet'] = trim(
            ($donnees['first_name'] ?? '').' '.($donnees['last_name'] ?? '')
        ) ?: ($donnees['nom_complet'] ?? '');
        $trackingToken = Str::random(64);

        $devisEnSession = session()->get('delivery_quote');
        if (
            ! $devisEnSession ||
            (int) ($devisEnSession['expires_at'] ?? 0) < now()->timestamp
        ) {
            throw ValidationException::withMessages([
                'livraison' => 'Les tarifs de livraison ont changé ou ne sont plus disponibles. Vérifie ton adresse avant de confirmer.',
            ]);
        }

        try {
            $commande = DB::transaction(function () use (
                $donnees,
                $panier,
                $commissionService,
                $deliveryQuoteService,
                $devisEnSession,
                $createAccount,
                $trackingToken,
                $checkoutAttemptKey
            ) {
            $produits = $this->resolveBasketItems($panier, true);
            $totalCentimes = collect($produits)->sum(
                fn (array $article): int => $article['prix_centimes'] * $article['quantite']
            );

            if ($totalCentimes <= 0) {
                throw ValidationException::withMessages([
                    'panier' => 'Le montant de la commande est invalide.',
                ]);
            }

            $deliveryQuote = $deliveryQuoteService->quote(
                $donnees['destination_code'],
                $donnees['ville'],
                $donnees['delivery_mode'],
                $produits,
                null
            );
            $itemsSubtotal = $totalCentimes / 100;
            $deliveryFeeCentimes = (int) round($deliveryQuote['fee'] * 100);
            $basketSignature = $this->basketSignature(
                $donnees['destination_code'],
                $donnees['delivery_mode'],
                $donnees['ville'],
                $produits,
                $donnees['code_postal']
            );

            if (
                $devisEnSession['basket_signature'] !== $basketSignature ||
                $devisEnSession['destination_code'] !== strtoupper($donnees['destination_code']) ||
                $devisEnSession['mode'] !== $donnees['delivery_mode'] ||
                $devisEnSession['commune'] !== mb_strtolower(trim($donnees['ville'])) ||
                $devisEnSession['postal_code'] !== mb_strtolower(trim($donnees['code_postal'])) ||
                $devisEnSession['rate_id'] !== $deliveryQuote['rate']->id ||
                $devisEnSession['fee_centimes'] !== $deliveryFeeCentimes ||
                $devisEnSession['subtotal_centimes'] !== $totalCentimes ||
                $devisEnSession['provider'] !== $deliveryQuote['provider'] ||
                $devisEnSession['service_code'] !== $deliveryQuote['service_code'] ||
                ($devisEnSession['fx']['currency'] ?? null) !== $deliveryQuote['fx']['currency'] ||
                ($devisEnSession['fx']['rate_to_eur'] ?? null) !== $deliveryQuote['fx']['rate_to_eur'] ||
                ($devisEnSession['fx']['source'] ?? null) !== $deliveryQuote['fx']['source'] ||
                $devisEnSession['carrier_amount'] !== $deliveryQuote['provider_amount'] ||
                $devisEnSession['carrier_currency'] !== $deliveryQuote['provider_currency'] ||
                $devisEnSession['minimum_days'] !== $deliveryQuote['minimum_days'] ||
                $devisEnSession['maximum_days'] !== $deliveryQuote['maximum_days'] ||
                $devisEnSession['service_name'] !== $deliveryQuote['service_name'] ||
                $devisEnSession['carrier_name'] !== $deliveryQuote['carrier_name'] ||
                $devisEnSession['delivery_date'] !== $deliveryQuote['delivery_date'] ||
                ($devisEnSession['provider_fx']['rate_to_eur'] ?? null) !== $deliveryQuote['provider_fx_rate_to_eur']
            ) {
                throw ValidationException::withMessages([
                    'livraison' => 'Le tarif, le panier ou les conditions de livraison ont changé. Vérifie les tarifs affichés avant de confirmer.',
                ]);
            }

            $payableTotalCentimes = $totalCentimes + $deliveryFeeCentimes;

            if ($payableTotalCentimes > (int) config('services.stripe.maximum_amount_minor')) {
                throw ValidationException::withMessages([
                    'panier' => 'Le montant dépasse le plafond pris en charge par Stripe.',
                ]);
            }

            $userId = auth()->id();

            if ($createAccount) {
                $client = User::create([
                    'name' => trim($donnees['first_name'].' '.$donnees['last_name']),
                    'email' => $donnees['email'],
                    'password' => $donnees['password'],
                    'role' => 'client',
                ]);
                $userId = $client->id;
            }

            // Créer la commande.
            $commande = Commande::create([
                'numero' => 'CMD-'.strtoupper(Str::random(10)),
                'checkout_idempotency_key' => $checkoutAttemptKey,
                'user_id' => $userId,
                'customer_first_name' => $donnees['first_name'] ?: null,
                'customer_last_name' => $donnees['last_name'] ?: null,
                'customer_email' => $donnees['email'],
                'tracking_token' => $trackingToken,
                'tracking_token_hash' => hash('sha256', $trackingToken),
                'total' => $payableTotalCentimes / 100,
                'items_subtotal' => $itemsSubtotal,
                'delivery_fee' => $deliveryFeeCentimes / 100,
                'delivery_mode' => $donnees['delivery_mode'],
                'delivery_destination_id' => $deliveryQuote['destination']->id,
                'delivery_rate_id' => $deliveryQuote['rate']->id,
                'delivery_quote_status' => $deliveryQuote['provider'] === 'manual'
                    ? 'confirmed_manual'
                    : 'confirmed_carrier',
                'delivery_estimate_min_days' => $deliveryQuote['minimum_days'],
                'delivery_estimate_max_days' => $deliveryQuote['maximum_days'],
                'currency' => strtolower((string) config('services.stripe.currency', 'eur')),
                'fx_rate_to_eur' => $deliveryQuote['fx']['rate_to_eur'],
                'fx_rate_at' => $deliveryQuote['fx']['observed_at'],
                'fx_source' => $deliveryQuote['fx']['source'],
                'delivery_provider' => $deliveryQuote['provider'],
                'delivery_carrier_name' => $deliveryQuote['carrier_name'],
                'delivery_service_code' => $deliveryQuote['service_code'],
                'delivery_service_name' => $deliveryQuote['service_name'],
                'delivery_provider_quote_id' => $deliveryQuote['provider_quote_id'],
                'delivery_provider_amount' => $deliveryQuote['provider_amount'],
                'delivery_provider_currency' => $deliveryQuote['provider_currency'],
                'delivery_provider_fx_rate_to_eur' => $deliveryQuote['provider_fx_rate_to_eur'],
                'delivery_provider_fx_at' => $deliveryQuote['provider_fx_observed_at'],
                'delivery_estimate_at' => $deliveryQuote['delivery_date'],
                'delivery_quote_expires_at' => Carbon::createFromTimestamp(
                    (int) $devisEnSession['expires_at']
                ),
                ...$deliveryQuote['snapshot_attributes'],
                'statut' => 'en_attente',
                'statut_paiement' => 'en_attente',
                'commission_plateforme' => 0,
                'montant_commercants' => 0,
                'payment_expires_at' => now()->addMinutes(60),
                'stock_restitue' => false,
            ]);

            // Enregistrer l'adresse de livraison.
            AdresseLivraison::create([
                'commande_id' => $commande->id,
                'nom_complet' => $donnees['nom_complet'],
                'telephone' => $donnees['telephone'],
                'adresse' => $donnees['adresse'],
                'complement_adresse' => $donnees['complement_adresse'] ?? null,
                'code_postal' => $donnees['code_postal'],
                'ville' => $donnees['ville'],
                'pays' => $deliveryQuote['destination']->name,
            ]);

            // Créer les lignes et réserver le stock.
            $lignes = [];
            foreach ($produits as $article) {
                $produit = $article['produit'];

                if ($article['variante']) {
                    $stockVarianteModifie = ProduitVariante::query()
                        ->whereKey($article['variante']->id)
                        ->where('produit_id', $produit->id)
                        ->where('actif', true)
                        ->where('stock', '>=', $article['quantite'])
                        ->decrement('stock', $article['quantite']);

                    if ($stockVarianteModifie === 0) {
                        throw ValidationException::withMessages([
                            'panier' => 'Le stock de la variante '.$article['variante']->nom.' est insuffisant.',
                        ]);
                    }
                }

                $stockModifie = Produit::query()
                    ->whereKey($produit->id)
                    ->where('actif', true)
                    ->where('stock', '>=', $article['quantite'])
                    ->decrement('stock', $article['quantite']);

                if ($stockModifie === 0) {
                    throw ValidationException::withMessages([
                        'panier' => 'Le stock est insuffisant pour le produit : '
                            .$produit->nom,
                    ]);
                }

                $lignes[] = LigneCommande::create([
                    'commande_id' => $commande->id,
                    'produit_id' => $produit->id,
                    'produit_variante_id' => $article['variante']?->id,
                    'boutique_id' => $produit->boutique_id,
                    'quantite' => $article['quantite'],
                    'prix_unitaire' => $article['prix'],
                    'nom_produit_snapshot' => $produit->nom,
                    'nom_variante_snapshot' => $article['variante']?->nom,
                    'sku_variante_snapshot' => $article['variante']?->sku,
                ]);
            }

            $lignes = LigneCommande::with('produit', 'variante')
                ->whereIn('id', collect($lignes)->pluck('id'))
                ->get();

            foreach ($lignes->groupBy('boutique_id') as $boutiqueId => $boutiqueLines) {
                $weightGrams = $boutiqueLines->sum(
                    fn (LigneCommande $line) => (int) $line->produit->weight_grams * $line->quantite
                );
                $package = DeliveryPackage::create([
                    'commande_id' => $commande->id,
                    'boutique_id' => $boutiqueId,
                    'weight_grams' => $weightGrams,
                    'status' => 'waiting',
                ]);

                foreach ($boutiqueLines as $line) {
                    DeliveryPackageLine::create([
                        'package_id' => $package->id,
                        'ligne_commande_id' => $line->id,
                        'quantity' => $line->quantite,
                    ]);
                }

                DeliveryEvent::create([
                    'commande_id' => $commande->id,
                    'package_id' => $package->id,
                    'stage' => 'preparation_pending',
                    'actor_id' => auth()->id(),
                    'actor_label' => 'Marketplace',
                    'details' => 'Colis initial créé pour la boutique; dimensions réelles à confirmer au colisage.',
                    'occurred_at' => now(),
                ]);
            }

            DeliveryEvent::create([
                'commande_id' => $commande->id,
                'stage' => 'order_received',
                'actor_id' => auth()->id(),
                'actor_label' => 'Client',
                'details' => 'Commande reçue; tarif de livraison configuré verrouillé jusqu’à expiration.',
                'occurred_at' => now(),
            ]);

            // Calculer les commissions par boutique.
            $commissionService->enregistrerPaiementsBoutiques(
                $commande
            );

            // Mettre à jour les montants de la commande.
            $commande->load('paiementsBoutiques');

            $commande->update([
                'commission_plateforme' => $commande->paiementsBoutiques->sum(
                    'commission_plateforme'
                ),

                'montant_commercants' => $commande->paiementsBoutiques->sum(
                    'montant_net'
                ),
            ]);

            return $commande;
            });
        } catch (QueryException $exception) {
            $commande = Commande::query()
                ->where('checkout_idempotency_key', $checkoutAttemptKey)
                ->first();

            if (! $commande) {
                throw $exception;
            }

            abort_unless(
                $commande->user_id === null ||
                (int) $commande->user_id === (int) $request->user()?->id,
                403
            );
            $trackingToken = $commande->tracking_token;
        }

        session()->put('order_access_tokens.'.$commande->id, $trackingToken);

        if ($sourceAchat === 'direct') {
            session()->forget('achat_direct_items');
        } else {
            session()->put('checkout_cancel_carts.'.$commande->id, $panier);
            session()->forget('panier');
        }
        session()->forget(['delivery_quote', 'checkout_source']);

        // Rediriger vers le paiement.
        return redirect()
            ->route('paiements.create', $commande)
            ->with(
                'success',
                'Ta commande est enregistrée. Tu peux maintenant procéder au paiement.'
            );
    }

    /**
     * Afficher les commandes du client connecté.
     */
    public function index()
    {
        $commandes = Commande::where('user_id', auth()->id())
            ->with(['lignes', 'adresseLivraison', 'factures.boutique'])
            ->latest()
            ->paginate(10);

        return view('commandes.index', compact('commandes'));
    }

    /**
     * Afficher le détail d'une commande.
     */
    public function show(Commande $commande)
    {
        abort_unless(
            auth()->check() &&
            (int) $commande->user_id === (int) auth()->id(),
            403
        );

        $this->loadOrderDetails($commande);

        return view('commandes.show', [
            'commande' => $commande,
            'guestTracking' => false,
        ]);
    }

    /**
     * Show an order to the holder of its high-entropy tracking link.
     */
    public function tracking(string $token)
    {
        $tokenHash = hash('sha256', $token);
        $commande = Commande::query()
            ->where('tracking_token_hash', $tokenHash)
            ->firstOrFail();

        abort_unless(
            hash_equals((string) $commande->tracking_token_hash, $tokenHash),
            404
        );

        $this->loadOrderDetails($commande);

        return view('commandes.show', [
            'commande' => $commande,
            'guestTracking' => true,
            'trackingToken' => $token,
        ]);
    }

    private function loadOrderDetails(Commande $commande): void
    {
        $commande->load([
            'lignes.produit',
            'lignes.boutique',
            'factures.boutique',
            'adresseLivraison',
            'paiementsBoutiques',
            'deliveryDestination',
            'deliveryRate',
            'deliveryPackages.boutique',
            'deliveryPackages.lignes.ligneCommande.produit',
            'deliveryEvents.eventType',
        ]);
    }

    private function checkoutBasket(): array
    {
        return session()->get('checkout_source') === 'direct'
            ? session()->get('achat_direct_items', [])
            : session()->get('panier', []);
    }

    private function prepareCheckoutAttemptKey(): string
    {
        $checkoutAttemptKey = (string) session()->get('checkout_attempt_key', '');

        if (
            $checkoutAttemptKey === '' ||
            Commande::query()->where('checkout_idempotency_key', $checkoutAttemptKey)->exists()
        ) {
            $checkoutAttemptKey = Str::random(64);
            session()->put('checkout_attempt_key', $checkoutAttemptKey);
        }

        return $checkoutAttemptKey;
    }

    /**
     * Resolve client-supplied basket data against current product and variant records.
     *
     * @return array<int, array{
     *     produit: Produit,
     *     variante: ProduitVariante|null,
     *     quantite: int,
     *     prix_centimes: int,
     *     prix: float,
     *     prix_unitaire: float
     * }>
     */
    private function resolveBasketItems(array $basket, bool $lockForUpdate = false): array
    {
        $identifiersByKey = [];

        foreach ($basket as $key => $item) {
            $identifiers = PanierArticleKey::parse($key);

            if ($identifiers === null) {
                throw ValidationException::withMessages([
                    'panier' => 'Un article du panier n’est pas valide.',
                ]);
            }

            $identifiersByKey[(string) $key] = $identifiers;
        }

        $productIds = collect($identifiersByKey)
            ->pluck('produit_id')
            ->unique()
            ->sort()
            ->values();

        $productsQuery = Produit::query()
            ->whereIn('id', $productIds)
            ->orderBy('id');

        if ($lockForUpdate) {
            $productsQuery->lockForUpdate();
        }

        $products = $productsQuery->get()->keyBy('id');
        $variantsQuery = ProduitVariante::query()
            ->whereIn('produit_id', $productIds)
            ->orderBy('produit_id')
            ->orderBy('id');

        if ($lockForUpdate) {
            $variantsQuery->lockForUpdate();
        }

        $variants = $variantsQuery->get()->groupBy('produit_id');
        $resolved = [];
        $quantitiesByProduct = [];

        foreach ($identifiersByKey as $key => $identifiers) {
            $product = $products->get($identifiers['produit_id']);
            $item = $basket[$key];

            if (! is_array($item)) {
                throw ValidationException::withMessages([
                    'panier' => 'Un article du panier n’est pas valide.',
                ]);
            }

            $quantity = filter_var(
                $item['quantite'] ?? null,
                FILTER_VALIDATE_INT
            );

            if (
                ! $product ||
                ! $product->isPubliclyAvailable() ||
                ! $product->boutique_id ||
                $quantity === false ||
                $quantity < 1 ||
                $quantity > 99
            ) {
                throw ValidationException::withMessages([
                    'panier' => 'Un produit, une quantité ou une boutique du panier n’est plus valide.',
                ]);
            }

            $productVariants = $variants->get($product->id, collect());
            $product->setRelation('variantes', $productVariants);
            $activeVariants = $productVariants->where('actif', true);
            $variantId = $identifiers['variante_id'];
            $variant = $variantId === null
                ? null
                : $productVariants->firstWhere('id', $variantId);

            if (
                $product->hasUnmappedCjVariants() ||
                ($activeVariants->isNotEmpty() && (! $variant || ! $variant->actif)) ||
                ($activeVariants->isEmpty() && $productVariants->isNotEmpty()) ||
                ($variantId !== null && (! $variant || ! $variant->actif))
            ) {
                throw ValidationException::withMessages([
                    'panier' => 'Une variante sélectionnée n’est plus disponible.',
                ]);
            }

            $price = $variant?->prix ?? $product->prix;
            $priceInCents = (int) round((float) $price * 100);
            $stock = (int) ($variant?->stock ?? $product->availableStock());

            if ($priceInCents <= 0 || $quantity > $stock) {
                throw ValidationException::withMessages([
                    'panier' => 'Le prix ou le stock d’un article n’est plus valide.',
                ]);
            }

            $quantitiesByProduct[$product->id] = ($quantitiesByProduct[$product->id] ?? 0) + $quantity;

            if ($quantitiesByProduct[$product->id] > 99) {
                throw ValidationException::withMessages([
                    'panier' => 'La quantité totale d’un produit dépasse la limite autorisée.',
                ]);
            }

            $resolved[] = [
                'produit' => $product,
                'variante' => $variant,
                'quantite' => $quantity,
                'prix_centimes' => $priceInCents,
                'prix' => $priceInCents / 100,
                'prix_unitaire' => $priceInCents / 100,
            ];
        }

        usort($resolved, static function (array $left, array $right): int {
            $productComparison = $left['produit']->id <=> $right['produit']->id;

            return $productComparison !== 0
                ? $productComparison
                : ($left['variante']?->id ?? 0) <=> ($right['variante']?->id ?? 0);
        });

        return $resolved;
    }

    private function basketSignature(
        string $destinationCode,
        string $mode,
        string $commune,
        iterable $items,
        string $postalCode
    ): string {
        $lines = collect($items)
            ->map(function (array $item) {
                $product = $item['produit'];
                $variant = $item['variante'] ?? null;

                return [
                    'product_id' => (int) $product->id,
                    'product_name' => $product->nom,
                    'variant_id' => $variant?->id,
                    'variant_name' => $variant?->nom,
                    'variant_sku' => $variant?->sku,
                    'quantity' => (int) $item['quantite'],
                    'unit_price_cents' => (int) ($item['prix_centimes'] ?? round(
                        (float) ($item['prix_unitaire'] ?? $item['prix'] ?? $product->prix) * 100
                    )),
                    'weight_grams' => (int) $product->weight_grams,
                    'dimensions_cm' => [
                        (float) $product->length_cm,
                        (float) $product->width_cm,
                        (float) $product->height_cm,
                    ],
                    'express_enabled' => (bool) $product->express_enabled,
                    'preparation_delay' => $product->preparation_delay,
                    'preparation_hours' => $product->preparation_hours,
                ];
            })
            ->values()
            ->all();

        return hash('sha256', json_encode([
            auth()->id(),
            strtoupper($destinationCode),
            $mode,
            mb_strtolower(trim($commune)),
            mb_strtolower(trim($postalCode)),
            $lines,
        ], JSON_THROW_ON_ERROR));
    }
}
