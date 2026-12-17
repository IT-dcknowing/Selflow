<?php

use App\Modules\Admin\Controleurs\Api\AdminApiControleur;
use App\Modules\Admin\Controleurs\Api\VenteApiControleur;
use App\Modules\Admin\Controleurs\Api\AchatApiControleur;
use App\Modules\Admin\Controleurs\Api\StockApiControleur;
use App\Modules\Admin\Controleurs\Api\TresorerieApiControleur;
use App\Modules\Admin\Controleurs\Api\PointDeVenteApiControleur;
use App\Modules\Admin\Controleurs\Api\PersonnelApiControleur;
use App\Modules\Admin\Controleurs\Api\ProduitApiControleur;
use App\Modules\Admin\Controleurs\Api\ClientApiControleur;
use App\Modules\Admin\Controleurs\Api\FournisseurApiControleur;
use App\Modules\Admin\Controleurs\Api\EntrepriseApiControleur;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')
    ->middleware(['auth.api', 'role:admin', 'piece.du_site'])
    ->group(function () {

        // Tableau de bord
        Route::get('/tableau-de-bord', [AdminApiControleur::class, 'tableauDeBord']);

        // ── Ventes ──
        Route::prefix('ventes')->group(function () {
            Route::get('/donnees-formulaire', [VenteApiControleur::class, 'donneesFormulaire']);
            Route::post('/enregistrer', [VenteApiControleur::class, 'enregistrer']);
            Route::get('/factures', [VenteApiControleur::class, 'factures']);
            Route::get('/devis', [VenteApiControleur::class, 'devis']);
            Route::get('/commandes', [VenteApiControleur::class, 'commandes']);
            Route::get('/facture/{vente}', [VenteApiControleur::class, 'details']);
            Route::put('/{vente}/modifier', [VenteApiControleur::class, 'modifierStatut']);
        });

        // `ventes/historique` et `achats/historique` ont ete retirees le
        // 25/09/2026 : elles doublaient `/factures` sans rien apporter, et
        // aucun ecran ne les appelait.

        // ── Achats ──
        Route::prefix('achats')->group(function () {
            Route::get('/donnees-formulaire', [AchatApiControleur::class, 'donneesFormulaire']);
            Route::post('/enregistrer', [AchatApiControleur::class, 'enregistrer']);
            Route::get('/factures', [AchatApiControleur::class, 'factures']);
            Route::get('/facture/{achat}', [AchatApiControleur::class, 'details']);
            Route::put('/{achat}/modifier', [AchatApiControleur::class, 'modifierStatut']);
        });

        // ── Stock ──
        Route::prefix('stock')->group(function () {
            Route::get('/', [StockApiControleur::class, 'index']);
            Route::get('/mouvements', [StockApiControleur::class, 'mouvements']);
        });

        // ── Trésorerie ──
        Route::prefix('tresorerie')->group(function () {
            Route::get('/encaissements', [TresorerieApiControleur::class, 'encaissements']);
            Route::get('/decaissements', [TresorerieApiControleur::class, 'decaissements']);
            Route::get('/journal', [TresorerieApiControleur::class, 'journal']);
            Route::get('/codes-journaux', [TresorerieApiControleur::class, 'codesJournaux']);
            Route::post('/codes-journaux', [TresorerieApiControleur::class, 'creerCodeJournal']);
            Route::delete('/codes-journaux/{code}', [TresorerieApiControleur::class, 'supprimerCodeJournal']);
        });

        // ── Banques ──
        Route::post('/banques/creer', [TresorerieApiControleur::class, 'creerBanque']);

        // ── Points de vente ──
        Route::prefix('points-de-vente')->group(function () {
            Route::get('/', [PointDeVenteApiControleur::class, 'index']);
            Route::post('/', [PointDeVenteApiControleur::class, 'creer']);
            Route::post('/activer/{pdv}', [PointDeVenteApiControleur::class, 'activerSession']);
            Route::post('/activer-apercu/{pdv}', [PointDeVenteApiControleur::class, 'activerApercu']);
            Route::post('/desactiver-apercu', [PointDeVenteApiControleur::class, 'desactiverApercu']);
        });

        // ── Gestion Personnel ──
        Route::prefix('personnel')->group(function () {
            Route::get('/', [PersonnelApiControleur::class, 'index']);
            Route::post('/', [PersonnelApiControleur::class, 'creer']);
            Route::get('/{personnel}', [PersonnelApiControleur::class, 'details']);
            Route::put('/{personnel}', [PersonnelApiControleur::class, 'modifier']);
            Route::post('/{personnel}/statut', [PersonnelApiControleur::class, 'changerStatut']);
            Route::delete('/{personnel}', [PersonnelApiControleur::class, 'supprimer']);
        });

        // ── Gestion catalogue (produits, clients, fournisseurs) ──
        Route::prefix('produits')->group(function () {
            Route::get('/', [ProduitApiControleur::class, 'index']);
            Route::post('/', [ProduitApiControleur::class, 'creer']);
            Route::put('/{produit}', [ProduitApiControleur::class, 'modifier']);
        });

        Route::prefix('clients')->group(function () {
            Route::get('/', [ClientApiControleur::class, 'index']);
            Route::post('/', [ClientApiControleur::class, 'creer']);
        });

        Route::prefix('fournisseurs')->group(function () {
            Route::get('/', [FournisseurApiControleur::class, 'index']);
            Route::post('/', [FournisseurApiControleur::class, 'creer']);
        });

        // `ventes/devis/enregistrer` a été retirée le 17/12/2026 : elle visait
        // une méthode `enregistrerDevis` qui n'a jamais existé, et chaque appel
        // finissait en erreur 500.

        // ── Paramètres entreprise ──
        Route::get('/entreprise/parametres', [EntrepriseApiControleur::class, 'parametres']);
        Route::post('/entreprise/parametres', [EntrepriseApiControleur::class, 'enregistrerParametres']); // POST pour supporter multipart/form-data avec PUT simulé si nécessaire
    });

