<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Commande;
use App\Models\DeliveryDestination;
use App\Models\DeliveryEvent;
use App\Models\DeliveryEventType;
use App\Models\DeliveryPackage;
use App\Models\DeliveryPackageLine;
use App\Models\DeliveryRate;
use App\Models\DeliveryRateSupplement;
use App\Models\DeliverySetting;
use App\Notifications\DeliveryMilestoneNotification;
use App\Notifications\StatutCommandeModifie;
use App\Services\DeliveryQuoteService;
use App\Services\StockCommandeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CommandeController extends Controller
{
    // Afficher toutes les commandes
    public function index()
    {
        $commandes = Commande::with([
            'utilisateur',
            'lignes',
            'adresseLivraison',
        ])->latest()->get();

        return view('admin.commandes.index', compact('commandes'));
    }

    // Afficher le détail d'une commande
    public function show(Commande $commande)
    {
        $commande->load([
            'utilisateur',
            'lignes',
            'adresseLivraison',
            'paiementsBoutiques',
            'deliveryDestination',
            'deliveryRate',
            'deliveryPackages.boutique',
            'deliveryPackages.lignes.ligneCommande.produit',
            'deliveryEvents.eventType',
        ]);

        return view('admin.commandes.show', compact('commande'));
    }

    public function livraisons()
    {
        $packages = DeliveryPackage::with([
            'commande.utilisateur',
            'commande.adresseLivraison',
            'boutique',
            'lignes.ligneCommande.produit',
            'events.eventType',
        ])->latest()->paginate(40);
        $eventTypes = DeliveryEventType::query()
            ->where('package_event', true)
            ->where('active', true)
            ->orderBy('label')
            ->get();

        return view('admin.livraisons.index', compact('packages', 'eventTypes'));
    }

    public function configurationLivraison()
    {
        $destinations = DeliveryDestination::with([
            'rates' => fn ($query) => $query->withCount('commandes')->with('supplements'),
        ])
            ->orderBy('region')
            ->orderBy('name')
            ->get()
            ->groupBy('region');
        $deliverySettings = DeliverySetting::query()
            ->where('key', 'fx_enabled')
            ->pluck('value', 'key');
        $eventTypes = DeliveryEventType::query()
            ->where('package_event', true)
            ->orderBy('label')
            ->get();

        return view('admin.livraisons.configuration', compact(
            'destinations',
            'deliverySettings',
            'eventTypes'
        ));
    }

    public function updateProviderConfiguration(Request $request)
    {
        $data = $request->validate([
            'fx_enabled' => ['required', 'boolean'],
        ]);

        DeliverySetting::updateOrCreate(
            ['key' => 'fx_enabled'],
            ['value' => $data['fx_enabled'] ? '1' : '0']
        );

        return back()->with('success', 'Configuration des taux de change enregistrée.');
    }

    public function updateDestination(Request $request, DeliveryDestination $destination)
    {
        $data = $request->validate([
            'active' => ['required', 'boolean'],
            'customs_notes' => ['nullable', 'string', 'max:5000'],
            'normal_free_threshold_eur' => ['required', 'numeric', 'min:0', 'max:100000'],
            'express_free_threshold_eur' => ['nullable', 'numeric', 'min:0', 'max:100000'],
        ]);

        $data['normal_free_threshold_eur'] = number_format(
            (float) $data['normal_free_threshold_eur'],
            2,
            '.',
            ''
        );
        $data['express_free_threshold_eur'] = isset($data['express_free_threshold_eur'])
            ? number_format((float) $data['express_free_threshold_eur'], 2, '.', '')
            : null;
        $destination->update($data);

        return back()->with('success', 'Destination et seuils de gratuité mis à jour.');
    }

    public function storeTarifLivraison(Request $request)
    {
        $data = $this->validatedTarif($request);
        $rate = DeliveryRate::create($data);

        $rate->destination()->update(['active' => true]);

        return back()->with('success', 'Tarif manuel enregistré; la zone est proposée uniquement si ce tarif est actif.');
    }

    public function updateTarifLivraison(Request $request, DeliveryRate $rate)
    {
        $data = $this->validatedTarif($request, $rate);
        $rate->update($data);
        $rate->destination()->update(['active' => true]);

        return back()->with('success', 'Tarif manuel mis à jour.');
    }

    public function destroyTarifLivraison(DeliveryRate $rate)
    {
        $deleted = DB::transaction(function () use ($rate): bool {
            $lockedRate = DeliveryRate::query()
                ->whereKey($rate->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedRate->commandes()->exists()) {
                return false;
            }

            $lockedRate->delete();

            return true;
        });

        if (! $deleted) {
            return back()->withErrors([
                'tarif' => 'Ce tarif est utilisé par une commande historique et ne peut pas être supprimé. Désactivez-le à la place.',
            ]);
        }

        return back()->with('success', 'Tarif supprimé.');
    }

    public function storeTarifSupplement(Request $request, DeliveryRate $rate)
    {
        $rate->supplements()->create($this->validatedTarifSupplement($request, $rate));

        return back()->with('success', 'Supplément de tranche ajouté.');
    }

    public function updateTarifSupplement(
        Request $request,
        DeliveryRate $rate,
        DeliveryRateSupplement $supplement
    ) {
        abort_unless($supplement->delivery_rate_id === $rate->id, 404);
        $supplement->update($this->validatedTarifSupplement($request, $rate, $supplement));

        return back()->with('success', 'Supplément de tranche mis à jour.');
    }

    public function destroyTarifSupplement(DeliveryRate $rate, DeliveryRateSupplement $supplement)
    {
        abort_unless($supplement->delivery_rate_id === $rate->id, 404);
        $supplement->delete();

        return back()->with('success', 'Supplément de tranche supprimé.');
    }

    private function validatedTarifSupplement(
        Request $request,
        DeliveryRate $rate,
        ?DeliveryRateSupplement $currentSupplement = null
    ): array {
        $data = $request->validate([
            'basis' => ['required', Rule::in(['weight', 'quantity'])],
            'min_value' => ['required', 'integer', 'min:1', 'max:1000000'],
            'max_value' => ['required', 'integer', 'gt:min_value', 'max:1000000'],
            'amount_eur' => ['required', 'numeric', 'min:0', 'max:100000'],
            'active' => ['required', 'boolean'],
        ]);
        $data['active'] = $request->boolean('active');

        if ($data['active']) {
            $overlappingSupplement = $rate->supplements()
                ->where('basis', $data['basis'])
                ->where('active', true)
                ->when(
                    $currentSupplement,
                    fn ($query) => $query->where('id', '!=', $currentSupplement->id)
                )
                ->where('min_value', '<=', $data['max_value'])
                ->where('max_value', '>=', $data['min_value'])
                ->exists();

            if ($overlappingSupplement) {
                throw ValidationException::withMessages([
                    'min_value' => 'Une autre tranche active de même type recouvre déjà ces valeurs.',
                ]);
            }
        }

        return $data;
    }

    private function validatedTarif(Request $request, ?DeliveryRate $currentRate = null): array
    {
        $data = $request->validate([
            'destination_id' => ['required', 'integer', Rule::exists('delivery_destinations', 'id')],
            'mode' => ['required', Rule::in(['normal', 'express'])],
            'label' => ['required', 'string', 'max:120'],
            'commune' => ['nullable', 'string', 'max:100'],
            'zone_name' => ['nullable', 'string', 'max:100'],
            'communes' => ['nullable', 'string', 'max:5000'],
            'min_weight_grams' => ['required', 'integer', 'min:0'],
            'max_weight_grams' => ['required', 'integer', 'gt:min_weight_grams', 'max:1000000'],
            'min_quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'max_quantity' => ['required', 'integer', 'gt:min_quantity', 'max:1000000'],
            'base_fee' => ['required', 'numeric', 'min:0.01', 'max:100000'],
            'fee_per_kg' => ['required', 'numeric', 'min:0', 'max:100000'],
            'surcharge' => ['required', 'numeric', 'min:0', 'max:100000'],
            'margin_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'minimum_days' => ['required', 'integer', 'min:1', 'max:365'],
            'maximum_days' => ['required', 'integer', 'gte:minimum_days', 'max:365'],
            'cutoff_time' => ['required', 'date_format:H:i'],
            'service_days' => ['required', 'array', 'min:1'],
            'service_days.*' => ['required', 'integer', 'between:1,7'],
            'daily_capacity' => ['required', 'integer', 'min:1', 'max:100000'],
            'active' => ['nullable', 'boolean'],
        ]);
        $data['minimum_days'] = (int) $data['minimum_days'];
        $data['maximum_days'] = (int) $data['maximum_days'];

        $destination = DeliveryDestination::findOrFail($data['destination_id']);
        if ($data['mode'] === 'express' && $destination->code !== 'MQ') {
            throw ValidationException::withMessages([
                'destination_id' => 'La livraison express 24 h ne peut être configurée qu’en Martinique.',
            ]);
        }

        if (
            $data['mode'] === 'express' &&
            ($data['minimum_days'] !== 1 || $data['maximum_days'] !== 1)
        ) {
            throw ValidationException::withMessages([
                'maximum_days' => 'Le délai de livraison express doit être de 24 h.',
            ]);
        }

        $data['origin_code'] = config('services.delivery.origin_code', 'MQ');
        $data['commune'] = filled($data['commune'] ?? null) ? trim($data['commune']) : null;
        $data['zone_name'] = filled($data['zone_name'] ?? null) ? trim($data['zone_name']) : null;
        $communes = array_values(array_unique(array_filter(array_map(
            'trim',
            preg_split('/[\r\n,;]+/', (string) ($data['communes'] ?? '')) ?: []
        ))));

        if (
            ($data['commune'] !== null && ($data['zone_name'] !== null || $communes !== [])) ||
            ($data['zone_name'] !== null && $communes === []) ||
            ($data['zone_name'] === null && $communes !== [])
        ) {
            throw ValidationException::withMessages([
                'communes' => 'Choisis une commune exacte ou un nom de zone avec sa liste de communes.',
            ]);
        }

        $data['communes'] = $communes === [] ? null : $communes;
        $data['service_days'] = array_values(array_unique(array_map('intval', $data['service_days'])));
        $data['active'] = $request->boolean('active');

        if ($data['active']) {
            $geographyKey = $this->geographyKey($data['commune'], $data['communes']);

            $overlappingRate = DeliveryRate::query()
                ->where('destination_id', $data['destination_id'])
                ->where('origin_code', $data['origin_code'])
                ->where('mode', $data['mode'])
                ->where('active', true)
                ->when($currentRate, fn ($query) => $query->where('id', '!=', $currentRate->id))
                ->get()
                ->first(function (DeliveryRate $rate) use ($data, $geographyKey): bool {
                    return $this->geographyKey($rate->commune, $rate->communes) === $geographyKey
                        && $rate->min_weight_grams <= $data['max_weight_grams']
                        && $rate->max_weight_grams >= $data['min_weight_grams']
                        && $rate->min_quantity <= $data['max_quantity']
                        && $rate->max_quantity >= $data['min_quantity'];
                });

            if ($overlappingRate) {
                throw ValidationException::withMessages([
                    'min_weight_grams' => 'Une autre grille active recouvre déjà ces plages de poids et de quantité pour cette zone.',
                ]);
            }
        }

        return $data;
    }

    /**
     * @param  array<int, string>|null  $communes
     */
    private function geographyKey(?string $commune, ?array $communes): string
    {
        if ($commune !== null) {
            return 'commune:'.mb_strtolower(trim($commune));
        }

        if ($communes === null) {
            return 'all';
        }

        $normalizedCommunes = array_map(
            static fn (string $name): string => mb_strtolower(trim($name)),
            $communes
        );
        sort($normalizedCommunes);

        return 'zone:'.json_encode($normalizedCommunes, JSON_THROW_ON_ERROR);
    }

    public function storeDeliveryEventType(Request $request)
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:120'],
        ]);
        $code = Str::slug($data['label'], '_');

        if ($code === '' || strlen($code) > 60) {
            throw ValidationException::withMessages([
                'label' => 'Le libellé doit produire un identifiant de statut valide.',
            ]);
        }

        if (DeliveryEventType::where('code', $code)->exists()) {
            throw ValidationException::withMessages([
                'label' => 'Un statut avec ce libellé existe déjà.',
            ]);
        }

        DeliveryEventType::create([
            'code' => $code,
            'label' => $data['label'],
            'active' => true,
            'package_event' => true,
        ]);

        return back()->with('success', 'Étape de colis ajoutée.');
    }

    public function updateDeliveryEventType(Request $request, DeliveryEventType $eventType)
    {
        abort_unless($eventType->package_event, 404);

        $data = $request->validate([
            'label' => ['required', 'string', 'max:120'],
            'active' => ['required', 'boolean'],
        ]);

        $eventType->update($data);

        return back()->with('success', 'Étape de colis mise à jour.');
    }

    public function recupererColis(DeliveryPackage $package)
    {
        $event = DB::transaction(function () use ($package) {
            $package = DeliveryPackage::whereKey($package->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($package->status !== 'ready_for_pickup') {
                throw ValidationException::withMessages([
                    'colis' => 'Seul un colis marqué prêt par son commerçant peut être récupéré.',
                ]);
            }

            $package->update([
                'status' => 'picked_up',
                'picked_up_at' => now(),
                'picked_up_by' => auth()->id(),
            ]);

            return DeliveryEvent::create([
                'commande_id' => $package->commande_id,
                'package_id' => $package->id,
                'stage' => 'picked_up',
                'actor_id' => auth()->id(),
                'actor_label' => 'Marketplace',
                'details' => 'Récupération physique confirmée par un administrateur.',
                'occurred_at' => now(),
            ]);
        });

        DeliveryPackage::with('commande.utilisateur')->find($package->id)
            ?->commande?->utilisateur?->notify(new DeliveryMilestoneNotification($event));

        return back()->with('success', 'Récupération du colis enregistrée.');
    }

    public function updateColis(Request $request, DeliveryPackage $package)
    {
        $data = $request->validate([
            'weight_grams' => ['required', 'integer', 'min:1', 'max:1000000'],
            'length_cm' => ['required', 'numeric', 'min:0.1', 'max:10000'],
            'width_cm' => ['required', 'numeric', 'min:0.1', 'max:10000'],
            'height_cm' => ['required', 'numeric', 'min:0.1', 'max:10000'],
            'carrier_name' => ['nullable', 'string', 'max:120'],
            'tracking_number' => ['nullable', 'string', 'max:120'],
            'tracking_url' => ['nullable', 'url', 'max:2000'],
        ]);

        $wasPacked = $package->length_cm && $package->width_cm && $package->height_cm;
        $trackingChanged = $package->tracking_number !== ($data['tracking_number'] ?? null)
            || $package->tracking_url !== ($data['tracking_url'] ?? null)
            || $package->carrier_name !== ($data['carrier_name'] ?? null);
        $package->update($data);

        $events = [];
        if (! $wasPacked) {
            $events[] = $package->commande->deliveryEvents()->create([
                'package_id' => $package->id,
                'stage' => 'packed',
                'actor_id' => auth()->id(),
                'actor_label' => 'Marketplace',
                'details' => 'Dimensions du colis réel enregistrées.',
                'occurred_at' => now(),
            ]);
        }

        if ($trackingChanged) {
            $events[] = $package->commande->deliveryEvents()->create([
                'package_id' => $package->id,
                'stage' => 'tracking_updated',
                'actor_id' => auth()->id(),
                'actor_label' => 'Marketplace',
                'details' => 'Informations de transport ou de suivi mises à jour.',
                'occurred_at' => now(),
            ]);
        }

        if ($events !== []) {
            $package->commande->utilisateur?->notify(
                new DeliveryMilestoneNotification($events[array_key_last($events)])
            );
        }

        return back()->with('success', 'Colisage et informations de suivi enregistrés.');
    }

    public function ajouterEvenementColis(Request $request, DeliveryPackage $package)
    {
        $data = $request->validate([
            'stage' => [
                'required',
                'string',
                Rule::exists('delivery_event_types', 'code')
                    ->where('active', true)
                    ->where('package_event', true),
            ],
            'details' => ['required', 'string', 'max:2000'],
        ]);

        $event = DeliveryEvent::create([
            'commande_id' => $package->commande_id,
            'package_id' => $package->id,
            'stage' => $data['stage'],
            'actor_id' => auth()->id(),
            'actor_label' => 'Marketplace',
            'details' => $data['details'],
            'occurred_at' => now(),
        ]);

        $package->commande->utilisateur?->notify(new DeliveryMilestoneNotification($event));

        return back()->with('success', 'Étape de livraison enregistrée et client notifié.');
    }

    public function diviserColis(Request $request, DeliveryPackage $package)
    {
        $data = $request->validate([
            'ligne_commande_id' => ['required', 'integer'],
            'quantity' => ['required', 'integer', 'min:1'],
        ]);

        DB::transaction(function () use ($package, $data) {
            $source = DeliveryPackage::whereKey($package->id)
                ->lockForUpdate()
                ->firstOrFail();
            $line = DeliveryPackageLine::where('package_id', $source->id)
                ->where('ligne_commande_id', $data['ligne_commande_id'])
                ->lockForUpdate()
                ->firstOrFail();
            $orderLine = $line->ligneCommande;

            if (
                ! in_array($source->status, ['waiting', 'preparing'], true) ||
                $data['quantity'] >= $line->quantity ||
                $orderLine->boutique_id !== $source->boutique_id
            ) {
                throw ValidationException::withMessages([
                    'quantity' => 'Le colis doit être en préparation ou en attente et la quantité divisée doit laisser au moins une unité dans le colis initial.',
                ]);
            }

            $line->decrement('quantity', $data['quantity']);
            $newPackage = DeliveryPackage::create([
                'commande_id' => $source->commande_id,
                'boutique_id' => $source->boutique_id,
                'status' => $source->status,
            ]);
            DeliveryPackageLine::create([
                'package_id' => $newPackage->id,
                'ligne_commande_id' => $orderLine->id,
                'quantity' => $data['quantity'],
            ]);

            $this->recalculatePackageWeight($source);
            $source->update([
                'length_cm' => null,
                'width_cm' => null,
                'height_cm' => null,
            ]);
            $this->recalculatePackageWeight($newPackage);

            DeliveryEvent::create([
                'commande_id' => $source->commande_id,
                'package_id' => $newPackage->id,
                'stage' => 'package_split',
                'actor_id' => auth()->id(),
                'actor_label' => 'Marketplace',
                'details' => 'Colis divisé lors du colisage réel.',
                'occurred_at' => now(),
            ]);
        });

        return back()->with('success', 'La ligne a été répartie dans un nouveau colis.');
    }

    public function recalculerDevisLivraison(
        Commande $commande,
        DeliveryQuoteService $deliveryQuoteService
    ) {
        $event = DB::transaction(function () use ($commande, $deliveryQuoteService) {
            $commande = Commande::whereKey($commande->id)
                ->lockForUpdate()
                ->with([
                    'deliveryDestination',
                    'adresseLivraison',
                    'lignes.produit',
                    'deliveryPackages',
                ])
                ->firstOrFail();

            if (
                $commande->statut_paiement !== 'en_attente' ||
                $commande->stripe_checkout_session_id ||
                $commande->stock_restitue ||
                $commande->delivery_provider !== 'manual'
            ) {
                throw ValidationException::withMessages([
                    'livraison' => 'Seul un devis manuel encore en attente, sans paiement lancé ni stock restitué, peut être recalculé.',
                ]);
            }

            if (
                ! $commande->deliveryDestination ||
                ! $commande->adresseLivraison ||
                $commande->deliveryPackages->isEmpty() ||
                $commande->deliveryPackages->contains(fn ($package) => ! $package->weight_grams)
            ) {
                throw ValidationException::withMessages([
                    'livraison' => 'Tous les colis doivent être pesés avant le recalcul.',
                ]);
            }

            $weightGrams = (int) $commande->deliveryPackages->sum('weight_grams');

            $quote = $deliveryQuoteService->quote(
                $commande->deliveryDestination->code,
                $commande->adresseLivraison->ville,
                $commande->delivery_mode,
                $commande->lignes->map(fn ($line) => [
                    'produit' => $line->produit,
                    'quantite' => $line->quantite,
                    'prix_unitaire' => (float) $line->prix_unitaire,
                ]),
                $commande->id,
                $weightGrams
            );
            $fee = round($quote['fee'], 2);

            $commande->update([
                ...$quote['snapshot_attributes'],
                'delivery_rate_id' => $quote['rate']->id,
                'delivery_fee' => $fee,
                'total' => round((float) $commande->items_subtotal + $fee, 2),
                'delivery_quote_status' => $quote['provider'] === 'manual'
                    ? 'confirmed_manual'
                    : 'confirmed_carrier',
                'delivery_estimate_min_days' => $quote['minimum_days'],
                'delivery_estimate_max_days' => $quote['maximum_days'],
                'delivery_quote_expires_at' => now()->addMinutes(60),
                'currency' => strtolower((string) config('services.stripe.currency', 'eur')),
                'fx_rate_to_eur' => $quote['fx']['rate_to_eur'],
                'fx_rate_at' => $quote['fx']['observed_at'],
                'fx_source' => $quote['fx']['source'],
                'delivery_provider' => $quote['provider'],
                'delivery_carrier_name' => $quote['carrier_name'],
                'delivery_service_code' => $quote['service_code'],
                'delivery_service_name' => $quote['service_name'],
                'delivery_provider_quote_id' => $quote['provider_quote_id'],
                'delivery_provider_amount' => $quote['provider_amount'],
                'delivery_provider_currency' => $quote['provider_currency'],
                'delivery_provider_fx_rate_to_eur' => $quote['provider_fx_rate_to_eur'],
                'delivery_provider_fx_at' => $quote['provider_fx_observed_at'],
                'delivery_estimate_at' => $quote['delivery_date'],
            ]);

            return DeliveryEvent::create([
                'commande_id' => $commande->id,
                'stage' => 'delivery_quote_recalculated',
                'actor_id' => auth()->id(),
                'actor_label' => 'Marketplace',
                'details' => 'Devis '.$quote['provider'].' recalculé après pesée/colisage réel : '
                    .number_format($fee, 2, ',', ' ').' '.strtoupper((string) config('services.stripe.currency', 'eur')).'.',
                'occurred_at' => now(),
            ]);
        });

        Commande::with('utilisateur')->find($commande->id)
            ?->utilisateur?->notify(new DeliveryMilestoneNotification($event));

        return back()->with('success', 'Devis recalculé; le client doit vérifier le nouveau total avant de payer.');
    }

    private function recalculatePackageWeight(DeliveryPackage $package): void
    {
        $packageLines = DeliveryPackageLine::where('package_id', $package->id)
            ->with('ligneCommande.produit')
            ->get();

        if ($packageLines->contains(fn ($packageLine) => ! $packageLine->ligneCommande->produit->weight_grams)) {
            throw ValidationException::withMessages([
                'livraison' => 'Le poids de chaque produit doit être renseigné pour calculer le poids du colis.',
            ]);
        }

        $weight = $packageLines->sum(
            fn ($packageLine) => (int) $packageLine->ligneCommande->produit->weight_grams
                * $packageLine->quantity
        );

        if ($weight < 1) {
            throw ValidationException::withMessages([
                'livraison' => 'Le poids calculé du colis doit être supérieur à zéro.',
            ]);
        }

        $package->update(['weight_grams' => $weight]);
    }

    // Modifier le statut d'une commande
    public function updateStatut(
        Request $request,
        Commande $commande,
        StockCommandeService $stockCommandeService
    )
    {
        $request->validate([
            'statut' => [
                'required',
                Rule::in([
                    'en_attente',
                    'confirmee',
                    'en_preparation',
                    'expediee',
                    'livree',
                    'annulee',
                ]),
            ],
        ]);

        // Vérifier si le statut change réellement
        $ancienStatut = $commande->statut;
        $nouveauStatut = $request->statut;

        if (
            $nouveauStatut === 'annulee'
            && in_array($commande->statut_paiement, [
                'paye',
                'remboursement_en_cours',
                'remboursement_echoue',
            ], true)
        ) {
            throw ValidationException::withMessages([
                'statut' => 'Un paiement confirmé doit être remboursé et confirmé par Stripe avant l’annulation de la commande.',
            ]);
        }

        $commande->update([
            'statut' => $nouveauStatut,
            'preparation_started_at' => $nouveauStatut === 'en_preparation'
                ? ($commande->preparation_started_at ?? now())
                : $commande->preparation_started_at,
            'shipped_at' => $nouveauStatut === 'expediee'
                ? ($commande->shipped_at ?? now())
                : $commande->shipped_at,
        ]);

        if ($nouveauStatut === 'annulee' && $ancienStatut !== 'annulee') {
            $reason = $commande->statut_paiement === 'rembourse'
                ? 'refunded'
                : 'cancelled';
            $stockCommandeService->restituerCommande($commande, $reason);
        }

        // Notifier le client uniquement si le statut a changé
        if ($ancienStatut !== $nouveauStatut) {
            $commande->utilisateur->notify(
                new StatutCommandeModifie($commande)
            );
        }

        return redirect()
            ->route('admin.commandes.show', $commande)
            ->with('success', 'Le statut de la commande a été modifié avec succès.');
    }
}
