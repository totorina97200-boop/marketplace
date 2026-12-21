<?php

namespace App\Console\Commands;

use App\Models\Produit;
use App\Services\CjApiException;
use App\Services\CjProductCatalogService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('cj:sync-products')]
#[Description('Synchronise les prix fournisseurs et les stocks des produits CJ importés.')]
class SynchroniserProduitsCj extends Command
{
    public function handle(CjProductCatalogService $catalogue): int
    {
        if (! config('services.cj.enabled')) {
            $this->error('La connexion à l’API CJ est désactivée.');

            return self::FAILURE;
        }

        $synchronises = 0;
        $echecs = 0;

        Produit::cjCatalogManaged()
            ->with('boutique')
            ->orderBy('id')
            ->chunkById(50, function ($produits) use ($catalogue, &$synchronises, &$echecs): void {
                foreach ($produits as $produit) {
                    try {
                        $catalogue->synchroniseProduct($produit);
                        $synchronises++;
                    } catch (CjApiException $exception) {
                        $echecs++;
                        $this->error('Échec de synchronisation du produit '.$produit->id.' ('.$exception->reason.').');
                    }
                }
            });

        $this->info($synchronises.' produit(s) CJ synchronisé(s), '.$echecs.' échec(s).');

        return $echecs === 0 ? self::SUCCESS : self::FAILURE;
    }
}
