<?php

use Illuminate\Support\Facades\Route;

use App\Models\Produit;
use App\Models\Categorie;
use App\Models\Boutique;
use App\Models\LigneCommande;

use App\Http\Controllers\LivraisonController;
use App\Http\Controllers\AvisController as AvisClientController;
use App\Http\Controllers\ProduitDetailController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\DemandeCommercantController;

use App\Http\Controllers\Admin\DemandeController;
use App\Http\Controllers\Admin\CommandeController;
use App\Http\Controllers\Admin\CategorieController;
use App\Http\Controllers\Admin\BoutiqueController as AdminBoutiqueController;
use App\Http\Controllers\Admin\AvisController;

use App\Http\Controllers\Commercant\ProduitController;
use App\Http\Controllers\Commercant\BoutiqueController as CommercantBoutiqueController;
use App\Http\Controllers\Commercant\StripeConnectController;

use App\Http\Controllers\PanierController;
use App\Http\Controllers\CommandeController as ClientCommandeController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PaiementController;
use App\Http\Controllers\StripeWebhookController;
use App\Http\Controllers\FavoriController;
use App\Http\Controllers\ConversationController;
use App\Http\Controllers\DashboardController;


// ========================================
// WEBHOOK STRIPE
// ========================================

Route::post('/stripe/webhook', [StripeWebhookController::class, 'handle'])
    ->name('stripe.webhook');


// ========================================
// PAGE D'ACCUEIL
// ========================================

Route::get('/', function () {

    $recherche = request('recherche');
    $categorieId = request('categorie');

    // CATÉGORIES

    $categories = Categorie::whereNull('parent_id')
        ->where('active', true)
        ->with(['sousCategories' => function ($query) {
            $query->where('active', true)->orderBy('nom');
        }])
        ->orderBy('nom')
        ->get();

    $categorieSelectionnee = $categorieId
        ? Categorie::selectable()->with('parent')->find($categorieId)
        : null;
    $idsCategorie = collect();

    if ($categorieSelectionnee) {
        $idsCategorie = $categorieSelectionnee->parent_id
            ? collect([$categorieSelectionnee->id])
            : $categorieSelectionnee->sousCategories()
                ->where('active', true)
                ->pluck('id')
                ->push($categorieSelectionnee->id);
    }

    // BOUTIQUES POSSÉDANT DES PRODUITS ACTIFS

    $boutiques = Boutique::whereHas('produits', function ($query) {
        $query->where('actif', true);
    })
        ->with('specialites')
        ->withCount(['produits' => function ($query) {
            $query->where('actif', true);
        }])
        ->orderBy('nom')
        ->get();

    // PRODUITS

    $produits = Produit::with(['boutique', 'categorie.parent'])
        ->where('actif', true)

        ->when($categorieId, function ($query) use ($categorieSelectionnee, $idsCategorie) {
            if ($categorieSelectionnee) {
                $query->whereIn('categorie_id', $idsCategorie);
            } else {
                $query->whereRaw('1 = 0');
            }
        })

        ->when($recherche, function ($query) use ($recherche) {
            $query->where(function ($q) use ($recherche) {
                $q->where('nom', 'like', '%' . $recherche . '%')
                    ->orWhere('description', 'like', '%' . $recherche . '%');
            });
        })

        ->latest()
        ->get();

    $ventesParProduit = LigneCommande::query()
        ->join('commandes', 'commandes.id', '=', 'ligne_commandes.commande_id')
        ->select('ligne_commandes.produit_id')
        ->selectRaw('SUM(ligne_commandes.quantite) as quantite_vendue')
        ->where('commandes.statut_paiement', 'paye')
        ->where('commandes.statut', '!=', 'annulee')
        ->where('commandes.stock_restitue', false)
        ->groupBy('ligne_commandes.produit_id');

    $meilleuresVentes = Produit::query()
        ->select('produits.*', 'ventes.quantite_vendue')
        ->joinSub($ventesParProduit, 'ventes', function ($join) {
            $join->on('ventes.produit_id', '=', 'produits.id');
        })
        ->with(['boutique', 'categorie.parent'])
        ->where('produits.actif', true)
        ->orderByDesc('ventes.quantite_vendue')
        ->orderBy('produits.id')
        ->limit(8)
        ->get();

    return view('welcome', compact(
        'produits',
        'meilleuresVentes',
        'recherche',
        'categories',
        'categorieId',
        'categorieSelectionnee',
        'boutiques'
    ));

})->name('accueil');


// ========================================
// VITRINE PUBLIQUE D'UNE BOUTIQUE
// ========================================

Route::get('/boutique/{boutique:slug}', function (Boutique $boutique) {

    $boutique->load('specialites');

    $produits = $boutique->produits()
        ->with('categorie.parent')
        ->where('actif', true)
        ->latest()
        ->get();

    return view('boutique.show', compact(
        'boutique',
        'produits'
    ));

})->name('boutiques.show');


