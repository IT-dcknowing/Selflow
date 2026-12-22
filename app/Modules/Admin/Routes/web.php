<?php

use App\Modules\Admin\Controleurs\AdminControleur;
use App\Modules\Admin\Controleurs\VenteControleur;
use App\Modules\Admin\Controleurs\AchatControleur;
use App\Modules\Admin\Controleurs\StockControleur;
use App\Modules\Admin\Controleurs\TresorerieControleur;
use App\Modules\Admin\Controleurs\PointDeVenteControleur;
use App\Modules\Admin\Controleurs\ProduitControleur;
use App\Modules\Admin\Controleurs\ClientControleur;
use App\Modules\Admin\Controleurs\FournisseurControleur;
use App\Modules\Admin\Controleurs\PersonnelControleur;
use App\Modules\Admin\Controleurs\EntrepriseControleur;
use App\Modules\Admin\Controleurs\RapportControleur;
use App\Modules\Admin\Controleurs\TransfertStockControleur;
use App\Modules\Admin\Controleurs\ConsignationControleur;
use App\Modules\Admin\Controleurs\ImmobilisationControleur;
use App\Modules\Admin\Controleurs\ProductionControleur;
use App\Modules\Admin\Controleurs\B2bControleur;
use App\Modules\Admin\Controleurs\BonLivraisonControleur;
use App\Modules\Admin\Controleurs\SuperadminLiaisonControleur;
use App\Modules\Admin\Controleurs\SuperadminNettoyageControleur;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')
    ->middleware(['auth', 'role:admin', 'habilitation', 'apercu.readonly', 'periode', 'abonnement.actif', 'piece.unique', 'piece.du_site'])
    ->name('admin.')
    ->group(function () {
        // Changer d'entreprise dans un groupe activé (23/11/2026).
        Route::post('/entreprise/changer/{entreprise}', [\App\Modules\Admin\Controleurs\GroupeEntreprisesControleur::class, 'changer'])->name('entreprise.changer');


        // Tableau de bord
        Route::get('/', [AdminControleur::class, 'tableauDeBord'])->name('tableau_de_bord');
        Route::get('/general', [AdminControleur::class, 'tableauDeBordGeneral'])->name('tableau_de_bord_general');

        // ── Ventes ──
        Route::prefix('ventes')->name('ventes.')->middleware(['modules:ventes', 'inscription.complete'])->group(function () {
            Route::get('/nouvelle', [VenteControleur::class, 'nouvelle'])->name('nouvelle');
            // Les brouillons de vente (24/11/2026).
            Route::get('/brouillons', [\App\Modules\Admin\Controleurs\BrouillonVenteControleur::class, 'index'])->name('brouillons');
            Route::post('/brouillons', [\App\Modules\Admin\Controleurs\BrouillonVenteControleur::class, 'enregistrer'])->name('brouillons.enregistrer');
            Route::delete('/brouillons/{brouillon}', [\App\Modules\Admin\Controleurs\BrouillonVenteControleur::class, 'supprimer'])->name('brouillons.supprimer');
            Route::get('/brouillons/{brouillon}', [\App\Modules\Admin\Controleurs\BrouillonVenteControleur::class, 'voir'])->name('brouillons.voir');
            Route::post('/brouillons/facturer', [\App\Modules\Admin\Controleurs\BrouillonVenteControleur::class, 'facturerLot'])->name('brouillons.facturer_lot');
            Route::post('/brouillons/{brouillon}/facturer', [\App\Modules\Admin\Controleurs\BrouillonVenteControleur::class, 'facturer'])->name('brouillons.facturer');
            Route::post('/{vente}/dupliquer', [\App\Modules\Admin\Controleurs\BrouillonVenteControleur::class, 'dupliquer'])->name('dupliquer');
            // Les récurrences (30/11/2026).
            Route::get('/recurrences', [\App\Modules\Admin\Controleurs\RecurrenceFactureControleur::class, 'index'])->name('recurrences');
            Route::post('/recurrences', [\App\Modules\Admin\Controleurs\RecurrenceFactureControleur::class, 'enregistrer'])->name('recurrences.enregistrer');
            Route::put('/recurrences/{recurrence}', [\App\Modules\Admin\Controleurs\RecurrenceFactureControleur::class, 'modifier'])->name('recurrences.modifier');
            Route::delete('/recurrences/{recurrence}', [\App\Modules\Admin\Controleurs\RecurrenceFactureControleur::class, 'supprimer'])->name('recurrences.supprimer');
            Route::post('/duplication-lot', [\App\Modules\Admin\Controleurs\RecurrenceFactureControleur::class, 'dupliquerLot'])->name('duplication_lot');
            Route::put('/duplication-lot/{lot}', [\App\Modules\Admin\Controleurs\RecurrenceFactureControleur::class, 'modifierLot'])->name('duplication_lot.modifier');
            Route::delete('/duplication-lot/{lot}', [\App\Modules\Admin\Controleurs\RecurrenceFactureControleur::class, 'supprimerLot'])->name('duplication_lot.supprimer');
            // La dernière facture du vendeur, pour qui n'a pas la liste (20/10/2026).
            Route::get('/derniere-facture', [VenteControleur::class, 'derniereFacture'])->name('derniere');
            Route::post('/enregistrer', [VenteControleur::class, 'enregistrer'])->name('enregistrer');
            Route::get('/factures', [VenteControleur::class, 'factures'])->name('factures');
            // Les factures émises sur le portail FNE, hors de Selflow (23/11/2026).
            Route::get('/portail-fne', [\App\Modules\Admin\Controleurs\IntegrationPortailFneControleur::class, 'index'])->name('portail_fne.index');
            Route::post('/portail-fne/integrer-pretes', [\App\Modules\Admin\Controleurs\IntegrationPortailFneControleur::class, 'integrerPretes'])->name('portail_fne.integrer_pretes');
            Route::post('/portail-fne/integrer-en-arriere-plan', [\App\Modules\Admin\Controleurs\IntegrationPortailFneControleur::class, 'lancerEnArrierePlan'])->name('portail_fne.arriere_plan');
            Route::get('/portail-fne/sites-a-choisir', [\App\Modules\Admin\Controleurs\IntegrationPortailFneControleur::class, 'sitesAChoisir'])->name('portail_fne.sites_a_choisir');
            Route::post('/portail-fne/affecter-les-sites', [\App\Modules\Admin\Controleurs\IntegrationPortailFneControleur::class, 'affecterLesSites'])->name('portail_fne.affecter_les_sites');
            Route::get('/portail-fne/integration-etat', [\App\Modules\Admin\Controleurs\IntegrationPortailFneControleur::class, 'etatArrierePlan'])->name('portail_fne.etat');
            Route::post('/portail-fne/{facture}/integrer', [\App\Modules\Admin\Controleurs\IntegrationPortailFneControleur::class, 'integrer'])->name('portail_fne.integrer');
            Route::post('/portail-fne/{facture}/ignorer', [\App\Modules\Admin\Controleurs\IntegrationPortailFneControleur::class, 'ignorer'])->name('portail_fne.ignorer');
            Route::get('/factures/rechercher', [VenteControleur::class, 'rechercherFacturesPourAvoir'])->name('factures.rechercher');
            Route::post('/factures/fne/actualiser', [\App\Modules\Admin\Controleurs\FneDashboardControleur::class, 'actualiserVentes'])->name('factures.fne.actualiser');
            Route::get('/factures/fne/actualiser/statut', [\App\Modules\Admin\Controleurs\FneDashboardControleur::class, 'statutActualisationVentes'])->name('factures.fne.actualiser.statut');
            Route::get('/facture-details/{vente}', [VenteControleur::class, 'detailsFacturePourAvoir'])->name('factures.details');
            Route::get('/factures/produits-categories', [VenteControleur::class, 'produitsParCategorie'])->name('factures.produits_categories');
            Route::post('/avoir/creer-nouveau', [VenteControleur::class, 'creerAvoirNouveau'])->name('avoir.creer_nouveau');

            Route::get('/facture/{vente}', [VenteControleur::class, 'imprimer'])->name('imprimer');
            Route::get('/facture/{vente}/ticket', [VenteControleur::class, 'imprimerTicket'])->name('ticket');
            // Le PDF veritable, etabli cote serveur. Deux adresses distinctes de
            // l'affichage : ce qu'elles rendent est un fichier, pas une page.
            Route::get('/facture/{vente}/pdf', [VenteControleur::class, 'pdf'])->name('pdf');
            Route::get('/facture/{vente}/ticket/pdf', [VenteControleur::class, 'pdfTicket'])->name('ticket.pdf');
            // Conversion reçu <-> facture, dans les deux sens
            Route::post('/{vente}/convertir-piece', [VenteControleur::class, 'convertirPiece'])->name('convertir_piece');
            Route::get('/{vente}/modifier', [VenteControleur::class, 'modifierFormulaire'])->name('modifier');
            Route::put('/{vente}/modifier', [VenteControleur::class, 'enregistrerModification'])->name('modifier.enregistrer');
            Route::post('/{vente}/confirmer', [VenteControleur::class, 'confirmerCommande'])->name('confirmer');
            Route::post('/{vente}/facturer', [VenteControleur::class, 'facturer'])->name('facturer');
            Route::post('/{vente}/avoir', [VenteControleur::class, 'creerAvoir'])->name('avoir');
            Route::post('/{vente}/annuler', [VenteControleur::class, 'annuler'])->name('annuler');
            Route::post('/{vente}/annuler-commande', [VenteControleur::class, 'annulerCommande'])->name('annuler_commande');
            Route::post('/{vente}/normaliser', [VenteControleur::class, 'normaliser'])->name('normaliser');
            // Workflow Devis → Commande → Facture
            Route::post('/{vente}/envoyer', [VenteControleur::class, 'envoyer'])->name('envoyer');
            // La facture envoyée au client par e-mail, en PDF (23/11/2026).
            Route::post('/{vente}/envoyer-par-email', [VenteControleur::class, 'envoyerParEmail'])->middleware('throttle:10,1')->name('envoyer_email');
            Route::post('/{vente}/convertir-commande', [VenteControleur::class, 'convertirEnCommande'])->name('convertir.commande');
            Route::post('/{vente}/convertir-facture', [VenteControleur::class, 'convertirEnFacture'])->name('convertir.facture');
            // Ce qui rend un devis opposable : son terme, et l'accord du client
            Route::post('/{vente}/accepter', [VenteControleur::class, 'accepterOffre'])->name('accepter');
            Route::post('/{vente}/prolonger', [VenteControleur::class, 'prolongerOffre'])->name('prolonger');
            Route::delete('/{vente}/supprimer', [VenteControleur::class, 'supprimer'])->name('supprimer');
            // Supprimer une facture saisie par erreur, administrateur seulement (30/11/2026).
            Route::delete('/{vente}/supprimer-facture', [VenteControleur::class, 'supprimerFacture'])->name('supprimer_facture');
            Route::post('/{vente}/normaliser-robot', [\App\Modules\Admin\Controleurs\NormalisationRobotControleur::class, 'demander'])->name('normaliser_robot');
            // Bon de Livraison
            Route::get('/{vente}/livraison/creer', [BonLivraisonControleur::class, 'creerDepuisBC'])->name('livraison.creer');
            Route::post('/{vente}/livraison/enregistrer', [BonLivraisonControleur::class, 'enregistrer'])->name('livraison.enregistrer');
            Route::get('/livraisons', [BonLivraisonControleur::class, 'index'])->name('livraisons');
            Route::get('/livraison/{bl}', [BonLivraisonControleur::class, 'imprimer'])->name('livraison.voir');
            Route::post('/livraison/{bl}/livrer', [BonLivraisonControleur::class, 'marquerLivre'])->name('livraison.livrer');
            Route::post('/livraison/{bl}/facturer', [BonLivraisonControleur::class, 'convertirEnFacture'])->name('livraison.facturer');
        });

        // ── Achats ──
        Route::prefix('achats')->name('achats.')->middleware(['modules:achats', 'inscription.complete'])->group(function () {

            Route::get('/nouveau', [AchatControleur::class, 'nouveau'])->name('nouveau');
            // Les brouillons d'achat et le duplicata (30/11/2026).
            Route::get('/brouillons', [\App\Modules\Admin\Controleurs\BrouillonAchatControleur::class, 'index'])->name('brouillons');
            Route::post('/brouillons', [\App\Modules\Admin\Controleurs\BrouillonAchatControleur::class, 'enregistrer'])->name('brouillons.enregistrer');
            Route::delete('/brouillons/{brouillon}', [\App\Modules\Admin\Controleurs\BrouillonAchatControleur::class, 'supprimer'])->name('brouillons.supprimer');
            Route::get('/brouillons/{brouillon}', [\App\Modules\Admin\Controleurs\BrouillonAchatControleur::class, 'voir'])->name('brouillons.voir');
            Route::post('/{achat}/dupliquer', [\App\Modules\Admin\Controleurs\BrouillonAchatControleur::class, 'dupliquer'])->name('dupliquer');
            // Les récurrences (30/11/2026).
            Route::get('/recurrences', [\App\Modules\Admin\Controleurs\RecurrenceFactureControleur::class, 'index'])->name('recurrences');
            Route::post('/recurrences', [\App\Modules\Admin\Controleurs\RecurrenceFactureControleur::class, 'enregistrer'])->name('recurrences.enregistrer');
            Route::put('/recurrences/{recurrence}', [\App\Modules\Admin\Controleurs\RecurrenceFactureControleur::class, 'modifier'])->name('recurrences.modifier');
            Route::delete('/recurrences/{recurrence}', [\App\Modules\Admin\Controleurs\RecurrenceFactureControleur::class, 'supprimer'])->name('recurrences.supprimer');
            Route::post('/duplication-lot', [\App\Modules\Admin\Controleurs\RecurrenceFactureControleur::class, 'dupliquerLot'])->name('duplication_lot');
            Route::put('/duplication-lot/{lot}', [\App\Modules\Admin\Controleurs\RecurrenceFactureControleur::class, 'modifierLot'])->name('duplication_lot.modifier');
            Route::delete('/duplication-lot/{lot}', [\App\Modules\Admin\Controleurs\RecurrenceFactureControleur::class, 'supprimerLot'])->name('duplication_lot.supprimer');
            Route::post('/enregistrer', [AchatControleur::class, 'enregistrer'])->name('enregistrer');
            Route::get('/factures', [AchatControleur::class, 'factures'])->name('factures');
            Route::post('/factures/fne/actualiser', [\App\Modules\Admin\Controleurs\FneDashboardControleur::class, 'actualiserAchats'])->name('factures.fne.actualiser');
            Route::get('/factures/fne/actualiser/statut', [\App\Modules\Admin\Controleurs\FneDashboardControleur::class, 'statutActualisationAchats'])->name('factures.fne.actualiser.statut');
            Route::post('/avoirs-fournisseurs/fne/actualiser', [\App\Modules\Admin\Controleurs\FneDashboardControleur::class, 'actualiserAvoirsFournisseurs'])->name('avoirs_fournisseurs.fne.actualiser');
            Route::get('/avoirs-fournisseurs/fne/actualiser/statut', [\App\Modules\Admin\Controleurs\FneDashboardControleur::class, 'statutActualisationAvoirs'])->name('avoirs_fournisseurs.fne.actualiser.statut');
            // Les trois adresses de l'avoir fournisseur ont été retirées le
            // 25/09/2026 : la DGI ne prévoit pas qu'un acheteur établisse
            // l'avoir de son fournisseur, et la plateforme ne certifie l'avoir
            // que du côté de celui qui a émis la facture. Selflow offrait donc
            // un document que rien ne rendait opposable.
            Route::get('/factures/produits-categories', [AchatControleur::class, 'produitsParCategorie'])->name('factures.produits_categories');

            Route::get('/facture/{achat}', [AchatControleur::class, 'imprimer'])->name('imprimer');
            Route::get('/facture/{achat}/pdf', [AchatControleur::class, 'pdf'])->name('pdf');
            Route::get('/facture/{achat}/bapa', [AchatControleur::class, 'imprimerBapa'])->name('bapa');
            Route::post('/{achat}/confirmer', [AchatControleur::class, 'confirmerCommande'])->name('confirmer');
            Route::post('/{achat}/annuler-commande', [AchatControleur::class, 'annulerCommande'])->name('annuler_commande');
            Route::delete('/{achat}/supprimer-facture', [AchatControleur::class, 'supprimerFacture'])->name('supprimer_facture');
            Route::post('/{achat}/facturer', [AchatControleur::class, 'facturer'])->name('facturer');
            Route::post('/{achat}/normaliser', [AchatControleur::class, 'normaliser'])->name('normaliser');
            Route::post('/{achat}/fne', [\App\Modules\Admin\Controleurs\FneControleur::class, 'attacherFneAchat'])->name('fne.attacher');
            Route::post('/{achat}/transmettre-b2b', [AchatControleur::class, 'transmettreB2b'])->name('transmettre_b2b');

            // ── Factures reçues du portail FNE ──
            //
            // Sous `achats` et non sous `fne` : ce sont des factures d'achat, et
            // c'est là qu'on les cherche. Le groupe FNE exige `modules:comptabilite`
            // — une entreprise qui achète sans tenir sa comptabilité dans Selflow
            // se serait vu refuser l'écran de ses propres factures fournisseurs.
            //
            // Rien ici ne crée d'achat ni n'écrit dans les colonnes gelées
            // d'`achats` : `rattacher` pose un lien vers un achat qui existe déjà,
            // dans `portail_fne_factures_recues.achat_id`.
            // L'écran séparé des factures reçues a été retiré le 25/09/2026 :
            // la section « Factures achat DGI » de `/admin/achats/factures` les
            // porte toutes — rattachées, à rapprocher et écartées — avec les
            // mêmes gestes. Un second écran qui montrait la même chose, et que
            // rien n'obligeait à ouvrir, laissait des factures certifiées non
            // rapprochées pendant des semaines. Les adresses des gestes, elles,
            // restent : ce sont elles que la section appelle.
            // La pièce vue comme un document : une copie d'après le relevé, que
            // son bandeau distingue de l'original certifié du fournisseur.
            Route::get('/factures-recues/{facture}/imprimer', [\App\Modules\Admin\Controleurs\FactureRecueControleur::class, 'imprimer'])->name('factures_recues.imprimer');
            // Le document de la DGI lui-même, rapporté par le scraper. Il passe
            // par le contrôleur et non par une URL publique : le dossier d'import
            // est hors de `public/`, et ces pièces portent des données fiscales
            // nominatives qu'une adresse devinée ne doit pas rendre.
            Route::get('/factures-recues/{facture}/document', [\App\Modules\Admin\Controleurs\FactureRecueControleur::class, 'pdf'])->name('factures_recues.pdf');
            Route::post('/factures-recues/{facture}/rattacher', [\App\Modules\Admin\Controleurs\FactureRecueControleur::class, 'rattacher'])->name('factures_recues.rattacher');
            Route::post('/factures-recues/{facture}/detacher', [\App\Modules\Admin\Controleurs\FactureRecueControleur::class, 'detacher'])->name('factures_recues.detacher');
            Route::post('/factures-recues/{facture}/ecarter', [\App\Modules\Admin\Controleurs\FactureRecueControleur::class, 'ecarter'])->name('factures_recues.ecarter');
            // Le site d'une facture reçue est une décision de l'entreprise : le
            // portail ne le dit pas, son `clientPointOfSale` décrivant l'émetteur.
            Route::post('/factures-recues/{facture}/affecter', [\App\Modules\Admin\Controleurs\FactureRecueControleur::class, 'affecter'])->name('factures_recues.affecter');
            // La porte de retour d'`ecarter`, qui n'en avait aucune : une pièce
            // écartée disparaissait de tous les écrans sans moyen de revenir.
            Route::post('/factures-recues/{facture}/reintegrer', [\App\Modules\Admin\Controleurs\FactureRecueControleur::class, 'reintegrer'])->name('factures_recues.reintegrer');
        });

        // ── FNE / DGI Stub (Lot I) ──
        Route::prefix('fne')->name('fne.')->group(function () {
            Route::post('/rechercher', [\App\Modules\Admin\Controleurs\FneControleur::class, 'rechercherDocumentFiscal'])->name('rechercher');
        });

        // ── Stock ──
        Route::prefix('stock')->name('stock.')->middleware('modules:stock')->group(function () {
            Route::get('/', [StockControleur::class, 'index'])->name('index');
            Route::get('/mouvements', [StockControleur::class, 'mouvements'])->name('mouvements');
            // Les mouvements qu'appellent les factures reprises du portail FNE.
            Route::get('/propositions', [\App\Modules\Admin\Controleurs\PropositionStockControleur::class, 'index'])->name('propositions');
            Route::post('/propositions/{proposition}/valider', [\App\Modules\Admin\Controleurs\PropositionStockControleur::class, 'valider'])->name('propositions.valider');
            Route::post('/propositions/{proposition}/refuser', [\App\Modules\Admin\Controleurs\PropositionStockControleur::class, 'refuser'])->name('propositions.refuser');
            Route::get('/rebut', [StockControleur::class, 'rebut'])->name('rebut');

            // Inventaire physique : le comptage, et l'ecart qu'il produit.
            Route::get('/inventaire', [StockControleur::class, 'inventaire'])->name('inventaire');
            Route::post('/inventaire', [StockControleur::class, 'enregistrerInventaire'])->name('inventaire.enregistrer');
            Route::get('/inventaire/export/{format}', [StockControleur::class, 'exporterInventaire'])
                ->whereIn('format', ['pdf', 'excel'])->name('inventaire.exporter');
            Route::post('/rebut', [StockControleur::class, 'retirerRebut'])->name('rebut.retirer');

            // Entrée de stock sans achat saisi : achat sans facture, retour, don.
            Route::get('/entree', [StockControleur::class, 'entree'])->name('entree');
            Route::post('/entree', [StockControleur::class, 'enregistrerEntree'])->name('entree.enregistrer');

            // Réceptions (Achats)
            Route::get('/receptions', [StockControleur::class, 'receptions'])->name('receptions');
            Route::get('/receptions/{achat}', [StockControleur::class, 'ficheReception'])->name('receptions.fiche');
            Route::post('/receptions/{achat}/valider', [StockControleur::class, 'validerReception'])->name('receptions.valider');

            // Livraisons (Ventes)
            Route::get('/livraisons', [StockControleur::class, 'livraisons'])->name('livraisons');
            Route::get('/livraisons/{vente}', [StockControleur::class, 'ficheLivraison'])->name('livraisons.fiche');
            Route::post('/livraisons/{vente}/valider', [StockControleur::class, 'validerLivraison'])->name('livraisons.valider');

            // Transferts internes
            Route::get('/transferts', [TransfertStockControleur::class, 'index'])->name('transferts.index');
            Route::post('/transferts', [TransfertStockControleur::class, 'creer'])->name('transferts.creer');
            Route::post('/transferts/{transfert}/valider', [TransfertStockControleur::class, 'valider'])->name('transferts.valider');
            Route::post('/transferts/{transfert}/rejeter', [TransfertStockControleur::class, 'rejeter'])->name('transferts.rejeter');
        });

        // ── Trésorerie ──
        Route::prefix('tresorerie')->name('tresorerie.')->middleware('modules:comptabilite')->group(function () {
            Route::get('/journal', [TresorerieControleur::class, 'journal'])->name('journal');

            /*
             * Les moyens de paiement : la meme table que les codes journaux,
             * vue sans sa colonne de compte.
             *
             * C'est la porte qui reste quand la comptabilite est fermee. Sans
             * elle, le lot 39 avait ferme le seul ecran ou une entreprise
             * pouvait declarer sa banque ou son mobile money -- elle n'aurait
             * plus eu aucun moyen d'en ajouter un.
             */
            Route::get('/moyens-de-paiement', [TresorerieControleur::class, 'moyensDePaiement'])->name('moyens_paiement');
            Route::post('/moyens-de-paiement', [TresorerieControleur::class, 'creerMoyenDePaiement'])->name('creer_moyen_paiement');
            Route::put('/moyens-de-paiement/{code}', [TresorerieControleur::class, 'modifierMoyenDePaiement'])->name('modifier_moyen_paiement');
            Route::delete('/moyens-de-paiement/{code}', [TresorerieControleur::class, 'supprimerMoyenDePaiement'])->name('supprimer_moyen_paiement');

            /*
             * Ce qui ne s'ouvre qu'a qui a demande la comptabilite.
             *
             * Les codes journaux portent un numero de compte. Encaissements et
             * decaissements y ont rejoint le 02/10/2026, a la demande du
             * proprietaire : ce sont des ecrans de reglement rattaches aux
             * livres, et non la caisse du quotidien -- celle-ci passe par la
             * vente et son mode de paiement.
             *
             * « Solde & journal » reste : lire ce qu'on a en caisse ne demande
             * pas de tenir de comptabilite.
             */
            Route::middleware('comptabilite')->group(function () {
                Route::get('/encaissements', [TresorerieControleur::class, 'encaissements'])->name('encaissements');
                Route::get('/decaissements', [TresorerieControleur::class, 'decaissements'])->name('decaissements');
                Route::get('/codes-journaux', [TresorerieControleur::class, 'codesJournaux'])->name('codes_journaux');
                Route::post('/codes-journaux', [TresorerieControleur::class, 'creerCodeJournal'])->name('creer_code_journal');
                // Une entreprise doit pouvoir renommer ses propres journaux : le
                // trousseau pose un intitule generique, et « Journal des ventes »
                // n'est pas ce que tout le monde appelle son journal de ventes.
                Route::put('/codes-journaux/{code}', [TresorerieControleur::class, 'modifierCodeJournal'])->name('modifier_code_journal');
                Route::delete('/codes-journaux/{code}', [TresorerieControleur::class, 'supprimerCodeJournal'])->name('supprimer_code_journal');
                // Le trousseau se posait a la creation de l'entreprise, et jamais
                // plus : une entreprise creee avant qu'un journal soit ajoute au
                // referentiel ne l'obtenait plus par aucun chemin.
                Route::post('/codes-journaux/poser-le-defaut', [TresorerieControleur::class, 'poserLesJournauxParDefaut'])->name('poser_journaux_defaut');
            });
        });

        // ── Comptabilité ──
        // Créances & règlements (20/10/2026) : de la trésorerie, et non des
        // livres — ni comptabilité ouverte ni module « comptabilité » exigés.
        // Le même écran dans l'espace caissier : qui a le droit l'y trouve.
        Route::prefix('comptabilite')->name('comptabilite.')->group(function () {
            Route::get('/creances', [\App\Modules\Admin\Controleurs\ComptabiliteControleur::class, 'creances'])->name('creances');
            Route::get('/tiers/{type}/{id}', [\App\Modules\Admin\Controleurs\ComptabiliteControleur::class, 'releveTiers'])->name('releve_tiers');
            Route::post('/reglement', [\App\Modules\Admin\Controleurs\ComptabiliteControleur::class, 'enregistrerReglement'])->name('enregistrer_reglement');
            Route::post('/soldes-de-depart', [\App\Modules\Admin\Controleurs\ComptabiliteControleur::class, 'enregistrerSoldeInitial'])->name('soldes_initiaux.enregistrer');
            Route::delete('/soldes-de-depart/{solde}', [\App\Modules\Admin\Controleurs\ComptabiliteControleur::class, 'supprimerSoldeInitial'])->name('soldes_initiaux.supprimer');
        });

        Route::prefix('comptabilite')->name('comptabilite.')->middleware('modules:comptabilite')->group(function () {

            // Le resultat site par site : l'axe analytique que l'application
            // renseigne reellement.
            //
            // HORS du garde-fou `comptabilite`, et c'est voulu : c'est un
            // rapport d'exploitation -- quel magasin gagne de l'argent -- et
            // non un ecran de tenue de livres. Il a rejoint le menu Rapports
            // le 02/10/2026, et doit rester quand la comptabilite est masquee.
            Route::get('/analytique', [\App\Modules\Admin\Controleurs\ComptabiliteControleur::class, 'analytique'])->name('analytique');

            /*
             * ── Ce qui ne s'ouvre qu'a qui a demande la comptabilite ──
             *
             * Selflow est vente, achat, facturation, stock. Les numeros de
             * compte, les codes journaux et le plan comptable ne sont pas
             * necessaires pour etablir une facture : la comptabilite
             * intervient pour ceux qui la veulent, et ceux-la ont Comptaflow.
             *
             * Retirer les liens du menu ne suffirait pas -- un lien masque
             * reste une adresse qu'on peut taper, ou qui dort dans un signet.
             * Le refus est un 404 (Not Found -- introuvable) : l'entreprise
             * n'a rien ferme, ces ecrans n'existent pas pour elle.
             */
            Route::middleware('comptabilite')->group(function () {
                Route::get('/globale', [\App\Modules\Admin\Controleurs\ComptabiliteControleur::class, 'globale'])->name('globale');
                // La configuration globale des comptes (section 6 du plan) :
                // saisir les comptes une fois, et non sur chaque fiche.
                Route::get('/configuration-des-comptes', [\App\Modules\Admin\Controleurs\ConfigurationComptesControleur::class, 'index'])->name('configuration');
                Route::put('/configuration-des-comptes', [\App\Modules\Admin\Controleurs\ConfigurationComptesControleur::class, 'enregistrer'])->name('configuration.enregistrer');
                Route::get('/plan-comptable', [\App\Modules\Admin\Controleurs\ComptabiliteControleur::class, 'planComptable'])->name('plan_comptable');
                Route::post('/plan-comptable', [\App\Modules\Admin\Controleurs\ComptabiliteControleur::class, 'creerCompteComptable'])->name('creer_compte_comptable');
                Route::put('/plan-comptable/{compte}', [\App\Modules\Admin\Controleurs\ComptabiliteControleur::class, 'modifierCompteComptable'])->name('modifier_compte_comptable');
                Route::delete('/plan-comptable/{compte}', [\App\Modules\Admin\Controleurs\ComptabiliteControleur::class, 'supprimerCompteComptable'])->name('supprimer_compte_comptable');
                Route::post('/plan-comptable/poser-le-defaut', [\App\Modules\Admin\Controleurs\ComptabiliteControleur::class, 'poserLePlanParDefaut'])->name('poser_plan_defaut');
                Route::post('/ecritures/manuelle', [\App\Modules\Admin\Controleurs\ComptabiliteControleur::class, 'creerEcritureManuelle'])->name('ecriture_manuelle');

                // Balance de controle : ce qui permet a un client sans abonnement
                // Comptaflow de verifier ce que Selflow a ecrit.
                Route::get('/balance', [\App\Modules\Admin\Controleurs\ComptabiliteControleur::class, 'balance'])->name('balance');

                // Grand livre : la balance dit combien un compte a bouge, le grand
                // livre dit pourquoi.
                Route::get('/grand-livre', [\App\Modules\Admin\Controleurs\ComptabiliteControleur::class, 'grandLivre'])->name('grand_livre');

                // Les libelles d'ecriture : ce que le journal dit d'une operation,
                // au lieu de repeter l'intitule du compte mouvemente. C'est un
                // reglage de comptabilite : sans comptabilite, il ne regle rien.
                Route::get('/libelles', [\App\Modules\Admin\Controleurs\ModeleLibelleControleur::class, 'index'])->name('libelles');
                Route::put('/libelles', [\App\Modules\Admin\Controleurs\ModeleLibelleControleur::class, 'enregistrer'])->name('libelles.enregistrer');
                Route::post('/libelles/apercu', [\App\Modules\Admin\Controleurs\ModeleLibelleControleur::class, 'apercu'])->name('libelles.apercu');

                // Lettrage : rapprocher une facture du reglement qui la solde.
                Route::get('/lettrage', [\App\Modules\Admin\Controleurs\ComptabiliteControleur::class, 'lettrage'])->name('lettrage');
                Route::post('/lettrage', [\App\Modules\Admin\Controleurs\ComptabiliteControleur::class, 'lettrer'])->name('lettrer');
                Route::delete('/lettrage/{lettrage}', [\App\Modules\Admin\Controleurs\ComptabiliteControleur::class, 'delettrer'])->name('delettrer');
            });
        });

        // ── Stickers : DC-Knowing les achète pour l'entreprise (retest d'octobre
        // 2026). Hors du module comptable : toute entreprise qui certifie en
        // consomme.
        Route::prefix('stickers')->name('stickers.')->group(function () {
            Route::get('/', [\App\Modules\Admin\Controleurs\DemandeStickerControleur::class, 'index'])->name('index');
            Route::post('/', [\App\Modules\Admin\Controleurs\DemandeStickerControleur::class, 'enregistrer'])->name('enregistrer');
            Route::post('/{demande}/annuler', [\App\Modules\Admin\Controleurs\DemandeStickerControleur::class, 'annuler'])->name('annuler');
            Route::post('/{demande}/avis-vu', [\App\Modules\Admin\Controleurs\DemandeStickerControleur::class, 'avisVu'])->name('avis_vu');
        });

        // ── Module Fiscalité & DGI (Gestion FNE) ──
        Route::prefix('fne')->name('fne.')->middleware('modules:comptabilite')->group(function () {
            Route::get('/gestion', [\App\Modules\Admin\Controleurs\FneDashboardControleur::class, 'gestion'])->name('gestion');
            Route::get('/gestion/donnees', [\App\Modules\Admin\Controleurs\FneDashboardControleur::class, 'gestionJson'])->name('gestion.donnees');
            Route::get('/situation', [\App\Modules\Admin\Controleurs\FneDashboardControleur::class, 'situation'])->name('situation');
            Route::get('/situation/donnees', [\App\Modules\Admin\Controleurs\FneDashboardControleur::class, 'situationJson'])->name('situation.donnees');
            Route::get('/factures', [\App\Modules\Admin\Controleurs\FneDashboardControleur::class, 'factures'])->name('factures');
            Route::get('/factures/donnees', [\App\Modules\Admin\Controleurs\FneDashboardControleur::class, 'facturesJson'])->name('factures.donnees');
            Route::post('/avoirs/actualiser', [\App\Modules\Admin\Controleurs\FneDashboardControleur::class, 'actualiserAvoirs'])->name('avoirs.actualiser');
            Route::post('/actualiser-tout', [\App\Modules\Admin\Controleurs\FneDashboardControleur::class, 'actualiserTout'])->name('actualiser_tout');
            Route::get('/actualiser-tout/statut', [\App\Modules\Admin\Controleurs\FneDashboardControleur::class, 'statutActualisationTout'])->name('actualiser_tout.statut');
            Route::get('/avoirs/actualiser/statut', [\App\Modules\Admin\Controleurs\FneDashboardControleur::class, 'statutActualisationAvoirs'])->name('avoirs.actualiser.statut');
            // L'ecran des stickers a ete retire le 25/09/2026, a la demande du
            // proprietaire : « Gestion FNE » porte deja le solde, la provision
            // et les alertes, et « Factures & Recus emis/recus » porte le reste.
            //
            // L'achat par Mobile Money part avec lui -- « plus pris en compte ».
            // Ce n'etait de toute facon pas Selflow qui vendait les vignettes :
            // l'achat se fait sur l'espace FNE de l'entreprise, et l'ecran ne
            // faisait qu'en tenir un journal parallele.

            // ── Configuration Fiscale (TVA / TSE / TDT) ──
            Route::get('/config', [\App\Modules\Admin\Controleurs\FneDashboardControleur::class, 'obtenirConfig'])->name('config');
            Route::post('/config', [\App\Modules\Admin\Controleurs\FneDashboardControleur::class, 'sauvegarderConfig'])->name('config.sauvegarder');
            // ── Traitement par Lot et Planification ──
            // **La normalisation par lot appelle la plateforme de la DGI.** La
            // marteler expose l'entreprise à voir sa propre clé ralentie ou
            // coupée : la conséquence est chez elle, pas chez nous.
            Route::post('/batch-normaliser', [\App\Modules\Admin\Controleurs\FneDashboardControleur::class, 'batchNormaliser'])->middleware('throttle:10,1')->name('batch_normaliser');
            Route::post('/schedule-batch', [\App\Modules\Admin\Controleurs\FneDashboardControleur::class, 'scheduleBatch'])->middleware('throttle:plateforme')->name('schedule_batch');
            Route::get('/batch-status', [\App\Modules\Admin\Controleurs\FneDashboardControleur::class, 'batchStatus'])->name('batch_status');

            // ── Pièces refusées par la plateforme ──
            // Le rapprochement écrivait déjà son constat chaque heure ; il
            // n'était lisible nulle part. `appliquer` renomme un point de vente
            // pour l'aligner sur ce que le portail déclare — jamais un champ
            // fiscal, qui reste montré et non recopié.
            Route::get('/rejets', [\App\Modules\Admin\Controleurs\RejetFneControleur::class, 'index'])->name('rejets');
            Route::post('/rejets/{rejet}/diagnostiquer', [\App\Modules\Admin\Controleurs\RejetFneControleur::class, 'diagnostiquer'])->name('rejets.diagnostiquer');
            Route::post('/rejets/{rejet}/appliquer', [\App\Modules\Admin\Controleurs\RejetFneControleur::class, 'appliquer'])->name('rejets.appliquer');
            // Le « tout en un clic » du pop-up : ranger le relevé, rapprocher, corriger.
            Route::post('/rejets/{rejet}/corriger-maintenant', [\App\Modules\Admin\Controleurs\RejetFneControleur::class, 'corrigerMaintenant'])->name('rejets.corriger_maintenant');
            Route::post('/rejets/{rejet}/corriger-avec/{rang}', [\App\Modules\Admin\Controleurs\RejetFneControleur::class, 'corrigerAvec'])->name('rejets.corriger_avec');
            Route::get('/rejets/{rejet}/statut-scraping', [\App\Modules\Admin\Controleurs\RejetFneControleur::class, 'statutScraping'])->name('rejets.statut_scraping');
            Route::post('/rejets/{rejet}/resoudre', [\App\Modules\Admin\Controleurs\RejetFneControleur::class, 'resoudre'])->name('rejets.resoudre');
        });

        // ── Points de vente ──
        Route::prefix('points-de-vente')->name('pdv.')->group(function () {
            Route::get('/', [PointDeVenteControleur::class, 'index'])->name('index');
            Route::post('/', [PointDeVenteControleur::class, 'creer'])->name('creer');
            Route::put('/{pdv}', [PointDeVenteControleur::class, 'modifier'])->name('modifier');
            Route::post('/activer/{pdv}', [PointDeVenteControleur::class, 'activerSession'])->name('activer');
            Route::post('/activer-apercu/{pdv}', [PointDeVenteControleur::class, 'activerApercu'])->name('activer_apercu');
            Route::post('/desactiver-apercu', [PointDeVenteControleur::class, 'desactiverApercu'])->name('desactiver_apercu');

            // Reprendre dans Selflow les points de facturation que le portail
            // FNE déclare. Le sens ne s'inverse jamais : rien n'est créé au
            // portail depuis Selflow.
            Route::post('/relever-le-portail', [PointDeVenteControleur::class, 'releverLePortail'])->name('relever_le_portail');
            Route::get('/etat-du-portail', [PointDeVenteControleur::class, 'etatDuPortail'])->name('etat_du_portail');
            Route::post('/importer-du-portail', [PointDeVenteControleur::class, 'importerDuPortail'])->name('importer_du_portail');
            // Charger un relevé à la main, quand le scraper ne peut pas tourner :
            // .json (fiche) ou .xlsx / .xls (points de facturation).
            Route::post('/charger-fichier-fne', [PointDeVenteControleur::class, 'LoadFileFne'])->name('load_file_fne');
        });

        // ── Import CSV ──
        //
        // Un fichier de cinq mégaoctets, lu ligne à ligne, qui écrit des
        // articles, du stock, des immobilisations et des comptes utilisateurs.
        // Le répéter suffit à occuper le serveur.
        Route::prefix('import')->name('import.')->middleware('throttle:import')->group(function () {
            Route::get('/{type}/exemple', [\App\Modules\Admin\Controleurs\ImportControleur::class, 'telechargerExemple'])->name('exemple');
            Route::post('/{type}/preview', [\App\Modules\Admin\Controleurs\ImportControleur::class, 'preview'])->name('preview');
            Route::post('/{type}', [\App\Modules\Admin\Controleurs\ImportControleur::class, 'importer'])->name('importer');
        });

        // ── Gestion Personnel ──
        Route::prefix('personnel')->name('personnel.')->group(function () {
            Route::get('/', [PersonnelControleur::class, 'index'])->name('index');
            Route::post('/', [PersonnelControleur::class, 'creer'])->name('creer');
            Route::get('/{personnel}', [PersonnelControleur::class, 'details'])->name('details');
            Route::put('/{personnel}', [PersonnelControleur::class, 'modifier'])->name('modifier');
            Route::post('/{personnel}/statut', [PersonnelControleur::class, 'changerStatut'])->name('statut');
            Route::delete('/{personnel}', [PersonnelControleur::class, 'supprimer'])->name('supprimer');
        });

        // ── Gestion catalogue ──
        /*
         * Servir un fichier depose quand `public/storage` n'est pas pose.
         *
         * Le lien symbolique manque sur certains hebergements, et son absence
         * ne se voit nulle part : l'image ne s'affiche pas, la page se charge.
         * Plutot que d'exiger une commande dont personne ne se souvient,
         * l'application sert ses propres fichiers.
         *
         * Le dossier et le nom sont bornes par la route elle-meme : un chemin
         * libre, venu d'une colonne ecrite par un formulaire, laisserait
         * remonter l'arborescence.
         */
        Route::get('/media/{dossier}/{fichier}', [\App\Modules\Admin\Controleurs\AdminControleur::class, 'servirUnFichier'])
            ->where('dossier', 'logos|produits|avatars|vitrine')
            ->where('fichier', '.*')
            ->name('media');

        Route::prefix('produits')->name('produits.')->group(function () {
            Route::get('/calculer-reference', [ProduitControleur::class, 'calculerReference'])->name('calculer_reference');
            Route::get('/', [ProduitControleur::class, 'index'])->name('index');
            Route::post('/', [ProduitControleur::class, 'creer'])->name('creer');
            Route::get('/{produit}/fiche', [ProduitControleur::class, 'fiche'])->name('fiche');
            // Référencer l'article sur un point de vente, ou l'en retirer (20/10/2026).
            Route::post('/{produit}/referencer', [ProduitControleur::class, 'referencer'])->name('referencer');
            Route::put('/{produit}', [ProduitControleur::class, 'modifier'])->name('modifier');
            Route::patch('/{produit}/archiver', [ProduitControleur::class, 'archiver'])->name('archiver');
            Route::patch('/{produit}/description', [ProduitControleur::class, 'description'])->name('description');
            Route::post('/{produit}/photo', [ProduitControleur::class, 'uploaderPhoto'])->name('photo');
            // Le recours quand `public/storage` n'est pas posé — voir
            // `Produit::photoReelle()`.
            Route::get('/{produit}/photo', [ProduitControleur::class, 'voirPhoto'])->name('photo.voir');
            Route::post('/{produit}/details', [ProduitControleur::class, 'ajouterDetails'])->name('details.ajouter');
            Route::delete('/details/{detail}', [ProduitControleur::class, 'supprimerDetail'])->name('details.supprimer');
        });

        // ── Production ──
        Route::prefix('production')->name('production.')->middleware('modules:production')->group(function () {
            Route::prefix('fiches-techniques')->name('fiches_techniques.')->group(function () {
                Route::get('/', [ProductionControleur::class, 'indexFichesTechniques'])->name('index');
                Route::get('/creer', [ProductionControleur::class, 'creerFicheTechnique'])->name('creer');
                Route::post('/creer', [ProductionControleur::class, 'enregistrerFicheTechnique'])->name('enregistrer');
                Route::get('/{fiche}/modifier', [ProductionControleur::class, 'modifierFicheTechnique'])->name('modifier');
                Route::put('/{fiche}/modifier', [ProductionControleur::class, 'enregistrerModificationFicheTechnique'])->name('modifier.enregistrer');
                Route::delete('/{fiche}', [ProductionControleur::class, 'supprimerFicheTechnique'])->name('supprimer');
            });

            Route::prefix('ordres')->name('ordres.')->group(function () {
                Route::get('/', [ProductionControleur::class, 'indexOrdres'])->name('index');
                Route::get('/creer', [ProductionControleur::class, 'creerOrdre'])->name('creer');
                Route::post('/creer', [ProductionControleur::class, 'enregistrerOrdre'])->name('enregistrer');
                Route::get('/{ordre}', [ProductionControleur::class, 'voirOrdre'])->name('voir');
                Route::get('/{ordre}/imprimer', [ProductionControleur::class, 'imprimerOrdre'])->name('imprimer');
                Route::post('/{ordre}/valider', [ProductionControleur::class, 'validerOrdre'])->name('valider');
                Route::post('/{ordre}/annuler', [ProductionControleur::class, 'annulerOrdre'])->name('annuler');
            });
        });

        // ── Emballages consignés ──
        //
        // La consignation reçue est une dette, non un produit : une caisse
        // consignée 2 000 francs gonflait le chiffre d'affaires de 2 000 francs
        // que l'entreprise devra rendre.
        Route::prefix('consignations')->name('consignations.')->middleware('modules:stock')->group(function () {
            Route::get('/', [ConsignationControleur::class, 'index'])->name('index');
            Route::post('/', [ConsignationControleur::class, 'enregistrer'])->name('enregistrer');
            Route::post('/{consignation}/rendre', [ConsignationControleur::class, 'rendre'])->name('rendre');
            Route::post('/{consignation}/non-rendue', [ConsignationControleur::class, 'constaterLeNonRetour'])->name('non_retour');
        });

        // ── Immobilisations et amortissements ──
        //
        // Rien n'existait : un camion, un four, un ordinateur passaient en
        // charge de l'exercice, ou ne passaient nulle part. Le bilan ne portait
        // pas trace de l'actif immobilisé, et la charge d'amortissement,
        // déductible, n'était pas prise.
        //
        // Derrière le garde-fou `comptabilite` (lot 55) : comptes
        // d'immobilisation, dotations et clôture d'exercice sont de la tenue
        // de livres. L'écran n'avait aucun lien au menu, mais restait une
        // adresse ouverte à toute entreprise, comptabilité fermée ou non.
        Route::prefix('immobilisations')->name('immobilisations.')->middleware(['modules:comptabilite', 'comptabilite'])->group(function () {
            Route::get('/', [ImmobilisationControleur::class, 'index'])->name('index');
            Route::get('/creer', [ImmobilisationControleur::class, 'creer'])->name('creer');
            Route::post('/creer', [ImmobilisationControleur::class, 'enregistrer'])->name('enregistrer');
            Route::post('/cloturer', [ImmobilisationControleur::class, 'cloturerLExercice'])->name('cloturer');
            Route::get('/{bien}', [ImmobilisationControleur::class, 'fiche'])->name('fiche');
            Route::put('/{bien}', [ImmobilisationControleur::class, 'modifier'])->name('modifier');
            Route::post('/{bien}/ceder', [ImmobilisationControleur::class, 'ceder'])->name('ceder');
            Route::post('/dotation/{dotation}', [ImmobilisationControleur::class, 'passerLaDotation'])->name('dotation');
        });

        // ── Communication B2B ──
        Route::prefix('b2b')->name('b2b.')->group(function () {
            Route::get('/negociations/client', [B2bControleur::class, 'negociationsClient'])->name('negociations.client');
            Route::get('/negociations/fournisseur', [B2bControleur::class, 'negociationsFournisseur'])->name('negociations.fournisseur');
            Route::post('/rfq', [B2bControleur::class, 'creerRfq'])->name('rfq.creer');
            Route::post('/negociation/{negociation}/proposer', [B2bControleur::class, 'proposerPrix'])->name('negociation.proposer');
            Route::get('/negociation/{negociation}/stock', [B2bControleur::class, 'verifierStock'])->name('negociation.stock');
            Route::post('/negociation/{negociation}/finaliser', [B2bControleur::class, 'finaliserB2b'])->name('negociation.finaliser');
            Route::post('/achat/{achat}/accepter', [B2bControleur::class, 'accepterAchatB2b'])->name('achat.accepter');

            // Le parcours approfondi (lot 75) : une page par négociation, et les
            // gestes de chaque partie sous sa propre habilitation.
            Route::prefix('achats/{negociation}')->name('client.')->group(function () {
                Route::get('/', [B2bControleur::class, 'voirClient'])->name('voir');
                Route::post('/message', [B2bControleur::class, 'ecrireClient'])->name('message');
                Route::post('/proposer', [B2bControleur::class, 'proposerClient'])->name('proposer');
                Route::post('/commander', [B2bControleur::class, 'commander'])->name('commander');
                Route::post('/refuser', [B2bControleur::class, 'refuserClient'])->name('refuser');
                Route::post('/receptionner', [B2bControleur::class, 'receptionner'])->name('receptionner');
            });
            Route::prefix('ventes/{negociation}')->name('fournisseur.')->group(function () {
                Route::get('/', [B2bControleur::class, 'voirFournisseur'])->name('voir');
                Route::post('/message', [B2bControleur::class, 'ecrireFournisseur'])->name('message');
                Route::post('/proposer', [B2bControleur::class, 'proposerFournisseur'])->name('proposer');
                Route::post('/confirmer', [B2bControleur::class, 'confirmer'])->name('confirmer');
                Route::post('/refuser', [B2bControleur::class, 'refuserFournisseur'])->name('refuser');
                Route::post('/livrer', [B2bControleur::class, 'livrer'])->name('livrer');
            });
        });

        // Prestataires externes d'un laboratoire (24/11/2026).
        Route::get('/prestataires-externes', [\App\Modules\Admin\Controleurs\PrestataireExterneControleur::class, 'index'])->name('prestataires_externes.index');

        // Les passages en salon (30/11/2026, FOR MEN, module sur mesure « passages »).
        Route::prefix('passages')->name('passages.')->group(function () {
            Route::get('/', [\App\Modules\Admin\Controleurs\PassageControleur::class, 'index'])->name('index');
            Route::post('/', [\App\Modules\Admin\Controleurs\PassageControleur::class, 'creer'])->name('creer');
            Route::get('/regler', [\App\Modules\Admin\Controleurs\PassageControleur::class, 'regler'])->name('regler');
            Route::post('/encaisser', [\App\Modules\Admin\Controleurs\PassageControleur::class, 'encaisser'])->name('encaisser');
            Route::get('/{passage}', [\App\Modules\Admin\Controleurs\PassageControleur::class, 'voir'])->whereNumber('passage')->name('voir');
            Route::post('/{passage}/lignes', [\App\Modules\Admin\Controleurs\PassageControleur::class, 'ajouterLigne'])->name('lignes.ajouter');
            Route::put('/{passage}/lignes/{ligne}', [\App\Modules\Admin\Controleurs\PassageControleur::class, 'modifierLigne'])->name('lignes.modifier');
            Route::delete('/{passage}/lignes/{ligne}', [\App\Modules\Admin\Controleurs\PassageControleur::class, 'supprimerLigne'])->name('lignes.supprimer');
            Route::post('/{passage}/annuler', [\App\Modules\Admin\Controleurs\PassageControleur::class, 'annuler'])->name('annuler');
        });

        // Les prestataires d'une entreprise de service (23/11/2026, module sur mesure).
        Route::prefix('prestataires')->name('intervenants.')->group(function () {
            Route::get('/', [\App\Modules\Admin\Controleurs\IntervenantControleur::class, 'index'])->name('index');
            Route::post('/', [\App\Modules\Admin\Controleurs\IntervenantControleur::class, 'creer'])->name('creer');
            Route::post('/{intervenant}/basculer', [\App\Modules\Admin\Controleurs\IntervenantControleur::class, 'basculer'])->name('basculer');
        });

        Route::prefix('clients')->name('clients.')->group(function () {
            Route::get('/', [ClientControleur::class, 'index'])->name('index');
            Route::get('/divers/noms', [ClientControleur::class, 'nomsDivers'])->name('noms_divers');
            Route::post('/', [ClientControleur::class, 'creer'])->name('creer');
            Route::put('/{client}', [ClientControleur::class, 'modifier'])->name('modifier');
            Route::delete('/{client}', [ClientControleur::class, 'supprimer'])->name('supprimer');
        });

        Route::prefix('fournisseurs')->name('fournisseurs.')->group(function () {
            Route::get('/', [FournisseurControleur::class, 'index'])->name('index');
            Route::post('/', [FournisseurControleur::class, 'creer'])->name('creer');
            Route::put('/{fournisseur}', [FournisseurControleur::class, 'modifier'])->name('modifier');
            Route::delete('/{fournisseur}', [FournisseurControleur::class, 'supprimer'])->name('supprimer');
        });

        // ── Banques ──
        Route::post('/banques/creer', [TresorerieControleur::class, 'creerBanqueAjax'])->name('banques.creer');

        // ── Profil utilisateur ──
        Route::get('/mon-profil', [AdminControleur::class, 'monProfil'])->name('mon_profil');
        Route::match(['post', 'put'], '/mon-profil', [AdminControleur::class, 'enregistrerProfil'])->name('mon_profil.enregistrer');


        // ── Paramètres entreprise ──
        Route::get('/entreprise/parametres', [EntrepriseControleur::class, 'parametres'])->name('entreprise.parametres');
        Route::put('/entreprise/parametres', [EntrepriseControleur::class, 'enregistrerParametres'])->name('entreprise.parametres.enregistrer');
        Route::post('/entreprise/parametres/relever-fiche', [EntrepriseControleur::class, 'releverFicheFne'])->name('entreprise.parametres.relever-fiche');
        Route::put('/entreprise/categories/{categorie}', [EntrepriseControleur::class, 'modifierCategorieProduit'])->name('entreprise.categories.modifier');
        Route::delete('/entreprise/categories/{categorie}', [EntrepriseControleur::class, 'supprimerCategorieProduit'])->name('entreprise.categories.supprimer');
        // Ces trois boutons appellent un service extérieur — la plateforme de
        // la DGI, puis Comptaflow. Les marteler use un quota qui n'est pas le
        // nôtre.
        Route::post('/entreprise/fne/tester-connexion', [EntrepriseControleur::class, 'testerConnexionFne'])->middleware('throttle:plateforme')->name('entreprise.fne.tester_connexion');
        // `sync-simulation` annoncait une synchronisation reussie sans qu'aucun
        // appel ne parte. Elle est remplacee par la demande de dossier, qui
        // n'annonce que ce qu'elle fait.
        Route::post('/entreprise/comptaflow/demander', [EntrepriseControleur::class, 'demanderComptaflow'])->middleware('throttle:plateforme')->name('entreprise.comptaflow.demander');
        Route::post('/entreprise/comptaflow/sync', [EntrepriseControleur::class, 'synchroniserComptaflow'])->middleware('throttle:plateforme')->name('entreprise.comptaflow.sync_real');
        // Envoyer chez Comptaflow ce que Selflow detient deja : le referentiel,
        // puis tout l'historique des operations. Rien ne le permettait depuis
        // un ecran -- une entreprise reliee apres six mois d'activite gardait
        // ses six mois.
        Route::post('/entreprise/comptaflow/deverser', [EntrepriseControleur::class, 'lancerLeDeversement'])->middleware('throttle:plateforme')->name('entreprise.comptaflow.deverser');
        Route::get('/entreprise/comptaflow/deversement/etat', [EntrepriseControleur::class, 'etatDuDeversementComptaflow'])->name('entreprise.comptaflow.deversement.etat');
        Route::post('/entreprise/comptaflow/deversement/reessayer', [EntrepriseControleur::class, 'relancerEchecsComptaflow'])->middleware('throttle:plateforme')->name('entreprise.comptaflow.deversement.reessayer');
        // Les exercices antérieurs se demandent ; le superadministrateur les accorde (08/10/2026).
        Route::post('/entreprise/comptaflow/exercices-anterieurs', [EntrepriseControleur::class, 'demanderExercicesAnterieurs'])->name('entreprise.comptaflow.exercices_anterieurs');
        Route::post('/entreprise/onboarding/entreprise-nom', [EntrepriseControleur::class, 'enregistrerNomOnboarding'])->name('onboarding.entreprise_nom');



        // ── Périodes / Exercices ──
        Route::post('/periods/switch', [EntrepriseControleur::class, 'switchPeriode'])->name('periods.switch');
        Route::post('/entreprise/periodes', [EntrepriseControleur::class, 'creerPeriode'])->name('entreprise.periodes.creer');
        Route::post('/entreprise/periodes/{periode}/cloturer', [EntrepriseControleur::class, 'cloturerPeriode'])->name('entreprise.periodes.cloturer');

        // ── Rapports ──
        Route::prefix('rapports')->name('rapports.')->group(function () {
            Route::get('/analyse-activite', [RapportControleur::class, 'analyseActivite'])->name('analyse_activite');
            Route::get('/analyse-activite/pdf', [RapportControleur::class, 'exporterActivite'])->name('analyse_activite.pdf');
            Route::get('/analyse-prix', [RapportControleur::class, 'analysePrix'])->name('analyse_prix');
        });
    });

