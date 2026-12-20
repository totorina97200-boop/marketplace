<?php

namespace App\Services;

use App\Models\DeliveryDestination;
use App\Models\DeliveryRate;
use App\Models\Produit;
use Illuminate\Validation\ValidationException;

class DeliveryQuoteService
{
    public function __construct(
        private readonly ExchangeRateService $exchangeRateService
    ) {}

    /**
     * @param  iterable<array{produit: Produit, quantite: int, prix_unitaire?: float}>  $items
     * @return array{
     *     destination: DeliveryDestination,
     *     rate: DeliveryRate,
     *     fee: float,
     *     weight_grams: int,
     *     item_quantity: int,
     *     commune: string,
     *     zone: ?string,
     *     base_fee_eur: float,
     *     fixed_surcharge_eur: float,
     *     weight_surcharge_eur: float,
     *     quantity_surcharge_eur: float,
     *     margin_percent: float,
     *     snapshot_attributes: array<string, int|float|string|null>,
     *     minimum_days: int,
     *     maximum_days: int,
     *     provider: string,
     *     carrier_name: null,
     *     service_code: null,
     *     service_name: null,
     *     provider_quote_id: null,
     *     provider_amount: null,
     *     provider_currency: null,
     *     provider_fx_rate_to_eur: null,
     *     provider_fx_observed_at: null,
     *     delivery_date: null,
     *     fx: array{currency: string, rate_to_eur: string, observed_at: string, source: string}
     * }
     */
    public function quote(
        string $destinationCode,
        string $commune,
        string $mode,
        iterable $items,
        ?int $excludeOrderId = null,
        ?int $weightOverrideGrams = null
    ): array {
        if (! in_array($mode, ['normal', 'express'], true)) {
            throw ValidationException::withMessages([
                'delivery_mode' => 'Choisis un mode de livraison valide.',
            ]);
        }

        if ($mode === 'express' && strtoupper($destinationCode) !== 'MQ') {
            throw ValidationException::withMessages([
                'delivery_mode' => 'La livraison express 24 h est uniquement disponible en Martinique.',
            ]);
        }

        $destination = DeliveryDestination::query()
            ->where('code', strtoupper($destinationCode))
            ->where('active', true)
            ->first();

        if (! $destination) {
            throw ValidationException::withMessages([
                'destination_code' => 'Cette destination est inactive ou aucune solution de livraison fiable n’y est configurée.',
            ]);
        }

        $currency = strtoupper((string) config('services.stripe.currency', 'eur'));
        $fx = $this->exchangeRateService->rateToEur($currency);
        $fxRateToEur = (float) $fx['rate_to_eur'];

        if ($fxRateToEur <= 0 || ! is_finite($fxRateToEur)) {
            throw new \RuntimeException('Le taux de change configuré est invalide.');
        }

        $products = collect($items);
        if ($products->isEmpty()) {
            throw ValidationException::withMessages([
                'livraison' => 'Aucun produit ne permet de calculer les frais de livraison.',
            ]);
        }

        $weightGrams = 0;
        $quantity = 0;
        $preparationHours = 0;
        $subtotal = 0.0;

        foreach ($products as $item) {
            $product = $item['produit'];
            $itemQuantity = filter_var($item['quantite'], FILTER_VALIDATE_INT);
            $rawWeight = $product->weight_grams;

            if (
                $itemQuantity === false ||
                $itemQuantity < 1 ||
                ! is_numeric($rawWeight) ||
                ! is_finite((float) $rawWeight) ||
                (float) $rawWeight < 1 ||
                floor((float) $rawWeight) !== (float) $rawWeight
            ) {
                throw ValidationException::withMessages([
                    'livraison' => 'Le poids de chaque produit doit être renseigné en grammes avant de calculer les frais de livraison.',
                ]);
            }

            if ($mode === 'express') {
                if (! $product->express_enabled) {
                    throw ValidationException::withMessages([
                        'delivery_mode' => 'Au moins un produit du panier n’est pas compatible avec la livraison express.',
                    ]);
                }

                $hours = match ($product->preparation_delay) {
                    'immediate' => 0,
                    'under_2h' => 2,
                    'few_hours' => 4,
                    '24h' => 24,
                    'custom' => $product->preparation_hours,
                    default => null,
                };

                if ($hours === null || $hours > 24) {
                    throw ValidationException::withMessages([
                        'delivery_mode' => 'Le délai de préparation express d’un produit doit être renseigné et ne peut pas dépasser 24 heures.',
                    ]);
                }

                $preparationHours = max($preparationHours, $hours);
            }

            $weightGrams += (int) $rawWeight * $itemQuantity;
            $quantity += $itemQuantity;
            $subtotal += (float) ($item['prix_unitaire'] ?? $product->prix) * $itemQuantity;
        }

        if ($weightOverrideGrams !== null) {
            if ($weightOverrideGrams < 1) {
                throw ValidationException::withMessages([
                    'livraison' => 'Le poids réel des colis doit être supérieur à zéro.',
                ]);
            }

            $weightGrams = $weightOverrideGrams;
        }

        $communeKey = mb_strtolower(trim($commune));
        $now = now(config('services.delivery.timezone', 'America/Martinique'));
        $deliveryDayStartUtc = $now->copy()->startOfDay()->utc();
        $deliveryDayEndUtc = $deliveryDayStartUtc->copy()->addDay();
        $weekday = $now->dayOfWeekIso;
        $rates = DeliveryRate::query()
            ->with('supplements')
            ->where('destination_id', $destination->id)
            ->where('origin_code', config('services.delivery.origin_code', 'MQ'))
            ->where('mode', $mode)
            ->where('active', true)
            ->where('min_weight_grams', '<=', $weightGrams)
            ->where('max_weight_grams', '>=', $weightGrams)
            ->where('min_quantity', '<=', $quantity)
            ->where('max_quantity', '>=', $quantity)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->filter(fn (DeliveryRate $rate) => $this->matchesCommune($rate, $communeKey))
            ->sort(function (DeliveryRate $left, DeliveryRate $right) use ($communeKey): int {
                $specificity = $this->specificity($right, $communeKey)
                    <=> $this->specificity($left, $communeKey);

                return $specificity !== 0 ? $specificity : $left->id <=> $right->id;
            });

        $freeThreshold = $mode === 'normal'
            ? (float) $destination->normal_free_threshold_eur
            : ($destination->express_free_threshold_eur === null
                ? null
                : (float) $destination->express_free_threshold_eur);

        if (
            $freeThreshold !== null &&
            ($freeThreshold < 0 || ! is_finite($freeThreshold))
        ) {
            throw new \RuntimeException('Le seuil de livraison gratuite configuré est invalide.');
        }

        $freeDelivery = $freeThreshold !== null
            && ($subtotal * $fxRateToEur) >= $freeThreshold;

        foreach ($rates as $rate) {
            $days = $rate->service_days ?? [];
            $cutoffPassed = $rate->cutoff_time
                && $now->format('H:i:s') > $rate->cutoff_time;

            if (
                $rate->daily_capacity < 1 ||
                ! $rate->cutoff_time ||
                ! in_array($weekday, $days, true) ||
                $cutoffPassed ||
                $rate->minimum_days < 1 ||
                $rate->maximum_days < $rate->minimum_days
            ) {
                continue;
            }

            if (
                $mode === 'express' &&
                ($rate->minimum_days !== 1 || $rate->maximum_days !== 1 || $preparationHours > 24)
            ) {
                continue;
            }

            $usedCapacityQuery = $rate->commandes()
                ->where('commandes.created_at', '>=', $deliveryDayStartUtc)
                ->where('commandes.created_at', '<', $deliveryDayEndUtc)
                ->whereNotIn('statut_paiement', ['expire', 'rembourse', 'annulee']);

            if ($excludeOrderId !== null) {
                $usedCapacityQuery->where('commandes.id', '!=', $excludeOrderId);
            }

            if ($usedCapacityQuery->count() >= $rate->daily_capacity) {
                continue;
            }

            $baseFeeEur = (float) $rate->base_fee;
            $fixedSurchargeEur = (float) $rate->surcharge;
            $weightSurchargeEur = (($weightGrams / 1000) * (float) $rate->fee_per_kg)
                + $this->supplementAmount($rate, 'weight', $weightGrams);
            $quantitySurchargeEur = $this->supplementAmount($rate, 'quantity', $quantity);
            $marginPercent = (float) $rate->margin_percent;
            $feeEur = (
                $baseFeeEur
                + $fixedSurchargeEur
                + $weightSurchargeEur
                + $quantitySurchargeEur
            ) * (1 + ($marginPercent / 100));
            $fee = round($feeEur / $fxRateToEur, 2);

            if ($fee <= 0) {
                continue;
            }

            return [
                'destination' => $destination,
                'rate' => $rate,
                'fee' => $freeDelivery ? 0.0 : $fee,
                'weight_grams' => $weightGrams,
                'item_quantity' => $quantity,
                'commune' => trim($commune),
                'zone' => $rate->zone_name ?: $rate->commune,
                'base_fee_eur' => round($baseFeeEur, 2),
                'fixed_surcharge_eur' => round($fixedSurchargeEur, 2),
                'weight_surcharge_eur' => round($weightSurchargeEur, 2),
                'quantity_surcharge_eur' => round($quantitySurchargeEur, 2),
                'margin_percent' => $marginPercent,
                'snapshot_attributes' => [
                    'delivery_snapshot_destination_code' => $destination->code,
                    'delivery_snapshot_destination_name' => $destination->name,
                    'delivery_snapshot_commune' => trim($commune),
                    'delivery_snapshot_zone' => $rate->zone_name ?: $rate->commune,
                    'delivery_snapshot_item_quantity' => $quantity,
                    'delivery_snapshot_weight_grams' => $weightGrams,
                    'delivery_snapshot_base_fee_eur' => round($baseFeeEur, 2),
                    'delivery_snapshot_fixed_surcharge_eur' => round($fixedSurchargeEur, 2),
                    'delivery_snapshot_weight_surcharge_eur' => round($weightSurchargeEur, 2),
                    'delivery_snapshot_quantity_surcharge_eur' => round($quantitySurchargeEur, 2),
                    'delivery_snapshot_margin_percent' => $marginPercent,
                    'delivery_snapshot_final_fee' => $freeDelivery ? 0.0 : $fee,
                    'delivery_snapshot_currency' => strtolower($currency),
                ],
                'minimum_days' => $rate->minimum_days,
                'maximum_days' => $rate->maximum_days,
                'provider' => 'manual',
                'carrier_name' => null,
                'service_code' => null,
                'service_name' => null,
                'provider_quote_id' => null,
                'provider_amount' => null,
                'provider_currency' => null,
                'provider_fx_rate_to_eur' => null,
                'provider_fx_observed_at' => null,
                'delivery_date' => null,
                'fx' => $fx,
            ];
        }

        throw ValidationException::withMessages([
            'livraison' => 'Aucun tarif actif ne couvre cette commune, ce poids, cette quantité et ce créneau. La livraison n’est pas disponible pour cette adresse.',
        ]);
    }

    private function supplementAmount(DeliveryRate $rate, string $basis, int $value): float
    {
        $matchingSupplements = $rate->supplements
            ->where('basis', $basis)
            ->where('active', true)
            ->filter(fn ($supplement) => $supplement->min_value <= $value
                && $supplement->max_value >= $value);

        if ($matchingSupplements->count() > 1) {
            throw new \RuntimeException(
                "Plusieurs suppléments actifs se recouvrent pour le tarif {$rate->id} ({$basis})."
            );
        }

        return (float) ($matchingSupplements->first()?->amount_eur ?? 0);
    }

    private function matchesCommune(DeliveryRate $rate, string $commune): bool
    {
        if ($rate->commune !== null) {
            return mb_strtolower(trim($rate->commune)) === $commune;
        }

        if ($rate->communes !== null) {
            return in_array(
                $commune,
                array_map(static fn (string $name): string => mb_strtolower(trim($name)), $rate->communes),
                true
            );
        }

        return true;
    }

    private function specificity(DeliveryRate $rate, string $commune): int
    {
        if ($rate->commune !== null && mb_strtolower(trim($rate->commune)) === $commune) {
            return 2;
        }

        return $rate->communes !== null ? 1 : 0;
    }
}
