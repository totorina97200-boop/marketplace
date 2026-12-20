<?php

namespace App\Services;

use App\Models\Commande;
use App\Models\Produit;
use App\Models\ProduitVariante;
use Illuminate\Support\Facades\DB;

class StockCommandeService
{
    /**
     * Restitue le stock d'une commande expirée et non payée.
     */
    public function restituerSiExpiree(Commande $commande): bool
    {
        return DB::transaction(function () use ($commande) {

            // Vérifier que la commande peut encore expirer.
            $modifications = Commande::whereKey($commande->id)
                ->where('statut_paiement', 'en_attente')
                ->where('stock_restitue', false)
                ->whereNotNull('payment_expires_at')
                ->where('payment_expires_at', '<=', now())
                ->update([
                    'statut_paiement' => 'expire',
                    'stock_restitue' => true,
                ]);

            // Ne rien faire si la commande a déjà été traitée.
            if ($modifications === 0) {
                return false;
            }

            // Recharger les lignes depuis la base de données.
            $commandeFraiche = Commande::with('lignes')
                ->findOrFail($commande->id);

            // Restituer le stock de chaque produit.
            foreach ($commandeFraiche->lignes as $ligne) {
                Produit::whereKey($ligne->produit_id)
                    ->increment('stock', $ligne->quantite);

                if ($ligne->produit_variante_id !== null) {
                    ProduitVariante::query()
                        ->whereKey($ligne->produit_variante_id)
                        ->where('produit_id', $ligne->produit_id)
                        ->increment('stock', $ligne->quantite);
                }
            }

            return true;
        });
    }
}
