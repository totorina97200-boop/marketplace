<?php

namespace App\Services;

use App\Models\Commande;
use App\Models\PaiementBoutique;
use App\Models\StripeBalanceTransaction;
use App\Models\StripeFinancialRecord;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Stripe\Exception\ApiConnectionException;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\InvalidRequestException;
use Stripe\StripeClient;
use Throwable;

class StripeBalanceTransactionService
{
    public function synchronize(
        string $sourceType,
        string $sourceId,
        Commande $commande,
        string|object|null $balanceTransactionReference,
        ?string $eventId,
        ?int $eventCreated,
        ?StripeFinancialRecord $financialRecord = null,
        ?PaiementBoutique $paiementBoutique = null,
        int $sequence = 0,
        ?string $sourceStatus = null
    ): StripeBalanceTransaction {
        if (
            ! in_array($sourceType, [
                'charge',
                'refund',
                'dispute',
                'transfer',
                'transfer_reversal',
            ], true) ||
            $sourceId === '' ||
            $eventId === '' ||
            $sequence < 0
        ) {
            throw new \InvalidArgumentException(
                'Les références Stripe de rapprochement sont invalides.'
            );
        }

        $balanceTransaction = $this->balanceTransactionObject(
            $balanceTransactionReference
        );
        $balanceTransactionId = $this->referenceId(
            $balanceTransactionReference
        );
        $entry = $this->upsertPendingEntry(
            $sourceType,
            $sourceId,
            $sequence,
            $balanceTransactionId,
            $commande,
            $eventId,
            $eventCreated,
            $financialRecord,
            $paiementBoutique,
            $sourceStatus
        );

        if (
            $entry->sync_status === 'inconsistent' &&
            in_array($entry->error_message, [
                'Cette Balance Transaction est déjà associée à une autre opération Stripe.',
                'Une opération Stripe référence plusieurs Balance Transactions; rapprochement manuel requis.',
            ], true)
        ) {
            return $entry;
        }

        if (
            $balanceTransactionId &&
            $entry->stripe_balance_transaction_id &&
            $entry->stripe_balance_transaction_id !== $balanceTransactionId
        ) {
            return $entry;
        }

        if (! $balanceTransactionId) {
            return $entry;
        }

        if (! $balanceTransaction) {
            $secret = config('services.stripe.secret');

            if (! is_string($secret) || $secret === '') {
                return $this->markError(
                    $entry,
                    'Clé Stripe absente : la Balance Transaction reste à rapprocher.'
                );
            }

            try {
                $balanceTransaction = (new StripeClient($secret))
                    ->balanceTransactions
                    ->retrieve($balanceTransactionId, []);
            } catch (InvalidRequestException $exception) {
                if ($exception->getHttpStatus() === 404) {
                    $entry->update([
                        'sync_status' => 'pending',
                        'error_message' => 'Balance Transaction non encore disponible dans Stripe.',
                    ]);

                    return $entry->refresh();
                }

                return $this->markError($entry, $this->stripeError($exception));
            } catch (ApiConnectionException|ApiErrorException $exception) {
                return $this->markError($entry, $this->stripeError($exception));
            }
        }

        return $this->storeConfirmedTransaction(
            $entry,
            $balanceTransaction,
            $balanceTransactionId,
            $sourceId,
            (string) ($commande->currency ?: config('services.stripe.currency', 'eur'))
        );
    }

