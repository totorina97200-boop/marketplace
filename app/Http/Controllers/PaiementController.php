<?php

namespace App\Http\Controllers;

use App\Models\Commande;
use App\Services\LegalConsentService;
use App\Services\DeliveryQuoteService;
use Illuminate\Support\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Stripe\Exception\ApiErrorException;
use Stripe\StripeClient;

class PaiementController extends Controller
{
    /**
     * Afficher le retour d'un paiement Stripe non finalisé sans modifier la commande.
     */
    public function failure(Commande $commande): View|RedirectResponse
    {
        abort_unless($this->canAccessOrder($commande), 403);

        if ($commande->statut_paiement === 'paye') {
            session()->forget('checkout_cancel_carts.'.$commande->id);
        } else {
            $cart = session()->pull('checkout_cancel_carts.'.$commande->id);

            if (! session()->has('panier') && is_array($cart)) {
                session()->put('panier', $cart);
            }
        }

        return view('paiements.echec', compact('commande'));
    }

    /**
     * Afficher la page de paiement.
     */
    public function create(Commande $commande, LegalConsentService $legalConsentService)
    {
        abort_unless($this->canAccessOrder($commande), 403);
        $detailsUrl = $this->detailsUrl($commande);

        if ($commande->statut_paiement === 'paye') {
            return redirect()
                ->to($detailsUrl)
                ->with('success', 'Cette commande est déjà payée.');
        }

        if (
            $commande->statut_paiement !== 'en_attente' ||
            $commande->stock_restitue ||
            ! $commande->payment_expires_at ||
            $commande->payment_expires_at->isPast()
        ) {
            return redirect()
                ->to($detailsUrl)
                ->with('error', 'Cette commande ne peut plus être payée.');
        }

        $commande->load([
            'lignes.produit',
            'adresseLivraison',
            'deliveryDestination',
            'deliveryRate',
        ]);

        $termsVersion = $legalConsentService->currentVersion('terms_of_sale');

        return view('paiements.create', compact('commande', 'termsVersion'));
    }

