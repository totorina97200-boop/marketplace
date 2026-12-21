<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Boutique;
use App\Models\Commande;
use App\Models\CommandeDocument;
use App\Models\FacturationSetting;
use App\Models\PaiementBoutique;
use App\Models\StripeBalanceTransaction;
use App\Models\StripeFinancialRecord;
use App\Services\StripeBalanceTransactionService;
use App\Services\StripeRefundStockAllocationService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FacturationExpeditionController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'order_number' => ['nullable', 'string', 'max:80'],
            'customer' => ['nullable', 'string', 'max:255'],
            'boutique_id' => ['nullable', 'integer', Rule::exists('boutiques', 'id')],
            'provider' => ['nullable', 'string', 'max:80'],
            'payment_status' => [
                'nullable',
                Rule::in([
                    'en_attente',
                    'paye',
                    'expire',
                    'remboursement_en_cours',
                    'remboursement_echoue',
                    'rembourse',
                ]),
            ],
            'shipment_status' => ['nullable', 'string', 'max:32'],
        ]);

        $commandes = Commande::query()
            ->with([
                'utilisateur',
                'lignes.boutique',
                'lignes.produit',
                'adresseLivraison',
                'paiementsBoutiques.boutique',
                'paiementsBoutiques.boutique.stripePayoutClassifier',
                'paiementsBoutiques.financialAllocations.financialRecord',
                'paiementsBoutiques.stripeBalanceTransactions',
                'stripeFinancialRecords.allocations.paiementBoutique.boutique',
                'stripeFinancialRecords.stockAllocations',
                'stripeFinancialRecords.stockAllocations.ligneCommande',
                'stripeFinancialRecords.stockAllocations.actor',
                'stripeBalanceTransactions',
                'factures.boutique',
                'documents.boutique',
                'deliveryPackages.boutique',
                'deliveryPackages.lignes.ligneCommande.produit',
            ])
            ->when(
                $filters['date_from'] ?? null,
                fn ($query, string $date) => $query->whereDate('created_at', '>=', $date)
            )
            ->when(
                $filters['date_to'] ?? null,
                fn ($query, string $date) => $query->whereDate('created_at', '<=', $date)
            )
            ->when(
                $filters['order_number'] ?? null,
                fn ($query, string $number) => $query->where('numero', 'like', '%'.$number.'%')
            )
            ->when($filters['customer'] ?? null, function ($query, string $customer): void {
                $query->where(function ($query) use ($customer): void {
                    $query->where('customer_email', 'like', '%'.$customer.'%')
                        ->orWhere('customer_first_name', 'like', '%'.$customer.'%')
                        ->orWhere('customer_last_name', 'like', '%'.$customer.'%');
                });
            })
            ->when(
                $filters['boutique_id'] ?? null,
                fn ($query, int $boutiqueId) => $query->whereHas(
                    'lignes',
                    fn ($lines) => $lines->where('boutique_id', $boutiqueId)
                )
            )
            ->when($filters['provider'] ?? null, function ($query, string $provider): void {
                $query->where(function ($query) use ($provider): void {
                    $query->where('delivery_provider', $provider)
                        ->orWhereHas(
                            'documents',
                            fn ($documents) => $documents->where('provider', $provider)
                        )
                        ->orWhereHas(
                            'deliveryPackages',
                            fn ($packages) => $packages->where('carrier_name', $provider)
                        );
                });
            })
            ->when(
                $filters['payment_status'] ?? null,
                fn ($query, string $status) => $query->where('statut_paiement', $status)
            )
            ->when(
                $filters['shipment_status'] ?? null,
                fn ($query, string $status) => $query->whereHas(
                    'deliveryPackages',
                    fn ($packages) => $packages->where('status', $status)
                )
            )
            ->latest('created_at')
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        $boutiques = Boutique::query()->orderBy('nom')->get(['id', 'nom']);
        $classificationBoutiques = Boutique::query()
            ->with([
                'stripePayoutClassifier',
                'stripePayoutClassificationEvents.actor',
            ])
            ->orderBy('nom')
            ->paginate(25, ['*'], 'classification_page')
            ->withQueryString();
        $classificationTotals = PaiementBoutique::query()
            ->join('boutiques', 'boutiques.id', '=', 'paiements_boutiques.boutique_id')
            ->whereIn('paiements_boutiques.statut_paiement', [
                'paye',
                'transfere',
                'remboursement_en_cours',
                'remboursement_echoue',
                'rembourse',
            ])
            ->selectRaw('boutiques.stripe_payout_classification as classification')
            ->selectRaw('COUNT(*) as payment_count')
            ->selectRaw('SUM(paiements_boutiques.montant_brut) as gross_amount')
            ->selectRaw('SUM(paiements_boutiques.commission_plateforme) as commission_amount')
            ->selectRaw('SUM(paiements_boutiques.montant_net) as initial_seller_net')
            ->selectRaw('SUM(COALESCE(paiements_boutiques.stripe_transfer_amount_cents, 0)) as transfer_cents')
            ->selectRaw('SUM(COALESCE(paiements_boutiques.stripe_transfer_reversed_cents, 0)) as reversed_cents')
            ->groupBy('boutiques.stripe_payout_classification')
            ->orderBy('boutiques.stripe_payout_classification')
            ->get();
        $balanceTransactionCount = StripeBalanceTransaction::query()->count();
        $balanceTransactionSuspenseCount = StripeBalanceTransaction::query()
            ->whereNotIn('sync_status', ['synced', 'not_applicable'])
            ->count();
        $confirmedStripeFeeCents = (int) StripeBalanceTransaction::query()
            ->where('sync_status', 'synced')
            ->sum('fee_cents');
        $settings = FacturationSetting::current();

        return view('admin.facturation-expeditions.index', compact(
            'commandes',
            'boutiques',
            'classificationBoutiques',
            'classificationTotals',
            'balanceTransactionCount',
            'balanceTransactionSuspenseCount',
            'confirmedStripeFeeCents',
            'filters',
            'settings'
        ));
    }

    public function allocateRefundStock(
        Request $request,
        StripeFinancialRecord $record,
        StripeRefundStockAllocationService $allocationService
    ): RedirectResponse {
        $data = $request->validate([
            'allocations' => ['required', 'array', 'min:1'],
            'allocations.*.ligne_commande_id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('ligne_commandes', 'id'),
            ],
            'allocations.*.quantity' => ['required', 'integer', 'min:0'],
            'evidence' => ['required', 'string', 'max:2000'],
        ]);

        $lineQuantities = collect($data['allocations'])
            ->filter(fn (array $allocation): bool => (int) $allocation['quantity'] > 0)
            ->mapWithKeys(fn (array $allocation): array => [
                (int) $allocation['ligne_commande_id'] => (int) $allocation['quantity'],
            ])
            ->all();

        $allocationService->allocate(
            $record,
            $request->user(),
            $lineQuantities,
            $data['evidence']
        );

        return redirect()
            ->route('admin.facturation-expeditions.index')
            ->with('success', 'L’allocation du stock remboursé a été rapprochée.');
    }

    public function updateBoutiquePayoutClassification(
        Request $request,
        Boutique $boutique
    ): RedirectResponse {
        $actor = $request->user();
        abort_unless($actor && $actor->role === 'admin', 403);

        $data = $request->validate([
            'classification' => [
                'required',
                Rule::in(['unverified', 'official', 'independent']),
            ],
            'evidence' => ['required', 'string', 'min:8', 'max:2000'],
        ]);
        $classifiedAt = now();
        $classificationLock = Cache::lock('stripe-payout-classification-boutique-'.$boutique->id, 300);

        if (! $classificationLock->get()) {
            return back()->with(
                'error',
                'Une opération de versement est en cours pour cette boutique. Réessaie après sa fin.'
            );
        }

        $previousClassification = null;

        try {
            DB::transaction(function () use (
                $boutique,
                $data,
                $actor,
                $classifiedAt,
                &$previousClassification
            ): void {
                $lockedBoutique = Boutique::query()
                    ->lockForUpdate()
                    ->findOrFail($boutique->id);
                $previousClassification = $lockedBoutique->stripe_payout_classification;
                $lockedBoutique->forceFill([
                    'stripe_payout_classification' => $data['classification'],
                    'stripe_payout_classification_evidence' => $data['evidence'],
                    'stripe_payout_classified_by' => $actor->id,
                    'stripe_payout_classified_at' => $classifiedAt,
                ])->save();

                $lockedBoutique->stripePayoutClassificationEvents()->create([
                    'classification' => $data['classification'],
                    'evidence' => $data['evidence'],
                    'actor_id' => $actor->id,
                    'actor_label' => $actor->name,
                    'created_at' => $classifiedAt,
                ]);
            });
        } finally {
            $classificationLock->release();
        }

        Log::notice('Classification de versement Connect modifiée.', [
            'boutique_id' => $boutique->id,
            'previous_classification' => $previousClassification,
            'classification' => $data['classification'],
            'user_id' => $actor->id,
        ]);

        return back()->with(
            'success',
            'La classification de versement de la boutique a été enregistrée.'
        );
    }

    public function retryBalanceTransactionReconciliation(
        Request $request,
        Commande $commande,
        StripeBalanceTransactionService $balanceTransactionService
    ): RedirectResponse {
        abort_unless($request->user()?->role === 'admin', 403);

        $attempted = $balanceTransactionService->retryOutstanding($commande);

        Log::notice('Rapprochement manuel des Balance Transactions Stripe demandé.', [
            'commande_id' => $commande->id,
            'operations_tentees' => $attempted,
            'user_id' => $request->user()->id,
        ]);

        return back()->with(
            'success',
            $attempted > 0
                ? $attempted.' opération(s) Stripe relancée(s); consulte le statut et les alertes ci-dessous.'
                : 'Aucune opération Stripe en suspense ne nécessite une relance.'
        );
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'commercial_name' => ['nullable', 'string', 'max:150'],
            'legal_name' => ['nullable', 'string', 'max:180'],
            'professional_address' => ['nullable', 'string', 'max:2000'],
            'legal_identifier' => ['nullable', 'string', 'max:120'],
            'vat_number' => ['nullable', 'string', 'max:80'],
            'tax_regime' => ['nullable', 'string', 'max:120'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:50'],
            'legal_notices' => ['nullable', 'string', 'max:5000'],
            'platform_fee_percent' => ['required', 'numeric', 'min:0', 'max:100'],
        ]);

        FacturationSetting::current()->update($data);
        Log::info('Configuration de facturation modifiée.', [
            'user_id' => $request->user()->id,
        ]);

        return back()->with('success', 'La configuration de facturation a été enregistrée.');
    }

    public function storeDocument(Request $request, Commande $commande): RedirectResponse
    {
        $data = $request->validate([
            'document_type' => [
                'required',
                Rule::in([
                    'commercial_invoice',
                    'proforma',
                    'customs_declaration',
                    'shipping_label',
                    'transport_document',
                    'supporting_document',
                    'delivery_proof',
                ]),
            ],
            'document' => [
                'required',
                'file',
                'mimes:pdf,png,jpg,jpeg',
                'extensions:pdf,png,jpg,jpeg',
                'max:20480',
            ],
            'document_date' => ['nullable', 'date'],
            'boutique_id' => ['nullable', 'integer', Rule::exists('boutiques', 'id')],
            'package_id' => ['nullable', 'integer'],
            'provider' => ['nullable', 'string', 'max:80'],
        ]);

        if ($data['document_type'] === 'delivery_proof' && empty($data['package_id'])) {
            throw ValidationException::withMessages([
                'package_id' => 'Sélectionne le colis concerné par la preuve de livraison.',
            ]);
        }

        $package = isset($data['package_id'])
            ? $commande->deliveryPackages()->whereKey($data['package_id'])->firstOrFail()
            : null;

        if (
            isset($data['boutique_id']) &&
            ! $commande->lignes()->where('boutique_id', $data['boutique_id'])->exists()
        ) {
            abort(404);
        }

        if (
            $package &&
            isset($data['boutique_id']) &&
            (int) $data['boutique_id'] !== (int) $package->boutique_id
        ) {
            abort(404);
        }

        $file = $request->file('document');
        $path = $file->store('shipping-documents/'.$commande->id, 'private');
        $document = CommandeDocument::create([
            'commande_id' => $commande->id,
            'package_id' => $package?->id,
            'boutique_id' => $data['boutique_id'] ?? $package?->boutique_id,
            'uploaded_by' => $request->user()->id,
            'document_type' => $data['document_type'],
            'source' => 'manual',
            'provider' => $data['provider'] ?? null,
            'storage_path' => $path,
            'original_file_name' => basename($file->getClientOriginalName()),
            'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
            'document_date' => $data['document_date'] ?? null,
        ]);

        Log::info('Document de commande ajouté manuellement.', [
            'document_id' => $document->id,
            'commande_id' => $commande->id,
            'boutique_id' => $document->boutique_id,
            'document_type' => $document->document_type,
            'user_id' => $request->user()->id,
        ]);

        return back()->with('success', 'Le document privé a été ajouté à la commande.');
    }

    public function downloadDocument(CommandeDocument $document): StreamedResponse
    {
        abort_unless(Storage::disk('private')->exists($document->storage_path), 404);

        Log::info('Document d’expédition privé téléchargé.', [
            'document_id' => $document->id,
            'commande_id' => $document->commande_id,
            'boutique_id' => $document->boutique_id,
            'user_id' => auth()->id(),
            'actor_role' => auth()->user()->role,
        ]);

        return Storage::disk('private')->download(
            $document->storage_path,
            $document->original_file_name,
            [
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]
        );
    }
}
