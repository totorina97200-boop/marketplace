<?php

namespace App\Http\Controllers;

use App\Models\Categorie;
use App\Models\DemandeCommercant;
use App\Models\User;
use App\Notifications\NouvelleDemandeCommercant;
use App\Services\LegalConsentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DemandeCommercantController extends Controller
{
    // Afficher le formulaire de demande
    public function create(Request $request, LegalConsentService $legalConsentService)
    {
        $merchantTermsVersion = $legalConsentService->currentVersion('merchant_terms');
        $demande = DemandeCommercant::where(
            'user_id',
            $request->user()->id
        )->with('specialites')->first();

        $typesBoutique = config('marketplace.store_types');
        $categoriesBoutique = config('marketplace.store_categories');
        $specialites = Categorie::whereNull('parent_id')
            ->where('active', true)
            ->with(['sousCategories' => function ($query) {
                $query->where('active', true)->orderBy('nom');
            }])
            ->orderBy('nom')
            ->get();

        return view('commercant.demande', compact(
            'demande',
            'typesBoutique',
            'categoriesBoutique',
            'specialites',
            'merchantTermsVersion'
        ));
    }

    // Enregistrer la demande
    public function store(Request $request, LegalConsentService $legalConsentService)
    {
        $user = $request->user();

        // Vérifier si une demande existe déjà
        $existe = DemandeCommercant::where(
            'user_id',
            $user->id
        )->exists();

        if ($existe) {
            return redirect()->route('commercant.demande')
                ->with('error', 'Tu as déjà envoyé une demande.');
        }

        $merchantTermsVersion = $legalConsentService
            ->requireCurrentVersions(['merchant_terms'])['merchant_terms'];

        // Vérifier les informations du formulaire
        $donnees = $request->validate([
            'nom_boutique' => 'required|string|max:255',
            'description' => 'nullable|string|max:2000',
            'telephone' => 'nullable|string|max:30',
            'address_line_1' => ['required', 'string', 'max:255'],
            'address_line_2' => ['nullable', 'string', 'max:255'],
            'address_postal_code' => ['required', 'string', 'max:20'],
            'address_city' => ['required', 'string', 'max:120'],
            'address_country' => ['required', 'string', 'max:120'],
            'logo' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'type_boutique' => ['required', Rule::in(array_keys(config('marketplace.store_types')))],
            'categorie_boutique' => ['required', Rule::in(config('marketplace.store_categories'))],
            'specialites' => ['required', 'array', 'min:1'],
            'specialites.*' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('categories', 'id')->where('active', true),
            ],
            'merchant_terms_accepted' => ['required', 'accepted'],
            'merchant_terms_version_id' => ['required', 'integer'],
        ]);
        $legalConsentService->assertSubmittedVersion(
            $donnees['merchant_terms_version_id'],
            $merchantTermsVersion,
            'merchant_terms_version_id'
        );

        $this->validerSpecialites($donnees['specialites']);

        if ($request->hasFile('logo')) {
            $donnees['logo'] = $request->file('logo')->store('boutiques/logos', 'public');
        }

        $specialiteIds = $donnees['specialites'];
        unset($donnees['specialites']);
        unset($donnees['merchant_terms_accepted'], $donnees['merchant_terms_version_id']);
        $donnees['user_id'] = $user->id;
        $donnees['statut'] = 'en_attente';

        $demande = DB::transaction(function () use (
            $donnees,
            $specialiteIds,
            $merchantTermsVersion,
            $legalConsentService,
            $user
        ) {
            $demande = DemandeCommercant::create($donnees);
            $demande->specialites()->sync($specialiteIds);
            $legalConsentService->recordAcceptance(
                $merchantTermsVersion,
                $user->id,
                null,
                'merchant_application'
            );

            return $demande;
        });

        // Prévenir tous les administrateurs
        $administrateurs = User::where('role', 'admin')->get();

        foreach ($administrateurs as $administrateur) {
            $administrateur->notify(
                new NouvelleDemandeCommercant($demande)
            );
        }

        return redirect()->route('commercant.demande')
            ->with('success', 'Ta demande a bien été envoyée !');
    }

    private function validerSpecialites(array $ids): void
    {
        $count = Categorie::selectable()->whereIn('id', $ids)->count();

        if ($count !== count(array_unique(array_map('intval', $ids)))) {
            throw ValidationException::withMessages([
                'specialites' => 'Choisis uniquement des catégories ou sous-catégories actives.',
            ]);
        }
    }
}