    public function retryOutstanding(Commande $commande): int
    {
        $entries = StripeBalanceTransaction::query()
            ->with(['financialRecord', 'paiementBoutique'])
            ->where('commande_id', $commande->id)
            ->whereNotIn('sync_status', ['synced', 'not_applicable'])
            ->orderBy('id')
            ->get();

        if ($entries->isEmpty()) {
            return 0;
        }

        $secret = config('services.stripe.secret');

        if (! is_string($secret) || $secret === '') {
            foreach ($entries as $entry) {
                $this->markError(
                    $entry,
                    'Clé Stripe absente : la Balance Transaction reste à rapprocher.'
                );
            }

            return $entries->count();
        }

        $stripe = new StripeClient($secret);

        foreach ($entries as $entry) {
            try {
                $reference = $entry->stripe_balance_transaction_id
                    ?: $this->retrieveSourceBalanceTransaction($stripe, $entry);

                if (! $reference) {
                    $entry->update([
                        'sync_status' => 'pending',
                        'error_message' => 'Stripe ne fournit pas encore de Balance Transaction pour cette opération.',
                    ]);

                    continue;
                }

                $this->synchronize(
                    sourceType: $entry->stripe_source_type,
                    sourceId: $entry->stripe_source_id,
                    commande: $commande,
                    balanceTransactionReference: $reference,
                    eventId: $entry->stripe_event_id,
                    eventCreated: $entry->stripe_event_created,
                    financialRecord: $entry->financialRecord,
                    paiementBoutique: $entry->paiementBoutique,
                    sequence: $entry->source_sequence
                );
            } catch (InvalidRequestException $exception) {
                if ($exception->getHttpStatus() === 404) {
                    $entry->update([
                        'sync_status' => 'pending',
                        'error_message' => 'Opération Stripe non encore disponible pour le rapprochement.',
                    ]);

                    continue;
                }

                $this->markError($entry, $this->stripeError($exception));
            } catch (ApiConnectionException|ApiErrorException $exception) {
                $this->markError($entry, $this->stripeError($exception));
            } catch (\RuntimeException $exception) {
                $this->markError($entry, $exception->getMessage());
            }
        }

        return $entries->count();
    }

    private function retrieveSourceBalanceTransaction(
        StripeClient $stripe,
        StripeBalanceTransaction $entry
    ): string|object|null {
        $source = match ($entry->stripe_source_type) {
            'charge' => $stripe->charges->retrieve($entry->stripe_source_id, []),
            'refund' => $stripe->refunds->retrieve($entry->stripe_source_id, []),
            'dispute' => $stripe->disputes->retrieve($entry->stripe_source_id, []),
            'transfer' => $stripe->transfers->retrieve($entry->stripe_source_id, []),
            'transfer_reversal' => $this->retrieveTransferReversal($stripe, $entry),
            default => throw new \RuntimeException(
                'Type de source Stripe non pris en charge pour une relance.'
            ),
        };

        if ($entry->stripe_source_type === 'dispute') {
            return $source->balance_transactions->data[$entry->source_sequence] ?? null;
        }

        return $source->balance_transaction ?? null;
    }

    private function retrieveTransferReversal(
        StripeClient $stripe,
        StripeBalanceTransaction $entry
    ): object {
        $transferId = $entry->paiementBoutique?->stripe_transfer_id;

        if (! $transferId) {
            throw new \RuntimeException(
                'Le transfert parent de l’inversion Stripe est introuvable.'
            );
        }

        return $stripe->transfers->retrieveReversal(
            $transferId,
            $entry->stripe_source_id,
            [],
            []
        );
    }

