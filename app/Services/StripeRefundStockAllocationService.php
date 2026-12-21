<?php

namespace App\Services;

use App\Models\LigneCommande;
use App\Models\Commande;
use App\Models\StripeFinancialRecord;
use App\Models\StripeRefundStockAllocation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StripeRefundStockAllocationService
{
    /**
     * Restore only quantities explicitly attributed to a successful Stripe refund.
     *
     * @param array<int, int> $lineQuantities Order-line IDs mapped to quantities
     */
    public function allocate(
        StripeFinancialRecord $financialRecord,
        User $actor,
        array $lineQuantities,
        string $evidence
    ): bool {
        return DB::transaction(function () use (
            $financialRecord,
            $actor,
            $lineQuantities,
            $evidence
        ): bool {
            $record = StripeFinancialRecord::query()
                ->whereKey($financialRecord->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($record->object_type !== 'refund' || $record->status !== 'succeeded') {
                throw ValidationException::withMessages([
                    'refund' => 'Le stock ne peut être restitué qu’après confirmation Stripe succeeded.',
                ]);
            }

            $orderCurrency = strtolower((string) Commande::query()
                ->whereKey($record->commande_id)
                ->value('currency'));

            if ($orderCurrency === '' || $orderCurrency !== strtolower((string) $record->currency)) {
                throw ValidationException::withMessages([
                    'refund' => 'La devise du remboursement ne correspond pas à celle de la commande.',
                ]);
            }

            if (trim($evidence) === '') {
                throw ValidationException::withMessages([
                    'evidence' => 'Une référence de preuve de retour ou de destruction est obligatoire.',
                ]);
            }

            if ($lineQuantities === []) {
                throw ValidationException::withMessages([
                    'allocations' => 'Au moins une ligne de commande doit être sélectionnée.',
                ]);
            }

            $normalizedQuantities = [];

            foreach ($lineQuantities as $lineId => $quantity) {
                if (! is_int($lineId) || $lineId < 1 || ! is_int($quantity) || $quantity < 1) {
                    throw ValidationException::withMessages([
                        'allocations' => 'Chaque allocation doit contenir un identifiant de ligne et une quantité positive.',
                    ]);
                }

                $normalizedQuantities[(int) $lineId] = $quantity;
            }

            ksort($normalizedQuantities);
            $existingAllocations = StripeRefundStockAllocation::query()
                ->where('stripe_financial_record_id', $record->id)
                ->orderBy('ligne_commande_id')
                ->lockForUpdate()
                ->get();

            $existingByLine = $existingAllocations->keyBy('ligne_commande_id');

            foreach ($existingByLine as $lineId => $allocation) {
                if (
                    isset($normalizedQuantities[$lineId])
                    && $normalizedQuantities[$lineId] !== (int) $allocation->quantity
                ) {
                    throw ValidationException::withMessages([
                        'allocations' => 'Une allocation déjà enregistrée ne peut pas être modifiée; un rapprochement manuel est requis.',
                    ]);
                }
            }

            $lines = LigneCommande::query()
                ->where('commande_id', $record->commande_id)
                ->whereIn('id', array_keys($normalizedQuantities))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($lines->count() !== count($normalizedQuantities)) {
                throw ValidationException::withMessages([
                    'allocations' => 'Une ou plusieurs lignes ne font pas partie de la commande remboursée.',
                ]);
            }

            $allocatedCents = (int) $existingAllocations->sum('gross_cents');
            $newQuantities = [];

            foreach ($normalizedQuantities as $lineId => $quantity) {
                if ($existingByLine->has($lineId)) {
                    continue;
                }

                /** @var LigneCommande $line */
                $line = $lines->get($lineId);
                $remainingQuantity = (int) $line->quantite - (int) $line->stock_restored_quantity;

                if ($quantity > $remainingQuantity) {
                    throw ValidationException::withMessages([
                        'allocations' => 'La quantité demandée dépasse les unités encore réservées sur une ligne.',
                    ]);
                }

                $allocatedCents += $this->unitPriceCents((string) $line->prix_unitaire) * $quantity;
                $newQuantities[$lineId] = $quantity;
            }

            if ($allocatedCents > (int) $record->amount_cents) {
                throw ValidationException::withMessages([
                    'allocations' => 'La valeur des articles alloués dépasse le montant confirmé du remboursement.',
                ]);
            }

            if ($newQuantities === []) {
                return false;
            }

            $stockCommandeService = app(StockCommandeService::class);

            foreach ($newQuantities as $lineId => $quantity) {
                /** @var LigneCommande $line */
                $line = $lines->get($lineId);
                $unitPriceCents = $this->unitPriceCents((string) $line->prix_unitaire);

                $stockCommandeService->restaurerQuantiteLigne($line, $quantity);

                StripeRefundStockAllocation::query()->create([
                    'stripe_financial_record_id' => $record->id,
                    'ligne_commande_id' => $line->id,
                    'quantity' => $quantity,
                    'gross_cents' => $unitPriceCents * $quantity,
                    'actor_id' => $actor->id,
                    'evidence' => trim($evidence),
                    'stock_restored_at' => now(),
                ]);
            }

            return true;
        });
    }

    private function unitPriceCents(string $price): int
    {
        if (! preg_match('/^\d+(?:\.\d{1,2})?$/', $price)) {
            throw new \RuntimeException('Le prix de la ligne ne peut pas être converti en centimes.');
        }

        [$euros, $cents] = array_pad(explode('.', $price, 2), 2, '');

        return ((int) $euros * 100) + (int) str_pad($cents, 2, '0');
    }
}
