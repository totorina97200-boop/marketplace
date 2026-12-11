<?php

namespace App\Services;

use App\Models\Boutique;
use App\Models\Commande;
use App\Models\Facture;
use App\Models\LigneCommande;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class FactureService
{
    public function issueForPaidOrder(int $commandeId, ?int $boutiqueId = null): void
    {
        $factureIds = DB::transaction(function () use ($commandeId, $boutiqueId): array {
            $commandeVerrouillee = Commande::query()
                ->with([
                    'lignes.produit',
                    'lignes.boutique',
                    'adresseLivraison',
                ])
                ->lockForUpdate()
                ->findOrFail($commandeId);

            if (
                $commandeVerrouillee->statut_paiement !== 'paye' ||
                ! $commandeVerrouillee->paid_at
            ) {
                return [];
            }

            $lignesParBoutique = $commandeVerrouillee->lignes->groupBy('boutique_id');
            $sousTotauxCentimes = $lignesParBoutique->map(
                fn (Collection $lignes): int => $lignes->sum(
                    fn ($ligne): int => (int) round((float) $ligne->prix_unitaire * 100)
                        * (int) $ligne->quantite
                )
            );
            $sousTotalCommande = $sousTotauxCentimes->sum();
            $fraisLivraisonCentimes = (int) round(
                (float) $commandeVerrouillee->delivery_fee * 100
            );
            $boutiqueFinale = $lignesParBoutique->keys()->last();
            $fraisLivraisonAttribues = 0;
            $fraisLivraisonParBoutique = [];
            $ids = [];

            foreach ($sousTotauxCentimes as $id => $sousTotalCentimesBoutique) {
                $partLivraisonCentimes = (int) $id === (int) $boutiqueFinale
                    ? $fraisLivraisonCentimes - $fraisLivraisonAttribues
                    : (
                        $sousTotalCommande > 0
                            ? intdiv(
                                $fraisLivraisonCentimes * $sousTotalCentimesBoutique,
                                $sousTotalCommande
                            )
                            : 0
                    );
                $fraisLivraisonParBoutique[$id] = $partLivraisonCentimes;
                $fraisLivraisonAttribues += $partLivraisonCentimes;
            }

            if ($boutiqueId !== null) {
                $lignesParBoutique = $lignesParBoutique->filter(
                    fn (Collection $lignes, int|string $id): bool => (int) $id === $boutiqueId
                );
            }

            foreach ($lignesParBoutique as $boutiqueId => $lignes) {
                $boutique = $lignes->first()->boutique;

                if (! $boutique) {
                    throw new \RuntimeException(
                        'La boutique vendeuse de la ligne de commande est introuvable.'
                    );
                }

                $facture = Facture::query()
                    ->where('commande_id', $commandeVerrouillee->id)
                    ->where('boutique_id', $boutiqueId)
                    ->lockForUpdate()
                    ->first();

                if ($facture?->status === 'issued') {
                    continue;
                }

                if (! $this->legalProfileIsComplete($boutique)) {
                    $facture ??= new Facture([
                        'commande_id' => $commandeVerrouillee->id,
                        'boutique_id' => $boutiqueId,
                    ]);
                    $facture->fill([
                        'status' => 'pending_legal_information',
                        'currency' => strtolower($commandeVerrouillee->currency ?: 'eur'),
                        'paid_at' => $commandeVerrouillee->paid_at,
                    ])->save();

                    continue;
                }

                $sousTotalCentimesBoutique = (int) $sousTotauxCentimes->get($boutiqueId, 0);
                $partLivraisonCentimes = $fraisLivraisonParBoutique[$boutiqueId];

                $facture ??= new Facture([
                    'commande_id' => $commandeVerrouillee->id,
                    'boutique_id' => $boutiqueId,
                ]);

                if (! $facture->numero) {
                    [$numero, $annee] = $this->nextInvoiceNumber($boutique);
                    $facture->numero = $numero;
                    $facture->sequence_year = $annee;
                }

                if (! $facture->seller_snapshot) {
                    $facture->seller_snapshot = $this->sellerSnapshot($boutique);
                    $facture->customer_snapshot = $this->customerSnapshot($commandeVerrouillee);
                    $facture->line_items = $this->lineItemsSnapshot($lignes);
                    $facture->items_subtotal = $sousTotalCentimesBoutique / 100;
                    $facture->delivery_fee = $partLivraisonCentimes / 100;
                    $facture->total = (
                        $sousTotalCentimesBoutique + $partLivraisonCentimes
                    ) / 100;
                    $facture->currency = strtolower($commandeVerrouillee->currency ?: 'eur');
                    $facture->paid_at = $commandeVerrouillee->paid_at;
                }

                $facture->status = 'generating';
                $facture->save();
                $ids[] = $facture->id;
            }

            return $ids;
        });

        foreach ($factureIds as $factureId) {
            $this->generatePdf(
                Facture::query()->with('commande')->findOrFail($factureId)
            );
        }
    }

    public function issuePendingForBoutique(Boutique $boutique): void
    {
        Commande::query()
            ->where('statut_paiement', 'paye')
            ->whereHas('lignes', fn ($query) => $query->where('boutique_id', $boutique->id))
            ->whereHas('factures', fn ($query) => $query
                ->where('boutique_id', $boutique->id)
                ->where('status', 'pending_legal_information'))
            ->orderBy('id')
            ->pluck('id')
            ->each(function (int $commandeId) use ($boutique): void {
                $this->issueForPaidOrder($commandeId, $boutique->id);
            });
    }

    private function legalProfileIsComplete(Boutique $boutique): bool
    {
        return filled($boutique->legal_name)
            && filled($boutique->address_line_1)
            && filled($boutique->address_postal_code)
            && filled($boutique->address_city)
            && filled($boutique->address_country);
    }

    /**
     * @return array{0: string, 1: int}
     */
    private function nextInvoiceNumber(Boutique $boutique): array
    {
        $year = (int) now()->format('Y');
        $now = now();

        DB::table('facture_counters')->insertOrIgnore([
            'boutique_id' => $boutique->id,
            'year' => $year,
            'last_number' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $counter = DB::table('facture_counters')
            ->where('boutique_id', $boutique->id)
            ->where('year', $year)
            ->lockForUpdate()
            ->first();

        $nextNumber = (int) $counter->last_number + 1;

        DB::table('facture_counters')
            ->where('id', $counter->id)
            ->update([
                'last_number' => $nextNumber,
                'updated_at' => $now,
            ]);

        return [
            sprintf('FAC-%d-B%d-%06d', $year, $boutique->id, $nextNumber),
            $year,
        ];
    }

    /**
     * @return array<string, string|null>
     */
    private function sellerSnapshot(Boutique $boutique): array
    {
        return [
            'commercial_name' => $boutique->nom,
            'legal_name' => $boutique->legal_name,
            'legal_identifier' => $boutique->legal_identifier,
            'vat_number' => $boutique->vat_number,
            'tax_regime' => $boutique->tax_regime,
            'email' => $boutique->email,
            'telephone' => $boutique->telephone,
            'address_line_1' => $boutique->address_line_1,
            'address_line_2' => $boutique->address_line_2,
            'postal_code' => $boutique->address_postal_code,
            'city' => $boutique->address_city,
            'country' => $boutique->address_country,
            'legal_notices' => $boutique->legal_notices,
        ];
    }

    /**
     * @return array<string, string|null>
     */
    private function customerSnapshot(Commande $commande): array
    {
        $address = $commande->adresseLivraison;

        return [
            'name' => trim(
                ($commande->customer_first_name ?: '').' '
                .($commande->customer_last_name ?: '')
            ) ?: null,
            'email' => $commande->customer_email,
            'address' => $address?->adresse,
            'address_line_2' => $address?->complement_adresse,
            'postal_code' => $address?->code_postal,
            'city' => $address?->ville,
            'country' => $address?->pays,
        ];
    }

    /**
     * @param  Collection<int, LigneCommande>  $lignes
     * @return array<int, array{name: string, quantity: int, unit_price: string, total: string}>
     */
    private function lineItemsSnapshot(Collection $lignes): array
    {
        return $lignes
            ->map(function ($ligne): array {
                $unitPriceCents = (int) round((float) $ligne->prix_unitaire * 100);
                $lineTotalCents = $unitPriceCents * (int) $ligne->quantite;

                return [
                    'name' => $ligne->produit?->nom ?? 'Produit #'.$ligne->produit_id,
                    'quantity' => (int) $ligne->quantite,
                    'unit_price' => number_format($unitPriceCents / 100, 2, '.', ''),
                    'total' => number_format($lineTotalCents / 100, 2, '.', ''),
                ];
            })
            ->values()
            ->all();
    }

    private function generatePdf(Facture $facture): void
    {
        $pdf = Pdf::loadView('factures.pdf', ['facture' => $facture])
            ->setPaper('a4')
            ->setOptions([
                'isRemoteEnabled' => false,
                'isPhpEnabled' => false,
            ]);
        $storagePath = 'invoices/'.$facture->numero.'.pdf';

        Storage::disk('private')->put($storagePath, $pdf->output());

        $facture->update([
            'status' => 'issued',
            'storage_path' => $storagePath,
            'issued_at' => now(),
        ]);
    }
}
