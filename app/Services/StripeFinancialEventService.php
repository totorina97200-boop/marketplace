<?php

namespace App\Services;

use App\Models\Commande;
use App\Models\PaiementBoutique;
use App\Models\StripeFinancialAllocation;
use App\Models\StripeFinancialRecord;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Stripe\Event;
use Stripe\StripeClient;
use Throwable;

class StripeFinancialEventService
{
    public function __construct(
        private StripeBalanceTransactionService $balanceTransactionService
    ) {
    }

    public function process(Event $event): void
    {
        $object = $event->data->object;
        $paymentIntentId = $this->resolvePaymentIntentId($object);

        if (! $paymentIntentId) {
            throw new \RuntimeException('L’événement Stripe ne peut pas être associé à un paiement.');
        }

        $commandeId = Commande::query()
            ->where('stripe_payment_intent_id', $paymentIntentId)
            ->value('id');

        if (! $commandeId) {
            throw new \RuntimeException('Aucune commande ne correspond au paiement Stripe.');
        }

        $lock = Cache::lock('stripe-financial-order-'.$commandeId, 300);

        if (! $lock->get()) {
            throw new \RuntimeException('Une opération financière Stripe est déjà en cours pour cette commande.');
        }

        try {
            match ($event->type) {
                'charge.succeeded', 'charge.updated' => $this->processCharge(
                    $object,
                    (string) $event->id,
                    (int) $event->created,
                    $paymentIntentId
                ),
                'refund.created', 'refund.updated', 'refund.failed' => $this->processRefund(
                    $object,
                    (string) $event->id,
                    (int) $event->created,
                    $paymentIntentId
                ),
                'charge.refunded' => $this->processChargeRefunds(
                    $object,
                    (string) $event->id,
                    (int) $event->created,
                    $paymentIntentId
                ),
                'dispute.created', 'dispute.updated', 'dispute.closed',
                'charge.dispute.created', 'charge.dispute.updated',
                'charge.dispute.closed', 'charge.dispute.funds_withdrawn',
                'charge.dispute.funds_reinstated' => $this->processDispute(
                    $object,
                    (string) $event->id,
                    (int) $event->created,
                    $paymentIntentId
                ),
                default => throw new \InvalidArgumentException('Événement financier Stripe non pris en charge.'),
            };
        } finally {
            $lock->release();
        }
    }

    private function processChargeRefunds(
        object $charge,
        string $eventId,
        int $eventCreated,
        string $paymentIntentId
    ): void
    {
        $this->processCharge($charge, $eventId, $eventCreated, $paymentIntentId);
        $refunds = $charge->refunds->data ?? [];

        if ($refunds === [] && (int) ($charge->amount_refunded ?? 0) > 0) {
            throw new \RuntimeException('Les détails des remboursements de la charge sont absents.');
        }

        foreach ($refunds as $refund) {
            $this->processRefund($refund, $eventId, $eventCreated, $paymentIntentId);
        }
    }

    private function processCharge(
        object $charge,
        string $eventId,
        int $eventCreated,
        string $paymentIntentId
    ): void
    {
        if (empty($charge->id)) {
            throw new \RuntimeException('La charge Stripe ne contient pas les références financières requises.');
        }

        $commande = Commande::query()
            ->where('stripe_payment_intent_id', $paymentIntentId)
            ->first();

        if (! $commande) {
            throw new \RuntimeException('Aucune commande ne correspond à la charge Stripe.');
        }

        $this->balanceTransactionService->synchronize(
            sourceType: 'charge',
            sourceId: (string) $charge->id,
            commande: $commande,
            balanceTransactionReference: $charge->balance_transaction ?? null,
            eventId: $eventId,
            eventCreated: $eventCreated,
            sourceStatus: (string) ($charge->status ?? '')
        );
    }

