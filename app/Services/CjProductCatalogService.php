<?php

namespace App\Services;

use App\Models\Boutique;
use App\Models\Produit;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class CjProductCatalogService
{
    public function __construct(private CjdropshippingService $cjService) {}

    public function importVariant(
        string $productId,
        string $variantId,
        float|int|string $publicPrice
    ): Produit {
        $this->platformStore();

        $existing = Produit::query()->where('cj_variant_id', $variantId)->first();

        if ($existing instanceof Produit) {
            return $this->existingImportedVariant($existing, $productId);
        }

        if (! is_numeric($publicPrice) || ! is_finite((float) $publicPrice) || (float) $publicPrice <= 0) {
            throw new InvalidArgumentException('Le prix de vente public est invalide.');
        }

        $details = $this->cjService->productDetails($productId);

        if ($details['sale_status'] !== '3') {
            throw new CjApiException('product_unavailable');
        }

        $variant = $this->findVariant($details, $variantId);

        if ($variant === null || $variant['supplier_price_usd'] === null) {
            throw new CjApiException('variant_unavailable');
        }

        $publicPrice = number_format(round((float) $publicPrice, 2), 2, '.', '');

        try {
            return DB::transaction(function () use ($details, $variant, $productId, $variantId, $publicPrice): Produit {
                $existing = Produit::query()
                    ->lockForUpdate()
                    ->where('cj_variant_id', $variantId)
                    ->first();

                if ($existing instanceof Produit) {
                    return $this->existingImportedVariant($existing, $productId);
                }

                $boutique = $this->platformStore();
                $name = trim($details['name'].' '.$variant['variant_key']);
                $name = $name !== '' ? mb_substr($name, 0, 255) : 'Produit CJ '.$variant['sku'];
                $image = $variant['image'] ?? ($details['images'][0] ?? null);
                $slug = Str::slug(mb_substr($name, 0, 160)).'-cj-'.substr(hash('sha256', $variantId), 0, 16);
                $publicImages = array_values(array_unique(array_filter([
                    $image,
                    ...$details['images'],
                ])));

                $product = Produit::forceCreate([
                    'boutique_id' => $boutique->id,
                    'nom' => $name,
                    'slug' => $slug,
                    'description' => $details['description'],
                    'prix' => $publicPrice,
                    'stock' => $variant['stock'],
                    'image' => $image,
                    'sku_public' => $variant['sku'] !== '' ? $variant['sku'] : null,
                    'variante_publique' => $variant['variant_key'] !== '' ? $variant['variant_key'] : null,
                    'images_publiques' => $publicImages,
                    'specifications' => [],
                    'prix_promotionnel' => null,
                    'mis_en_avant' => false,
                    'actif' => false,
                    'origine' => Produit::ORIGINE_CJ,
                    'cj_product_id' => $productId,
                    'cj_variant_id' => $variantId,
                    'cj_variant_sku' => $variant['sku'],
                    'cj_variant_key' => $variant['variant_key'],
                    'cj_supplier_price_usd' => $variant['supplier_price_usd'],
                    'cj_supplier_price_usd_previous' => null,
                    'cj_supplier_price_synced_at' => now(),
                    'cj_supplier_price_increased' => false,
                    'cj_stock' => $variant['stock'],
                    'cj_variant_image_url' => $variant['image'],
                    'cj_images' => $details['images'],
                    'cj_inventories' => $variant['inventories'],
                    'cj_delivery_cycle' => $details['delivery_cycle'],
                    'cj_free_shipping' => $details['free_shipping'],
                    'cj_supplier_snapshot' => $this->supplierSnapshot($details, $variant),
                ]);

                $product->syncLogs()->create([
                    'operation' => 'import',
                    'status' => 'success',
                    'supplier_price_usd' => $variant['supplier_price_usd'],
                    'stock_after' => $variant['stock'],
                ]);

                return $product;
            });
        } catch (QueryException $exception) {
            $existing = Produit::query()->where('cj_variant_id', $variantId)->first();

            if ($existing instanceof Produit) {
                return $this->existingImportedVariant($existing, $productId);
            }

            throw $exception;
        }
    }

    public function synchroniseProduct(Produit $product): Produit
    {
        if (! $product->isCjCatalogManaged()) {
            throw new InvalidArgumentException('La synchronisation est réservée aux produits CJ gérés par la plateforme.');
        }

        try {
            $details = $this->cjService->productDetails($product->cj_product_id);
            $variant = $this->findVariant($details, $product->cj_variant_id);

            if ($variant === null || $variant['supplier_price_usd'] === null) {
                throw new CjApiException('variant_unavailable');
            }
        } catch (CjApiException $exception) {
            $this->recordFailedSync($product, $exception);

            throw $exception;
        }

        return DB::transaction(function () use ($product, $variant, $details): Produit {
            $lockedProduct = Produit::cjCatalogManaged()
                ->lockForUpdate()
                ->findOrFail($product->getKey());
            $previousPrice = $lockedProduct->cj_supplier_price_usd;
            $previousStock = $lockedProduct->cj_stock;
            $priceIncreased = $previousPrice !== null
                && self::inCents($variant['supplier_price_usd']) > self::inCents($previousPrice);

            $lockedProduct->forceFill([
                'cj_supplier_price_usd_previous' => $previousPrice,
                'cj_supplier_price_usd' => $variant['supplier_price_usd'],
                'cj_supplier_price_synced_at' => now(),
                'cj_supplier_price_increased' => $priceIncreased,
                'cj_variant_sku' => $variant['sku'],
                'cj_variant_key' => $variant['variant_key'],
                'cj_variant_image_url' => $variant['image'],
                'cj_stock' => $variant['stock'],
                'cj_inventories' => $variant['inventories'],
                'cj_images' => $details['images'],
                'cj_delivery_cycle' => $details['delivery_cycle'],
                'cj_free_shipping' => $details['free_shipping'],
                'cj_supplier_snapshot' => $this->supplierSnapshot($details, $variant),
            ])->save();

            $lockedProduct->syncLogs()->create([
                'operation' => 'sync',
                'status' => 'success',
                'supplier_price_usd' => $variant['supplier_price_usd'],
                'previous_supplier_price_usd' => $previousPrice,
                'stock_before' => $previousStock,
                'stock_after' => $variant['stock'],
            ]);

            return $lockedProduct;
        });
    }

    /**
     * @return list<array{name: string, price_usd: string, delivery_time: string}>
     */
    public function freightQuotesForVariant(
        string $productId,
        string $variantId,
        string $startCountryCode,
        string $endCountryCode,
        int $quantity
    ): array {
        $details = $this->cjService->productDetails($productId);
        $variant = $this->findVariant($details, $variantId);

        if (
            $variant === null ||
            ! in_array($startCountryCode, array_column($variant['inventories'], 'country_code'), true)
        ) {
            throw new InvalidArgumentException('Le produit, la variante ou le pays d’origine CJ est invalide.');
        }

        return $this->cjService->freightQuotes(
            $variantId,
            $startCountryCode,
            $endCountryCode,
            $quantity
        );
    }

    /**
     * @param  array<string, mixed>  $details
     * @return array{
     *     id: string,
     *     sku: string,
     *     name: string,
     *     variant_key: string,
     *     supplier_price_usd: ?string,
     *     image: ?string,
     *     stock: int,
     *     inventories: list<array{country_code: string, stock: int, verified: ?int}>
     * }|null
     */
    private function findVariant(array $details, string $variantId): ?array
    {
        foreach ($details['variants'] as $variant) {
            if ($variant['id'] === $variantId) {
                return $variant;
            }
        }

        return null;
    }

    private function existingImportedVariant(Produit $product, string $productId): Produit
    {
        if (! $product->isCjCatalogManaged() || $product->cj_product_id !== $productId) {
            throw new DomainException('Cette variante CJ est déjà associée à une autre fiche.');
        }

        return $product;
    }

    private function platformStore(): Boutique
    {
        $boutique = Boutique::officialCj()->first();

        if (! $boutique instanceof Boutique) {
            throw new CjApiException('official_store_unverified');
        }

        return $boutique;
    }

    private function recordFailedSync(Produit $product, CjApiException $exception): void
    {
        $product->syncLogs()->create([
            'operation' => 'sync',
            'status' => 'failed',
            'reason' => $exception->reason,
            'http_status' => $exception->httpStatus,
            'api_code' => $exception->apiCode,
            'supplier_price_usd' => $product->cj_supplier_price_usd,
            'previous_supplier_price_usd' => $product->cj_supplier_price_usd_previous,
            'stock_before' => $product->cj_stock,
            'stock_after' => $product->cj_stock,
        ]);
    }

    /**
     * @param  array<string, mixed>  $details
     * @param  array<string, mixed>  $variant
     * @return array<string, mixed>
     */
    private function supplierSnapshot(array $details, array $variant): array
    {
        return [
            'product' => [
                'id' => $details['id'],
                'sku' => $details['sku'],
                'name' => $details['name'],
                'description' => $details['description'],
                'sale_status' => $details['sale_status'],
                'images' => $details['images'],
                'delivery_cycle' => $details['delivery_cycle'],
                'free_shipping' => $details['free_shipping'],
                'exclude_countries' => $details['exclude_countries'],
            ],
            'variant' => [
                'id' => $variant['id'],
                'sku' => $variant['sku'],
                'name' => $variant['name'],
                'variant_key' => $variant['variant_key'],
                'supplier_price_usd' => $variant['supplier_price_usd'],
                'image' => $variant['image'],
                'stock' => $variant['stock'],
                'inventories' => $variant['inventories'],
            ],
            'synced_at' => now()->toIso8601String(),
        ];
    }

    private static function inCents(float|int|string $amount): int
    {
        return (int) round((float) $amount * 100);
    }
}
