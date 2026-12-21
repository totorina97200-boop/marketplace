<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;

class PublicImageUrl
{
    public function resolve(?string $reference, bool $isCjProduct = false): ?string
    {
        if ($reference === null) {
            return null;
        }

        $reference = trim($reference);

        if ($reference === '' || preg_match('/[\x00-\x1F\x7F]/', $reference) === 1) {
            return null;
        }

        if (str_starts_with($reference, '//')) {
            return null;
        }

        if (filter_var($reference, FILTER_VALIDATE_URL) !== false) {
            return $this->resolveExternalUrl($reference, $isCjProduct);
        }

        if (preg_match('/^[a-z][a-z0-9+.-]*:/i', $reference) === 1) {
            return null;
        }

        $path = str_replace('\\', '/', ltrim($reference, '/'));

        if (str_starts_with($path, 'storage/')) {
            $path = substr($path, strlen('storage/'));
        }

        $segments = explode('/', $path);

        if (in_array('..', $segments, true) || in_array('.', $segments, true)) {
            return null;
        }

        $path = implode('/', array_values(array_filter($segments, fn (string $segment): bool => $segment !== '')));

        if ($path === '') {
            return null;
        }

        $disk = Storage::disk('public');

        if (config('filesystems.disks.public.driver') === 'local') {
            if (! $disk->exists($path)) {
                return null;
            }

            $encodedPath = implode('/', array_map('rawurlencode', explode('/', $path)));

            return url('/storage/'.$encodedPath);
        }

        return $disk->url($path);
    }

    private function resolveExternalUrl(string $url, bool $isCjProduct): ?string
    {
        $parts = parse_url($url);
        $host = is_array($parts) ? strtolower($parts['host'] ?? '') : '';

        if (
            ! is_array($parts) ||
            strtolower($parts['scheme'] ?? '') !== 'https' ||
            $host === '' ||
            isset($parts['user']) ||
            isset($parts['pass']) ||
            isset($parts['port']) && $parts['port'] !== 443
        ) {
            return null;
        }

        if (
            $isCjProduct &&
            ! in_array($host, array_map('strtolower', config('services.cj.image_hosts', [])), true)
        ) {
            return null;
        }

        return $url;
    }
}