    private function processRefund(
        object $refund,
        string $eventId,
        int $eventCreated,
        string $paymentIntentId
    ): void
    {
        $chargeId = $this->stripeId($refund->charge ?? null);

        if (empty($refund->id) || ! is_numeric($refund->amount ?? null)) {
            throw new \RuntimeException('Le remboursement Stripe ne contient pas les références financières requises.');
        }

        $status = (string) ($refund->status ?? 'pending');
        $this->upsertRecord(
            objectId: (string) $refund->id,
            eventId: $eventId,
            eventCreated: $eventCreated,
            objectType: 'refund',
            paymentIntentId: $paymentIntentId,
            chargeId: $chargeId,
            amountCents: (int) $refund->amount,
            currency: strtolower((string) ($refund->currency ?? '')),
            status: $status
        );

        $record = StripeFinancialRecord::query()
            ->with('commande')
            ->where('stripe_object_id', $refund->id)
            ->firstOrFail();
        $commande = $record->commande;

        if (! $commande) {
            throw new \RuntimeException('Commande absente du rapprochement du remboursement Stripe.');
        }

        $this->balanceTransactionService->synchronize(
            sourceType: 'refund',
            sourceId: (string) $refund->id,
            commande: $commande,
            balanceTransactionReference: $refund->balance_transaction ?? null,
            eventId: $eventId,
            eventCreated: $eventCreated,
            financialRecord: $record,
            sourceStatus: $status
        );
    }

    private function processDispute(
        object $dispute,
        string $eventId,
        int $eventCreated,
        string $paymentIntentId
    ): void
    {
        $chargeId = $this->stripeId($dispute->charge ?? null);

        if (empty($dispute->id) || ! is_numeric($dispute->amount ?? null)) {
            throw new \RuntimeException('Le litige Stripe ne contient pas les références financières requises.');
        }

        $status = (string) ($dispute->status ?? 'needs_response');
        $this->upsertRecord(
            objectId: (string) $dispute->id,
            eventId: $eventId,
            eventCreated: $eventCreated,
            objectType: 'dispute',
            paymentIntentId: $paymentIntentId,
            chargeId: $chargeId,
            amountCents: (int) $dispute->amount,
            currency: strtolower((string) ($dispute->currency ?? '')),
            status: $status
        );

        $record = StripeFinancialRecord::query()
            ->with('commande')
            ->where('stripe_object_id', $dispute->id)
            ->firstOrFail();
        $commande = $record->commande;

        if (! $commande) {
            throw new \RuntimeException('Commande absente du rapprochement du litige Stripe.');
        }

        $balanceTransactions = $dispute->balance_transactions->data ?? [];

        if ($balanceTransactions === []) {
            $this->balanceTransactionService->synchronize(
                sourceType: 'dispute',
                sourceId: (string) $dispute->id,
                commande: $commande,
                balanceTransactionReference: null,
                eventId: $eventId,
                eventCreated: $eventCreated,
                financialRecord: $record,
                sourceStatus: $status
            );
        } else {
            foreach ($balanceTransactions as $sequence => $balanceTransaction) {
                $this->balanceTransactionService->synchronize(
                    sourceType: 'dispute',
                    sourceId: (string) $dispute->id,
                    commande: $commande,
                    balanceTransactionReference: $balanceTransaction,
                    eventId: $eventId,
                    eventCreated: $eventCreated,
                    financialRecord: $record,
                    sequence: (int) $sequence,
                    sourceStatus: $status
                );
            }
        }
    }