    private function upsertPendingEntry(
        string $sourceType,
        string $sourceId,
        int $sequence,
        ?string $balanceTransactionId,
        Commande $commande,
        ?string $eventId,
        ?int $eventCreated,
        ?StripeFinancialRecord $financialRecord,
        ?PaiementBoutique $paiementBoutique,
        ?string $sourceStatus
    ): StripeBalanceTransaction {
        try {
            return DB::transaction(function () use (
                $sourceType,
                $sourceId,
                $sequence,
                $balanceTransactionId,
                $commande,
                $eventId,
                $eventCreated,
                $financialRecord,
                $paiementBoutique,
                $sourceStatus
            ): StripeBalanceTransaction {
                $entry = null;

                if ($balanceTransactionId) {
                    $entry = StripeBalanceTransaction::query()
                        ->where('stripe_balance_transaction_id', $balanceTransactionId)
                        ->lockForUpdate()
                        ->first();
                }

                $entry ??= StripeBalanceTransaction::query()
                    ->where('stripe_source_type', $sourceType)
                    ->where('stripe_source_id', $sourceId)
                    ->where('source_sequence', $sequence)
                    ->lockForUpdate()
                    ->first();

                if (
                    $entry &&
                    (
                        $entry->stripe_source_type !== $sourceType ||
                        $entry->stripe_source_id !== $sourceId
                    )
                ) {
                    $entry = StripeBalanceTransaction::query()
                        ->where('stripe_source_type', $sourceType)
                        ->where('stripe_source_id', $sourceId)
                        ->where('source_sequence', $sequence)
                        ->lockForUpdate()
                        ->first();
                }

                if (
                    $entry &&
                    $eventCreated !== null &&
                    $entry->stripe_event_created !== null &&
                    $eventCreated < $entry->stripe_event_created &&
                    (
                        $entry->stripe_balance_transaction_id !== null ||
                        $balanceTransactionId === null
                    )
                ) {
                    return $entry;
                }

                if ($entry?->stripe_balance_transaction_id && ! $balanceTransactionId) {
                    return $entry;
                }

                if (
                    $entry &&
                    $balanceTransactionId &&
                    $entry->stripe_balance_transaction_id &&
                    $entry->stripe_balance_transaction_id !== $balanceTransactionId
                ) {
                    $sequence = (int) StripeBalanceTransaction::query()
                        ->where('stripe_source_type', $sourceType)
                        ->where('stripe_source_id', $sourceId)
                        ->max('source_sequence') + 1;
                    $entry = null;
                    $existingBalanceTransaction = StripeBalanceTransaction::query()
                        ->where('stripe_balance_transaction_id', $balanceTransactionId)
                        ->first();

                    if (
                        $existingBalanceTransaction &&
                        (
                            $existingBalanceTransaction->stripe_source_type !== $sourceType ||
                            $existingBalanceTransaction->stripe_source_id !== $sourceId
                        )
                    ) {
                        $entry = new StripeBalanceTransaction([
                            'source_reference' => $this->sourceReference(
                                $sourceType,
                                $sourceId,
                                $sequence
                            ),
                            'stripe_source_type' => $sourceType,
                            'stripe_source_id' => $sourceId,
                            'source_sequence' => $sequence,
                            'commande_id' => $commande->id,
                            'paiement_boutique_id' => $paiementBoutique?->id,
                            'stripe_financial_record_id' => $financialRecord?->id,
                            'stripe_event_id' => $eventId,
                            'stripe_event_created' => $eventCreated,
                            'sync_status' => 'inconsistent',
                            'error_message' => 'Cette Balance Transaction est déjà associée à une autre opération Stripe.',
                        ]);
                        $entry->save();

                        return $entry;
                    }

                    if ($sourceType !== 'dispute') {
                        $entry = new StripeBalanceTransaction([
                            'source_reference' => $this->balanceReference($balanceTransactionId),
                            'stripe_source_type' => $sourceType,
                            'stripe_source_id' => $sourceId,
                            'source_sequence' => $sequence,
                            'commande_id' => $commande->id,
                            'paiement_boutique_id' => $paiementBoutique?->id,
                            'stripe_financial_record_id' => $financialRecord?->id,
                            'stripe_balance_transaction_id' => $balanceTransactionId,
                            'stripe_event_id' => $eventId,
                            'stripe_event_created' => $eventCreated,
                            'sync_status' => 'inconsistent',
                            'error_message' => 'Une opération Stripe référence plusieurs Balance Transactions; rapprochement manuel requis.',
                        ]);
                        $entry->save();

                        return $entry;
                    }
                }

                $existingBalanceTransaction = $balanceTransactionId
                    ? StripeBalanceTransaction::query()
                        ->where('stripe_balance_transaction_id', $balanceTransactionId)
                        ->first()
                    : null;
                $conflictingSource = $existingBalanceTransaction &&
                    (
                        $existingBalanceTransaction->stripe_source_type !== $sourceType ||
                        $existingBalanceTransaction->stripe_source_id !== $sourceId
                    );

                if ($conflictingSource) {
                    $entry ??= new StripeBalanceTransaction([
                        'source_reference' => $this->sourceReference(
                            $sourceType,
                            $sourceId,
                            $sequence
                        ),
                        'stripe_source_type' => $sourceType,
                        'stripe_source_id' => $sourceId,
                        'source_sequence' => $sequence,
                    ]);
                    $entry->fill([
                        'commande_id' => $commande->id,
                        'paiement_boutique_id' => $paiementBoutique?->id,
                        'stripe_financial_record_id' => $financialRecord?->id,
                        'stripe_event_id' => $eventId,
                        'stripe_event_created' => $eventCreated,
                        'sync_status' => 'inconsistent',
                        'error_message' => 'Cette Balance Transaction est déjà associée à une autre opération Stripe.',
                    ]);
                    $entry->save();

                    return $entry;
                }

                $sourceReference = $balanceTransactionId
                    ? $this->balanceReference($balanceTransactionId)
                    : $this->sourceReference($sourceType, $sourceId, $sequence);

                $entry ??= new StripeBalanceTransaction([
                    'source_reference' => $sourceReference,
                    'stripe_source_type' => $sourceType,
                    'stripe_source_id' => $sourceId,
                    'source_sequence' => $sequence,
                ]);
                $entry->fill([
                    'source_reference' => $sourceReference,
                    'stripe_source_type' => $sourceType,
                    'stripe_source_id' => $sourceId,
                    'source_sequence' => $sequence,
                    'commande_id' => $commande->id,
                    'paiement_boutique_id' => $paiementBoutique?->id,
                    'stripe_financial_record_id' => $financialRecord?->id,
                    'stripe_balance_transaction_id' => $balanceTransactionId,
                    'stripe_event_id' => $eventId,
                    'stripe_event_created' => $eventCreated,
                    'sync_status' => $balanceTransactionId
                        ? 'pending'
                        : (in_array($sourceStatus, ['failed', 'canceled'], true)
                            ? 'not_applicable'
                            : 'pending'),
                    'error_message' => null,
                ]);
                $entry->save();

                return $entry;
            });
        } catch (QueryException $exception) {
            $query = StripeBalanceTransaction::query();

            if ($balanceTransactionId) {
                $query->where('stripe_balance_transaction_id', $balanceTransactionId)
                    ->orWhere(function ($query) use ($sourceType, $sourceId, $sequence): void {
                        $query->where('stripe_source_type', $sourceType)
                            ->where('stripe_source_id', $sourceId)
                            ->where('source_sequence', $sequence);
                    });
            } else {
                $query->where(function ($query) use ($sourceType, $sourceId, $sequence): void {
                    $query->where('stripe_source_type', $sourceType)
                        ->where('stripe_source_id', $sourceId)
                        ->where('source_sequence', $sequence);
                });
            }

            $entry = $query->first();

            if (! $entry) {
                throw $exception;
            }

            return $entry;
        }
    }