// ========================================
// FICHE PRODUIT
// ========================================

Route::get('/produit/{produit}', [ProduitDetailController::class, 'show'])
    ->name('produits.show');


// ========================================
// UTILISATEURS CONNECTÉS
// ========================================

Route::middleware(['auth'])->group(function () {

    // NOTIFICATIONS

    Route::post('/notifications/{id}/lire', [NotificationController::class, 'lire'])
        ->name('notifications.lire');

    Route::post('/notifications/tout-lire', [NotificationController::class, 'toutLire'])
        ->name('notifications.toutLire');

    // FAVORIS

    Route::get('/mes-favoris', [FavoriController::class, 'index'])
        ->name('favoris.index');

    Route::post('/favoris/{produit}', [FavoriController::class, 'store'])
        ->name('favoris.store');

    Route::delete('/favoris/{produit}', [FavoriController::class, 'destroy'])
        ->name('favoris.destroy');


    // MESSAGERIE PRIVÉE

    Route::get('/messages', [ConversationController::class, 'index'])
        ->name('messages.index');

    Route::get('/messages/{conversation}', [ConversationController::class, 'show'])
        ->name('messages.show');

    Route::post('/messages/{conversation}', [ConversationController::class, 'store'])
        ->name('messages.store');

    Route::post('/boutique/{boutique}/messages', [ConversationController::class, 'start'])
        ->name('boutiques.messages.store');


    // AVIS

    Route::post('/produits/{produit}/avis', [AvisClientController::class, 'store'])
        ->name('avis.store');


    // TABLEAU DE BORD

    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->name('dashboard');


    // PROFIL

    Route::get('/profile', [ProfileController::class, 'edit'])
        ->name('profile.edit');

    Route::patch('/profile', [ProfileController::class, 'update'])
        ->name('profile.update');

    Route::delete('/profile', [ProfileController::class, 'destroy'])
        ->name('profile.destroy');


    // DEMANDE POUR DEVENIR COMMERÇANT

    Route::get('/devenir-commercant', [DemandeCommercantController::class, 'create'])
        ->name('commercant.demande');

    Route::post('/devenir-commercant', [DemandeCommercantController::class, 'store'])
        ->name('commercant.demande.store');


    // ========================================
    // PANIER
    // ========================================

    Route::get('/panier', [PanierController::class, 'index'])
        ->name('panier.index');

    Route::post('/panier/ajouter/{produit}', [PanierController::class, 'ajouter'])
        ->name('panier.ajouter');

    Route::patch('/panier/modifier/{id}', [PanierController::class, 'modifier'])
        ->name('panier.modifier');

    Route::delete('/panier/supprimer/{id}', [PanierController::class, 'supprimer'])
        ->name('panier.supprimer');

    
    Route::post(
    '/panier/acheter-direct/{produit}',
    [PanierController::class, 'acheterDirect'])        
        ->name('panier.acheter-direct');



    // ========================================
    // COMMANDES CLIENT
    // ========================================

    Route::get('/commandes/creer', [ClientCommandeController::class, 'create'])
        ->name('commandes.create');

    Route::post('/commandes', [ClientCommandeController::class, 'store'])
        ->name('commandes.store');

    Route::post('/commandes/devis', [ClientCommandeController::class, 'quote'])
        ->name('commandes.quote');

    Route::get('/mes-commandes', [ClientCommandeController::class, 'index'])
        ->name('commandes.index');

    Route::get('/commandes/{commande}', [ClientCommandeController::class, 'show'])
        ->name('commandes.show');

    Route::post('/commandes/{commande}/confirmer-livraison', [LivraisonController::class, 'confirmerClient'])
        ->name('commandes.confirmer-livraison');


    // ========================================
    // PAIEMENT CLIENT
    // ========================================

    Route::get('/paiement/{commande}', [PaiementController::class, 'create'])
        ->name('paiements.create');

    Route::post('/paiement/{commande}/checkout', [PaiementController::class, 'checkout'])
        ->name('paiements.checkout');


    // ========================================
    // ESPACE COMMERÇANT
    // ========================================

    Route::middleware(['commercant'])
        ->prefix('commercant')
        ->name('commercant.')
        ->group(function () {

            Route::get('/dashboard', [DashboardController::class, 'index'])
                ->name('dashboard');

            // STRIPE CONNECT

            Route::get('/stripe/connect', [StripeConnectController::class, 'connect'])
                ->name('stripe.connect');

            Route::get('/stripe/refresh', [StripeConnectController::class, 'refresh'])
                ->name('stripe.refresh');

            Route::get('/stripe/return', [StripeConnectController::class, 'callback'])
                ->name('stripe.return');


            // PRODUITS

            Route::resource('produits', ProduitController::class)
                ->except(['show']);

            Route::get('/categories/{categorie}/sous-categories', [ProduitController::class, 'sousCategories'])
                ->name('categories.sous-categories');

            Route::get('/boutique/modifier', [CommercantBoutiqueController::class, 'edit'])
                ->name('boutique.edit');

            Route::patch('/boutique', [CommercantBoutiqueController::class, 'update'])
                ->name('boutique.update');


            // COMMANDES COMMERÇANT

            Route::get('/commandes', [
                \App\Http\Controllers\Commercant\CommandeController::class,
                'index'
            ])->name('commandes.index');

            Route::get('/commandes/{commande}', [
                \App\Http\Controllers\Commercant\CommandeController::class,
                'show'
            ])->name('commandes.show');

            Route::patch('/commandes/{commande}/statut', [
                \App\Http\Controllers\Commercant\CommandeController::class,
                'updateStatut'
            ])->name('commandes.updateStatut');

            Route::patch('/colis/{package}/statut', [
                \App\Http\Controllers\Commercant\CommandeController::class,
                'updatePackageStatus'
            ])->name('colis.updateStatut');
        });


    // ========================================
    // ESPACE ADMINISTRATEUR
    // ========================================

    Route::middleware(['admin'])
        ->prefix('admin')
        ->name('admin.')
        ->group(function () {

            // DEMANDES COMMERÇANTS

            Route::get('/demandes', [DemandeController::class, 'index'])
                ->name('demandes');

            Route::post('/demandes/{demande}/accepter', [DemandeController::class, 'accepter'])
                ->name('demandes.accepter');

            Route::post('/demandes/{demande}/refuser', [DemandeController::class, 'refuser'])
                ->name('demandes.refuser');


            // COMMANDES ADMIN

            Route::get('/commandes', [CommandeController::class, 'index'])
                ->name('commandes.index');

            Route::get('/commandes/{commande}', [CommandeController::class, 'show'])
                ->name('commandes.show');

            Route::patch('/commandes/{commande}/statut', [CommandeController::class, 'updateStatut'])
                ->name('commandes.updateStatut');

            Route::post('/commandes/{commande}/confirmer-livraison', [LivraisonController::class, 'confirmerAdmin'])
                ->name('commandes.confirmer-livraison');

            Route::get('/livraisons', [CommandeController::class, 'livraisons'])
                ->name('livraisons.index');

            Route::post('/livraisons/colis/{package}/recuperer', [CommandeController::class, 'recupererColis'])
                ->name('livraisons.colis.recuperer');

            Route::patch('/livraisons/colis/{package}', [CommandeController::class, 'updateColis'])
                ->name('livraisons.colis.update');

            Route::post('/livraisons/colis/{package}/evenements', [CommandeController::class, 'ajouterEvenementColis'])
                ->name('livraisons.colis.evenements.store');

            Route::post('/livraisons/colis/{package}/diviser', [CommandeController::class, 'diviserColis'])
                ->name('livraisons.colis.diviser');

            Route::post('/livraisons/commandes/{commande}/recalculer-devis', [CommandeController::class, 'recalculerDevisLivraison'])
                ->name('livraisons.commandes.recalculer-devis');

            Route::get('/livraisons/configuration', [CommandeController::class, 'configurationLivraison'])
                ->name('livraisons.configuration');

            Route::post('/livraisons/configuration/tarifs', [CommandeController::class, 'storeTarifLivraison'])
                ->name('livraisons.tarifs.store');

            Route::patch('/livraisons/configuration/tarifs/{rate}', [CommandeController::class, 'updateTarifLivraison'])
                ->name('livraisons.tarifs.update');

            Route::patch('/livraisons/configuration/destinations/{destination}', [CommandeController::class, 'updateDestination'])
                ->name('livraisons.destinations.update');

            Route::patch('/livraisons/configuration/seuil-gratuit', [CommandeController::class, 'updateSeuilGratuit'])
                ->name('livraisons.seuil-gratuit.update');

            Route::patch('/livraisons/configuration/providers', [CommandeController::class, 'updateProviderConfiguration'])
                ->name('livraisons.providers.update');

            // CATÉGORIES

            Route::resource('categories', CategorieController::class)
                ->parameters(['categories' => 'categorie'])
                ->except(['show']);

            Route::get('/boutiques', [AdminBoutiqueController::class, 'index'])
                ->name('boutiques.index');


            // AVIS

            Route::get('/avis', [AvisController::class, 'index'])
                ->name('avis.index');

            Route::patch('/avis/{avi}', [AvisController::class, 'update'])
                ->name('avis.update');

            Route::delete('/avis/{avi}', [AvisController::class, 'destroy'])
                ->name('avis.destroy');

        });

});


// ========================================
// AUTHENTIFICATION
// ========================================

require __DIR__.'/auth.php';
