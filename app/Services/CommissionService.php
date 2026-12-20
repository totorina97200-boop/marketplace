<?php

namespace App\Services;

use App\Models\FacturationSetting;
use App\Models\PaiementBoutique;
use Illuminate\Support\Facades\Schema;

class CommissionService
{
    /**
     * Récupérer et vérifier le taux de commission.
     */
    private function tauxCommission(): float
    {
        $tauxConfigure = Schema::hasTable('facturation_settings')
            ? FacturationSetting::query()->value('platform_fee_percent')
            : null;
        $taux = (float) ($tauxConfigure ?? config('services.stripe.platform_fee_percent', 10));

        if (! is_finite($taux) || $taux < 0 || $taux > 100) {
            throw new \InvalidArgumentException(
                'Le taux de commission doit être compris entre 0 et 100.'
            );
        }

        return $taux;
    }

    /**
     * Calcule la commission pour un montant.
     */
    public function calculer(float $montant): array
    {
        $taux = $this->tauxCommission();

        if (! is_finite($montant) || $montant < 0) {
            throw new \InvalidArgumentException(
                'Montant invalide.'
            );
        }

        $montantCentimes = (int) round($montant * 100);

        $commissionCentimes = (int) round(
            $montantCentimes * $taux / 100
        );

        return [
            'montant_brut' => $montantCentimes / 100,
            'commission_plateforme' => $commissionCentimes / 100,
            'montant_net' => (
                $montantCentimes - $commissionCentimes
            ) / 100,
        ];
    }

    /**
     * Calcule les montants de chaque boutique.
     */
    public function calculerParBoutique(iterable $lignes): array
    {
        $taux = $this->tauxCommission();

        $groupes = collect($lignes)->groupBy('boutique_id')->sortKeys();

        $montantsBruts = [];

        foreach ($groupes as $boutiqueId => $articles) {
            $montantCentimes = 0;

            foreach ($articles as $article) {
                $prix = (float) $article->prix_unitaire;
                $quantite = (int) $article->quantite;

                if (
                    ! is_finite($prix) ||
                    $prix < 0 ||
                    $quantite < 1
                ) {
                    throw new \InvalidArgumentException(
                        'Prix ou quantité invalide.'
                    );
                }

                $prixCentimes = (int) round($prix * 100);

                $montantCentimes += $prixCentimes * $quantite;
            }

            $montantsBruts[$boutiqueId] = $montantCentimes;
        }

        if (empty($montantsBruts)) {
            return [];
        }

        $totalCentimes = array_sum($montantsBruts);

        $commissionTotale = (int) round(
            $totalCentimes * $taux / 100
        );

        $resultats = [];
        $commissionAttribuee = 0;

        $dernierBoutiqueId = array_key_last($montantsBruts);

        foreach ($montantsBruts as $boutiqueId => $montantBrut) {
            if ($boutiqueId === $dernierBoutiqueId) {
                $commission = (
                    $commissionTotale - $commissionAttribuee
                );
            } else {
                $commission = (int) round(
                    $montantBrut * $taux / 100
                );

                $commissionAttribuee += $commission;
            }

            $resultats[$boutiqueId] = [
                'montant_brut' => $montantBrut / 100,
                'commission_plateforme' => $commission / 100,
                'montant_net' => (
                    $montantBrut - $commission
                ) / 100,
            ];
        }

        return $resultats;
    }

    public function enregistrerPaiementsBoutiques($commande): void
    {
        $commande->loadMissing('lignes');

        $paiements = $this->calculerParBoutique(
            $commande->lignes
        );

        foreach ($paiements as $boutiqueId => $montants) {
            $paiement = PaiementBoutique::firstOrNew([
                'commande_id' => $commande->id,
                'boutique_id' => $boutiqueId,
            ]);

            // Ne jamais modifier un paiement déjà confirmé ou transféré.
            if (
                $paiement->exists &&
                (
                    ! empty($paiement->stripe_transfer_id) ||
                    $paiement->statut_paiement !== 'en_attente'
                )
            ) {
                continue;
            }

            $paiement->fill([
                'montant_brut' => $montants['montant_brut'],
                'commission_plateforme' => $montants['commission_plateforme'],
                'montant_net' => $montants['montant_net'],
                'statut_paiement' => 'en_attente',
            ]);

            $paiement->save();
        }
    }
}