    private function upsertRecord(
        string $objectId,
        string $eventId,
        int $eventCreated,
        string $objectType,
        string $paymentIntentId,
        ?string $chargeId,
        int $amountCents,
        string $currency,
        string $status
    ): void {
        if ($amountCents <= 0 || ! preg_match('/^[a-z]{3}$/', $currency)) {
            throw new \RuntimeException('Montant ou devise invalide dans l’événement financier Stripe.');
        }

        $recordId = DB::transaction(function () use (
            $objectId,
            $eventId,
            $eventCreated,
            $objectType,
            $paymentIntentId,
            $chargeId,
            $amountCents,
            $currency,
            $status
        ): int {
            $commande = Commande::query()
                ->where('stripe_payment_intent_id', $paymentIntentId)
                ->lockForUpdate()
                ->first();

            if (! $commande) {
                throw new \RuntimeException('Aucune commande ne correspond au paiement Stripe.');
            }

            $commandeCents = $this->moneyToCents($commande->total);
            $commandeCurrency = strtolower((string) ($commande->currency ?: config('services.stripe.currency', 'eur')));

            if ($amountCents > $commandeCents || $currency !== $commandeCurrency) {
                throw new \RuntimeException('Le montant ou la devise financière dépasse la commande Stripe.');
            }

            $record = StripeFinancialRecord::query()
                ->where('stripe_object_id', $objectId)
                ->lockForUpdate()
                ->first();

            if ($record && $record->commande_id !== $commande->id) {
                throw new \RuntimeException('L’objet financier Stripe est déjà associé à une autre commande.');
            }

            if ($record && $eventCreated < (int) $record->stripe_event_created) {
                return (int) $record->id;
            }

            $incomingStatus = $status;
            $manualReconciliationRequired = (bool) ($record?->manual_reconciliation_required ?? false);

            if (
                $record &&
                $record->object_type === 'dispute' &&
                in_array($record->status, ['won', 'lost'], true) &&
                $status !== $record->status
            ) {
                $manualReconciliationRequired = true;
                $incomingStatus = $record->status;
            }

            if (
                $record &&
                $record->object_type === 'refund' &&
                in_array($record->status, ['succeeded', 'failed', 'canceled'], true) &&
                $status !== $record->status
            ) {
                if (
                    in_array($record->status, ['succeeded', 'failed', 'canceled'], true) &&
                    in_array($status, ['succeeded', 'failed', 'canceled'], true)
                ) {
                    $manualReconciliationRequired = true;
                }

                if ($record->status === 'succeeded' || ! in_array($status, ['succeeded', 'failed', 'canceled'], true)) {
                    $incomingStatus = $record->status;
                }
            }

            if (
                $objectType === 'refund' &&
                in_array($incomingStatus, ['pending', 'requires_action', 'succeeded'], true)
            ) {
                $otherRefundsCents = (int) $commande->stripeFinancialRecords()
                    ->where('object_type', 'refund')
                    ->whereIn('status', ['pending', 'requires_action', 'succeeded'])
                    ->when($record, fn ($query) => $query->where('id', '<>', $record->id))
                    ->sum('amount_cents');

                if ($otherRefundsCents + $amountCents > $commandeCents) {
                    throw new \RuntimeException('Les remboursements cumulés dépassent le montant payé de la commande.');
                }
            }

            $record ??= new StripeFinancialRecord;
            $record->fill([
                'stripe_object_id' => $objectId,
                'stripe_event_id' => $eventId,
                'stripe_event_created' => $eventCreated,
                'object_type' => $objectType,
                'commande_id' => $commande->id,
                'stripe_payment_intent_id' => $paymentIntentId,
                'stripe_charge_id' => $chargeId,
                'amount_cents' => $amountCents,
                'currency' => $currency,
                'status' => $incomingStatus,
                'manual_reconciliation_required' => $manualReconciliationRequired,
                'error_message' => null,
            ]);
            $record->save();

            $this->allocate($commande, $record);

            return (int) $record->id;
        });

        $record = StripeFinancialRecord::query()->with('allocations.paiementBoutique')->findOrFail($recordId);

        if (
            ($record->object_type === 'refund' && $record->status === 'succeeded') ||
            ($record->object_type === 'dispute' && $record->status === 'lost')
        ) {
            $this->reverseTransfers($record);
        }
    }

