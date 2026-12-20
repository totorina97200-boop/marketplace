<?php

namespace App\Services;

use App\Models\CjApiCredential;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Throwable;

class CjdropshippingService
{
    private const API_HOST = 'developers.cjdropshipping.com';

    private const TOKEN_EXPIRY_BUFFER_MINUTES = 5;

    private const REQUEST_INTERVAL_MICROSECONDS = 1_000_000;

    public function testConnection(): void
    {
        $this->assertConfigured();

        DB::transaction(function (): void {
            $credentials = $this->lockedCredentials();
            $tokens = $this->requestTokens(
                'authentication/getAccessToken',
                ['apiKey' => config('services.cj.api_key')]
            );

            $credentials->fill($tokens);
            $credentials->save();
        });
    }

    public function accessToken(): string
    {
        $this->assertConfigured();

        return DB::transaction(function (): string {
            $credentials = $this->lockedCredentials();

            if ($this->accessTokenIsValid($credentials)) {
                return $credentials->access_token;
            }

            if ($this->refreshTokenIsValid($credentials)) {
                try {
                    $tokens = $this->requestTokens(
                        'authentication/refreshAccessToken',
                        ['refreshToken' => $credentials->refresh_token]
                    );
                } catch (CjApiException $exception) {
                    if ($exception->apiCode !== 1600003) {
                        throw $exception;
                    }

                    $tokens = $this->requestTokens(
                        'authentication/getAccessToken',
                        ['apiKey' => config('services.cj.api_key')]
                    );
                }
            } else {
                $tokens = $this->requestTokens(
                    'authentication/getAccessToken',
                    ['apiKey' => config('services.cj.api_key')]
                );
            }

            $credentials->fill($tokens);
            $credentials->save();

            return $credentials->access_token;
        });
    }

    /**
     * @return array{
     *     products: list<array{id: string, name: string, sku: string, image: ?string, supplier_price_usd: ?string, inventory: ?int}>,
     *     page: int,
     *     total_pages: int
     * }
     */
    public function searchProducts(string $keyword, int $page = 1, int $size = 20): array
    {
        $keyword = trim($keyword);

        if ($keyword === '' || mb_strlen($keyword) > 200 || $page < 1 || $page > 1000 || $size < 1 || $size > 100) {
            throw new InvalidArgumentException('Les paramètres de recherche CJ sont invalides.');
        }

        $body = $this->authenticatedRequest('GET', 'product/listV2', [
            'keyWord' => $keyword,
            'page' => $page,
            'size' => $size,
        ]);
        $data = $body['data'] ?? null;

        if (! is_array($data) || ! is_array($data['content'] ?? null)) {
            throw new CjApiException('invalid_response', apiCode: $this->apiCode($body));
        }

        $products = [];

        foreach ($data['content'] as $section) {
            if (! is_array($section) || ! is_array($section['productList'] ?? null)) {
                throw new CjApiException('invalid_response', apiCode: $this->apiCode($body));
            }

            foreach ($section['productList'] as $product) {
                if (! is_array($product) || ! is_string($product['id'] ?? null)) {
                    throw new CjApiException('invalid_response', apiCode: $this->apiCode($body));
                }

                $products[] = [
                    'id' => $product['id'],
                    'name' => $this->plainText($product['nameEn'] ?? ''),
                    'sku' => $this->plainText($product['sku'] ?? ''),
                    'image' => $this->safeImageUrl($product['bigImage'] ?? null),
                    'supplier_price_usd' => is_string($product['sellPrice'] ?? null)
                        ? $product['sellPrice']
                        : null,
                    'inventory' => is_numeric($product['warehouseInventoryNum'] ?? null)
                        ? max(0, (int) $product['warehouseInventoryNum'])
                        : null,
                ];
            }
        }

        return [
            'products' => $products,
            'page' => is_numeric($data['pageNumber'] ?? null) ? (int) $data['pageNumber'] : $page,
            'total_pages' => is_numeric($data['totalPages'] ?? null) ? (int) $data['totalPages'] : 1,
        ];
    }

