<?php

namespace App\Http\Controllers;

use App\Models\Facture;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FactureController extends Controller
{
    public function index(): View
    {
        $factures = Facture::query()
            ->whereHas('commande', fn ($query) => $query->where('user_id', auth()->id()))
            ->with(['commande', 'boutique'])
            ->latest('created_at')
            ->latest('id')
            ->paginate(15);

        return view('factures.index', compact('factures'));
    }

    public function download(Facture $facture): StreamedResponse
    {
        abort_unless(auth()->user()->can('view', $facture), 404);

        return $this->downloadIssuedInvoice(
            $facture,
            auth()->id(),
            auth()->user()->role ?: 'customer'
        );
    }

    public function downloadGuest(string $token, Facture $facture): StreamedResponse
    {
        $commande = $facture->commande;
        $tokenHash = hash('sha256', $token);

        abort_unless(
            $commande &&
            $commande->user_id === null &&
            $commande->id === $facture->commande_id &&
            hash_equals((string) $commande->tracking_token_hash, $tokenHash),
            404
        );

        return $this->downloadIssuedInvoice($facture, null, 'guest');
    }

    private function downloadIssuedInvoice(
        Facture $facture,
        ?int $userId,
        string $actorRole
    ): StreamedResponse {
        abort_unless(
            $facture->status === 'issued' &&
            $facture->storage_path &&
            Storage::disk('private')->exists($facture->storage_path),
            404
        );

        Log::info('Téléchargement d’une facture privée.', [
            'facture_id' => $facture->id,
            'commande_id' => $facture->commande_id,
            'boutique_id' => $facture->boutique_id,
            'user_id' => $userId,
            'actor_role' => $actorRole,
        ]);

        return Storage::disk('private')->download(
            $facture->storage_path,
            $facture->numero.'.pdf',
            [
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]
        );
    }
}