// ── Temps d'affichage mesuré par le navigateur (24/11/2026) ──
// Sans limiteur de débit (SF-261125-66BC70, 25/11/2026) : la mesure part de
// chaque page, et le compteur du limiteur, rangé dans la table `cache`,
// s'interbloquait sous MySQL (« Deadlock found when trying to get lock »).
// La route ne fait qu'incrémenter un compteur pour l'utilisateur connecté.
Route::post('/mesure-affichage', [\App\Modules\Admin\Controleurs\TempsAffichageControleur::class, 'noter'])
    ->middleware(['auth'])
    ->withoutMiddleware([\Illuminate\Routing\Middleware\ThrottleRequests::class])
    ->name('mesure.affichage');

// ── Visite guidee de premiere utilisation ──
Route::prefix('admin/visite')
    ->middleware(['auth'])
    ->name('admin.visite.')
    ->group(function () {
        Route::post('/terminer', [\App\Modules\Admin\Controleurs\VisiteGuideeControleur::class, 'terminer'])->name('terminer');
        Route::post('/rejouer', [\App\Modules\Admin\Controleurs\VisiteGuideeControleur::class, 'rejouer'])->name('rejouer');
    });

// ───────────────────────────────────────────────────────────────────────
// Parcours de configuration de l'entreprise
//
// Il vit hors du groupe « modules » : une entreprise qui n'a encore rien
// configure n'a aucun module actif, et le middleware la rejetterait de son
// propre parcours de configuration.
// ───────────────────────────────────────────────────────────────────────
// Réservé à l'administrateur (17/12/2026) : `role:admin` laisse passer les
// délégués, et le parcours ouvre ou ferme les modules du dossier.
Route::prefix('admin/souscription')
    ->middleware(['auth', 'role:admin', 'admin.titulaire', 'abonnement.actif'])
    ->name('admin.souscription.')
    ->group(function () {
        Route::get('/', [\App\Modules\Admin\Controleurs\SouscriptionControleur::class, 'index'])->name('index');
        Route::post('/{etape}', [\App\Modules\Admin\Controleurs\SouscriptionControleur::class, 'enregistrer'])
            ->whereNumber('etape')->name('enregistrer');
    });