    /**
     * @return array{
     *     id: string,
     *     name: string,
     *     sku: string,
     *     description: string,
     *     sale_status: string,
     *     images: list<string>,
     *     delivery_cycle: ?string,
     *     free_shipping: bool,
     *     exclude_countries: list<string>,
     *     variants: list<array{
     *         id: string,
     *         sku: string,
     *         name: string,
     *         variant_key: string,
     *         supplier_price_usd: ?string,
     *         image: ?string,
     *         stock: int,
     *         inventories: list<array{country_code: string, stock: int, verified: ?int}>
     *     }>
     * }
     */
    public function productDetails(string $productId): array
    {
        if ($productId === '' || mb_strlen($productId) > 200) {
            throw new InvalidArgumentException('L’identifiant du produit CJ est invalide.');
        }

        $body = $this->authenticatedRequest('POST', 'product/productDetail/query', [
            'id' => $productId,
        ]);
        $data = $body['data'] ?? null;

        if (
            ! is_array($data) ||
            ! is_string($data['id'] ?? null) ||
            $data['id'] !== $productId ||
            ! is_array($data['stanProducts'] ?? null) ||
            ! is_array($data['variantInventory'] ?? null)
        ) {
            throw new CjApiException('invalid_response', apiCode: $this->apiCode($body));
        }

        $inventoriesByVariant = [];

        foreach ($data['variantInventory'] as $variantInventory) {
            if (
                ! is_array($variantInventory) ||
                ! is_string($variantInventory['vid'] ?? null) ||
                ! is_array($variantInventory['inventory'] ?? null)
            ) {
                throw new CjApiException('invalid_response', apiCode: $this->apiCode($body));
            }

            $inventories = [];

            foreach ($variantInventory['inventory'] as $inventory) {
                if (
                    ! is_array($inventory) ||
                    ! is_string($inventory['countryCode'] ?? null) ||
                    (! is_numeric($inventory['totalInventory'] ?? null) &&
                        (! is_numeric($inventory['cjInventory'] ?? null) ||
                            ! is_numeric($inventory['factoryInventory'] ?? null))) ||
                    (int) ($inventory['totalInventory'] ?? (
                        (int) ($inventory['cjInventory'] ?? 0) +
                        (int) ($inventory['factoryInventory'] ?? 0)
                    )) < 0
                ) {
                    throw new CjApiException('invalid_response', apiCode: $this->apiCode($body));
                }

                $inventories[] = [
                    'country_code' => strtoupper($inventory['countryCode']),
                    'stock' => (int) ($inventory['totalInventory'] ?? (
                        (int) ($inventory['cjInventory'] ?? 0) +
                        (int) ($inventory['factoryInventory'] ?? 0)
                    )),
                    'verified' => is_numeric($inventory['verifiedWarehouse'] ?? null)
                        ? (int) $inventory['verifiedWarehouse']
                        : null,
                ];
            }

            $inventoriesByVariant[$variantInventory['vid']] = $inventories;
        }

        $variants = [];

        foreach ($data['stanProducts'] as $variant) {
            if (! is_array($variant) || ! is_string($variant['id'] ?? null)) {
                throw new CjApiException('invalid_response', apiCode: $this->apiCode($body));
            }

            $inventories = $inventoriesByVariant[$variant['id']] ?? [];
            $variants[] = [
                'id' => $variant['id'],
                'sku' => $this->plainText($variant['sku'] ?? ''),
                'name' => $this->plainText($variant['nameen'] ?? ''),
                'variant_key' => $this->plainText($variant['variantkey'] ?? ''),
                'supplier_price_usd' => $this->normalizeSupplierPrice($variant['sellprice'] ?? null),
                'image' => $this->safeImageUrl($variant['img'] ?? null),
                'stock' => array_sum(array_column($inventories, 'stock')),
                'inventories' => $inventories,
            ];
        }

        $images = [];

        foreach ([
            $data['bigimg'] ?? null,
            ...$this->imageCandidates($data['newImgList'] ?? null),
            ...$this->imageCandidates($data['img'] ?? null),
        ] as $image) {
            $safeImage = $this->safeImageUrl($image);

            if ($safeImage !== null && ! in_array($safeImage, $images, true)) {
                $images[] = $safeImage;
            }
        }

        $excludeCountries = is_array($data['excludeCountries'] ?? null)
            ? array_values(array_filter($data['excludeCountries'], 'is_string'))
            : [];
        $deliveryCycle = $data['deliveryCycle'] ?? $data['buytime'] ?? null;

        return [
            'id' => $data['id'],
            'name' => $this->plainText($data['nameen'] ?? ''),
            'sku' => $this->plainText($data['sku'] ?? ''),
            'description' => $this->plainText($data['description'] ?? ''),
            'sale_status' => (string) ($data['saleStatus'] ?? ''),
            'images' => $images,
            'delivery_cycle' => is_string($deliveryCycle) && $deliveryCycle !== ''
                ? mb_substr($deliveryCycle, 0, 50)
                : null,
            'free_shipping' => (string) ($data['addMarkStatus'] ?? '0') === '1',
            'exclude_countries' => $excludeCountries,
            'variants' => $variants,
        ];
    }