    private function allocate(Commande $commande, StripeFinancialRecord $record): void
    {
        $payments = $commande->paiementsBoutiques()
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($payments->isEmpty()) {
            throw new \RuntimeException('Aucun paiement boutique à rapprocher.');
        }

        $oldRecords = $commande->stripeFinancialRecords()
            ->where('id', '<>', $record->id)
            ->where('object_type', 'refund')
            ->whereIn('status', ['pending', 'requires_action', 'succeeded'])
            ->with('allocations')
            ->get();

        $grossByPayment = [];
        $commissionByPayment = [];

        foreach ($payments as $payment) {
            $gross = $this->moneyToCents($payment->montant_brut);
            $commission = $this->moneyToCents($payment->commission_plateforme);
            $grossRefunded = (int) $oldRecords->sum(
                fn (StripeFinancialRecord $oldRecord): int => (int) $oldRecord->allocations
                    ->firstWhere('paiement_boutique_id', $payment->id)?->gross_cents
            );
            $commissionRefunded = (int) $oldRecords->sum(
                fn (StripeFinancialRecord $oldRecord): int => (int) $oldRecord->allocations
                    ->firstWhere('paiement_boutique_id', $payment->id)?->commission_cents
            );
            $grossByPayment[$payment->id] = max(0, $gross - $grossRefunded);
            $commissionByPayment[$payment->id] = max(0, $commission - $commissionRefunded);
        }

        if ($record->object_type === 'dispute') {
            $grossByPayment = $payments->mapWithKeys(
                fn (PaiementBoutique $payment): array => [
                    $payment->id => $this->moneyToCents($payment->montant_brut),
                ]
            )->all();
            $commissionByPayment = $payments->mapWithKeys(
                fn (PaiementBoutique $payment): array => [
                    $payment->id => $this->moneyToCents($payment->commission_plateforme),
                ]
            )->all();
        }

        $grossTotal = array_sum($grossByPayment);
        $grossToAllocate = min((int) $record->amount_cents, $grossTotal);
        $grossAllocations = $this->distribute($grossToAllocate, $grossByPayment);
        $commissionTotal = array_sum($commissionByPayment);
        if ($grossTotal > 0) {
            [$commissionToAllocate, $commissionRemainder] = $this->multiplyDivide(
                $grossToAllocate,
                $commissionTotal,
                $grossTotal
            );

            if ($commissionRemainder >= intdiv($grossTotal, 2) + ($grossTotal % 2)) {
                $commissionToAllocate++;
            }

            $commissionToAllocate = min($commissionTotal, $commissionToAllocate);
        } else {
            $commissionToAllocate = 0;
        }
        $commissionAllocations = $this->distribute(
            $commissionToAllocate,
            $grossAllocations,
            $commissionByPayment
        );

        if (
            ($record->object_type === 'refund' && in_array($record->status, ['failed', 'canceled'], true))
        ) {
            $grossAllocations = [];
            $commissionAllocations = [];
        }

        foreach ($payments as $payment) {
            $grossCents = (int) ($grossAllocations[$payment->id] ?? 0);
            $commissionCents = min(
                $grossCents,
                (int) ($commissionAllocations[$payment->id] ?? 0)
            );
            $allocation = StripeFinancialAllocation::query()->firstOrNew([
                'stripe_financial_record_id' => $record->id,
                'paiement_boutique_id' => $payment->id,
            ]);
            $allocation->fill([
                'gross_cents' => $grossCents,
                'commission_cents' => $commissionCents,
                'net_cents' => max(0, $grossCents - $commissionCents),
            ]);

            if ($grossCents > 0 || $commissionCents > 0 || $allocation->exists) {
                $transferMayExistWithoutConfirmedId =
                    ! $payment->stripe_transfer_id &&
                    $payment->stripe_transfer_amount_cents !== null &&
                    in_array($payment->stripe_transfer_status, ['en_cours', 'erreur'], true);

                if (
                    (int) $allocation->reversed_cents > (int) $allocation->net_cents ||
                    (
                        ! $allocation->stripe_transfer_reversal_id &&
                        $allocation->reversal_requested_cents !== null &&
                        (int) $allocation->reversal_requested_cents > (int) $allocation->net_cents
                    )
                ) {
                    $record->update(['manual_reconciliation_required' => true]);
                    $allocation->reversal_status = 'manual_review';
                    $allocation->reversal_error = 'Le montant affecté a changé après une tentative ou confirmation d’inversion.';
                }

                if (
                    $grossCents > 0 &&
                    $transferMayExistWithoutConfirmedId &&
                    (
                        ($record->object_type === 'refund' && $record->status === 'succeeded') ||
                        ($record->object_type === 'dispute' && $record->status === 'lost')
                    )
                ) {
                    $record->update(['manual_reconciliation_required' => true]);
                    $allocation->reversal_status = 'manual_review';
                    $allocation->reversal_error = 'Une tentative de transfert n’a pas de confirmation Stripe; rapprochement manuel requis.';
                }

                $allocation->save();
            }
        }
    }

