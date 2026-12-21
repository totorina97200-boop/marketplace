<?php

use App\Http\Controllers\Admin\AvisController;
use App\Http\Controllers\Admin\BoutiqueController as AdminBoutiqueController;
use App\Http\Controllers\Admin\CarouselController;
use App\Http\Controllers\Admin\CategorieController;
use App\Http\Controllers\Admin\CommandeController;
use App\Http\Controllers\Admin\ContactController as AdminContactController;
use App\Http\Controllers\Admin\DemandeController;
use App\Http\Controllers\Admin\EmailTemplateController;
use App\Http\Controllers\Admin\FacturationExpeditionController;
use App\Http\Controllers\Admin\LegalCenterController;
use App\Http\Controllers\Admin\SiteConfigurationController;
use App\Http\Controllers\Admin\UserManagementController;
use App\Http\Controllers\AvisController as AvisClientController;
use App\Http\Controllers\CommandeController as ClientCommandeController;
use App\Http\Controllers\Commercant\BoutiqueController as CommercantBoutiqueController;
use App\Http\Controllers\Commercant\FactureController as CommercantFactureController;
use App\Http\Controllers\Commercant\ProduitController;
use App\Http\Controllers\Commercant\StripeConnectController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\ConversationController;
use App\Http\Controllers\ConsentController;
use App\Http\Controllers\DataSubjectRequestController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DemandeCommercantController;
use App\Http\Controllers\FactureController as ClientFactureController;
use App\Http\Controllers\FavoriController;
use App\Http\Controllers\LivraisonController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PaiementController;
use App\Http\Controllers\PanierController;
use App\Http\Controllers\ProduitDetailController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\StripeWebhookController;
use App\Models\Boutique;
use App\Models\CarouselPromotion;
use App\Models\Categorie;
use App\Models\Produit;
use Illuminate\Support\Facades\Route;

// ========================================
// WEBHOOK STRIPE
// ========================================

Route::post('/stripe/webhook', [StripeWebhookController::class, 'handle'])
    ->name('stripe.webhook');

// ========================================
// PAGE D'ACCUEIL
// ========================================

Route::get('/contact', [ContactController::class, 'show'])
    ->name('contact.show');