    /**
     * @return list<array{name: string, price_usd: string, delivery_time: string}>
     */
    public function freightQuotes(
        string $variantId,
        string $startCountryCode,
        string $endCountryCode,
        int $quantity
    ): array {
        if (
            $variantId === '' ||
            ! preg_match('/^[A-Z]{2}$/D', $startCountryCode) ||
            ! preg_match('/^[A-Z]{2}$/D', $endCountryCode) ||
            $quantity < 1 ||
            $quantity > 100
        ) {
            throw new InvalidArgumentException('Les paramètres de calcul logistique CJ sont invalides.');
        }

        $body = $this->authenticatedRequest('POST', 'logistic/freightCalculate', [
            'startCountryCode' => $startCountryCode,
            'endCountryCode' => $endCountryCode,
            'products' => [
                [
                    'quantity' => $quantity,
                    'vid' => $variantId,
                ],
            ],
        ]);
        $quotes = $body['data'] ?? null;

        if (! is_array($quotes)) {
            throw new CjApiException('invalid_response', apiCode: $this->apiCode($body));
        }

        $results = [];

        foreach ($quotes as $quote) {
            if (
                ! is_array($quote) ||
                ! is_numeric($quote['logisticPrice'] ?? null) ||
                (float) $quote['logisticPrice'] < 0
            ) {
                throw new CjApiException('invalid_response', apiCode: $this->apiCode($body));
            }

            $results[] = [
                'name' => $this->plainText($quote['logisticName'] ?? ''),
                'price_usd' => number_format((float) $quote['logisticPrice'], 2, '.', ''),
                'delivery_time' => $this->plainText($quote['logisticAging'] ?? ''),
            ];
        }

        return $results;
    }

    private function assertConfigured(): void
    {
        if (! config('services.cj.enabled')) {
            throw new CjApiException('disabled');
        }

        $apiKey = config('services.cj.api_key');

        if (! is_string($apiKey) || trim($apiKey) === '') {
            throw new CjApiException('missing_api_key');
        }

        $baseUrl = config('services.cj.base_url');
        $parts = is_string($baseUrl) ? parse_url($baseUrl) : false;

        if (
            ! is_array($parts) ||
            strtolower($parts['scheme'] ?? '') !== 'https' ||
            strtolower($parts['host'] ?? '') !== self::API_HOST ||
            isset($parts['port']) && $parts['port'] !== 443 ||
            isset($parts['user']) ||
            isset($parts['pass']) ||
            isset($parts['query']) ||
            isset($parts['fragment']) ||
            rtrim($parts['path'] ?? '', '/') !== '/api2.0/v1'
        ) {
            throw new CjApiException('invalid_base_url');
        }
    }

    private function lockedCredentials(): CjApiCredential
    {
        $credentials = CjApiCredential::query()->lockForUpdate()->find(1);

        if ($credentials instanceof CjApiCredential) {
            return $credentials;
        }

        return CjApiCredential::query()->create([
            'id' => 1,
        ]);
    }

    private function accessTokenIsValid(CjApiCredential $credentials): bool
    {
        return is_string($credentials->access_token) &&
            $credentials->access_token !== '' &&
            $credentials->access_token_expires_at?->isAfter(
                now()->addMinutes(self::TOKEN_EXPIRY_BUFFER_MINUTES)
            ) === true;
    }

    private function refreshTokenIsValid(CjApiCredential $credentials): bool
    {
        return is_string($credentials->refresh_token) &&
            $credentials->refresh_token !== '' &&
            $credentials->refresh_token_expires_at?->isAfter(now()) === true;
    }

    /**
     * @param  array{apiKey?: string, refreshToken?: string}  $payload
     * @return array{
     *     access_token: string,
     *     access_token_expires_at: CarbonImmutable,
     *     refresh_token: string,
     *     refresh_token_expires_at: CarbonImmutable
     * }
     */
    private function requestTokens(string $endpoint, array $payload): array
    {
        $this->throttleOutgoingRequests();

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->connectTimeout(3)
                ->timeout(10)
                ->withOptions(['allow_redirects' => false])
                ->post($this->baseUrl().'/'.$endpoint, $payload);
        } catch (ConnectionException) {
            throw new CjApiException('connection');
        }

        $body = $response->json();
        $apiCode = is_array($body) && is_numeric($body['code'] ?? null)
            ? (int) $body['code']
            : null;

        if (! $this->responseSucceeded($response, $body)) {
            throw new CjApiException(
                is_array($body) ? 'api_error' : 'invalid_response',
                $response->status(),
                $apiCode
            );
        }

        $data = $body['data'] ?? null;

        if (
            ! is_array($data) ||
            ! is_string($data['accessToken'] ?? null) ||
            ! is_string($data['refreshToken'] ?? null) ||
            ! is_string($data['accessTokenExpiryDate'] ?? null) ||
            ! is_string($data['refreshTokenExpiryDate'] ?? null) ||
            trim($data['accessToken']) === '' ||
            trim($data['refreshToken']) === '' ||
            trim($data['accessTokenExpiryDate']) === '' ||
            trim($data['refreshTokenExpiryDate']) === ''
        ) {
            throw new CjApiException('invalid_response', $response->status(), $apiCode);
        }