    /**
     * Créer ou retrouver la session de paiement Stripe.
     */
    public function checkout(
        Request $request,
        Commande $commande,
        DeliveryQuoteService $deliveryQuoteService,
        LegalConsentService $legalConsentService
    )
    {
        abort_unless($this->canAccessOrder($commande), 403);
        $detailsUrl = $this->detailsUrl($commande);
        $termsVersion = $legalConsentService->currentVersion('terms_of_sale');

        if ($termsVersion === null) {
            return redirect()
                ->to($detailsUrl)
                ->with('error', 'Le Centre juridique doit publier les conditions de vente avant tout paiement.');
        }

        $data = $request->validate([
            'legal_terms_accepted' => ['required', 'accepted'],
            'legal_terms_version_id' => ['required', 'integer'],
        ]);
        $legalConsentService->assertSubmittedVersion(
            $data['legal_terms_version_id'],
            $termsVersion,
            'legal_terms_version_id'
        );

        $verrou = Cache::lock(
            'paiement-commande-'.$commande->id,
            120
        );

        if (! $verrou->get()) {
            return redirect()
                ->route('paiements.create', $commande)
                ->with(
                    'error',
                    'Un paiement est déjà en cours de préparation. Réessaie dans quelques instants.'
                );
        }

        try {
            $commande->refresh();

            if (
                $commande->statut_paiement !== 'en_attente' ||
                $commande->stock_restitue ||
                ! $commande->payment_expires_at ||
                $commande->payment_expires_at->isPast()
            ) {
                return redirect()
                    ->to($detailsUrl)
                    ->with('error', 'Cette commande ne peut plus être payée.');
            }

            $legalConsentService->recordAcceptance(
                $termsVersion,
                $commande->user_id,
                $commande->id,
                'checkout'
            );

            $totalCentimes = (int) round((float) $commande->total * 100);

            if (
                $totalCentimes < 1 ||
                $totalCentimes > (int) config('services.stripe.maximum_amount_minor')
            ) {
                return redirect()
                    ->to($detailsUrl)
                    ->with('error', 'Le montant dépasse le plafond pris en charge par Stripe.');
            }

            $secret = config('services.stripe.secret');

            if (empty($secret)) {
                return redirect()
                    ->route('paiements.create', $commande)
                    ->with('error', 'Stripe n’est pas encore configuré.');
            }

            $stripe = new StripeClient($secret);
            $existingSession = null;

            if ($commande->stripe_checkout_session_id) {
                $ancienneSession = $stripe->checkout->sessions->retrieve(
                    $commande->stripe_checkout_session_id
                );

                if ($ancienneSession->status === 'open') {
                    if (empty($ancienneSession->url)) {
                        return redirect()
                            ->route('paiements.create', $commande)
                            ->with('error', 'Session Stripe indisponible.');
                    }

                    $existingSession = $ancienneSession;
                } elseif ($ancienneSession->status === 'complete') {
                    return redirect()
                        ->to($detailsUrl)
                        ->with(
                            'info',
                            'Ton paiement est en cours de confirmation.'
                        );
                } else {
                    return redirect()
                        ->to($detailsUrl)
                        ->with(
                            'error',
                            'La session Stripe ne peut plus être utilisée.'
                        );
                }
            }

            $expireExistingSession = function () use ($existingSession, $commande, $stripe): void {
                if (! $existingSession) {
                    return;
                }

                $stripe->checkout->sessions->expire($existingSession->id);
                $commande->update(['stripe_checkout_session_id' => null]);
            };

            $commande->load([
                'lignes.produit',
                'deliveryDestination',
                'deliveryRate',
                'adresseLivraison',
                'deliveryPackages',
            ]);

            if ($commande->lignes->isEmpty()) {
                return redirect()
                    ->to($detailsUrl)
                    ->with(
                        'error',
                        'Cette commande ne contient aucun produit.'
                    );
            }

            $articles = [];
            $totalLignesCentimes = 0;
            $quoteFeeCentimes = 0;

            if ($commande->delivery_mode !== null) {
                if (
                    ! in_array($commande->delivery_quote_status, ['confirmed_manual', 'confirmed_carrier'], true) ||
                    ! $commande->delivery_quote_expires_at ||
                    $commande->delivery_quote_expires_at->isPast() ||
                    ! $commande->deliveryDestination ||
                    ! $commande->deliveryRate ||
                    ! $commande->adresseLivraison
                ) {
                    $expireExistingSession();

                    return redirect()
                        ->to($detailsUrl)
                        ->with('error', 'Le tarif de livraison n’est plus valide. La commande ne peut pas être encaissée.');
                }

                try {
                    $packageWeightGrams = $commande->deliveryPackages->isNotEmpty()
                        && $commande->deliveryPackages->every(
                            fn ($package) => $package->weight_grams !== null && $package->weight_grams > 0
                        )
                            ? (int) $commande->deliveryPackages->sum('weight_grams')
                            : null;
                    $quote = $deliveryQuoteService->quote(
                        $commande->deliveryDestination->code,
                        $commande->adresseLivraison->ville,
                        $commande->delivery_mode,
                        $commande->lignes->map(fn ($line) => [
                            'produit' => $line->produit,
                            'quantite' => $line->quantite,
                            'prix_unitaire' => (float) $line->prix_unitaire,
                        ]),
                        $commande->id,
                        $packageWeightGrams
                    );
                } catch (ValidationException $exception) {
                    $expireExistingSession();

                    return redirect()
                        ->to($detailsUrl)
                        ->with('error', 'Le tarif de livraison doit être confirmé à nouveau avant le paiement.');
                }

                $quoteFeeCentimes = (int) round($quote['fee'] * 100);
                $subtotalStoredCentimes = (int) round((float) $commande->items_subtotal * 100);
                $subtotalCurrentCentimes = $commande->lignes->sum(
                    fn ($line) => (int) round((float) $line->prix_unitaire * 100) * (int) $line->quantite
                );

                if (
                    $quote['rate']->id !== $commande->delivery_rate_id ||
                    $quote['provider'] !== $commande->delivery_provider ||
                    $quote['service_code'] !== $commande->delivery_service_code ||
                    $quote['service_name'] !== $commande->delivery_service_name ||
                    $quoteFeeCentimes !== (int) round((float) $commande->delivery_fee * 100) ||
                    ($commande->delivery_snapshot_final_fee !== null &&
                        $quoteFeeCentimes !== (int) round((float) $commande->delivery_snapshot_final_fee * 100)) ||
                    $quote['minimum_days'] !== $commande->delivery_estimate_min_days ||
                    $quote['maximum_days'] !== $commande->delivery_estimate_max_days ||
                    ($quote['delivery_date']
                        ? Carbon::parse($quote['delivery_date'])->toDateString()
                        : null) !== $commande->delivery_estimate_at?->toDateString() ||
                    $quote['fx']['currency'] !== strtoupper((string) $commande->currency) ||
                    $quote['fx']['rate_to_eur'] !== (string) $commande->fx_rate_to_eur ||
                    $quote['fx']['source'] !== $commande->fx_source ||
                    $quote['provider_currency'] !== $commande->delivery_provider_currency ||
                    ($quote['provider_amount'] === null
                        ? $commande->delivery_provider_amount !== null
                        : number_format($quote['provider_amount'], 2, '.', '') !== number_format((float) $commande->delivery_provider_amount, 2, '.', '')) ||
                    $quote['provider_fx_rate_to_eur'] !== $commande->delivery_provider_fx_rate_to_eur ||
                    $subtotalCurrentCentimes !== $subtotalStoredCentimes ||
                    $quoteFeeCentimes + $subtotalCurrentCentimes !== (int) round((float) $commande->total * 100)
                ) {
                    $expireExistingSession();

                    return redirect()
                        ->to($detailsUrl)
                        ->with('error', 'Le tarif de livraison ou le montant de la commande a changé. Aucun paiement ne sera lancé.');
                }
            }

            foreach ($commande->lignes as $ligne) {
                $prixCentimes = (int) round(
                    (float) $ligne->prix_unitaire * 100
                );

                $quantite = (int) $ligne->quantite;

                if ($prixCentimes <= 0 || $quantite <= 0) {
                    return redirect()
                        ->to($detailsUrl)
                        ->with('error', 'Prix ou quantité invalide.');
                }

                $totalLignesCentimes += $prixCentimes * $quantite;

                $articles[] = [
                    'price_data' => [
                        'currency' => config(
                            'services.stripe.currency',
                            'eur'
                        ),
                        'product_data' => [
                            'name' => $ligne->designation(),
                        ],
                        'unit_amount' => $prixCentimes,
                    ],
                    'quantity' => $quantite,
                ];
            }

            if ($quoteFeeCentimes > 0) {
                $articles[] = [
                    'price_data' => [
                        'currency' => config('services.stripe.currency', 'eur'),
                        'product_data' => [
                            'name' => 'Frais de livraison Marketplace',
                            'description' => $commande->delivery_service_name
                                ?? $commande->deliveryRate?->label
                                ?? 'Livraison',
                        ],
                        'unit_amount' => $quoteFeeCentimes,
                    ],
                    'quantity' => 1,
                ];
            }

            $totalCommandeCentimes = (int) round(
                (float) $commande->total * 100
            );

            $totalAttenduCentimes = $totalLignesCentimes + $quoteFeeCentimes;

            if ($totalAttenduCentimes !== $totalCommandeCentimes) {
                Log::error('Écart de montant dans une commande.', [
                    'commande_id' => $commande->id,
                    'total_lignes' => $totalLignesCentimes,
                    'frais_livraison' => $quoteFeeCentimes,
                    'total_commande' => $totalCommandeCentimes,
                ]);

                return redirect()
                    ->to($detailsUrl)
                    ->with(
                        'error',
                        'Le montant doit être vérifié avant paiement.'
                    );
            }

            if ($existingSession) {
                return redirect()->away($existingSession->url);
            }

            /*
             * Utiliser la date d'expiration déjà enregistrée.
             * Stripe exige une expiration comprise entre 30 minutes
             * et 24 heures après la création de la session.
             */
            $expiration = $commande->payment_expires_at;

            if (
                $expiration->lessThan(now()->addMinutes(30)) ||
                $expiration->greaterThan(now()->addHours(24))
            ) {
                return redirect()
                    ->to($detailsUrl)
                    ->with(
                        'error',
                        'La durée restante ne permet pas de créer une session Stripe.'
                    );
            }

           $session = $stripe->checkout->sessions->create(
    [
        'mode' => 'payment',
        'line_items' => $articles,
                    'client_reference_id' => (string) $commande->id,

                    'customer_email' => $commande->customer_email
                        ?: $commande->utilisateur?->email,

                    'metadata' => [
                        'commande_id' => (string) $commande->id,
                        'numero_commande' => $commande->numero,
                    ],

                    'payment_intent_data' => [
                        'metadata' => [
                            'commande_id' => (string) $commande->id,
                            'numero_commande' => $commande->numero,
                        ],
                        'transfer_group' => 'COMMANDE_'.$commande->id,
                    ],

                    'success_url' => (
                        auth()->check()
                            ? route('commandes.show', $commande)
                            : route('commandes.tracking', $commande->tracking_token)
                    ).'?paiement=retour',

                    'cancel_url' => route('paiements.echec', $commande),

                    'expires_at' => $expiration->timestamp,
                ],
                [
                    'idempotency_key' => 'checkout-commande-'
                        .$commande->id.'-'
                        .$expiration->timestamp,
                ]
            );

            $commande->update([
                'stripe_checkout_session_id' => $session->id,
            ]);

            return redirect()->away($session->url);

        } catch (ApiErrorException $e) {
            Log::error('Erreur API Stripe : '.$e->getMessage(), [
                'commande_id' => $commande->id,
            ]);

            return redirect()
                ->route('paiements.create', $commande)
                ->with(
                    'error',
                    'Impossible de préparer le paiement Stripe.'
                );

        } catch (\Throwable $e) {
            Log::error('Erreur paiement : '.$e->getMessage(), [
                'commande_id' => $commande->id,
            ]);

            return redirect()
                ->route('paiements.create', $commande)
                ->with(
                    'error',
                    'Une erreur est survenue lors de la préparation du paiement.'
                );

        } finally {
            $verrou->release();
        }
    }

    private function canAccessOrder(Commande $commande): bool
    {
        if (auth()->check()) {
            return $commande->user_id !== null
                && (int) $commande->user_id === (int) auth()->id();
        }

        $token = session()->get('order_access_tokens.'.$commande->id);

        return is_string($token)
            && $commande->tracking_token_hash !== null
            && hash_equals(
                $commande->tracking_token_hash,
                hash('sha256', $token)
            );
    }

    private function detailsUrl(Commande $commande): string
    {
        $token = session()->get('order_access_tokens.'.$commande->id)
            ?: $commande->tracking_token;

        if ($commande->user_id === null || ! auth()->check()) {
            return route('commandes.tracking', $token);
        }

        return route('commandes.show', $commande);
    }
}
