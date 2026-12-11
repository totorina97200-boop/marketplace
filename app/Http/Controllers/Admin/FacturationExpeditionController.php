<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Boutique;
use App\Models\Commande;
use App\Models\CommandeDocument;
use App\Models\FacturationSetting;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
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
                'paiementsBoutiques',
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
        $settings = FacturationSetting::current();

        return view('admin.facturation-expeditions.index', compact(
            'commandes',
            'boutiques',
            'filters',
            'settings'
        ));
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
            'provider' => ['nullable', 'string', 'max:80'],
        ]);

        if (
            isset($data['boutique_id']) &&
            ! $commande->lignes()->where('boutique_id', $data['boutique_id'])->exists()
        ) {
            abort(404);
        }

        $file = $request->file('document');
        $path = $file->store('shipping-documents/'.$commande->id, 'private');
        $document = CommandeDocument::create([
            'commande_id' => $commande->id,
            'boutique_id' => $data['boutique_id'] ?? null,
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
