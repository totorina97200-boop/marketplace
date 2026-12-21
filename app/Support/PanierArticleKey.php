<?php

namespace App\Support;

class PanierArticleKey
{
    /**
     * Build a session-safe key while preserving numeric keys for legacy products.
     */
    public static function make(int $produitId, ?int $varianteId = null, ?string $personalisation = null): string
    {
        $base = $varianteId === null
            ? (string) $produitId
            : $produitId.':'.$varianteId;
        $personalisation = trim((string) $personalisation);

        return $personalisation === ''
            ? $base
            : $base.'::'.substr(hash('sha256', mb_strtolower($personalisation)), 0, 12);
    }

    /**
     * @return array{produit_id: int, variante_id: int|null, personnalisation_key: string|null}|null
     */
    public static function parse(string|int $key): ?array
    {
        $rawKey = (string) $key;

        if (preg_match('/^([1-9]\d*)(?::([1-9]\d*))?::([a-f0-9]{12})$/D', $rawKey, $matches) === 1) {
            return [
                'produit_id' => (int) $matches[1],
                'variante_id' => isset($matches[2]) ? (int) $matches[2] : null,
                'personnalisation_key' => $matches[3],
            ];
        }

        if (preg_match('/^([1-9]\d*)(?::([1-9]\d*))?$/D', $rawKey, $matches) !== 1) {
            return null;
        }

        return [
            'produit_id' => (int) $matches[1],
            'variante_id' => isset($matches[2]) ? (int) $matches[2] : null,
            'personnalisation_key' => $matches[3] ?? null,
        ];
    }
}
