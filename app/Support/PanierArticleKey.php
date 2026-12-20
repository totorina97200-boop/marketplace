<?php

namespace App\Support;

class PanierArticleKey
{
    /**
     * Build a session-safe key while preserving numeric keys for legacy products.
     */
    public static function make(int $produitId, ?int $varianteId = null): string
    {
        return $varianteId === null
            ? (string) $produitId
            : $produitId.':'.$varianteId;
    }

    /**
     * @return array{produit_id: int, variante_id: int|null}|null
     */
    public static function parse(string|int $key): ?array
    {
        if (preg_match('/^([1-9]\d*)(?::([1-9]\d*))?$/D', (string) $key, $matches) !== 1) {
            return null;
        }

        return [
            'produit_id' => (int) $matches[1],
            'variante_id' => isset($matches[2]) ? (int) $matches[2] : null,
        ];
    }
}