    private function reverseTransfers(StripeFinancialRecord $record): void
    {
        foreach ($record->allocations()->orderBy('paiement_boutique_id')->get() as $allocation) {
            if ($allocation->net_cents > 0 && $allocation->reversal_status !== 'manual_review') {
                $this->reverseTransfer($allocation);
            }
        }
    }

    private function reverseTransfer(StripeFinancialAllocation $allocation): void
    {
        $paymentId = (int) $allocation->paiement_boutique_id;
        $lock = Cache::lock('transfert-paiement-boutique-'.$paymentId, 120);

        if (! $lock->get()) {
            throw new \RuntimeException('Un transfert ou remboursement est déjà en cours pour cette boutique.');
        }

        try {
            $state = DB::transaction(function () use ($allocation, $paymentId): ?array {
                $payment = PaiementBoutique::query()->lockForUpdate()->findOrFail($paymentId);
                $lockedAllocation = StripeFinancialAllocation::query()->lockForUpdate()->findOrFail($allocation->id);

                if (! $payment->stripe_transfer_id || $lockedAllocation->stripe_transfer_reversal_id) {
                    return null;
                }

                if ($lockedAllocation->reversal_requested_cents !== null) {
                    return [
                        'payment' => $payment,
                        'allocation' => $lockedAllocation,
                        'amount' => (int) $lockedAllocation->reversal_requested_cents,
                    ];
                }

                if (
                    $payment->stripe_transfer_amount_cents === null ||
                    $payment->stripe_transfer_reversed_cents === null
                ) {
                    $transfer = $this->stripe()->transfers->retrieve($payment->stripe_transfer_id, []);

                    if (
                        ! is_numeric($transfer->amount ?? null) ||
                        ! is_numeric($transfer->amount_reversed ?? 0) ||
                        (int) ($transfer->amount_reversed ?? 0) > (int) $transfer->amount
                    ) {
                        throw new \RuntimeException('Le montant déjà inversé du transfert ne peut pas être vérifié.');
                    }

                    $payment->stripe_transfer_amount_cents = (int) $transfer->amount;
                    $payment->stripe_transfer_reversed_cents = (int) ($transfer->amount_reversed ?? 0);
                    $payment->save();
                }

                $reserved = (int) StripeFinancialAllocation::query()
                    ->where('paiement_boutique_id', $paymentId)
                    ->where('id', '<>', $lockedAllocation->id)
                    ->whereIn('reversal_status', ['processing', 'error'])
                    ->sum('reversal_requested_cents');
                $available = max(
                    0,
                    (int) $payment->stripe_transfer_amount_cents
                        - (int) $payment->stripe_transfer_reversed_cents
                        - $reserved
                );
                $amount = min((int) $lockedAllocation->net_cents, $available);

                if ($amount <= 0) {
                    $lockedAllocation->update([
                        'reversal_status' => 'not_required',
                        'reversal_error' => null,
                    ]);

                    return null;
                }

                $lockedAllocation->update([
                    'reversal_requested_cents' => $amount,
                    'reversal_status' => 'processing',
                    'reversal_error' => null,
                ]);

                return [
                    'payment' => $payment,
                    'allocation' => $lockedAllocation,
                    'amount' => $amount,
                ];
            });

            if (! $state) {
                return;
            }

            try {
                $response = $this->stripe()->transfers->createReversal(
                    $state['payment']->stripe_transfer_id,
                    [
                        'amount' => $state['amount'],
                        'metadata' => [
                            'financial_record_id' => (string) $state['allocation']->stripe_financial_record_id,
                            'paiement_boutique_id' => (string) $paymentId,
                        ],
                    ],
                    [
                        'idempotency_key' => 'stripe-financial-reversal-'.$state['allocation']->id,
                    ]
                );

                if (
                    empty($response->id) ||
                    ! is_numeric($response->amount ?? null) ||
                    (int) $response->amount !== $state['amount']
                ) {
                    throw new \RuntimeException('Stripe n’a pas confirmé le montant exact de l’inversion.');
                }

                DB::transaction(function () use ($state, $response): void {
                    $payment = PaiementBoutique::query()->lockForUpdate()->findOrFail($state['payment']->id);
                    $lockedAllocation = StripeFinancialAllocation::query()
                        ->lockForUpdate()
                        ->findOrFail($state['allocation']->id);

                    if ($lockedAllocation->stripe_transfer_reversal_id) {
                        return;
                    }

                    $partialReversal = (int) $response->amount < (int) $lockedAllocation->net_cents;
                    $lockedAllocation->update([
                        'stripe_transfer_reversal_id' => $response->id,
                        'reversed_cents' => (int) $response->amount,
                        'reversal_status' => $partialReversal ? 'partial' : 'reversed',
                        'reversal_error' => $partialReversal
                            ? 'Inversion plafonnée au solde restant du transfert; rapprochement manuel requis.'
                            : null,
                        'reversed_at' => now(),
                    ]);
                    $payment->stripe_transfer_reversed_cents =
                        (int) $payment->stripe_transfer_reversed_cents + (int) $response->amount;
                    $payment->save();

                    if ($partialReversal) {
                        StripeFinancialRecord::query()
                            ->whereKey($lockedAllocation->stripe_financial_record_id)
                            ->update([
                                'manual_reconciliation_required' => true,
                                'error_message' => 'Inversion partielle confirmée; le solde doit être rapproché manuellement.',
                            ]);
                    }
                });

                try {
                    $financialRecord = StripeFinancialRecord::query()
                        ->findOrFail($state['allocation']->stripe_financial_record_id);
                    $commande = Commande::query()
                        ->findOrFail($state['payment']->commande_id);

                    $this->balanceTransactionService->synchronize(
                        sourceType: 'transfer_reversal',
                        sourceId: (string) $response->id,
                        commande: $commande,
                        balanceTransactionReference: $response->balance_transaction ?? null,
                        eventId: null,
                        eventCreated: null,
                        financialRecord: $financialRecord,
                        paiementBoutique: $state['payment']
                    );
                } catch (Throwable $exception) {
                    Log::error(
                        'Échec de l’enregistrement de la Balance Transaction de l’inversion confirmée.',
                        [
                            'paiement_boutique_id' => $paymentId,
                            'stripe_transfer_reversal_id' => $response->id,
                            'error' => $exception->getMessage(),
                        ]
                    );
                }
            } catch (Throwable $exception) {
                StripeFinancialAllocation::query()->whereKey($state['allocation']->id)->update([
                    'reversal_status' => 'error',
                    'reversal_error' => mb_substr($exception->getMessage(), 0, 5000),
                ]);

                throw $exception;
            }
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  array<int, int>  $weights
     * @param  array<int, int>|null  $caps
     * @return array<int, int>
     */
    private function distribute(int $amount, array $weights, ?array $caps = null): array
    {
        $allocations = array_fill_keys(array_keys($weights), 0);
        $remaining = $amount;

        while ($remaining > 0) {
            $eligible = array_filter(
                $weights,
                fn (int $weight, int $id): bool => $weight > 0
                    && ($caps === null || $allocations[$id] < ($caps[$id] ?? 0)),
                ARRAY_FILTER_USE_BOTH
            );
            $totalWeight = array_sum($eligible);

            if ($totalWeight === 0) {
                break;
            }

            $shares = [];
            foreach ($eligible as $id => $weight) {
                [$shares[$id]] = $this->multiplyDivide($remaining, $weight, $totalWeight);
            }

            if (array_sum($shares) === 0) {
                foreach (array_keys($eligible) as $id) {
                    if ($remaining === 0) {
                        break;
                    }

                    $allocations[$id]++;
                    $remaining--;
                }

                continue;
            }

            $distributed = 0;
            foreach ($shares as $id => $share) {
                $capacity = $caps === null
                    ? $remaining
                    : max(0, ($caps[$id] ?? 0) - $allocations[$id]);
                $allocated = min($share, $capacity, $remaining);
                $allocations[$id] += $allocated;
                $distributed += $allocated;
                $remaining -= $allocated;
            }

            if ($distributed === 0) {
                break;
            }
        }

        return $allocations;
    }

    /**
     * @return array{int, int}
     */
    private function multiplyDivide(int $left, int $right, int $divisor): array
    {
        $quotient = 0;
        $remainder = 0;
        $addQuotient = intdiv($left, $divisor);
        $addRemainder = $left % $divisor;

        while ($right > 0) {
            if (($right & 1) === 1) {
                $quotient += $addQuotient;

                if ($remainder >= $divisor - $addRemainder) {
                    $quotient++;
                    $remainder -= $divisor - $addRemainder;
                } else {
                    $remainder += $addRemainder;
                }
            }

            $right = intdiv($right, 2);

            if ($right > 0) {
                $addQuotient *= 2;

                if ($addRemainder >= $divisor - $addRemainder) {
                    $addQuotient++;
                    $addRemainder -= $divisor - $addRemainder;
                } else {
                    $addRemainder *= 2;
                }
            }
        }

        return [$quotient, $remainder];
    }

    private function moneyToCents(string|int|float|null $amount): int
    {
        if (! is_numeric($amount)) {
            throw new \RuntimeException('Montant de paiement boutique invalide.');
        }

        return (int) round((float) $amount * 100);
    }

    private function stripeId(mixed $value): ?string
    {
        if (is_object($value)) {
            $value = $value->id ?? null;
        }

        return is_string($value) && $value !== '' ? $value : null;
    }

    private function resolvePaymentIntentId(object $object): ?string
    {
        $paymentIntentId = $this->stripeId($object->payment_intent ?? null);

        if ($paymentIntentId) {
            return $paymentIntentId;
        }

        $chargeId = $this->stripeId($object->charge ?? null);

        if (! $chargeId && ($object->object ?? null) === 'charge') {
            $chargeId = $this->stripeId($object->id ?? null);
        }

        if (! $chargeId) {
            return null;
        }

        $paymentIntentId = StripeFinancialRecord::query()
            ->where('stripe_charge_id', $chargeId)
            ->value('stripe_payment_intent_id');

        if ($paymentIntentId) {
            return (string) $paymentIntentId;
        }

        $charge = $this->stripe()->charges->retrieve($chargeId, []);

        return $this->stripeId($charge->payment_intent ?? null);
    }

    private function stripe(): StripeClient
    {
        $secret = config('services.stripe.secret');

        if (! is_string($secret) || $secret === '') {
            throw new \RuntimeException('Stripe n’est pas configuré.');
        }

        return new StripeClient($secret);
    }
}