    private function storeConfirmedTransaction(
        StripeBalanceTransaction $entry,
        object $balanceTransaction,
        string $expectedId,
        string $expectedSourceId,
        string $expectedCurrency
    ): StripeBalanceTransaction {
        $data = method_exists($balanceTransaction, 'toArray')
            ? $balanceTransaction->toArray()
            : get_object_vars($balanceTransaction);
        $id = $this->referenceId($balanceTransaction);
        $sourceId = $this->referenceId($data['source'] ?? null);
        $amount = $this->integerValue($data['amount'] ?? null);
        $fee = $this->integerValue($data['fee'] ?? null);
        $net = $this->integerValue($data['net'] ?? null);
        $currency = strtolower((string) ($data['currency'] ?? ''));
        $status = (string) ($data['status'] ?? '');
        $inconsistent = $id !== $expectedId ||
            $sourceId !== $expectedSourceId ||
            (
                $amount !== null &&
                $fee !== null &&
                $net !== null &&
                $net !== $amount - $fee
            ) ||
            ($currency !== '' && $currency !== strtolower($expectedCurrency));
        $incomplete = $amount === null ||
            $fee === null ||
            $net === null ||
            $currency === '' ||
            $status === '' ||
            $sourceId === null;
        $syncStatus = $inconsistent
            ? 'inconsistent'
            : ($incomplete ? 'incomplete' : 'synced');

        $entry->update([
            'stripe_balance_transaction_id' => $id,
            'source_reference' => $id
                ? $this->balanceReference($id)
                : $entry->source_reference,
            'amount_cents' => $amount,
            'fee_cents' => $fee,
            'net_cents' => $net,
            'currency' => $currency !== '' ? $currency : null,
            'balance_status' => $status !== '' ? $status : null,
            'balance_type' => $data['type'] ?? null,
            'reporting_category' => $data['reporting_category'] ?? null,
            'fee_details' => $this->feeDetails($data['fee_details'] ?? []),
            'sync_status' => $syncStatus,
            'error_message' => $inconsistent
                ? 'Les références, les montants ou la devise de la Balance Transaction ne concordent pas.'
                : ($incomplete
                    ? 'La Balance Transaction Stripe ne contient pas tous les champs nécessaires au rapprochement.'
                    : null),
        ]);

        if ($syncStatus !== 'synced') {
            Log::warning('Balance Transaction Stripe non rapprochée.', [
                'stripe_balance_transaction_id' => $id,
                'stripe_source_type' => $entry->stripe_source_type,
                'stripe_source_id' => $entry->stripe_source_id,
                'sync_status' => $syncStatus,
            ]);
        }

        return $entry->refresh();
    }