        try {
            $accessTokenExpiresAt = CarbonImmutable::parse($data['accessTokenExpiryDate']);
            $refreshTokenExpiresAt = CarbonImmutable::parse($data['refreshTokenExpiryDate']);
        } catch (Throwable) {
            throw new CjApiException('invalid_response', $response->status(), $apiCode);
        }

        return [
            'access_token' => $data['accessToken'],
            'access_token_expires_at' => $accessTokenExpiresAt,
            'refresh_token' => $data['refreshToken'],
            'refresh_token_expires_at' => $refreshTokenExpiresAt,
        ];
    }

    private function responseSucceeded(Response $response, mixed $body): bool
    {
        if ($response->status() !== 200 || ! is_array($body)) {
            return false;
        }

        if (! array_key_exists('code', $body) || ! is_numeric($body['code'])) {
            return false;
        }

        return in_array((int) $body['code'], [0, 200], true) &&
            (! array_key_exists('result', $body) || $body['result'] === true);
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     */
    private function authenticatedRequest(string $method, string $endpoint, array $parameters): array
    {
        $accessToken = $this->accessToken();
        $this->throttleOutgoingRequests();

        $request = Http::acceptJson()
            ->asJson()
            ->withHeaders(['CJ-Access-Token' => $accessToken])
            ->connectTimeout(3)
            ->timeout(15)
            ->withOptions(['allow_redirects' => false]);

        try {
            $response = $method === 'GET'
                ? $request->get($this->baseUrl().'/'.$endpoint, $parameters)
                : $request->post($this->baseUrl().'/'.$endpoint, $parameters);
        } catch (ConnectionException) {
            throw new CjApiException('connection');
        }

        $body = $response->json();
        $apiCode = is_array($body) ? $this->apiCode($body) : null;

        if (! $this->responseSucceeded($response, $body)) {
            throw new CjApiException(
                is_array($body) ? 'api_error' : 'invalid_response',
                $response->status(),
                $apiCode
            );
        }

        if (! is_array($body) || ! is_numeric($body['code'] ?? null)) {
            throw new CjApiException('invalid_response', $response->status(), $apiCode);
        }

        return $body;
    }

    private function throttleOutgoingRequests(): void
    {
        Cache::lock('cj-api-outbound-throttle', 3)->block(5, function (): void {
            $lastRequestAt = Cache::get('cj-api-last-request-at');

            if (is_numeric($lastRequestAt)) {
                $elapsedMicroseconds = (int) ((microtime(true) - (float) $lastRequestAt) * 1_000_000);
                $remainingMicroseconds = self::REQUEST_INTERVAL_MICROSECONDS - $elapsedMicroseconds;

                if ($remainingMicroseconds > 0) {
                    usleep($remainingMicroseconds);
                }
            }

            Cache::put('cj-api-last-request-at', microtime(true), now()->addMinute());
        });
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function apiCode(array $body): ?int
    {
        return is_numeric($body['code'] ?? null) ? (int) $body['code'] : null;
    }

    private function normalizeSupplierPrice(mixed $price): ?string
    {
        if (! is_numeric($price) || ! is_finite((float) $price) || (float) $price < 0) {
            return null;
        }

        return number_format(round((float) $price, 2), 2, '.', '');
    }

    private function plainText(mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }

        $withoutActiveContent = preg_replace(
            '~<(script|style)\b[^>]*>.*?</\1\s*>~is',
            ' ',
            $value
        );

        if (! is_string($withoutActiveContent)) {
            throw new CjApiException('invalid_response');
        }

        return trim(html_entity_decode(
            strip_tags($withoutActiveContent),
            ENT_QUOTES | ENT_HTML5,
            'UTF-8'
        ));
    }

    /**
     * @return list<string>
     */
    private function imageCandidates(mixed $images): array
    {
        if (is_array($images)) {
            return array_values(array_filter($images, 'is_string'));
        }

        if (! is_string($images) || $images === '') {
            return [];
        }

        $decoded = json_decode($images, true);

        if (is_array($decoded)) {
            return array_values(array_filter($decoded, 'is_string'));
        }

        return explode(',', $images);
    }

    private function safeImageUrl(mixed $image): ?string
    {
        if (! is_string($image) || ! filter_var($image, FILTER_VALIDATE_URL)) {
            return null;
        }

        $parts = parse_url($image);
        $host = is_array($parts) ? strtolower($parts['host'] ?? '') : '';

        if (
            ! is_array($parts) ||
            strtolower($parts['scheme'] ?? '') !== 'https' ||
            isset($parts['user']) ||
            isset($parts['pass']) ||
            isset($parts['port']) && $parts['port'] !== 443 ||
            ! in_array($host, config('services.cj.image_hosts', []), true)
        ) {
            return null;
        }

        return $image;
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('services.cj.base_url'), '/');
    }
}
