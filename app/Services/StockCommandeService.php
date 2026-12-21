<?php

namespace App\Services;

use App\Models\Commande;
use App\Models\LigneCommande;
use App\Models\Produit;
use App\Models\ProduitVariante;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockCommandeService
{
    public function reserverStock(
        Produit $produit,
        ?ProduitVariante $variante,
        int $quantite
    ): void {
        if ($quantite < 1) {
            throw new \InvalidArgumentException('La quantité à réserver doit être positive.');
        }

        DB::transaction(function () use ($produit, $variante, $quantite): void {
            $produitVerrouille = Produit::query()
                ->whereKey($produit->id)
                ->lockForUpdate()
                ->first();

            if (
                ! $produitVerrouille
                || ! $produitVerrouille->actif
                || (int) $produitVerrouille->stock < $quantite
            ) {
                throw ValidationException::withMessages([
                    'panier' => 'Le stock est insuffisant pour le produit : '.$produit->nom,
                ]);
            }

            $varianteVerrouillee = null;

            if ($variante !== null) {
                $varianteVerrouillee = ProduitVariante::query()
                    ->whereKey($variante->id)
                    ->where('produit_id', $produitVerrouille->id)
                    ->lockForUpdate()
                    ->first();

                if (
                    ! $varianteVerrouillee
                    || ! $varianteVerrouillee->actif
                    || (int) $varianteVerrouillee->stock < $quantite
                ) {
                    throw ValidationException::withMessages([
                        'panier' => 'Le stock de la variante '.$variante->nom.' est insuffisant.',
                    ]);
                }

                $varianteModifiee = ProduitVariante::query()
                    ->whereKey($varianteVerrouillee->id)
                    ->where('produit_id', $produitVerrouille->id)
                    ->where('actif', true)
                    ->where('stock', '>=', $quantite)
                    ->decrement('stock', $quantite);

                if ($varianteModifiee !== 1) {
                    throw ValidationException::withMessages([
                        'panier' => 'Le stock de la variante '.$variante->nom.' est insuffisant.',
                    ]);
                }
            }

            $produitModifie = Produit::query()
                ->whereKey($produitVerrouille->id)
                ->where('actif', true)
                ->where('stock', '>=', $quantite)
                ->decrement('stock', $quantite);

            if ($produitModifie !== 1) {
                throw ValidationException::withMessages([
                    'panier' => 'Le stock est insuffisant pour le produit : '.$produit->nom,
                ]);
            }
        });
    }

    /**
     * Restitue le stock d'une commande expirée et non payée.
     */
    public function restituerSiExpiree(Commande $commande): bool
    {
        return DB::transaction(function () use ($commande) {
            $lockedOrder = Commande::whereKey($commande->id)
                ->lockForUpdate()
                ->firstOrFail();

            $modifications = Commande::query()
                ->whereKey($lockedOrder->id)
                ->where('statut_paiement', 'en_attente')
                ->where('stock_restitue', false)
                ->whereNotNull('payment_expires_at')
                ->where('payment_expires_at', '<=', now())
                ->update([
                    'statut_paiement' => 'expire',
                    'stock_restitue' => true,
                    'stock_restored_at' => now(),
                    'stock_restored_reason' => 'expired',
                ]);

            // Ne rien faire si la commande a déjà été traitée.
            if ($modifications === 0) {
                return false;
            }

            $lignes = LigneCommande::query()
                ->where('commande_id', $lockedOrder->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($lignes as $ligne) {
                $quantiteRestante = (int) $ligne->quantite
                    - (int) $ligne->stock_restored_quantity;

                if ($quantiteRestante > 0) {
                    $this->restaurerQuantiteLigne($ligne, $quantiteRestante);
                }
            }

            return true;
        });
    }

    public function restituerCommande(Commande $commande, string $reason): bool
    {
        $allowedReasons = ['cancelled', 'refunded'];
        if (! in_array($reason, $allowedReasons, true)) {
            throw new \InvalidArgumentException('Invalid stock restoration reason.');
        }

        return DB::transaction(function () use ($commande, $reason): bool {
            $lockedOrder = Commande::whereKey($commande->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->stock_restitue) {
                return false;
            }

            if (
                ($reason === 'cancelled' && $lockedOrder->statut_paiement !== 'en_attente')
                || $reason === 'refunded'
            ) {
                return false;
            }

            $lignes = LigneCommande::query()
                ->where('commande_id', $lockedOrder->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($lignes as $ligne) {
                $quantiteRestante = (int) $ligne->quantite
                    - (int) $ligne->stock_restored_quantity;

                if ($quantiteRestante > 0) {
                    $this->restaurerQuantiteLigne($ligne, $quantiteRestante);
                }
            }

            $lockedOrder->update([
                'stock_restitue' => true,
                'stock_restored_at' => now(),
                'stock_restored_reason' => $reason,
            ]);

            return true;
        });
    }

    public function restaurerQuantiteLigne(LigneCommande $ligne, int $quantite): void
    {
        if ($quantite < 1) {
            throw new \InvalidArgumentException('La quantité à restituer doit être positive.');
        }

        DB::transaction(function () use ($ligne, $quantite): void {
            $ligneVerrouillee = LigneCommande::query()
                ->whereKey($ligne->id)
                ->lockForUpdate()
                ->firstOrFail();
            $quantiteRestituee = (int) $ligneVerrouillee->stock_restored_quantity;

            if ($quantite > (int) $ligneVerrouillee->quantite - $quantiteRestituee) {
                throw ValidationException::withMessages([
                    'allocations' => 'La quantité remboursée dépasse les unités encore réservées.',
                ]);
            }

            $produit = Produit::query()
                ->whereKey($ligneVerrouillee->produit_id)
                ->lockForUpdate()
                ->firstOrFail();

            $variante = null;

            if ($ligneVerrouillee->produit_variante_id !== null) {
                $variante = ProduitVariante::query()
                    ->whereKey($ligneVerrouillee->produit_variante_id)
                    ->where('produit_id', $produit->id)
                    ->lockForUpdate()
                    ->first();

                if (! $variante) {
                    throw new \RuntimeException(
                        'La variante de la ligne remboursée est introuvable; le stock n’a pas été modifié.'
                    );
                }
            }

            $produit->increment('stock', $quantite);
            $variante?->increment('stock', $quantite);
            $ligneVerrouillee->stock_restored_quantity = $quantiteRestituee + $quantite;
            $ligneVerrouillee->save();
        });
    }
}
