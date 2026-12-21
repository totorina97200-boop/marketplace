<?php

namespace App\Services;

use App\Models\DeliveryEvent;
use App\Models\Boutique;
use App\Models\CommandeDocument;
use App\Models\PaiementBoutique;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Stripe\StripeClient;
use Throwable;

class TransfertStripeService
{
    public function __construct(
        private StripeBalanceTransactionService $balanceTransactionService
    ) {
    }

    public function transferer(
        PaiementBoutique $paiement,
        string $paymentIntentId
    ): string {
        $verrouCommande = Cache::lock('stripe-financial-order-'.$paiement->commande_id, 300);

        if (! $verrouCommande->get()) {
            throw new \RuntimeException(
                'Une opération financière Stripe est déjà en cours pour cette commande.'
            );
        }

        $verrouClassification = Cache::lock(
            'stripe-payout-classification-boutique-'.$paiement->boutique_id,
            300
        );
        $verrouClassificationObtenu = false;
        $verrouPaiement = Cache::lock('transfert-paiement-boutique-'.$paiement->id, 300);
        $verrouPaiementObtenu = false;

        try {
            if (! $verrouClassification->get()) {
                throw new \RuntimeException(
                    'Une opération de versement est en cours pour cette boutique.'
                );
            }

            $verrouClassificationObtenu = true;

            if (! $verrouPaiement->get()) {
                throw new \RuntimeException(
                    'Un transfert est déjà en cours pour cette boutique.'
                );
            }

            $verrouPaiementObtenu = true;
            $paiement->refresh();
            $paiement->load(['commande', 'boutique']);

            $commande = $paiement->commande;
            $boutique = $paiement->boutique;

            if (!$commande || !$boutique) {
                throw new \RuntimeException(
                    'Commande ou boutique introuvable.'
                );
            }

            $this->assertIndependentPayoutClassification($boutique);

            $knownStoreTypes = config('marketplace.store_types', []);

            if (
                ! is_string($boutique->type_boutique) ||
                ! array_key_exists($boutique->type_boutique, $knownStoreTypes)
            ) {
                throw new \RuntimeException(
                    'Le type de boutique doit être vérifié avant tout transfert Stripe.'
                );
            }

            // Ne jamais transférer deux fois une boutique indépendante vérifiée.
            if (! empty($paiement->stripe_transfer_id)) {
                return $paiement->stripe_transfer_id;
            }

            if ($commande->statut_paiement !== 'paye') {
                throw new \RuntimeException(
                    'La commande doit être payée.'
                );
            }

            if (!$commande->livraison_confirmee) {
                throw new \RuntimeException(
                    'La livraison doit être confirmée avant le transfert.'
                );
            }

            $packageIds = $commande->deliveryPackages()->pluck('id');
            $deliveredPackageIds = DeliveryEvent::query()
                ->where('commande_id', $commande->id)
                ->whereIn('package_id', $packageIds)
                ->where('stage', 'delivered')
                ->whereNotNull('actor_id')
                ->whereNotNull('details')
                ->where('details', '<>', '')
                ->distinct()
                ->pluck('package_id');
            $proofPackageIds = CommandeDocument::query()
                ->where('commande_id', $commande->id)
                ->whereIn('package_id', $packageIds)
                ->where('document_type', 'delivery_proof')
                ->get(['package_id', 'storage_path'])
                ->filter(
                    fn (CommandeDocument $document): bool => Storage::disk('private')
                        ->exists($document->storage_path)
                )
                ->pluck('package_id')
                ->unique();

            if (
                $packageIds->isEmpty() ||
                $deliveredPackageIds->count() !== $packageIds->count() ||
                $proofPackageIds->count() !== $packageIds->count()
            ) {
                throw new \RuntimeException(
                    'Chaque colis doit avoir un événement livré et un fichier de preuve privé avant le transfert.'
                );
            }

            if (
                empty($commande->stripe_payment_intent_id) ||
                $commande->stripe_payment_intent_id !== $paymentIntentId
            ) {
                throw new \RuntimeException(
                    'Le paiement Stripe ne correspond pas à cette commande.'
                );
            }

            if ($paiement->statut_paiement !== 'paye') {
                throw new \RuntimeException(
                    'Le paiement de la boutique doit être confirmé.'
                );
            }

            if (empty($boutique->stripe_account_id)) {
                throw new \RuntimeException(
                    'La boutique ne possède pas de compte Stripe connecté.'
                );
            }

            $financialRecords = $commande->stripeFinancialRecords()
                ->get([
                    'object_type',
                    'status',
                    'manual_reconciliation_required',
                    'amount_cents',
                ]);
            $disputes = $financialRecords->where('object_type', 'dispute');

            if (
                $financialRecords->contains(fn ($record) => $record->manual_reconciliation_required)
                || $disputes->contains(fn ($dispute) => $dispute->status !== 'won')
            ) {
                throw new \RuntimeException(
                    'Un remboursement ou litige exige un rapprochement avant le transfert.'
                );
            }

            $montantBrutCentimes = (int) round((float) $paiement->montant_brut * 100);
            $commissionCentimes = (int) round((float) $paiement->commission_plateforme * 100);
            $montantNetCentimes = (int) round((float) $paiement->montant_net * 100);
            $montantLignesCentimes = (int) $commande->lignes()
                ->where('boutique_id', $boutique->id)
                ->get(['prix_unitaire', 'quantite'])
                ->sum(fn ($ligne) => (int) round((float) $ligne->prix_unitaire * 100) * (int) $ligne->quantite);
            $paiementsBoutiques = $commande->paiementsBoutiques()->get(['montant_net']);
            $montantTotalNetCentimes = (int) $paiementsBoutiques
                ->sum(fn ($paiementBoutique) => (int) round((float) $paiementBoutique->montant_net * 100));

            if (
                $montantBrutCentimes <= 0 ||
                $commissionCentimes < 0 ||
                $commissionCentimes > $montantBrutCentimes ||
                $montantNetCentimes !== $montantBrutCentimes - $commissionCentimes ||
                $montantBrutCentimes !== $montantLignesCentimes ||
                $paiementsBoutiques->contains(
                    fn ($paiementBoutique) => (int) round((float) $paiementBoutique->montant_net * 100) < 0
                ) ||
                $montantTotalNetCentimes <= 0
            ) {
                throw new \RuntimeException(
                    'Les allocations de paiement boutique ne sont pas cohérentes.'
                );
            }

            $secret = config('services.stripe.secret');

            if (empty($secret)) {
                throw new \RuntimeException(
                    'Stripe n’est pas configuré.'
                );
            }

            $devise = strtolower(
                config('services.stripe.currency', 'eur')
            );

            $stripe = new StripeClient($secret);

            // Vérifier le compte Stripe de la boutique.
            $compte = $stripe->accounts->retrieve(
                $boutique->stripe_account_id,
                []
            );

            if (
                ($compte->capabilities->transfers ?? null) !== 'active'
            ) {
                throw new \RuntimeException(
                    'Les transferts ne sont pas activés pour cette boutique.'
                );
            }

            // Vérifier le paiement du client.
            $intent = $stripe->paymentIntents->retrieve(
                $paymentIntentId,
                ['expand' => ['latest_charge']]
            );

            if ($intent->status !== 'succeeded') {
                throw new \RuntimeException(
                    'Le paiement Stripe n’est pas confirmé.'
                );
            }

            $montantCommande = (int) round(
                (float) $commande->total * 100
            );

            if (
                (int) $intent->amount !== $montantCommande ||
                strtolower($intent->currency) !== $devise ||
                $montantTotalNetCentimes > $montantCommande
            ) {
                throw new \RuntimeException(
                    'Le montant, la devise ou les allocations ne correspondent pas à la commande.'
                );
            }

            $charge = $intent->latest_charge;

            if (
                ! is_object($charge) ||
                ($charge->object ?? null) !== 'charge' ||
                ! is_numeric($charge->amount_refunded ?? null) ||
                ! is_bool($charge->disputed ?? null)
            ) {
                throw new \RuntimeException(
                    'L’état du paiement Stripe ne peut pas être vérifié.'
                );
            }

            $refundedCents = (int) $charge->amount_refunded;
            $recordedSucceededRefundCents = (int) $financialRecords
                ->where('object_type', 'refund')
                ->where('status', 'succeeded')
                ->sum('amount_cents');

            if ($refundedCents !== $recordedSucceededRefundCents) {
                throw new \RuntimeException(
                    'Les sommes remboursées par Stripe et le ledger ne concordent pas.'
                );
            }

            if ($charge->disputed && $disputes->isEmpty()) {
                throw new \RuntimeException(
                    'Un litige Stripe doit être clôturé et rapproché avant le transfert.'
                );
            }

            $chargeId = $charge->id ?? null;

            if (empty($chargeId)) {
                throw new \RuntimeException(
                    'Transaction Stripe introuvable.'
                );
            }

            $refundAllocationsCents = (int) $paiement->financialAllocations()
                ->whereHas('financialRecord', function ($query) {
                    $query->where('object_type', 'refund')
                        ->whereIn('status', ['pending', 'requires_action', 'succeeded']);
                })
                ->sum('net_cents');
            $montantNetTransférableCentimes = $montantNetCentimes - $refundAllocationsCents;

            if ($montantNetTransférableCentimes <= 0) {
                throw new \RuntimeException(
                    'Aucun solde net transférable ne reste après les remboursements.'
                );
            }

            if (
                $paiement->stripe_transfer_amount_cents !== null &&
                $paiement->stripe_transfer_amount_cents !== $montantNetTransférableCentimes
            ) {
                throw new \RuntimeException(
                    'Une tentative de transfert antérieure doit être rapprochée avant toute nouvelle tentative.'
                );
            }

            // Enregistrer la tentative avant l'appel à Stripe.
            $paiement->update([
                'stripe_transfer_amount_cents' => $montantNetTransférableCentimes,
                'stripe_transfer_status' => 'en_cours',
                'stripe_transfer_error' => null,
            ]);

            try {
                $transfert = $stripe->transfers->create(
                    [
                        'amount' => $montantNetTransférableCentimes,
                        'currency' => $devise,
                        'destination' => $boutique->stripe_account_id,
                        'source_transaction' => $chargeId,
                        'transfer_group' => 'COMMANDE_' . $commande->id,
                        'metadata' => [
                            'commande_id' => (string) $commande->id,
                            'paiement_boutique_id' => (string) $paiement->id,
                            'boutique_id' => (string) $boutique->id,
                            'commission_plateforme' =>
                                (string) $paiement->commission_plateforme,
                            'livraison_confirmee_par' =>
                                (string) $commande->livraison_confirmee_par,
                        ],
                    ],
                    [
                        'idempotency_key' =>
                            'transfert-paiement-boutique-' . $paiement->id,
                    ]
                );

                if (
                    empty($transfert->id) ||
                    ! is_numeric($transfert->amount ?? null) ||
                    (int) $transfert->amount !== $montantNetTransférableCentimes
                ) {
                    throw new \RuntimeException(
                        'Stripe n’a pas confirmé le montant exact du transfert.'
                    );
                }

                $paiement->update([
                    'stripe_transfer_id' => $transfert->id,
                    'stripe_transfer_status' => 'transfere',
                    'stripe_transfer_error' => null,
                    'statut_paiement' => 'transfere',
                    'stripe_transfer_reversed_cents' => 0,
                ]);

                try {
                    $this->balanceTransactionService->synchronize(
                        sourceType: 'transfer',
                        sourceId: (string) $transfert->id,
                        commande: $commande,
                        balanceTransactionReference: $transfert->balance_transaction ?? null,
                        eventId: null,
                        eventCreated: null,
                        paiementBoutique: $paiement
                    );
                } catch (Throwable $exception) {
                    Log::error('Échec de l’enregistrement de la Balance Transaction du transfert confirmé.', [
                        'paiement_boutique_id' => $paiement->id,
                        'commande_id' => $commande->id,
                        'transfert_id' => $transfert->id,
                        'error' => $exception->getMessage(),
                    ]);
                }

                Log::info(
                    'Transfert Stripe effectué après confirmation de livraison.',
                    [
                        'paiement_boutique_id' => $paiement->id,
                        'commande_id' => $commande->id,
                        'transfert_id' => $transfert->id,
                        'montant_centimes' => $montantNetTransférableCentimes,
                    ]
                );

                return $transfert->id;

            } catch (Throwable $e) {
                $paiement->update([
                    'stripe_transfer_status' => 'erreur',
                    'stripe_transfer_error' => mb_substr(
                        $e->getMessage(),
                        0,
                        5000
                    ),
                ]);

                throw $e;
            }

        } finally {
            if ($verrouPaiementObtenu) {
                $verrouPaiement->release();
            }

            if ($verrouClassificationObtenu) {
                $verrouClassification->release();
            }

            $verrouCommande->release();
        }
    }

    private function assertIndependentPayoutClassification(Boutique $boutique): void
    {
        if ($boutique->hasOfficialCjMarker()) {
            throw new \RuntimeException(
                'Une boutique marquée pour le catalogue CJ officiel ne peut jamais recevoir de transfert Connect.'
            );
        }

        if ($boutique->stripe_payout_classification === 'official') {
            throw new \RuntimeException(
                'Les recettes de la boutique officielle restent sur la plateforme; aucun transfert Connect n’est autorisé.'
            );
        }

        $classifier = $boutique->stripePayoutClassifier;

        if (
            $boutique->stripe_payout_classification !== 'independent' ||
            trim((string) $boutique->stripe_payout_classification_evidence) === '' ||
            ! $boutique->stripe_payout_classified_at ||
            ! $classifier ||
            $classifier->role !== 'admin'
        ) {
            throw new \RuntimeException(
                'La boutique doit être vérifiée et classée comme indépendante par un administrateur avant tout transfert Stripe.'
            );
        }
    }
}