// ───────────────────────────────────────────────────────────────────────
// Les offres d'abonnement (15/10/2026) : la vitrine pour le visiteur, le
// choix pour l'entreprise juste inscrite.
// ───────────────────────────────────────────────────────────────────────
Route::get('/offres', [\App\Modules\Admin\Controleurs\AbonnementControleur::class, 'vitrine'])->name('offres');
// Changer d'offre engage l'entreprise : l'administrateur seul (17/12/2026).
Route::prefix('admin/abonnement')
    ->middleware(['auth', 'role:admin', 'admin.titulaire'])
    ->name('admin.abonnement.')
    ->group(function () {
        Route::get('/', [\App\Modules\Admin\Controleurs\AbonnementControleur::class, 'choisir'])->name('choisir');
        Route::post('/', [\App\Modules\Admin\Controleurs\AbonnementControleur::class, 'enregistrer'])->name('enregistrer');
        Route::post('/renouveler', [\App\Modules\Admin\Controleurs\AbonnementControleur::class, 'renouveler'])->name('renouveler');
    });

// L'abonnement en attente (22/10/2026) : la fenêtre de blocage demande où en
// est le paiement, et « Abonnement confirmé » se lit une fois. Le caissier,
// bloqué comme l'administrateur, voit les mêmes avis.
Route::prefix('admin/abonnement')
    ->middleware(['auth', 'role:admin,caissier'])
    ->name('admin.abonnement.')
    ->group(function () {
        Route::get('/etat', [\App\Modules\Admin\Controleurs\AbonnementControleur::class, 'etat'])->name('etat');
        Route::post('/confirmation-vue', [\App\Modules\Admin\Controleurs\AbonnementControleur::class, 'confirmationVue'])->name('confirmation_vue');
    });