// ═══════════════════════════════════════════════════════════════════════════
// Routes de synchronisation externe (COMPTAFLOW ↔ Selflow)
// Protégées par un secret partagé — SANS middleware auth
// ═══════════════════════════════════════════════════════════════════════════
// **Ces routes n'ont pas d'authentification** : un secret partagé les protège,
// comparé en temps constant. Mais un secret se devine, et `list-companies` rend
// toutes les entreprises de la plateforme avec leur administrateur. Sans borne,
// il s'éprouve à la vitesse du réseau.
Route::prefix('external')->middleware('throttle:externe')->group(function () {
    Route::post('/register-enterprise', [\App\Modules\Admin\Controleurs\Api\ExternalSyncControleur::class, 'enregistrerEntreprise'])
        ->name('api.external.register-enterprise');
    Route::post('/company-info', [\App\Modules\Admin\Controleurs\Api\ExternalSyncControleur::class, 'companyInfo'])
        ->name('api.external.company-info');
    Route::post('/list-companies', [\App\Modules\Admin\Controleurs\Api\ExternalSyncControleur::class, 'listCompanies'])
        ->name('api.external.list-companies');
    Route::post('/tier-info', [\App\Modules\Admin\Controleurs\Api\ExternalSyncControleur::class, 'tierInfo'])
        ->name('api.external.tier-info');
    // Comptaflow y range la clé d'un dossier qu'il vient d'ouvrir ou de
    // rapprocher. Elle manquait : ses deux écrans de liaison tombaient en 404.
    Route::post('/link-company', [\App\Modules\Admin\Controleurs\Api\ExternalSyncControleur::class, 'lierDossier'])
        ->name('api.external.link-company');
});

// Le chargement à la main d'un relevé du portail FNE passe par l'écran des
// points de vente (`admin.pdv.load_file_fne`), derrière la connexion. Deux
// routes d'API l'annonçaient ici, hors de toute authentification : l'une vers
// une méthode inexistante, l'autre vers une méthode vide qui ne vérifiait aucun
// secret. Remplie un jour, elle aurait écrit des données fiscales pour qui
// l'appelle. Retirées au lot 25.