    private function markError(
        StripeBalanceTransaction $entry,
        string $message
    ): StripeBalanceTransaction {
        $entry->update([
            'sync_status' => 'error',
            'error_message' => $message,
        ]);

        Log::warning('Échec du rapprochement Balance Transaction Stripe.', [
            'stripe_balance_transaction_id' => $entry->stripe_balance_transaction_id,
            'stripe_source_type' => $entry->stripe_source_type,
            'stripe_source_id' => $entry->stripe_source_id,
            'error' => $message,
        ]);

        return $entry->refresh();
    }

    private function stripeError(Throwable $exception): string
    {
        return sprintf(
            'Erreur Stripe API lors du rapprochement (HTTP %s).',
            method_exists($exception, 'getHttpStatus')
                ? ($exception->getHttpStatus() ?? 'inconnu')
                : 'inconnu'
        );
    }

    private function balanceTransactionObject(
        string|object|null $reference
    ): ?object {
        if (
            is_object($reference) &&
            ($reference->object ?? null) === 'balance_transaction'
        ) {
            return $reference;
        }

        return null;
    }

    private function referenceId(mixed $reference): ?string
    {
        if (is_string($reference) && $reference !== '') {
            return $reference;
        }

        if (is_object($reference)) {
            $reference = $reference->id ?? null;
        } elseif (is_array($reference)) {
            $reference = $reference['id'] ?? null;
        }

        return is_string($reference) && $reference !== ''
            ? $reference
            : null;
    }

    private function integerValue(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }

        if (! is_string($value) || ! preg_match('/^-?\d+$/', $value)) {
            return null;
        }

        return (int) $value;
    }

    private function feeDetails(mixed $details): array
    {
        if (! is_iterable($details)) {
            return [];
        }

        $feeDetails = [];

        foreach ($details as $detail) {
            if (is_object($detail) && method_exists($detail, 'toArray')) {
                $detail = $detail->toArray();
            } elseif (is_object($detail)) {
                $detail = get_object_vars($detail);
            }

            if (! is_array($detail)) {
                continue;
            }

            $feeDetails[] = array_intersect_key($detail, array_flip([
                'amount',
                'currency',
                'type',
                'description',
            ]));
        }

        return $feeDetails;
    }

    private function sourceReference(
        string $sourceType,
        string $sourceId,
        int $sequence
    ): string {
        return hash('sha256', implode('|', [
            'source',
            $sourceType,
            $sourceId,
            (string) $sequence,
        ]));
    }

    private function balanceReference(string $balanceTransactionId): string
    {
        return hash('sha256', 'balance|'.$balanceTransactionId);
    }
}
