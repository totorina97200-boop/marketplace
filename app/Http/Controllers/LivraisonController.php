<?php

namespace App\Http\Controllers;

use App\Models\Commande;
use App\Models\CommandeDocument;
use App\Models\DeliveryEvent;
use App\Services\TransfertStripeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class LivraisonController extends Controller
{
    public function confirmerAdmin(
        Commande $commande,
        TransfertStripeService $transfertService
    ): RedirectResponse {
        $user = auth()->user();

        abort_unless(
            $user?->role === 'admin',
            403
        );

        return $this->confirmer($commande, (int) $user->id, $transfertService);
    }

    private function confirmer(
        Commande $commande,
        int $actorId,
        TransfertStripeService $transfertService
    ): RedirectResponse {
        try {
            DB::transaction(function () use ($commande, $actorId) {
                $commandeVerrouillee = Commande::whereKey($commande->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($commandeVerrouillee->statut_paiement !== 'paye') {
                    throw new \RuntimeException(
                        'Cette commande doit être payée avant de confirmer la livraison.'
                    );
                }

                $this->assertDeliveryProofs($commandeVerrouillee);

                if (! $commandeVerrouillee->livraison_confirmee) {
                    $commandeVerrouillee->update([
                        'livraison_confirmee' => true,
                        'livraison_confirmee_par' => 'admin',
                        'livraison_confirmee_le' => now(),
                        'livraison_confirmee_par_user_id' => $actorId,
                    ]);

                    DeliveryEvent::create([
                        'commande_id' => $commandeVerrouillee->id,
                        'stage' => 'delivery_confirmed',
                        'actor_id' => $actorId,
                        'actor_label' => 'Administrateur',
                        'details' => 'Confirmation après vérification des preuves privées de livraison de tous les colis.',
                        'occurred_at' => now(),
                    ]);
                }
            });

            $commande->refresh();

            if (! $commande->livraison_confirmee) {
                throw new \RuntimeException(
                    'La livraison n’a pas pu être confirmée.'
                );
            }

            if (empty($commande->stripe_payment_intent_id)) {
                throw new \RuntimeException(
                    'Identifiant du paiement Stripe introuvable.'
                );
            }

            $paiements = $commande->paiementsBoutiques()
                ->with('boutique')
                ->get();

            if ($paiements->isEmpty()) {
                throw new \RuntimeException(
                    'Aucun paiement boutique trouvé pour cette commande.'
                );
            }

            $transfertsTraites = 0;
            $transfertsEnErreur = 0;

            foreach ($paiements as $paiement) {
                $transfertDejaConfirme = ! empty($paiement->stripe_transfer_id);

                try {
                    $transfertService->transferer(
                        $paiement,
                        $commande->stripe_payment_intent_id
                    );

                    if (! $transfertDejaConfirme) {
                        $transfertsTraites++;
                    }
                } catch (Throwable $exception) {
                    $transfertsEnErreur++;
                    Log::warning('Transfert de boutique bloqué après confirmation de livraison.', [
                        'commande_id' => $commande->id,
                        'paiement_boutique_id' => $paiement->id,
                        'boutique_id' => $paiement->boutique_id,
                        'stripe_transfer_id' => $paiement->stripe_transfer_id,
                        'error' => $exception->getMessage(),
                    ]);
                }
            }

            Log::info('Traitement des transferts après confirmation de livraison.', [
                'commande_id' => $commande->id,
                'confirme_par' => $commande->livraison_confirmee_par,
                'confirme_par_user_id' => $commande->livraison_confirmee_par_user_id,
                'transferts_traites' => $transfertsTraites,
                'transferts_en_erreur' => $transfertsEnErreur,
            ]);

            if ($transfertsEnErreur > 0) {
                return back()->with(
                    'error',
                    'Livraison confirmée. Certains transferts sont bloqués et exigent une vérification administrative.'
                );
            }

            return back()->with(
                'success',
                $transfertsTraites > 0
                    ? 'Livraison confirmée. Les transferts restants ont été traités.'
                    : 'Livraison déjà confirmée. Aucun transfert restant à effectuer.'
            );

        } catch (Throwable $e) {
            Log::error('Erreur lors du traitement de la livraison.', [
                'commande_id' => $commande->id,
                'erreur' => $e->getMessage(),
            ]);

            return back()->with(
                'error',
                'Une erreur est survenue. Consulte les journaux avant de réessayer.'
            );
        }
    }

    private function assertDeliveryProofs(Commande $commande): void
    {
        $packageIds = $commande->deliveryPackages()
            ->lockForUpdate()
            ->pluck('id');

        if ($packageIds->isEmpty()) {
            throw new \RuntimeException(
                'Aucun colis n’est enregistré pour cette commande.'
            );
        }

        $deliveredPackageIds = DeliveryEvent::query()
            ->where('commande_id', $commande->id)
            ->whereIn('package_id', $packageIds)
            ->where('stage', 'delivered')
            ->whereNotNull('actor_id')
            ->whereNotNull('details')
            ->where('details', '<>', '')
            ->whereNotNull('occurred_at')
            ->distinct()
            ->pluck('package_id');
        $proofPackageIds = CommandeDocument::query()
            ->where('commande_id', $commande->id)
            ->whereIn('package_id', $packageIds)
            ->where('document_type', 'delivery_proof')
            ->get(['package_id', 'storage_path'])
            ->filter(
                fn (CommandeDocument $document): bool => is_string($document->storage_path)
                    && $document->storage_path !== ''
                    && Storage::disk('private')->exists($document->storage_path)
            )
            ->pluck('package_id')
            ->unique();

        if (
            $deliveredPackageIds->count() !== $packageIds->count()
            || $proofPackageIds->count() !== $packageIds->count()
        ) {
            throw new \RuntimeException(
                'Chaque colis doit disposer d’un événement livré audité et d’une preuve privée avant la confirmation.'
            );
        }
    }
}