// ───────────────────────────────────────────────────────────────────────
// Routes pour l'interface SuperAdmin
// ───────────────────────────────────────────────────────────────────────
Route::prefix('superadmin')
    ->middleware(['auth', 'role:superadmin', 'habilitation'])
    ->name('superadmin.')
    ->group(function () {
        Route::get('/', [\App\Modules\Admin\Controleurs\SuperadminControleur::class, 'tableauDeBord'])->name('tableau_de_bord');
        Route::get('/entreprises', [\App\Modules\Admin\Controleurs\SuperadminControleur::class, 'entreprises'])->name('entreprises');
        Route::get('/entreprises/export/{format}', [\App\Modules\Admin\Controleurs\SuperadminControleur::class, 'exporterEntreprises'])
            ->whereIn('format', ['pdf', 'excel'])->name('entreprises.exporter');
        Route::get('/entreprises/creer', [\App\Modules\Admin\Controleurs\SuperadminControleur::class, 'creerFormulaire'])->name('entreprises.creer');
        Route::post('/entreprises/creer', [\App\Modules\Admin\Controleurs\SuperadminControleur::class, 'creer'])->name('entreprises.creer.enregistrer');
        Route::get('/entreprises/{entreprise}/modifier', [\App\Modules\Admin\Controleurs\SuperadminControleur::class, 'modifierFormulaire'])->name('entreprises.modifier');
        Route::put('/entreprises/{entreprise}/modifier', [\App\Modules\Admin\Controleurs\SuperadminControleur::class, 'modifier'])->name('entreprises.modifier.enregistrer');
        // Le parcours de configuration, déroulé pour l'entreprise qu'on vient
        // de créer : le même que le sien, de A à Z (15/10/2026).
        Route::get('/entreprises/{entreprise}/parcours', [\App\Modules\Admin\Controleurs\SouscriptionControleur::class, 'indexPour'])->name('entreprises.parcours');
        Route::post('/entreprises/{entreprise}/parcours/{etape}', [\App\Modules\Admin\Controleurs\SouscriptionControleur::class, 'enregistrerPour'])
            ->whereNumber('etape')->name('entreprises.parcours.enregistrer');
        Route::post('/entreprises/valider-inscriptions', [\App\Modules\Admin\Controleurs\SuperadminControleur::class, 'validerInscriptions'])->name('entreprises.valider_inscriptions');
        Route::post('/entreprises/{entreprise}/valider-inscription', [\App\Modules\Admin\Controleurs\SuperadminControleur::class, 'validerInscription'])->name('entreprises.valider_inscription');
        Route::post('/entreprises/{entreprise}/refuser-inscription', [\App\Modules\Admin\Controleurs\SuperadminControleur::class, 'refuserInscription'])->name('entreprises.refuser_inscription');
        Route::post('/entreprises/{entreprise}/reactiver-abonnement', [\App\Modules\Admin\Controleurs\SuperadminPaiementControleur::class, 'reactiver'])->name('entreprises.reactiver_abonnement');
        Route::post('/entreprises/{entreprise}/toggle-status', [\App\Modules\Admin\Controleurs\SuperadminControleur::class, 'toggleStatus'])->name('entreprises.toggle_status');
        Route::delete('/entreprises/{entreprise}', [\App\Modules\Admin\Controleurs\SuperadminControleur::class, 'supprimer'])->name('entreprises.supprimer');
        // ── Maintenance & traçabilité (16/10/2026) ──
        // Switch entreprise — l'assistance (19/10/2026).
        Route::get('/switch', [\App\Modules\Admin\Controleurs\SuperadminSwitchControleur::class, 'index'])->name('switch.index');
        Route::get('/switch/entreprise/{entreprise}', [\App\Modules\Admin\Controleurs\SuperadminSwitchControleur::class, 'entreprise'])->name('switch.entreprise');
        Route::post('/switch/entreprise/{entreprise}', [\App\Modules\Admin\Controleurs\SuperadminSwitchControleur::class, 'acceder'])->name('switch.acceder');
        Route::post('/switch/utilisateur/{utilisateur}', [\App\Modules\Admin\Controleurs\SuperadminSwitchControleur::class, 'incarner'])->name('switch.incarner');

        Route::prefix('tracabilite')->name('tracabilite.')->group(function () {
            Route::get('/', [\App\Modules\Admin\Controleurs\SuperadminTracabiliteControleur::class, 'index'])->name('index');
            Route::get('/audit', [\App\Modules\Admin\Controleurs\SuperadminTracabiliteControleur::class, 'audit'])->name('audit');
            Route::get('/ip/{ip}', [\App\Modules\Admin\Controleurs\SuperadminTracabiliteControleur::class, 'ip'])->name('ip')->where('ip', '[0-9a-fA-F:.]+');
            Route::post('/bloquer', [\App\Modules\Admin\Controleurs\SuperadminTracabiliteControleur::class, 'bloquer'])->name('bloquer');
            Route::delete('/ip/{ip}', [\App\Modules\Admin\Controleurs\SuperadminTracabiliteControleur::class, 'debloquer'])->name('debloquer')->where('ip', '[0-9a-fA-F:.]+');
            Route::post('/basculer', [\App\Modules\Admin\Controleurs\SuperadminTracabiliteControleur::class, 'basculerTracabilite'])->name('basculer');
        });

        // ── Nettoyage contrôlé des données d'une entreprise ──
        Route::get('/nettoyage', [SuperadminNettoyageControleur::class, 'index'])->name('nettoyage.index');
        Route::post('/nettoyage', [SuperadminNettoyageControleur::class, 'executer'])->name('nettoyage.executer');

        // ── Corbeille des entreprises (16/10/2026) ──
        Route::get('/corbeille', [\App\Modules\Admin\Controleurs\SuperadminControleur::class, 'corbeille'])->name('corbeille');
        Route::post('/corbeille/{entreprise}/restaurer', [\App\Modules\Admin\Controleurs\SuperadminControleur::class, 'restaurer'])->name('corbeille.restaurer');
        Route::delete('/corbeille/{entreprise}', [\App\Modules\Admin\Controleurs\SuperadminControleur::class, 'viderUne'])->name('corbeille.vider_une');
        Route::delete('/corbeille', [\App\Modules\Admin\Controleurs\SuperadminControleur::class, 'viderTout'])->name('corbeille.vider_tout');
        Route::get('/utilisateurs', [\App\Modules\Admin\Controleurs\SuperadminControleur::class, 'utilisateurs'])->name('utilisateurs');
        Route::put('/utilisateurs/{utilisateur}', [\App\Modules\Admin\Controleurs\SuperadminControleur::class, 'modifierUtilisateur'])->name('utilisateurs.modifier');

        // ── Administration interne (Superadmins) ──
        Route::prefix('admins')->name('admins.')->group(function () {
            Route::get('/', [\App\Modules\Admin\Controleurs\SuperadminControleur::class, 'admins'])->name('index');
            Route::get('/creer', [\App\Modules\Admin\Controleurs\SuperadminControleur::class, 'creerAdmin'])->name('creer');
            Route::post('/creer', [\App\Modules\Admin\Controleurs\SuperadminControleur::class, 'enregistrerAdmin'])->name('enregistrer');
            Route::get('/{utilisateur}/modifier', [\App\Modules\Admin\Controleurs\SuperadminControleur::class, 'modifierAdmin'])->name('modifier');
            Route::put('/{utilisateur}/modifier', [\App\Modules\Admin\Controleurs\SuperadminControleur::class, 'mettreAJourAdmin'])->name('mettre_a_jour');
            Route::delete('/{utilisateur}', [\App\Modules\Admin\Controleurs\SuperadminControleur::class, 'supprimerAdmin'])->name('supprimer');
        });

        // ── Referentiel de preparametrage (consultation seule) ──
        // Mots et libellés qui classent les articles (30/11/2026).
        Route::get('/mots-cles', [\App\Modules\Admin\Controleurs\SuperadminMotsClesControleur::class, 'index'])->name('mots_cles.index');
        Route::post('/mots-cles', [\App\Modules\Admin\Controleurs\SuperadminMotsClesControleur::class, 'ajouter'])->name('mots_cles.ajouter');
        Route::delete('/mots-cles/{motCle}', [\App\Modules\Admin\Controleurs\SuperadminMotsClesControleur::class, 'retirer'])->name('mots_cles.retirer');
        Route::prefix('referentiel')->name('referentiel.')->group(function () {
            Route::get('/', [\App\Modules\Admin\Controleurs\SuperadminReferentielControleur::class, 'index'])->name('index');
            Route::get('/{code}', [\App\Modules\Admin\Controleurs\SuperadminReferentielControleur::class, 'profil'])->name('profil');
        });

        /*
         * ── Attributions ──
         *
         * Ce que le superadministrateur ouvre a une entreprise donnee, quel
         * que soit son statut. La comptabilite en fait partie : elle est
         * fermee par defaut depuis le 02/10/2026, Selflow etant vente, achat,
         * facturation et stock.
         *
         * C'est la main qu'on garde : une entreprise ne peut pas s'accorder
         * elle-meme ce qui ne lui revient pas -- `attributions` n'est pas
         * assignable en masse, et ne se lit d'aucun formulaire d'entreprise.
         */
        // ── Comptabilité des exercices antérieurs (08/10/2026) ──
        Route::prefix('exercices-anterieurs')->name('exercices_anterieurs.')->group(function () {
            Route::get('/', [\App\Modules\Admin\Controleurs\SuperadminExercicesAnterieursControleur::class, 'index'])->name('index');
            Route::post('/{demande}/valider', [\App\Modules\Admin\Controleurs\SuperadminExercicesAnterieursControleur::class, 'valider'])->name('valider');
            Route::post('/{demande}/refuser', [\App\Modules\Admin\Controleurs\SuperadminExercicesAnterieursControleur::class, 'refuser'])->name('refuser');
        });

        Route::prefix('attributions')->name('attributions.')->group(function () {
            Route::get('/', [\App\Modules\Admin\Controleurs\SuperadminAttributionControleur::class, 'index'])->name('index');
            Route::post('/{entreprise}', [\App\Modules\Admin\Controleurs\SuperadminAttributionControleur::class, 'basculer'])->name('basculer');
        });

        // ── Liaisons SELFLOW ↔ COMPTAFLOW ──
        Route::prefix('liaisons')->name('liaisons.')->group(function () {
            Route::get('/', [SuperadminLiaisonControleur::class, 'index'])->name('index');
            Route::post('/identifiants-bearer', [SuperadminLiaisonControleur::class, 'configurerBearer'])->middleware('throttle:plateforme')->name('configurer_bearer');
            Route::delete('/identifiants-bearer', [SuperadminLiaisonControleur::class, 'supprimerBearer'])->name('supprimer_bearer');
            // `lier` pointait sur une methode absente du controleur — le
            // formulaire tombait en 500 depuis un renommage. `creerComptaflow`
            // demandait au superadministrateur de choisir le mot de passe du
            // compte d'un client. Les deux chemins sont remplaces par une file
            // de demandes : la cle est delivree par Comptaflow, jamais saisie.
            Route::post('/{entreprise}/valider', [SuperadminLiaisonControleur::class, 'validerDemande'])->middleware('throttle:plateforme')->name('valider');
            Route::post('/{entreprise}/refuser', [SuperadminLiaisonControleur::class, 'refuserDemande'])->name('refuser');
            // Le renouvellement a la main, sans attendre le premier du mois :
            // un prestataire qui part, un journal retrouve sur un poste
            // partage, un doute. Limite : c'est un appel a Comptaflow.
            Route::post('/{entreprise}/renouveler-cle', [SuperadminLiaisonControleur::class, 'renouvelerLaCle'])->middleware('throttle:plateforme')->name('renouveler_cle');
            Route::delete('/{entreprise}/delierEntreprise', [SuperadminLiaisonControleur::class, 'delierEntreprise'])->name('delierEntreprise');
            Route::post('/{entreprise}/verifier', [SuperadminLiaisonControleur::class, 'verifierLiaison'])->middleware('throttle:plateforme')->name('verifier');
            // Affecter le dossier Comptaflow à un cabinet, ou à un membre du cabinet (24/11/2026).
            Route::post('/{entreprise}/cabinet', [SuperadminLiaisonControleur::class, 'affecterAuCabinet'])->middleware('throttle:plateforme')->name('affecter_cabinet');
        });

        // ── Gestion des clés FNE (DGI) ──
        // Les demandes de stickers que DC-Knowing achète pour ses clients.
        Route::prefix('stickers')->name('stickers.')->group(function () {
            Route::get('/', [\App\Modules\Admin\Controleurs\DemandeStickerControleur::class, 'superadminIndex'])->name('index');
            Route::put('/{demande}', [\App\Modules\Admin\Controleurs\DemandeStickerControleur::class, 'superadminMettreAJour'])->name('mettre_a_jour');
        });

        Route::prefix('fne')->name('fne.')->group(function () {
            Route::get('/', [\App\Modules\Admin\Controleurs\SuperadminFneControleur::class, 'index'])->name('index');
            Route::post('/{entreprise}/cle-test', [\App\Modules\Admin\Controleurs\SuperadminFneControleur::class, 'ajouterCleTest'])->name('cle_test');
            Route::post('/{entreprise}/cle-reelle', [\App\Modules\Admin\Controleurs\SuperadminFneControleur::class, 'ajouterCleReelle'])->name('cle_reelle');
            Route::post('/{entreprise}/voir-cle', [\App\Modules\Admin\Controleurs\SuperadminFneControleur::class, 'voirCle'])->name('voir_cle');
            Route::post('/{entreprise}/voir-acces', [\App\Modules\Admin\Controleurs\SuperadminFneControleur::class, 'voirAcces'])->name('voir_acces');
            Route::post('/{entreprise}/enregistrer-acces', [\App\Modules\Admin\Controleurs\SuperadminFneControleur::class, 'enregistrerAcces'])->middleware('throttle:plateforme')->name('enregistrer_acces');
            Route::delete('/{entreprise}/cle', [\App\Modules\Admin\Controleurs\SuperadminFneControleur::class, 'supprimerCle'])->name('supprimer_cle');
            Route::post('/{entreprise}/notes', [\App\Modules\Admin\Controleurs\SuperadminFneControleur::class, 'mettreAJourNotes'])->name('notes');
            // Le timbre de quittance est un réglage de la plateforme, non un
            // choix de l'entreprise : il se reporte ici, avec les clés.
            Route::post('/{entreprise}/timbre', [\App\Modules\Admin\Controleurs\SuperadminFneControleur::class, 'basculerTimbre'])->name('timbre');
            Route::post('/{entreprise}/telechargement', [\App\Modules\Admin\Controleurs\SuperadminFneControleur::class, 'basculerTelechargement'])->name('telechargement');
            Route::post('/{entreprise}/portail', [\App\Modules\Admin\Controleurs\SuperadminFneControleur::class, 'choisirPortail'])->name('portail');
            Route::post('/{entreprise}/route-normalisation', [\App\Modules\Admin\Controleurs\SuperadminFneControleur::class, 'choisirRouteNormalisation'])->name('route_normalisation');
        });

        // ── Paiements d'abonnement déclarés par référence (16/10/2026) ──
        Route::prefix('paiements')->name('paiements.')->group(function () {
            Route::get('/', [\App\Modules\Admin\Controleurs\SuperadminPaiementControleur::class, 'index'])->name('index');
            Route::put('/{paiement}', [\App\Modules\Admin\Controleurs\SuperadminPaiementControleur::class, 'traiter'])->name('traiter');
            Route::post('/entreprises/{entreprise}/prolonger', [\App\Modules\Admin\Controleurs\SuperadminPaiementControleur::class, 'prolonger'])->name('prolonger');
            Route::post('/entreprises/{entreprise}/message', [\App\Modules\Admin\Controleurs\SuperadminPaiementControleur::class, 'message'])->name('message');
        });

        // ── Configuration des passerelles de paiement ──
        Route::prefix('integrations/paiements')->name('integrations.paiements.')->group(function () {
            Route::get('/', [\App\Modules\Admin\Controleurs\SuperadminIntegrationsPaiementControleur::class, 'index'])->name('index');
            Route::post('/', [\App\Modules\Admin\Controleurs\SuperadminIntegrationsPaiementControleur::class, 'enregistrer'])->name('enregistrer');
        });

        // ── Registre des pannes et contacts de l'assistance (15/10/2026) ──
        Route::prefix('pannes')->name('pannes.')->group(function () {
            Route::get('/', [\App\Modules\Admin\Controleurs\SuperadminPanneControleur::class, 'index'])->name('index');
            Route::post('/assistance', [\App\Modules\Admin\Controleurs\SuperadminPanneControleur::class, 'assistance'])->name('assistance');
            Route::post('/hors-ligne', [\App\Modules\Admin\Controleurs\SuperadminPanneControleur::class, 'horsLigne'])->name('hors_ligne');
            Route::post('/{panne}/corriger', [\App\Modules\Admin\Controleurs\SuperadminPanneControleur::class, 'corriger'])->name('corriger');
        });

        // ── Le robot du portail FNE, en direct (23/11/2026) ──
        Route::get('/robot', [\App\Modules\Admin\Controleurs\SuperadminRobotControleur::class, 'index'])->name('robot.index');
        Route::get('/robot/donnees', [\App\Modules\Admin\Controleurs\SuperadminRobotControleur::class, 'donnees'])->name('robot.donnees');
        Route::get('/robot/retours', [\App\Modules\Admin\Controleurs\SuperadminRobotControleur::class, 'retours'])->name('robot.retours');
        Route::get('/temps-affichage', [\App\Modules\Admin\Controleurs\TempsAffichageControleur::class, 'index'])->name('temps_affichage');

        // ── Groupes d'entreprises (23/11/2026) ──
        Route::prefix('groupes')->name('groupes.')->group(function () {
            Route::get('/', [\App\Modules\Admin\Controleurs\GroupeEntreprisesControleur::class, 'index'])->name('index');
            Route::post('/', [\App\Modules\Admin\Controleurs\GroupeEntreprisesControleur::class, 'creer'])->name('creer');
            Route::post('/{groupe}', [\App\Modules\Admin\Controleurs\GroupeEntreprisesControleur::class, 'enregistrer'])->name('enregistrer');
            Route::post('/{groupe}/basculer', [\App\Modules\Admin\Controleurs\GroupeEntreprisesControleur::class, 'basculer'])->name('basculer');
            Route::delete('/{groupe}', [\App\Modules\Admin\Controleurs\GroupeEntreprisesControleur::class, 'supprimer'])->name('supprimer');
        });

        // ── Identité des entreprises, pour le support (24/11/2026) ──
        Route::get('/identites', [\App\Modules\Admin\Controleurs\IdentiteEntrepriseControleur::class, 'index'])->name('identites.index');
        Route::post('/identites/{entreprise}', [\App\Modules\Admin\Controleurs\IdentiteEntrepriseControleur::class, 'enregistrer'])->name('identites.enregistrer');

        // ── Selflow sur mesure (23/11/2026) ──
        Route::prefix('sur-mesure')->name('sur_mesure.')->group(function () {
            Route::get('/', [\App\Modules\Admin\Controleurs\EspaceSurMesureControleur::class, 'index'])->name('index');
            Route::get('/procedure', [\App\Modules\Admin\Controleurs\EspaceSurMesureControleur::class, 'procedure'])->name('procedure');
            Route::get('/{entreprise}', [\App\Modules\Admin\Controleurs\EspaceSurMesureControleur::class, 'modifier'])->name('modifier');
            Route::post('/{entreprise}', [\App\Modules\Admin\Controleurs\EspaceSurMesureControleur::class, 'enregistrer'])->name('enregistrer');
            Route::post('/{entreprise}/verifier', [\App\Modules\Admin\Controleurs\EspaceSurMesureControleur::class, 'verifier'])->name('verifier');
            Route::post('/{entreprise}/serveur/{action}', [\App\Modules\Admin\Controleurs\EspaceSurMesureControleur::class, 'serveur'])
                ->whereIn('action', ['sous_domaine', 'domaine', 'ssl'])->name('serveur');
            Route::get('/{entreprise}/apercu/{page}', [\App\Modules\Admin\Controleurs\EspaceSurMesureControleur::class, 'apercu'])
                ->whereIn('page', ['accueil', 'connexion'])->name('apercu');
        });

        // ── Demandes de démo de la page d'accueil (23/11/2026) ──
        Route::prefix('demos')->name('demos.')->group(function () {
            Route::get('/', [\App\Modules\Admin\Controleurs\DemoControleur::class, 'index'])->name('index');
            Route::post('/deposer', [\App\Modules\Admin\Controleurs\DemoControleur::class, 'deposer'])->name('deposer');
            Route::post('/appel', [\App\Modules\Admin\Controleurs\DemoControleur::class, 'reglerAppel'])->name('appel');
            Route::post('/{demande}/transmettre', [\App\Modules\Admin\Controleurs\DemoControleur::class, 'transmettre'])->name('transmettre');
        });

        // ── Vitrine publique (contenu de la page de presentation) ──
        Route::prefix('vitrine')->name('vitrine.')->group(function () {
            Route::get('/', [\App\Modules\Admin\Controleurs\VitrineControleur::class, 'index'])->name('index');

            Route::post('/sections', [\App\Modules\Admin\Controleurs\VitrineControleur::class, 'creerSection'])->name('sections.creer');
            Route::put('/sections/{section}', [\App\Modules\Admin\Controleurs\VitrineControleur::class, 'modifierSection'])->name('sections.modifier');
            Route::post('/sections/{section}/basculer', [\App\Modules\Admin\Controleurs\VitrineControleur::class, 'basculerSection'])->name('sections.basculer');
            Route::delete('/sections/{section}', [\App\Modules\Admin\Controleurs\VitrineControleur::class, 'supprimerSection'])->name('sections.supprimer');

            Route::post('/sections/{section}/cartes', [\App\Modules\Admin\Controleurs\VitrineControleur::class, 'creerCarte'])->name('cartes.creer');
            Route::post('/cartes/{carte}', [\App\Modules\Admin\Controleurs\VitrineControleur::class, 'modifierCarte'])->name('cartes.modifier');
            Route::post('/cartes/{carte}/basculer', [\App\Modules\Admin\Controleurs\VitrineControleur::class, 'basculerCarte'])->name('cartes.basculer');
            Route::delete('/cartes/{carte}', [\App\Modules\Admin\Controleurs\VitrineControleur::class, 'supprimerCarte'])->name('cartes.supprimer');
        });

        // ── Secteurs & Modules (Configuration plateforme) ──
        Route::prefix('secteurs-modules')->name('secteurs_modules.')->group(function () {
            Route::get('/', [\App\Modules\Admin\Controleurs\SuperadminControleur::class, 'secteursModules'])->name('index');
            Route::post('/', [\App\Modules\Admin\Controleurs\SuperadminControleur::class, 'sauvegarderSecteursModules'])->name('sauvegarder');
        });
    });

