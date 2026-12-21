<?php

namespace App\Services;

use App\Models\CjSupplierOrderApproval;
use App\Models\CjSupplierOrderApprovalEvent;
use App\Models\Commande;
use App\Models\LigneCommande;
use App\Models\Produit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CjSupplierOrderApprovalService
{
    public function recordPaidOrder(Commande $commande): void
    {
        $commande->refresh();

        if ($commande->statut_paiement !== 'paye') {
            return;
        }

        $lines = $commande->lignes()
            ->with(['produit.boutique', 'boutique'])
            ->orderBy('id')
            ->get();

        foreach ($lines as $line) {
            $product = $line->produit;
            $store = $line->boutique;
            $isCjLine = $product?->isCjProduct()
                || $store?->type_boutique === 'cj'
                || $store?->hasOfficialCjMarker();

            if (! $isCjLine) {
                continue;
            }

            $eligible = $product instanceof Produit
                && $product->isCjCatalogManaged()
                && $line->boutique_id === $product->boutique_id
                && is_string($product->cj_product_id)
                && $product->cj_product_id !== ''
                && is_string($product->cj_variant_id)
                && $product->cj_variant_id !== '';
            $status = $eligible
                ? CjSupplierOrderApproval::STATUS_AWAITING_REVIEW
                : CjSupplierOrderApproval::STATUS_BLOCKED;
            $blockReason = $eligible ? null : 'identity_unverified';

            $approval = CjSupplierOrderApproval::query()->firstOrCreate(
                ['ligne_commande_id' => $line->id],
                [
                    'commande_id' => $commande->id,
                    'produit_id' => $product?->id,
                    'boutique_id' => $line->boutique_id,
                    'cj_product_id' => $product?->cj_product_id,
                    'cj_variant_id' => $product?->cj_variant_id,
                    'quantity' => $line->quantite,
                    'status' => $status,
                    'block_reason' => $blockReason,
                ]
            );

            if ($approval->wasRecentlyCreated) {
                CjSupplierOrderApprovalEvent::query()->create([
                    'approval_id' => $approval->id,
                    'action' => $status === CjSupplierOrderApproval::STATUS_BLOCKED
                        ? 'blocked_identity'
                        : 'payment_received',
                    'evidence' => $status === CjSupplierOrderApproval::STATUS_BLOCKED
                        ? 'Paiement reçu, mais l’identité CJ de cette ligne n’est pas vérifiée.'
                        : 'Paiement confirmé; revue administrative requise. Aucun ordre fournisseur n’a été envoyé.',
                    'actor_label' => 'Stripe',
                    'created_at' => now(),
                ]);
            }
        }
    }

    public function approveForManualOrder(
        int $approvalId,
        User $admin,
        string $evidence
    ): CjSupplierOrderApproval {
        return DB::transaction(function () use ($approvalId, $admin, $evidence): CjSupplierOrderApproval {
            $approval = CjSupplierOrderApproval::query()
                ->lockForUpdate()
                ->findOrFail($approvalId);

            if ($approval->status !== CjSupplierOrderApproval::STATUS_AWAITING_REVIEW) {
                throw ValidationException::withMessages([
                    'approval' => 'Cette ligne n’est pas en attente de revue administrative.',
                ]);
            }

            $commande = Commande::query()
                ->lockForUpdate()
                ->findOrFail($approval->commande_id);

            if (
                $commande->statut_paiement !== 'paye' ||
                $commande->stripeFinancialRecords()
                    ->whereIn('object_type', ['refund', 'dispute'])
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'approval' => 'La commande n’est plus éligible : paiement non confirmé, remboursement ou litige enregistré.',
                ]);
            }

            $line = LigneCommande::query()
                ->with(['produit.boutique'])
                ->lockForUpdate()
                ->findOrFail($approval->ligne_commande_id);
            $product = $line->produit;

            if (
                ! $product instanceof Produit ||
                ! $product->isCjCatalogManaged() ||
                $line->boutique_id !== $approval->boutique_id ||
                $product->cj_product_id !== $approval->cj_product_id ||
                $product->cj_variant_id !== $approval->cj_variant_id
            ) {
                throw ValidationException::withMessages([
                    'approval' => 'L’identité ou le mapping fournisseur a changé depuis le paiement.',
                ]);
            }

            $otherOpenDemand = CjSupplierOrderApproval::query()
                ->where('cj_variant_id', $approval->cj_variant_id)
                ->whereIn('status', [
                    CjSupplierOrderApproval::STATUS_AWAITING_REVIEW,
                    CjSupplierOrderApproval::STATUS_APPROVED_FOR_MANUAL_ORDER,
                ])
                ->where('id', '<>', $approval->id)
                ->sum('quantity');

            if (
                $product->cj_stock === null ||
                $product->cj_stock < $approval->quantity + $otherOpenDemand
            ) {
                throw ValidationException::withMessages([
                    'approval' => 'Le dernier stock CJ synchronisé ne couvre pas les quantités en revue ou déjà autorisées.',
                ]);
            }

            $approval->forceFill([
                'status' => CjSupplierOrderApproval::STATUS_APPROVED_FOR_MANUAL_ORDER,
                'reviewed_by' => $admin->getAuthIdentifier(),
                'reviewed_at' => now(),
            ])->save();

            CjSupplierOrderApprovalEvent::query()->create([
                'approval_id' => $approval->id,
                'action' => 'approved_for_manual_order',
                'evidence' => trim($evidence),
                'actor_id' => $admin->getAuthIdentifier(),
                'actor_label' => $admin->name,
                'created_at' => now(),
            ]);

            return $approval;
        });
    }
}
