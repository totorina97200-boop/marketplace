<?php

namespace App\Http\Controllers\Commercant;

use App\Http\Controllers\Controller;
use App\Models\Boutique;
use App\Models\Facture;
use App\Models\PaiementBoutique;
use Illuminate\Contracts\View\View;

class FactureController extends Controller
{
    public function index(): View
    {
        $boutique = Boutique::query()
            ->where('user_id', auth()->id())
            ->firstOrFail();
        $factures = Facture::query()
            ->where('boutique_id', $boutique->id)
            ->with(['commande', 'boutique'])
            ->latest('created_at')
            ->latest('id')
            ->paginate(15);
        $paiements = PaiementBoutique::query()
            ->where('boutique_id', $boutique->id)
            ->whereIn('commande_id', $factures->getCollection()->pluck('commande_id'))
            ->get()
            ->keyBy('commande_id');

        return view('commercant.factures.index', compact('factures', 'paiements'));
    }
}