// ───────────────────────────────────────────────────────────────────────
// Routes pour l'interface Caissier (Point de Vente)
// ───────────────────────────────────────────────────────────────────────
Route::prefix('caissier')
    ->middleware(['auth', 'role:admin,caissier', 'caissier.acces', 'habilitation', 'apercu.readonly', 'periode', 'abonnement.actif', 'piece.unique', 'piece.du_site'])
    ->name('caissier.')
    ->group(function () {
        // Le tableau de bord du caissier est l'écran de caisse/nouvelle vente
        Route::get('/', [VenteControleur::class, 'nouvelle'])->name('tableau_de_bord');

        // Les passages en salon pour le caissier du salon (01/12/2026, FOR MEN).
        Route::prefix('passages')->name('passages.')->group(function () {
            Route::get('/', [\App\Modules\Admin\Controleurs\PassageControleur::class, 'index'])->name('index');
            Route::post('/', [\App\Modules\Admin\Controleurs\PassageControleur::class, 'creer'])->name('creer');
            Route::get('/regler', [\App\Modules\Admin\Controleurs\PassageControleur::class, 'regler'])->name('regler');
            Route::post('/encaisser', [\App\Modules\Admin\Controleurs\PassageControleur::class, 'encaisser'])->name('encaisser');
            Route::get('/{passage}', [\App\Modules\Admin\Controleurs\PassageControleur::class, 'voir'])->whereNumber('passage')->name('voir');
            Route::post('/{passage}/lignes', [\App\Modules\Admin\Controleurs\PassageControleur::class, 'ajouterLigne'])->name('lignes.ajouter');
            Route::put('/{passage}/lignes/{ligne}', [\App\Modules\Admin\Controleurs\PassageControleur::class, 'modifierLigne'])->name('lignes.modifier');
            Route::delete('/{passage}/lignes/{ligne}', [\App\Modules\Admin\Controleurs\PassageControleur::class, 'supprimerLigne'])->name('lignes.supprimer');
            Route::post('/{passage}/annuler', [\App\Modules\Admin\Controleurs\PassageControleur::class, 'annuler'])->name('annuler');
        });

        Route::prefix('ventes')->name('ventes.')->group(function () {
            Route::get('/nouvelle', [VenteControleur::class, 'nouvelle'])->name('nouvelle');
            // Les brouillons de vente (24/11/2026).
            Route::get('/brouillons', [\App\Modules\Admin\Controleurs\BrouillonVenteControleur::class, 'index'])->name('brouillons');
            Route::post('/brouillons', [\App\Modules\Admin\Controleurs\BrouillonVenteControleur::class, 'enregistrer'])->name('brouillons.enregistrer');
            Route::delete('/brouillons/{brouillon}', [\App\Modules\Admin\Controleurs\BrouillonVenteControleur::class, 'supprimer'])->name('brouillons.supprimer');
            Route::get('/brouillons/{brouillon}', [\App\Modules\Admin\Controleurs\BrouillonVenteControleur::class, 'voir'])->name('brouillons.voir');
            Route::post('/brouillons/facturer', [\App\Modules\Admin\Controleurs\BrouillonVenteControleur::class, 'facturerLot'])->name('brouillons.facturer_lot');
            Route::post('/brouillons/{brouillon}/facturer', [\App\Modules\Admin\Controleurs\BrouillonVenteControleur::class, 'facturer'])->name('brouillons.facturer');
            Route::post('/{vente}/dupliquer', [\App\Modules\Admin\Controleurs\BrouillonVenteControleur::class, 'dupliquer'])->name('dupliquer');
            // La dernière facture du vendeur, pour qui n'a pas la liste (20/10/2026).
            Route::get('/derniere-facture', [VenteControleur::class, 'derniereFacture'])->name('derniere');
            Route::post('/enregistrer', [VenteControleur::class, 'enregistrer'])->name('enregistrer');
            Route::get('/factures', [VenteControleur::class, 'factures'])->name('factures');
            // Le relevé FNE est aussi accessible au caissier habilité.
            Route::post('/factures/fne/actualiser', [\App\Modules\Admin\Controleurs\FneDashboardControleur::class, 'actualiserVentes'])->name('factures.fne.actualiser');
            Route::get('/factures/fne/actualiser/statut', [\App\Modules\Admin\Controleurs\FneDashboardControleur::class, 'statutActualisationVentes'])->name('factures.fne.actualiser.statut');

            Route::get('/facture/{vente}', [VenteControleur::class, 'imprimer'])->name('imprimer');
            Route::get('/facture/{vente}/ticket', [VenteControleur::class, 'imprimerTicket'])->name('ticket');
            // Le PDF veritable, etabli cote serveur. Deux adresses distinctes de
            // l'affichage : ce qu'elles rendent est un fichier, pas une page.
            Route::get('/facture/{vente}/pdf', [VenteControleur::class, 'pdf'])->name('pdf');
            Route::get('/facture/{vente}/ticket/pdf', [VenteControleur::class, 'pdfTicket'])->name('ticket.pdf');
            // Conversion reçu <-> facture, dans les deux sens
            Route::post('/{vente}/convertir-piece', [VenteControleur::class, 'convertirPiece'])->name('convertir_piece');
            Route::get('/{vente}/modifier', [VenteControleur::class, 'modifierFormulaire'])->name('modifier');
            Route::put('/{vente}/modifier', [VenteControleur::class, 'enregistrerModification'])->name('modifier.enregistrer');
            // Les deux boutons de la page d'un devis et d'une commande : ils
            // existaient seulement sous `admin.`, et le caissier habilité aux
            // factures voyait des boutons qui lui répondaient 403.
            Route::post('/{vente}/confirmer', [VenteControleur::class, 'confirmerCommande'])->name('confirmer');
            Route::post('/{vente}/facturer', [VenteControleur::class, 'facturer'])->name('facturer');
            Route::post('/{vente}/normaliser', [VenteControleur::class, 'normaliser'])->name('normaliser');
            Route::post('/{vente}/annuler', [VenteControleur::class, 'annuler'])->name('annuler');
            Route::post('/{vente}/annuler-commande', [VenteControleur::class, 'annulerCommande'])->name('annuler_commande');
            // Workflow Devis → Commande → Facture
            Route::post('/{vente}/envoyer', [VenteControleur::class, 'envoyer'])->name('envoyer');
            Route::post('/{vente}/convertir-commande', [VenteControleur::class, 'convertirEnCommande'])->name('convertir.commande');
            Route::post('/{vente}/convertir-facture', [VenteControleur::class, 'convertirEnFacture'])->name('convertir.facture');
            // Ce qui rend un devis opposable : son terme, et l'accord du client
            Route::post('/{vente}/accepter', [VenteControleur::class, 'accepterOffre'])->name('accepter');
            Route::post('/{vente}/prolonger', [VenteControleur::class, 'prolongerOffre'])->name('prolonger');
            Route::delete('/{vente}/supprimer', [VenteControleur::class, 'supprimer'])->name('supprimer');
            // Bon de Livraison
            Route::get('/{vente}/livraison/creer', [BonLivraisonControleur::class, 'creerDepuisBC'])->name('livraison.creer');
            Route::post('/{vente}/livraison/enregistrer', [BonLivraisonControleur::class, 'enregistrer'])->name('livraison.enregistrer');
            Route::get('/livraisons', [BonLivraisonControleur::class, 'index'])->name('livraisons');
            Route::get('/livraison/{bl}', [BonLivraisonControleur::class, 'imprimer'])->name('livraison.voir');
            Route::post('/livraison/{bl}/livrer', [BonLivraisonControleur::class, 'marquerLivre'])->name('livraison.livrer');
            Route::post('/livraison/{bl}/facturer', [BonLivraisonControleur::class, 'convertirEnFacture'])->name('livraison.facturer');
        });

        // Créances & règlements (20/10/2026) : de la trésorerie, et non des
        // livres — ni comptabilité ouverte ni module « comptabilité » exigés.
        // Le même écran dans l'espace caissier : qui a le droit l'y trouve.
        Route::prefix('comptabilite')->name('comptabilite.')->group(function () {
            Route::get('/creances', [\App\Modules\Admin\Controleurs\ComptabiliteControleur::class, 'creances'])->name('creances');
            Route::get('/tiers/{type}/{id}', [\App\Modules\Admin\Controleurs\ComptabiliteControleur::class, 'releveTiers'])->name('releve_tiers');
            Route::post('/reglement', [\App\Modules\Admin\Controleurs\ComptabiliteControleur::class, 'enregistrerReglement'])->name('enregistrer_reglement');
            Route::post('/soldes-de-depart', [\App\Modules\Admin\Controleurs\ComptabiliteControleur::class, 'enregistrerSoldeInitial'])->name('soldes_initiaux.enregistrer');
            Route::delete('/soldes-de-depart/{solde}', [\App\Modules\Admin\Controleurs\ComptabiliteControleur::class, 'supprimerSoldeInitial'])->name('soldes_initiaux.supprimer');
        });

        Route::prefix('stock')->name('stock.')->group(function () {
            Route::get('/', [StockControleur::class, 'index'])->name('index');
            Route::get('/mouvements', [StockControleur::class, 'mouvements'])->name('mouvements');
        });

        Route::prefix('tresorerie')->name('tresorerie.')->group(function () {
            Route::get('/encaissements', [TresorerieControleur::class, 'encaissements'])->name('encaissements');
        });

        // ── Banques ──
        Route::post('/banques/creer', [TresorerieControleur::class, 'creerBanqueAjax'])->name('banques.creer');
    });