Route::post('/contact', [ContactController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('contact.store');

Route::get('/informations-legales', [LegalController::class, 'index'])
    ->name('legal.index');

Route::get('/informations-legales/demandes', [DataSubjectRequestController::class, 'create'])
    ->name('legal.data-requests.create');

Route::post('/informations-legales/demandes', [DataSubjectRequestController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('legal.data-requests.store');

Route::get('/informations-legales/{slug}/versions/{version}', [LegalController::class, 'showVersion'])
    ->whereNumber('version')
    ->name('legal.versions.show');

Route::get('/informations-legales/{slug}', [LegalController::class, 'show'])
    ->name('legal.show');

Route::post('/cookie-consent', [ConsentController::class, 'storeCookieConsent'])
    ->middleware('throttle:30,1')
    ->name('cookie-consent.store');

Route::get('/preferences/cookies', [ConsentController::class, 'showCookiePreferences'])
    ->name('preferences.cookies');

// Panier et parcours d'achat accessibles avec ou sans compte.
Route::get('/panier', [PanierController::class, 'index'])
    ->name('panier.index');

Route::post('/panier/ajouter/{produit}', [PanierController::class, 'ajouter'])
    ->middleware('throttle:30,1')
    ->name('panier.ajouter');

Route::patch('/panier/modifier/{id}', [PanierController::class, 'modifier'])
    ->name('panier.modifier');

Route::delete('/panier/supprimer/{id}', [PanierController::class, 'supprimer'])
    ->name('panier.supprimer');

Route::post('/panier/acheter-direct/{produit}', [PanierController::class, 'acheterDirect'])
    ->middleware('throttle:15,1')
    ->name('panier.acheter-direct');

Route::get('/commandes/creer', [ClientCommandeController::class, 'create'])
    ->name('commandes.create');

Route::post('/commandes', [ClientCommandeController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('commandes.store');

Route::post('/commandes/livraison/tarifs', [ClientCommandeController::class, 'deliveryRates'])
    ->middleware('throttle:30,1')
    ->name('commandes.delivery-rates');

Route::get('/paiement/{commande}', [PaiementController::class, 'create'])
    ->name('paiements.create');

Route::get('/paiement/{commande}/echec', [PaiementController::class, 'failure'])
    ->name('paiements.echec');

Route::post('/paiement/{commande}/checkout', [PaiementController::class, 'checkout'])
    ->middleware('throttle:10,1')
    ->name('paiements.checkout');

Route::get('/suivi-commande/{token}', [ClientCommandeController::class, 'tracking'])
    ->where('token', '[A-Za-z0-9]{64}')
    ->name('commandes.tracking');

Route::get('/suivi-commande/{token}/factures/{facture}/telecharger', [
    ClientFactureController::class,
    'downloadGuest',
])
    ->where('token', '[A-Za-z0-9]{64}')
    ->name('commandes.tracking.factures.download');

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
        $query->publiclyAvailable();
    })
        ->with('specialites')
        ->withCount(['produits' => function ($query) {
            $query->publiclyAvailable();
        }])
        ->orderBy('nom')
        ->get();

    // PRODUITS

    $produits = Produit::with(['boutique', 'categorie.parent', 'variantesActives'])
        ->publiclyAvailable()

        ->when($categorieId, function ($query) use ($categorieSelectionnee, $idsCategorie) {
            if ($categorieSelectionnee) {
                $query->whereIn('categorie_id', $idsCategorie);
            } else {
                $query->whereRaw('1 = 0');
            }
        })

        ->when($recherche, function ($query) use ($recherche) {
            $query->where(function ($q) use ($recherche) {
                $q->where('nom', 'like', '%'.$recherche.'%')
                    ->orWhere('description', 'like', '%'.$recherche.'%');
            });
        })

        ->latest()
        ->get();

    $promotions = CarouselPromotion::query()
        ->where('active', true)
        ->orderBy('sort_order')
        ->orderBy('id')
        ->get();
    $nombreFavoris = auth()->check()
        ? auth()->user()->favoris()->count()
        : 0;

    return view('welcome', compact(
        'produits',
        'promotions',
        'nombreFavoris',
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

    if ($boutique->hasOfficialCjMarker() || $boutique->type_boutique === 'cj') {
        abort_unless($boutique->isOfficialCj() && $boutique->statut === 'active', 404);
    }

    $boutique->load('specialites');

    $produits = $boutique->produits()
        ->with(['categorie.parent', 'variantesActives'])
        ->publiclyAvailable()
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
        ->middleware('throttle:5,1')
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

    Route::get('/preferences/consentements', [ConsentController::class, 'show'])
        ->name('preferences.consents');

    Route::post('/preferences/marketing-consent', [ConsentController::class, 'updateMarketingConsent'])
        ->name('preferences.marketing-consent.update');

    // DEMANDE POUR DEVENIR COMMERÇANT

    Route::get('/devenir-commercant', [DemandeCommercantController::class, 'create'])
        ->name('commercant.demande');

    Route::post('/devenir-commercant', [DemandeCommercantController::class, 'store'])
        ->name('commercant.demande.store');

    // ========================================
    // COMMANDES CLIENT
    // ========================================

    Route::get('/mes-commandes', [ClientCommandeController::class, 'index'])
        ->name('commandes.index');

    Route::get('/mes-factures', [ClientFactureController::class, 'index'])
        ->name('factures.index');

    Route::get('/factures/{facture}/telecharger', [
        ClientFactureController::class,
        'download',
    ])->name('factures.download');

    Route::get('/commandes/{commande}', [ClientCommandeController::class, 'show'])
        ->name('commandes.show');

    // ========================================
    // ESPACE COMMERÇANT
    // ========================================

    Route::middleware(['commercant', 'verified'])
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
                App\Http\Controllers\Commercant\CommandeController::class,
                'index',
            ])->name('commandes.index');

            Route::get('/factures', [CommercantFactureController::class, 'index'])
                ->name('factures.index');

            Route::get('/commandes/{commande}', [
                App\Http\Controllers\Commercant\CommandeController::class,
                'show',
            ])->name('commandes.show');

            Route::patch('/commandes/{commande}/statut', [
                App\Http\Controllers\Commercant\CommandeController::class,
                'updateStatut',
            ])->name('commandes.updateStatut');

            Route::patch('/colis/{package}/statut', [
                App\Http\Controllers\Commercant\CommandeController::class,
                'updatePackageStatus',
            ])->name('colis.updateStatut');
        });

    // ========================================
    // ESPACE ADMINISTRATEUR
    // ========================================

    Route::middleware(['admin', 'verified'])
        ->prefix('admin')
        ->name('admin.')
        ->group(function () {

            Route::get('/users', [UserManagementController::class, 'index'])
                ->name('users.index');

            Route::get('/users/{user}', [UserManagementController::class, 'show'])
                ->name('users.show');

            Route::patch('/users/{user}', [UserManagementController::class, 'update'])
                ->name('users.update');

            Route::get('/configuration', [SiteConfigurationController::class, 'index'])
                ->name('site-configuration.index');

            Route::patch('/configuration', [SiteConfigurationController::class, 'update'])
                ->name('site-configuration.update');

            Route::get('/notifications/email-templates', [EmailTemplateController::class, 'index'])
                ->name('notifications.email-templates.index');

            Route::patch('/notifications/email-templates/{emailTemplate}', [
                EmailTemplateController::class,
                'update',
            ])->name('notifications.email-templates.update');

            Route::get('/legal', [LegalCenterController::class, 'index'])
                ->name('legal.index');

            Route::post('/legal/documents', [LegalCenterController::class, 'storeDocument'])
                ->name('legal.documents.store');

            Route::post('/legal/documents/{legalDocument}/versions', [LegalCenterController::class, 'storeVersion'])
                ->name('legal.versions.store');

            Route::patch('/legal/versions/{version}', [LegalCenterController::class, 'updateDraft'])
                ->name('legal.versions.update');

            Route::patch('/legal/profile', [LegalCenterController::class, 'updateLegalProfile'])
                ->name('legal.profile.update');

            Route::get('/legal/versions/{version}/preview', [LegalCenterController::class, 'preview'])
                ->name('legal.versions.preview');

            Route::patch('/legal/versions/{version}/publish', [LegalCenterController::class, 'publish'])
                ->name('legal.versions.publish');

            Route::patch('/legal/versions/{version}/archive', [LegalCenterController::class, 'archive'])
                ->name('legal.versions.archive');

            Route::patch('/legal/data-requests/{dataSubjectRequest}', [
                LegalCenterController::class,
                'updateDataSubjectRequest',
            ])->name('legal.data-requests.update');

            Route::get('/contact', [AdminContactController::class, 'index'])
                ->name('contact.index');

            Route::patch('/contact', [AdminContactController::class, 'update'])
                ->name('contact.update');

            Route::post('/contact/submissions/{submission}/retry-email', [
                ContactController::class,
                'retryEmail',
            ])->name('contact.submissions.retry-email');

            Route::get('/carrousel', [CarouselController::class, 'index'])
                ->name('carousel.index');

            Route::post('/carrousel/produits/{produit}/image', [CarouselController::class, 'updateProductImage'])
                ->name('carousel.products.image.update');

            Route::delete('/carrousel/produits/{produit}/image', [CarouselController::class, 'destroyProductImage'])
                ->name('carousel.products.image.destroy');

            Route::post('/carrousel/promotions', [CarouselController::class, 'storePromotion'])
                ->name('carousel.promotions.store');

            Route::patch('/carrousel/promotions/{promotion}', [CarouselController::class, 'updatePromotion'])
                ->name('carousel.promotions.update');

            Route::delete('/carrousel/promotions/{promotion}', [CarouselController::class, 'destroyPromotion'])
                ->name('carousel.promotions.destroy');

            Route::get('/produits', [\App\Http\Controllers\Admin\ProduitVarianteController::class, 'index'])
                ->name('produits.index');

            Route::get('/produits/{produit}/variantes', [
                \App\Http\Controllers\Admin\ProduitVarianteController::class,
                'edit',
            ])->name('produits.variantes.edit');

            Route::put('/produits/{produit}/variantes', [
                \App\Http\Controllers\Admin\ProduitVarianteController::class,
                'update',
            ])->name('produits.variantes.update');

            Route::get('/produits-cj', [
                \App\Http\Controllers\Admin\ProduitCjController::class,
                'index',
            ])->name('produits-cj.index');

            Route::post('/produits-cj/boutique/officielle', [
                \App\Http\Controllers\Admin\ProduitCjController::class,
                'createOfficialStore',
            ])->name('produits-cj.boutique.create');

            Route::post('/produits-cj/boutique/classification', [
                \App\Http\Controllers\Admin\ProduitCjController::class,
                'classifyOfficialStore',
            ])->name('produits-cj.boutique.classification');

            Route::delete('/produits-cj/boutique/{boutique}/classification', [
                \App\Http\Controllers\Admin\ProduitCjController::class,
                'removeOfficialStoreClassification',
            ])->name('produits-cj.boutique.classification.remove');

            Route::patch('/produits-cj/boutique', [
                \App\Http\Controllers\Admin\ProduitCjController::class,
                'updateOfficialStore',
            ])->name('produits-cj.boutique.update');

            Route::post('/produits-cj/test-connexion', [
                \App\Http\Controllers\Admin\ProduitCjController::class,
                'testConnection',
            ])->name('produits-cj.test-connexion');

            Route::get('/produits-cj/catalogue/{productId}', [
                \App\Http\Controllers\Admin\ProduitCjController::class,
                'showCatalogProduct',
            ])->name('produits-cj.catalogue.detail');

            Route::post('/produits-cj/catalogue/importer', [
                \App\Http\Controllers\Admin\ProduitCjController::class,
                'importVariant',
            ])->name('produits-cj.catalogue.importer');

            Route::post('/produits-cj/catalogue/{productId}/fret', [
                \App\Http\Controllers\Admin\ProduitCjController::class,
                'freightQuote',
            ])->name('produits-cj.catalogue.fret');

            Route::get('/produits-cj/produits/{produit}/modifier', [
                \App\Http\Controllers\Admin\ProduitCjController::class,
                'editProduct',
            ])->name('produits-cj.produits.edit');

            Route::patch('/produits-cj/produits/{produit}', [
                \App\Http\Controllers\Admin\ProduitCjController::class,
                'updateProduct',
            ])->name('produits-cj.produits.update');

            Route::patch('/produits-cj/produits/{produit}/publication', [
                \App\Http\Controllers\Admin\ProduitCjController::class,
                'updatePublication',
            ])->name('produits-cj.publication.update');

            Route::patch('/produits-cj/produits/{produit}/prix', [
                \App\Http\Controllers\Admin\ProduitCjController::class,
                'updatePrice',
            ])->name('produits-cj.prix.update');

            Route::post('/produits-cj/produits/{produit}/synchroniser', [
                \App\Http\Controllers\Admin\ProduitCjController::class,
                'synchroniseProduct',
            ])->name('produits-cj.synchroniser');

            Route::post('/produits-cj/commandes-fournisseur/{approval}/approbation', [
                \App\Http\Controllers\Admin\ProduitCjController::class,
                'approveSupplierOrder',
            ])->name('produits-cj.commandes-fournisseur.approbation');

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

            Route::get('/facturation-expeditions', [FacturationExpeditionController::class, 'index'])
                ->name('facturation-expeditions.index');

            Route::patch('/facturation-expeditions/configuration', [
                FacturationExpeditionController::class,
                'updateSettings',
            ])->name('facturation-expeditions.configuration.update');

            Route::patch('/facturation-expeditions/boutiques/{boutique}/classification', [
                FacturationExpeditionController::class,
                'updateBoutiquePayoutClassification',
            ])->name('facturation-expeditions.boutiques.classification.update');

            Route::post('/facturation-expeditions/commandes/{commande}/balance-transactions/reconcile', [
                FacturationExpeditionController::class,
                'retryBalanceTransactionReconciliation',
            ])->name('facturation-expeditions.balance-transactions.reconcile');

            Route::post('/facturation-expeditions/refunds/{record}/stock-allocations', [
                FacturationExpeditionController::class,
                'allocateRefundStock',
            ])->name('facturation-expeditions.refunds.stock-allocations.store');

            Route::post('/facturation-expeditions/commandes/{commande}/documents', [
                FacturationExpeditionController::class,
                'storeDocument',
            ])->name('facturation-expeditions.documents.store');

            Route::get('/facturation-expeditions/documents/{document}/telecharger', [
                FacturationExpeditionController::class,
                'downloadDocument',
            ])->name('facturation-expeditions.documents.download');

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
            Route::delete('/livraisons/configuration/tarifs/{rate}', [CommandeController::class, 'destroyTarifLivraison'])
                ->name('livraisons.tarifs.destroy');
            Route::post('/livraisons/configuration/tarifs/{rate}/supplements', [CommandeController::class, 'storeTarifSupplement'])
                ->name('livraisons.tarifs.supplements.store');
            Route::patch('/livraisons/configuration/tarifs/{rate}/supplements/{supplement}', [CommandeController::class, 'updateTarifSupplement'])
                ->name('livraisons.tarifs.supplements.update');
            Route::delete('/livraisons/configuration/tarifs/{rate}/supplements/{supplement}', [CommandeController::class, 'destroyTarifSupplement'])
                ->name('livraisons.tarifs.supplements.destroy');
            Route::patch('/livraisons/configuration/destinations/{destination}', [CommandeController::class, 'updateDestination'])
                ->name('livraisons.destinations.update');

            Route::post('/livraisons/configuration/evenements', [CommandeController::class, 'storeDeliveryEventType'])
                ->name('livraisons.evenements.store');

            Route::patch('/livraisons/configuration/evenements/{eventType}', [CommandeController::class, 'updateDeliveryEventType'])
                ->name('livraisons.evenements.update');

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