// L'adresse peut aussi être ouverte directement depuis le bandeau ou les favoris.
// Le GET ne fait que terminer une incarnation déjà ouverte : il ne permet jamais
// d'entrer dans l'espace d'une entreprise. Le POST reste utilisé par le formulaire.
Route::get('/assistance/quitter', [\App\Modules\Admin\Controleurs\SuperadminSwitchControleur::class, 'quitter'])
    ->middleware('auth')
    ->name('assistance.quitter.lien');

// Revenir au superadmin après une assistance (19/10/2026). Hors du groupe
// superadmin : on y arrive connecté sous le compte du client. Le contrôleur
// refuse quiconque n'a pas d'incarnation ouverte en session.
Route::post('/assistance/quitter', [\App\Modules\Admin\Controleurs\SuperadminSwitchControleur::class, 'quitter'])
    ->middleware('auth')
    ->name('assistance.quitter');

Route::post('/notifications/tout-lire', [\App\Modules\Admin\Controleurs\NotificationControleur::class, 'toutLire'])
    ->middleware('auth')
    ->name('notifications.tout_lire');

Route::post('/notifications/{notification}/lire', [\App\Modules\Admin\Controleurs\NotificationControleur::class, 'marquerLue'])
    ->middleware('auth')
    ->name('notifications.lire');
