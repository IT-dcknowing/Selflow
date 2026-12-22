<?php

namespace App\Modules\Admin\Controleurs;

use App\Modules\Admin\Modeles\Achat;
use App\Modules\Admin\Modeles\AchatDetail;
use App\Modules\Admin\Modeles\Fournisseur;
use App\Modules\Admin\Modeles\FneRejet;
use App\Modules\Admin\Modeles\MouvementStock;
use App\Modules\Admin\Modeles\PortailFneFactureRecue;
use App\Modules\Admin\Modeles\Produit;
use App\Modules\Admin\Modeles\TresorerieJournal;
use App\Modules\Admin\Modeles\CodeJournal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Modules\Admin\Traits\GereLesChampsFne;
use App\Modules\Admin\Traits\JournaliseActions;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use App\Jobs\NormaliserAchatBapaJob;
use App\Modules\Admin\Modeles\B2bNegotiation;
use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Regles\Appartenance;
use App\Modules\Admin\Regles\Quantite;
use App\Modules\Admin\Services\StockService;

class AchatControleur
{
    use JournaliseActions;
    use GereLesChampsFne;

    public function nouveau(): View
    {
        $entreprise  = Auth::user()->entreprise;
        $fournisseurs = Fournisseur::obtenirFournisseursPrioritaires($entreprise->id);
        // Un article rangé ne se rachète pas : le formulaire d'achat le
        // proposait encore, le filtre ne vivant que sur le catalogue.
        $produits     = Produit::where('entreprise_id', $entreprise->id)
            ->selectionnables()
            ->orderBy('nom')
            ->get();
        // Repli sur un point de vente EXISTANT plutot que sur un « Siege » cree
        // a la volee : un point de vente inconnu de la plateforme FNE fait
        // rejeter toute normalisation avec « Point of sale is invalid », et
        // l'utilisateur n'a aucun moyen de deviner qu'une fiche fantome a ete
        // creee dans son dos.
        $pointDeVenteId = session('point_de_vente_actif_id')
            ?? Auth::user()->point_de_vente_id
            ?? \App\Modules\Admin\Modeles\PointDeVente::where('entreprise_id', $entreprise->id)
                ->orderBy('id')
                ->value('id');
        $banques = CodeJournal::banques()
            ->where('entreprise_id', $entreprise->id)
            ->orderBy('intitule')
            ->get();

        // Un brouillon rouvert, ou le duplicata d'une facture (30/11/2026).
        $brouillon = \App\Modules\Admin\Controleurs\BrouillonAchatControleur::pourLAchat(request()->integer('brouillon') ?: null);

        return view('admin::achats.nouveau', compact('fournisseurs', 'produits', 'pointDeVenteId', 'banques', 'brouillon'));
    }

    public function enregistrer(Request $request): RedirectResponse
    {
        $entreprise = Auth::user()->entreprise;
        // Repli sur un point de vente EXISTANT plutot que sur un « Siege » cree
        // a la volee : un point de vente inconnu de la plateforme FNE fait
        // rejeter toute normalisation avec « Point of sale is invalid », et
        // l'utilisateur n'a aucun moyen de deviner qu'une fiche fantome a ete
        // creee dans son dos.
        $pointDeVenteId = session('point_de_vente_actif_id')
            ?? Auth::user()->point_de_vente_id
            ?? \App\Modules\Admin\Modeles\PointDeVente::where('entreprise_id', $entreprise->id)
                ->orderBy('id')
                ->value('id');

        // Sans point de vente, aucune piece ne peut etre etablie ni certifiee.
        // Mieux vaut le dire que de laisser echouer l'enregistrement sur une
        // contrainte de base de donnees.
        if (!$pointDeVenteId) {
            return back()->withErrors([
                'point_de_vente' => 'Aucun point de vente n\'est enregistré. Créez-le d\'abord, '
                    . 'en le nommant exactement comme sur votre espace FNE : la plateforme rejette '
                    . 'toute pièce dont le point de vente lui est inconnu.',
            ])->withInput();
        }

        $isBapa = $request->input('type_facture') === 'bapa';

        // L'option BAPA suit l'espace FNE : décochée, le bordereau n'existe
        // pas dans Selflow (propriétaire, 08/10/2026).
        if ($isBapa && !Auth::user()->entreprise?->bapa) {
            return back()->withInput()->withErrors([
                'type_facture' => "Le bordereau d'achat (BAPA) n'est pas activé sur votre espace FNE.",
            ]);
        }

        $request->validate([
            'fournisseur_id'             => $isBapa ? ['nullable'] : ['required', 'integer', Appartenance::a('fournisseurs', 'id')],
            'fournisseur_nom_bapa'        => $isBapa ? ['required', 'string', 'max:255'] : ['nullable'],
            'date_achat'                 => ['required', 'date'],
            'mode_paiement'              => ['nullable', 'string'], // optionnel hors bloc Facture physique/BAPA
            'numero_facture_fournisseur' => ['nullable', 'string', 'max:100'],
            // La somme tendue : elle n'est pas le décaissement, qui reste borné
            // au dû. Voir `Achat::monnaieRendue()`.
            'montant_paye'               => ['nullable', 'numeric', 'min:0'],
            'type_facture'               => ['nullable', 'string', 'in:normale,bapa'],
            'declaree_par_fournisseur'   => ['nullable', 'boolean'],
            'articles'                   => ['required', 'array', 'min:1'],
            'articles.*.produit_id'      => ['nullable', 'integer', Appartenance::a('produits', 'id')],
            'articles.*.libelle_virtuel' => ['nullable', 'string', 'max:255'],
            'articles.*.quantite'        => Quantite::physique(),
            'articles.*.prix_unitaire'   => ['required', 'numeric', 'min:0'],
            'articles.*.unite'           => ['nullable', 'string', 'max:50'],
            // L'arrivage, pour les articles suivis par lot. Une date de
            // péremption déjà passée à la réception se saisit : on reçoit
            // parfois de la marchandise courte, et la refuser ici empêcherait
            // de la constater pour la retourner.
            'articles.*.numero_lot'       => ['nullable', 'string', 'max:100'],
            'articles.*.date_peremption'  => ['nullable', 'date'],
            'articles.*.date_fabrication' => ['nullable', 'date', 'before_or_equal:today'],
        ] + self::reglesChampsFne(), [
            'fournisseur_id.required'    => 'Veuillez sélectionner un fournisseur.',
            'fournisseur_nom_bapa.required' => 'Veuillez saisir le nom du vendeur (tiers non immatriculé).',
            'articles.required'          => 'Veuillez ajouter au moins un article.',
        ] + self::messagesChampsFne());

        // Une demande de prix ou un bon de commande ne se paie pas : ce que le
        // formulaire porterait de règlement (le mode « Caisse » posé par
        // défaut, une banque, un montant saisi avant de changer de type) est
        // ignoré, et le règlement se demande à la facturation (retour de
        // production du 15/10/2026).
        if ($request->input('etape', 'Facture') !== 'Facture') {
            $request->merge([
                'mode_paiement' => null, 'montant_paye' => null, 'banque_id' => null,
                'moyen_bancaire' => null, 'reference_paiement' => null, 'mobile_money_operateur' => null,
            ]);
        }

        // Pour le mode BAPA : résoudre (ou créer) le fournisseur "tiers" à partir du nom libre
        if ($isBapa) {
            $nomTiers = trim($request->input('fournisseur_nom_bapa'));
            $fournisseurTiers = Fournisseur::firstOrCreate(
                [
                    'entreprise_id' => $entreprise->id,
                    'nom'           => $nomTiers,
                ],
                [
                    'ncc'     => null,
                    'adresse' => 'Tiers non immatriculé (BAPA)',
                ]
            );
            $request->merge(['fournisseur_id' => $fournisseurTiers->id]);
        }

        if ($request->mode_paiement === 'Banque') {
            $request->validate([
                'banque_id'          => ['required', 'integer', Appartenance::a('codes_journaux', 'id')],
                'moyen_bancaire'     => ['required', 'string', 'in:carte,virement,cheque'],
                'reference_paiement' => ['required', 'string', 'max:255'],
            ], [
                'banque_id.required'          => 'Veuillez sélectionner la banque.',
                'moyen_bancaire.required'     => 'Veuillez sélectionner le moyen de paiement bancaire.',
                'reference_paiement.required' => 'Veuillez saisir le numéro ou référence de paiement.',
            ]);
        }

        // Charger les produits du panier en une fois. Le verrou est pris dans la transaction,
        // sur les identifiants triés, pour éviter une lecture verrouillée par ligne.
        $idsProduits = collect((array) $request->input('articles', []))->pluck('produit_id')->filter()->unique()->values();
        $catalogue = $idsProduits->isEmpty() ? collect() : Produit::whereIn('id', $idsProduits)->get()->keyBy('id');

        // Un formulaire ne s'enregistre qu'une fois (urgence du 26/10/2026).
        if (!\App\Modules\Admin\Services\EnvoiUniqueService::reserver($request, 'achat')) {
            return redirect()->route('admin.achats.factures', ['etape' => $request->input('etape', 'Facture')])
                ->with('info', 'Cet achat a déjà été enregistré : le second envoi a été ignoré, aucun doublon n\'a été créé.');
        }

        try {
        $achat = DB::transaction(function () use ($request, $pointDeVenteId, $entreprise, $isBapa, $catalogue) {
            $produitsVerrouilles = $catalogue->isEmpty() ? collect() : Produit::whereIn('id', $catalogue->keys())
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            $montantHt  = 0;
            $montantTva = 0;
            $etape = $request->input('etape', 'Facture');
            $remiseTaux = self::tauxBorne($request->input('remise_taux', 0));

            // --- Calcul HT et TVA ligne par ligne depuis les taux produits ---
            //     La remise d'article s'applique avant la remise globale,
            //     comme l'exige le récapitulatif de la FNE.
            foreach ($request->articles as $article) {
                $remiseLigne = self::tauxBorne($article['remise_taux'] ?? 0);
                $ht = (float)$article['quantite'] * (float)$article['prix_unitaire'] * (1 - $remiseLigne / 100);
                $montantHt += $ht;

                // Récupérer le taux TVA du produit sélectionné.
                //
                // Un bordereau d'achat en est exempté : il constate un achat
                // auprès d'un tiers non immatriculé, qui ne facture aucune TVA.
                // Le taux du catalogue s'appliquait pourtant, et le document
                // affichait des lignes TTC sous un total annoncé « exonéré ».
                // Le payload envoyé à la FNE ne portant aucune taxe pour ce
                // type de pièce, le bordereau certifié divergeait du nôtre.
                if (!$isBapa && !empty($article['produit_id'])) {
                    $produit = $produitsVerrouilles->get((int) $article['produit_id']);
                    if (!$produit) {
                        throw (new \Illuminate\Database\Eloquent\ModelNotFoundException())->setModel(Produit::class, [$article['produit_id']]);
                    }
                    $tauxTva = $produit ? (float)($produit->taux_tva ?? 0) : 0;
                    if ($tauxTva > 0) {
                        $montantTva += round($ht * ($tauxTva / 100), 2);
                    }
                }
                // Pour les lignes libres (sans produit), pas de TVA automatique
            }

            // La remise globale est saisie en pourcentage (format DGI) ; son
            // équivalent en francs est conservé pour la comptabilité.
            $remise = round($montantHt * $remiseTaux / 100, 2);
            $montantHtNet = max(0, $montantHt - $remise);
            $ratio = $montantHt > 0 ? $montantHtNet / $montantHt : 0;
            $montantTva = round($montantTva * $ratio, 2);

            $montantTtc = $montantHtNet + $montantTva;

            // Déterminer le mode de paiement final. Sans mode saisi, une
            // facture se règle en caisse comme avant ; une demande de prix ou
            // une commande, elle, n'a rien réglé : elle part à crédit, et le
            // règlement se demande à la facturation.
            $modePaiementFinal = $request->input('mode_paiement') ?: ($etape === 'Facture' ? 'Caisse' : 'Crédit');
            if ($request->mode_paiement === 'Banque' && $request->filled('banque_id')) {
                $codeJournal = CodeJournal::where('entreprise_id', Auth::user()->entreprise_id)->findOrFail($request->banque_id);
                $modePaiementFinal = 'Banque : ' . $codeJournal->intitule;
            }
            // Le mobile money choisi parmi les comptes de l'entreprise : il porte
            // son journal et son compte (16/10/2026 — il partait en caisse).
            if ($request->mode_paiement === 'Mobile Money' && $request->filled('mobile_money_journal_id')) {
                $journalMobile = CodeJournal::mobileMoney()->where('entreprise_id', Auth::user()->entreprise_id)->findOrFail($request->mobile_money_journal_id);
                $modePaiementFinal = 'Mobile Money : ' . $journalMobile->intitule;
                $request->merge(['mobile_money_operateur' => $journalMobile->code]);
            }

            // Générer le numéro de facture INTERNE (référentiel système)
            $numero = \App\Modules\Admin\Services\NumerotationService::genererNumeroAchat($entreprise->id, $etape);

            // Numéro de facture fournisseur (saisi manuellement pour achats externes)
            $numeroFournisseur = $request->filled('numero_facture_fournisseur')
                ? trim($request->numero_facture_fournisseur)
                : null;

            // Statut de départ de l'achat : "En attente de confirmation" par défaut
            $statutInitial = ($etape === 'Facture') ? (($request->mode_paiement === 'Crédit') ? 'Crédit' : 'Payé') : 'En attente de confirmation';

            // La somme tendue au fournisseur. Elle ne vaut pas décaissement :
            // ce qui sort de la caisse est borné au dû, et la différence est
            // la monnaie rendue, imprimée sur la pièce.
            $montantTendu = $request->filled('montant_paye') ? (float) $request->input('montant_paye') : 0.0;
            $plafondReglement = $montantTtc + ($isBapa
                ? \App\Modules\Admin\Services\TimbreQuittanceService::pourAchat(new Achat([
                    'type_facture' => 'bapa',
                    'montant_ttc' => $montantTtc,
                ]))
                : 0.0);
            if ($montantTendu > $plafondReglement + 0.001) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'montant_paye' => 'Le montant payé ne peut pas dépasser le montant total à payer de '
                        . number_format($plafondReglement, 0, ',', ' ') . ' F CFA.',
                ]);
            }

            $achat = Achat::create([
                'point_de_vente_id'          => $pointDeVenteId,
                'fournisseur_id'             => $request->fournisseur_id,
                'numero_facture'             => $numero,
                'numero_facture_fournisseur' => $numeroFournisseur,
                'date_achat'                 => $request->date_achat,
                'mode_paiement'              => $modePaiementFinal,
                'moyen_bancaire'             => $request->mode_paiement === 'Banque' ? $request->moyen_bancaire : null,
                'reference_paiement'         => $request->mode_paiement === 'Banque' ? $request->reference_paiement : null,
                'mobile_money_operateur'     => $request->mode_paiement === 'Mobile Money' ? $request->mobile_money_operateur : null,
                'devise'                     => $request->devise ?: 'XOF',
                'taux_change'                => ($request->devise && $request->devise !== 'XOF') ? floatval($request->taux_change) : null,
                'montant_ht'                 => $montantHt,
                'montant_tva'                => $montantTva,
                'montant_ttc'                => $montantTtc,
                'montant_recu'               => $montantTendu > 0 ? $montantTendu : null,
                'remise'                     => $remise,
                'remise_taux'                => $remiseTaux,
                'statut'                     => $statutInitial,
                'etape'                      => $etape,
                'type_facture'               => $request->input('type_facture', 'normale'),
                // La question ne vaut que pour une facture fournisseur : un
                // bordereau est émis par nous, une commande ne s'écrit pas.
                'declaree_par_fournisseur'   => !$isBapa && $request->input('etape', 'Facture') === 'Facture' && $request->filled('declaree_par_fournisseur')
                    ? $request->boolean('declaree_par_fournisseur') : null,
                'est_rne'                    => $request->boolean('est_rne'),
                'numero_rne'                 => $request->boolean('est_rne') ? trim($request->input('numero_rne')) : null,
            ]);

            // `enregistrerTaxesSurTtc()` etait appelee ici. Elle ecrivait dans
            // `achat_taxes`, que rien ne relisait : ni le payload du bordereau
            // d'achat -- qui ne transmet aucune taxe, et dont la conformite est
            // gelee --, ni la comptabilite, ni le document imprime. La taxe
            // saisie gonflait le total a l'ecran sans entrer dans aucun montant
            // enregistre. Table et bloc de saisie retires le 24/08/2026.

            foreach ($request->articles as $article) {
                $produit = !empty($article['produit_id']) ? $produitsVerrouilles->get((int) $article['produit_id']) : null;
                if (!empty($article['produit_id']) && !$produit) {
                    throw (new \Illuminate\Database\Eloquent\ModelNotFoundException())->setModel(Produit::class, [$article['produit_id']]);
                }
                $remiseLigne = self::tauxBorne($article['remise_taux'] ?? 0);
                $ht      = (float)$article['quantite'] * (float)$article['prix_unitaire'] * (1 - $remiseLigne / 100);
                // Exonération du bordereau d'achat : voir le calcul du total.
                $tvaDeLigne = 0;
                if (!$isBapa && $produit) {
                    $tauxTvaProduit = (float)($produit->taux_tva ?? 0);
                    if ($tauxTvaProduit > 0) {
                        $tvaDeLigne = round($ht * ($tauxTvaProduit / 100), 2);
                    }
                }

                $detail = AchatDetail::create([
                    'achat_id'       => $achat->id,
                    'produit_id'     => $produit ? $produit->id : null,
                    'reference_produit' => $produit?->reference,
                    'libelle_virtuel'=> $produit ? null : ($article['libelle_virtuel'] ?? 'Saisie libre'),
                    'quantite'       => $article['quantite'],
                    'unite'          => $article['unite'] ?? 'Unité',
                    'prix_unitaire'  => $article['prix_unitaire'],
                    'remise_taux'    => $remiseLigne,
                    'montant_tva'    => $tvaDeLigne,
                    'montant_ttc'    => $ht + $tvaDeLigne,
                ]);

                // Instantané des taxes personnalisées du produit sur la ligne
                self::copierTaxesProduitSurLigne($detail, $produit);

                // Augmenter le stock + mouvement uniquement si Facture et stockable
                if ($produit && $etape === 'Facture' && $produit->estStockable()) {
                    // Marquer la ligne comme entierement receptionnee : facturer
                    // directement vaut reception immediate, symetrique de ce que
                    // la vente au comptant fait pour la livraison.
                    //
                    // C'etait la seconde porte du meme stock : sans cette ligne,
                    // la commande restait dans la file « Receptions a traiter »
                    // (StockControleur::receptions()), qui se fonde sur
                    // quantite_receptionnee, et valider la reception incrementait
                    // le stock UNE SECONDE FOIS. Rien ne l'interdisait.
                    $detail->update(['quantite_receptionnee' => $article['quantite']]);

                    StockService::entree($produit, (int) $pointDeVenteId, (float) $article['quantite'],
                        MouvementStock::RECEPTION,
                        ['piece' => $achat, 'reference' => $numero,
                         'fournisseur_id' => $achat->fournisseur_id,
                         // Le cout d'entree est le prix reellement paye, remise
                         // deduite — pas le prix de catalogue de la fiche.
                         'cout_unitaire' => self::coutDEntree($article['prix_unitaire'], $article['remise_taux'] ?? 0),
                         // L'arrivage, pour les articles suivis par lot. Sans
                         // numero, rien n'est ecrit : le service laisse passer,
                         // et l'ecart entre le stock et la somme des lots dit
                         // ce qui reste a regulariser.
                         'lot' => [
                             'numero'           => $article['numero_lot'] ?? null,
                             'date_peremption'  => $article['date_peremption'] ?? null,
                             'date_fabrication' => $article['date_fabrication'] ?? null,
                             'fournisseur_id'   => $achat->fournisseur_id,
                         ]]);
                }
            }

            // Trésorerie et Comptabilité (uniquement si Facture)
            if ($etape === 'Facture') {
                // NB (correctif) : le code précédent décaissait systématiquement le montant
                // TTC total, y compris pour un achat "Crédit" (statutInitial === 'Crédit'),
                // ce qui payait à tort une dette fournisseur censée rester impayée.
                // On ne décaisse désormais que si l'achat n'est pas à crédit.
                // Ce qui a été tendu au fournisseur, et ce qui est
                // réellement décaissé : jamais plus que le dû, timbre du
                // bordereau compris.
                $montantPaye = $statutInitial === 'Crédit' ? 0 : min(
                    $montantTendu > 0 ? $montantTendu : $achat->netAPayer(),
                    $achat->netAPayer()
                );

                // Écritures comptables : décide seule si achat comptant (aucune ligne 401)
                // ou achat à crédit (401 pour le montant non payé immédiatement).
                \App\Modules\Admin\Services\ComptabiliteService::genererEcrituresAchat(
                    $achat,
                    $montantPaye,
                    $modePaiementFinal,
                    $request->date_achat,
                    $request->mode_paiement === 'Banque' ? $request->moyen_bancaire : null,
                    $request->mode_paiement === 'Banque' ? $request->reference_paiement : null
                );

                if ($montantPaye > 0) {
                    $soldeActuel = TresorerieJournal::where('point_de_vente_id', $pointDeVenteId)
                        ->orderByDesc('created_at')->value('solde_resultat') ?? 0;

                    TresorerieJournal::create([
                        'point_de_vente_id'  => $pointDeVenteId,
                        'date_operation'     => $request->date_achat,
                        'type_operation'     => 'Décaissement',
                        'libelle'            => \App\Modules\Admin\Services\ComptabiliteService::libelleTresorerieAchat($achat),
                        'mode_paiement'      => $modePaiementFinal,
                        'moyen_bancaire'     => $request->mode_paiement === 'Banque' ? $request->moyen_bancaire : null,
                        'reference_paiement' => $request->mode_paiement === 'Banque' ? $request->reference_paiement : null,
                        'montant_entree'     => 0,
                        'montant_sortie'     => $montantPaye,
                        'solde_resultat'     => $soldeActuel - $montantPaye,
                        'reference_document' => $numero,
                    ]);
                }
            }

            return $achat;
        });
        } catch (\Throwable $e) {
            \App\Modules\Admin\Services\EnvoiUniqueService::liberer($request, 'achat');
            throw $e;
        }

        // Si c'est un achat de type BAPA, normalisation BAPA asynchrone
        // Sans situation fiscale, le bordereau s'enregistre et reste à
        // normaliser : le bouton « Normaliser » dira ce qui manque.
        if ($achat && $achat->etape === 'Facture' && $achat->type_facture === 'bapa'
            && Auth::user()->entreprise->peutNormaliser()) {
            NormaliserAchatBapaJob::dispatch($achat);
        }

        // ── Envoi B2B automatique si case cochée ──
        if ($achat && $request->input('envoyer_rfq_b2b') == '1') {
            $fournisseur = Fournisseur::findOrFail($achat->fournisseur_id);
            if (!empty($fournisseur->ncc)) {
                $fournisseurEntreprise = Entreprise::where('ncc', $fournisseur->ncc)->first();
                if ($fournisseurEntreprise && $fournisseurEntreprise->id !== $entreprise->id) {
                    \App\Modules\Admin\Services\B2bService::ouvrirDepuisAchat(
                        $achat, $fournisseurEntreprise, $request->input('masquer_prix_conseilles') == '1'
                    );
                }
            }
        }

        // Journaliser la création de l'achat
        $this->journaliser('creation_achat', 'Achat', $achat->id);

        // Le brouillon devenu achat disparaît de la liste des brouillons.
        if ($request->filled('brouillon_id') && \App\Support\Structure::aTable('brouillons_achat')) {
            \App\Modules\Admin\Modeles\BrouillonAchat::where('entreprise_id', Auth::user()->entreprise_id)->whereKey((int) $request->input('brouillon_id'))->delete();
        }

        $routeRedirect = request()->routeIs('caissier.*') ? 'caissier.achats.factures' : 'admin.achats.factures';
        $successLabel = $achat->etape === 'Facture' ? 'Achat enregistré et facture générée avec succès.' : $achat->etape . ' enregistré(e) avec succès.';
        // On revient sur la section qui porte la pièce qu'on vient d'établir.
        // Le paramètre `type` envoyé jusqu'ici ne désignait plus rien depuis le
        // retrait de l'avoir : on retombait sur la première section, où un
        // bordereau tout juste saisi ne figurait pas.
        $retour = $achat->etape === 'Facture'
            ? ['etape' => 'Facture', 'section' => $achat->estBapa() ? 'bapa' : 'enregistrees']
            : ['etape' => $achat->etape];

        return redirect()->route($routeRedirect, $retour)
            ->with('succes', $successLabel);
    }

    public function factures(): View
    {
        $entreprise = Auth::user()->entreprise;
        $pointDeVenteId = session('point_de_vente_actif_id') ?? Auth::user()->point_de_vente_id;

        $etapeActive = request('etape', 'Facture');

        /*
         * Trois natures d'achat, et une seule d'entre elles se normalise.
         *
         * Le propriétaire les a énoncées le 25/09/2026 :
         *
         *  - la **facture enregistrée** : celle qu'on saisit pour suivre une
         *    dépense. Elle ne part nulle part — c'est le fournisseur qui a
         *    certifié la sienne, si tant est qu'il l'ait fait ;
         *  - le **bordereau (BAPA)** : la seule pièce d'achat qu'un client de
         *    Selflow ait le droit de normaliser, parce que c'est lui qui
         *    l'établit, auprès d'un producteur qui n'émet rien ;
         *  - la **facture d'achat DGI** : celle que le fournisseur a certifiée
         *    et que le relevé du portail rapporte. Elle est déjà normalisée :
         *    il n'y a rien à lui faire, seulement à la rapprocher.
         *
         * Les mélanger dans un seul tableau obligeait chaque ligne à expliquer
         * ce qu'elle était, et la colonne « Normalisé (DGI) » à mentir pour les
         * deux tiers d'entre elles.
         */
        $section = request('section', 'enregistrees');
        if (!in_array($section, ['enregistrees', 'bapa', 'dgi', 'avoirs_fournisseur'], true)) {
            $section = 'enregistrees';
        }

        $baseQuery = Achat::with(['fournisseur', 'pointDeVente', 'details.produit', 'rejets'])
            ->whereHas('pointDeVente', fn($q) => $q->where('entreprise_id', $entreprise->id));

        if ($pointDeVenteId) {
            $baseQuery->where('point_de_vente_id', $pointDeVenteId);
        }

        // L'avoir fournisseur a été retiré le 25/09/2026 : la DGI ne prévoit
        // pas qu'un acheteur établisse l'avoir de son fournisseur. Les pièces
        // déjà enregistrées restent en base et sortent simplement des listes.
        $baseQuery->where(function($q) {
            $q->whereNull('type_facture')->orWhere('type_facture', '!=', 'avoir');
        });
        $baseQuery->where('etape', $etapeActive);

        if ($etapeActive === 'Facture') {
            if ($section === 'bapa') {
                // Deux chemins mènent au bordereau, et un seul se lit dans
                // `type_facture` — voir `Achat::scopeBordereaux()`.
                $baseQuery->bordereaux();
            } elseif (in_array($section, ['dgi', 'avoirs_fournisseur'], true)) {
                // Aucune pièce de Selflow ici : cette section ne montre que ce
                // que le portail a rapporté.
                $baseQuery->whereRaw('1 = 0');
            } else {
                $baseQuery->horsBordereaux();
            }
        }

        self::filtrerLesAchats($baseQuery);

        // Calcul des totaux par étape
        $compteQuery = Achat::whereHas('pointDeVente', fn($q) => $q->where('entreprise_id', $entreprise->id))
            ->where(function($q) {
                $q->whereNull('type_facture')->orWhere('type_facture', '!=', 'avoir');
            });
        if ($pointDeVenteId) {
            $compteQuery->where('point_de_vente_id', $pointDeVenteId);
        }
        
        $totaux = $compteQuery->select('etape', \Illuminate\Support\Facades\DB::raw('count(*) as total'))
            ->groupBy('etape')
            ->pluck('total', 'etape')
            ->toArray();

        $nbDP = $totaux['Demande de prix'] ?? 0;
        $nbBC = $totaux['Bon de commande'] ?? 0;
        $nbFacture = $totaux['Facture'] ?? 0;

        // Ce que chaque section porte, pour que l'onglet le dise avant qu'on
        // l'ouvre.
        $compteFactures = (clone $compteQuery)->where('etape', 'Facture');
        $nbBapa = (clone $compteFactures)->bordereaux()->count();
        $nbEnregistrees = (clone $compteFactures)->horsBordereaux()->count();
        // Le compteur de l'onglet dit ce qu'il y a à regarder, donc sans les
        // écartées : les compter ferait un nombre qui ne baisse jamais.
        $nbDgi = PortailFneFactureRecue::recues()->where('entreprise_id', $entreprise->id)
            ->where('subtype', '!=', 'refund')
            ->where('statut_rapprochement', '!=', PortailFneFactureRecue::ECARTEE)
            ->count();
        $nbAvoirsFournisseurs = PortailFneFactureRecue::query()
            ->where('entreprise_id', $entreprise->id)
            ->where('liste_portail', 'received')
            ->where('subtype', 'refund')
            ->where('statut_rapprochement', '!=', PortailFneFactureRecue::ECARTEE)
            ->count();
        $nbAvoirsFournisseursEcartees = PortailFneFactureRecue::query()
            ->where('entreprise_id', $entreprise->id)
            ->where('liste_portail', 'received')
            ->where('subtype', 'refund')
            ->where('statut_rapprochement', PortailFneFactureRecue::ECARTEE)
            ->count();
        $nbEcartees = PortailFneFactureRecue::recues()->where('entreprise_id', $entreprise->id)
            ->where('subtype', '!=', 'refund')
            ->where('statut_rapprochement', PortailFneFactureRecue::ECARTEE)
            ->count();

        $achats = $baseQuery->latest()->latest('id')->paginate(20)->withQueryString();

        // `$facturesDispo` servait au modal « Créer une facture d'avoir »,
        // retiré le 25/09/2026. La vue ne la lit plus : elle sort aussi d'ici.

        // Les factures que la DGI détient pour l'entreprise et que Selflow n'a
        // pas encore rattachées à un achat.
        //
        // Elles n'apparaissaient que sur `/admin/achats/factures-recues`, un
        // écran séparé que rien n'obligeait à ouvrir : une facture certifiée par
        // un fournisseur pouvait rester des semaines sans être rapprochée, alors
        // que l'écran des factures d'achat était consulté tous les jours.
        //
        // **Le filtre par point de vente ne s'y applique pas**, et ce n'est pas
        // un oubli : le portail ne dit pas à quel site de l'entreprise une
        // facture reçue se rattache — ses champs `clientEstablishment` et
        // `clientPointOfSale` décrivent l'émetteur, comme `FneService` envoie
        // les nôtres quand c'est nous qui émettons. Les masquer sous prétexte
        // qu'elles n'ont pas de site les rendrait invisibles partout, et
        // personne ne les rapprocherait jamais. Le site leur vient de l'achat
        // auquel on les rattache.
        //
        // Cet écran ne totalise aucun montant : les y faire figurer ne fausse
        // donc aucun cumul, contrairement à l'écran FNE qui, lui, les écarte
        // dès qu'un site précis est demandé.
        //
        // Par pages de vingt, comme les autres listes (22/12/2026) : elles
        // s'affichaient toutes à la fois, et chaque ligne cherche dans la base
        // l'achat auquel la rattacher. Trois mille factures reçues faisaient
        // donc des milliers de recherches à chaque ouverture.
        $facturesPortail = new \Illuminate\Pagination\LengthAwarePaginator([], 0, 20);
        if ($etapeActive === 'Facture' && in_array($section, ['dgi', 'avoirs_fournisseur'], true)) {
            // **Toutes**, et non les seules non rattachées. L'écran séparé
            // `/admin/achats/factures-recues` était jusqu'ici le seul endroit
            // où revoir une facture déjà rapprochée ou écartée, et donc le seul
            // où l'on pouvait revenir sur l'une ou sur l'autre. En les montrant
            // toutes ici, cet écran n'a plus de raison d'être.
            /*
             * Ce qu'on a mis de côté ne revient pas chaque jour.
             *
             * L'écran séparé avait un filtre par statut ; il portait seul la
             * possibilité de revenir sur un écartement. La section le reprend :
             * par défaut elle montre ce qui vit — à rapprocher et rattachées —,
             * et `?statut=ecartees` rend ce qu'on a mis de côté, avec le geste
             * qui l'en sort. Sans ce filtre, écarter n'aurait plus aucun effet.
             */
            $ecarteesSeules = request('statut') === 'ecartees';

            $facturesPortail = PortailFneFactureRecue::recues()->where('entreprise_id', $entreprise->id)
                ->when(
                    $section === 'avoirs_fournisseur',
                    fn ($q) => $q->where('liste_portail', 'received')->where('subtype', 'refund'),
                    fn ($q) => $q->where('subtype', '!=', 'refund')
                )
                ->when(
                    $ecarteesSeules,
                    fn ($q) => $q->where('statut_rapprochement', PortailFneFactureRecue::ECARTEE),
                    fn ($q) => $q->where('statut_rapprochement', '!=', PortailFneFactureRecue::ECARTEE)
                )
                // Le site retenu, plus celles que personne n'a encore rangées.
                // Les secondes n'appartiennent à aucun site : les masquer les
                // rendrait invisibles sous tous, et personne ne les affecterait
                // jamais. Les premières, elles, encombreraient la vue d'un site
                // qui ne les a pas supportées.
                ->when($pointDeVenteId, fn ($q) => $q->where(function ($qs) use ($pointDeVenteId) {
                    $qs->where('point_de_vente_id', $pointDeVenteId)
                       ->orWhereNull('point_de_vente_id');
                }))
                ->when(request()->filled('recherche'), function ($q) {
                    $recherche = request('recherche');
                    $q->where(function ($qr) use ($recherche) {
                        $qr->where('reference', 'like', "%{$recherche}%")
                           ->orWhere('emetteur_nom', 'like', "%{$recherche}%")
                           ->orWhere('emetteur_ncc', 'like', "%{$recherche}%");
                    });
                })
                // « Non normalisée » n'a pas de sens pour une pièce que la DGI
                // détient : le filtre ne la retient que du côté « normalisée ».
                ->when(request('dgi_filtre') === 'non', fn ($q) => $q->whereRaw('1 = 0'))
                ->when(request()->filled('date_debut'), fn ($q) => $q->whereDate('date_facture', '>=', request('date_debut')))
                ->when(request()->filled('date_fin'), fn ($q) => $q->whereDate('date_facture', '<=', request('date_fin')))
                ->with(['lignes', 'pointDeVente'])
                ->orderByDesc('date_facture')
                ->orderByDesc('id')
                ->paginate(20)
                ->withQueryString();
        }

        // Pour le sélecteur de site des factures du portail. Chargés une fois
        // plutôt qu'à chaque ligne.
        $sitesDisponibles = $facturesPortail->isEmpty()
            ? collect()
            : \App\Modules\Admin\Modeles\PointDeVente::where('entreprise_id', $entreprise->id)
                ->orderBy('nom')->get();

        // Pour les avoirs fournisseurs, la référence de la facture d'origine
        // n'est pas toujours fournie par l'API FNE. On présente alors les achats
        // du même fournisseur afin que l'utilisateur choisisse explicitement
        // la pièce à laquelle rattacher l'avoir — sans rapprochement hasardeux.
        $achatsCandidatsParFournisseur = collect();
        if ($section === 'avoirs_fournisseur' && $facturesPortail->isNotEmpty()) {
            $fournisseursIds = $facturesPortail
                ->map(fn (PortailFneFactureRecue $piece) => $piece->fournisseurProbable()?->id)
                ->filter()
                ->unique()
                ->values();

            if ($fournisseursIds->isNotEmpty()) {
                $achatsCandidatsParFournisseur = Achat::query()
                    ->with('fournisseur')
                    ->whereIn('fournisseur_id', $fournisseursIds)
                    ->where('etape', 'Facture')
                    ->where(fn ($q) => $q->whereNull('type_facture')->orWhereNotIn('type_facture', ['avoir', 'bapa']))
                    ->where(fn ($q) => $q->whereNull('statut')->orWhereNotIn('statut', ['Annulée', 'Annulé']))
                    ->whereHas('pointDeVente', fn ($q) => $q->where('entreprise_id', $entreprise->id))
                    ->orderByDesc('date_achat')
                    ->get()
                    ->groupBy('fournisseur_id');
            }
        }

        // Les KPI des factures d'achat (19/10/2026), sur le site et les filtres
        // affichés (tous, depuis le 22/12/2026). Seul le bordereau se normalise : « non normalisées » ne
        // compte donc que les bordereaux en attente.
        $kpiFactures = [];
        if ($etapeActive === 'Facture') {
            // Une requête neuve : `$compteQuery` porte déjà un `groupBy`, qui
            // fausserait les sommes.
            $kpiBase = self::filtrerLesAchats(Achat::query())
                ->whereHas('pointDeVente', fn ($q) => $q->where('entreprise_id', $entreprise->id))
                ->when($pointDeVenteId, fn ($q) => $q->where('point_de_vente_id', $pointDeVenteId))
                ->where(fn ($q) => $q->whereNull('type_facture')->orWhere('type_facture', '!=', 'avoir'))
                ->where('etape', 'Facture');
            $mesure = fn ($requete) => ['nombre' => (clone $requete)->count(), 'montant' => (float) (clone $requete)->sum('montant_ttc')];
            $annule = ['Annulée', 'Annulé'];
            $actifs = (clone $kpiBase)->where(fn ($q) => $q->whereNull('statut')->orWhereNotIn('statut', $annule));
            $kpiFactures = [
                ['libelle' => 'Achats', 'couleur' => '#2563eb', 'icone' => 'fa-bag-shopping'] + $mesure($actifs),
                ['libelle' => 'Annulés', 'couleur' => '#dc2626', 'icone' => 'fa-ban'] + $mesure((clone $kpiBase)->whereIn('statut', $annule)),
                ['libelle' => 'Normalisés', 'couleur' => '#16a34a', 'icone' => 'fa-certificate'] + $mesure((clone $actifs)->where('normalise', true)),
                ['libelle' => 'Non normalisés', 'couleur' => '#d97706', 'icone' => 'fa-hourglass-half', 'note' => 'bordereaux en attente']
                    + $mesure((clone $actifs)->bordereaux()->where(fn ($q) => $q->where('normalise', false)->orWhereNull('normalise'))),
            ];
        }

        return view('admin::achats.factures', compact(
            'kpiFactures',
            'achats', 'etapeActive', 'section', 'nbDP', 'nbBC', 'nbFacture',
            'nbBapa', 'nbEnregistrees', 'nbDgi', 'nbAvoirsFournisseurs', 'nbAvoirsFournisseursEcartees', 'nbEcartees',
            'facturesPortail', 'sitesDisponibles', 'achatsCandidatsParFournisseur', 'entreprise'
        ));
    }

    /**
     * Les filtres de la liste (recherche, statut, DGI, période), les mêmes pour
     * le tableau et pour ses totaux (22/12/2026).
     */
    private static function filtrerLesAchats(\Illuminate\Database\Eloquent\Builder $requete): \Illuminate\Database\Eloquent\Builder
    {
        if (request()->filled('recherche')) {
            $recherche = request('recherche');
            $requete->where(function ($q) use ($recherche) {
                $q->where('numero_facture', 'like', "%{$recherche}%")
                  ->orWhere('numero_fne', 'like', "%{$recherche}%")
                  ->orWhereHas('fournisseur', fn($qf) => $qf->where('nom', 'like', "%{$recherche}%"));
            });
        }
        if (request()->filled('statut_filtre')) {
            $requete->where('statut', request('statut_filtre'));
        }
        if (request()->filled('dgi_filtre')) {
            $requete->where('normalise', request('dgi_filtre') === 'oui');
        }
        if (request()->filled('date_debut')) {
            $requete->whereDate('date_achat', '>=', request('date_debut'));
        }
        if (request()->filled('date_fin')) {
            $requete->whereDate('date_achat', '<=', request('date_fin'));
        }

        return $requete;
    }


    /**
     * La pièce d'achat, en PDF véritable — facture enregistrée ou bordereau.
     */
    public function pdf(Achat $achat, \App\Modules\Admin\Services\DocumentPdfService $pdf): \Symfony\Component\HttpFoundation\Response
    {
        abort_unless(
            $achat->pointDeVente->entreprise_id === Auth::user()->entreprise_id,
            404
        );

        $achat->load(['details.produit', 'fournisseur', 'pointDeVente.entreprise']);
        $dejaPaye = \App\Modules\Admin\Modeles\TresorerieJournal::decaissePour($achat);

        $modele = (int) request()->query('modele', 1);

        return response($pdf->achat($achat, (float) $dejaPaye, $modele), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'
                . \App\Modules\Admin\Services\DocumentPdfService::nomDuFichier($achat) . '"',
        ]);
    }

    public function imprimer(Achat $achat): View
    {
        $this->autoriserAcces($achat);
        $achat->load(['fournisseur', 'pointDeVente.entreprise', 'details.produit']);
        $dejaPaye = \App\Modules\Admin\Modeles\TresorerieJournal::decaissePour($achat);
        // Les banques, pour le règlement saisi à « Valider & Facturer ».
        $banques = CodeJournal::banques()->where('entreprise_id', Auth::user()->entreprise_id)->orderBy('intitule')->get();
        return view('admin::factures.achat', compact('achat', 'dejaPaye', 'banques'));
    }

    /**
     * Le bordereau d'achat imprimé.
     *
     * Seulement pour un bordereau, et une fois établi : le format était
     * proposé sur toute pièce d'un fournisseur sans NCC, demande de prix
     * comprise — un « bordereau » d'une opération qui n'avait pas eu lieu.
     */
    public function imprimerBapa(Achat $achat): View
    {
        $this->autoriserAcces($achat);
        abort_unless($achat->type_facture === 'bapa' && $achat->etape === 'Facture', 404);
        $achat->load(['fournisseur', 'pointDeVente.entreprise', 'details.produit']);
        $dejaPaye = \App\Modules\Admin\Modeles\TresorerieJournal::decaissePour($achat);
        return view('admin::factures.bapa', compact('achat', 'dejaPaye'));
    }

    /**
     * Le sort de la marchandise rendue au fournisseur, ligne par ligne.
     *
     * Deux cas seulement, malgré le nom du code d'origine :
     *
     * - **`reinject`** — la marchandise repart physiquement. C'est une sortie
     *   de stock. Le mot vient de l'écran des avoirs de vente, où il désigne
     *   une entrée ; sur un achat il désigne l'inverse, et c'est trompeur.
     * - **tout le reste** — avoir purement financier : remise obtenue après
     *   coup, erreur de facturation. La marchandise reste, le stock ne bouge
     *   pas.
     *
     * Le choix était consigné dans une clé `notes` que `mouvements_stock` n'a
     * pas : Eloquent la laissait tomber sans rien dire.
     */
    private static function rendreAuFournisseur(
        ?Produit $produit,
        Achat $achatOrigine,
        Achat $avoir,
        string $numAvoir,
        float $quantite,
        string $sort
    ): void {
        if (!$produit || !$produit->estStockable() || $quantite <= 0 || $sort !== 'reinject') {
            return;
        }

        $pointDeVenteId = (int) $achatOrigine->point_de_vente_id;
        $disponible = StockService::disponible($produit, $pointDeVenteId);

        if ($disponible < $quantite) {
            throw new \InvalidArgumentException(
                "Retour fournisseur impossible pour « {$produit->nom} » : stock actuel "
                . "({$disponible}) inférieur à la quantité à retourner ({$quantite}). "
                . 'Une partie a probablement déjà été revendue.'
            );
        }

        StockService::sortie($produit, $pointDeVenteId, $quantite, MouvementStock::RETOUR_FOURNISSEUR, [
            'piece'          => $avoir,
            'reference'      => $numAvoir,
            'fournisseur_id' => $achatOrigine->fournisseur_id,
        ]);
    }

    /**
     * Le coût auquel une marchandise entre en stock.
     *
     * Le prix réellement payé, remise de ligne déduite — et non
     * `produits.prix_achat`, qui est un prix de catalogue figé. C'est lui qui
     * nourrit le **CUMP** (Coût Unitaire Moyen Pondéré) et, de là, la marge et
     * la valeur du stock au bilan.
     */
    private static function coutDEntree($prixUnitaire, $remiseTaux): float
    {
        return round((float) $prixUnitaire * (1 - self::tauxBorne($remiseTaux) / 100), 4);
    }

    private function autoriserAcces(Achat $achat): void
    {
        $entrepriseId = Auth::user()->entreprise_id;
        abort_unless(
            $achat->pointDeVente->entreprise_id === $entrepriseId,
            404,
            'Accès non autorisé.'
        );
    }

    /**
     * Donne à la pièce le numéro de sa nouvelle étape.
     *
     * Côté achat, la pièce change d'étape sur place — elle reste la même
     * opération chez le même fournisseur. Elle gardait pourtant son numéro
     * `DP-` jusqu'à la facture. Le numéro suit désormais l'étape (`BCF-`, puis
     * `ACH-` ou `BA-`), et la négociation B2B qui portait l'ancien numéro le
     * suit aussi.
     */
    private static function renumeroter(Achat $achat, string $etape): void
    {
        $ancien = $achat->numero_facture;
        $nouveau = \App\Modules\Admin\Services\NumerotationService::genererNumeroAchat(
            $achat->pointDeVente->entreprise_id,
            $etape,
            $etape === 'Facture' && $achat->type_facture === 'bapa' ? 'bapa' : null,
            (int) $achat->point_de_vente_id
        );

        $achat->update(['etape' => $etape, 'numero_facture' => $nouveau]);

        B2bNegotiation::where('entreprise_client_id', $achat->pointDeVente->entreprise_id)
            ->where('reference_commande', $ancien)
            ->update(['reference_commande' => $nouveau]);
    }

    /**
     * Annuler une demande de prix ou un bon de commande fournisseur
     * (26/10/2026). Rien n'est encore reçu : ni stock ni écriture en jeu. La
     * pièce reste dans la liste, « Annulée » avec son motif, et ne s'attend
     * plus en réception. Une commande déjà reçue, même en partie, ou facturée,
     * ne s'annule pas ici.
     */
    public function annulerCommande(Request $request, Achat $achat): RedirectResponse
    {
        $this->autoriserAcces($achat);

        $donnees = $request->validate([
            'motif' => ['required', 'string', 'max:200'],
        ], ['motif.required' => 'Indiquez le motif de l\'annulation.']);

        $refus = match (true) {
            !in_array($achat->etape, ['Demande de prix', 'Bon de commande'], true) => 'Seules une demande de prix ou une commande s\'annulent ici.',
            $achat->estAnnulee() => 'Ce document est déjà annulé.',
            !$achat->rienNEstRecu() => 'Cette commande a déjà été reçue, au moins en partie : elle ne s\'annule plus.',
            default => null,
        };
        if ($refus) {
            return back()->with('erreur', $refus);
        }

        $achat->forceFill(['statut' => Achat::STATUT_ANNULEE]
            + (\App\Support\Structure::aColonne('achats', 'motif_annulation') ? ['motif_annulation' => $donnees['motif']] : []))
            ->save();

        return back()->with('succes', $achat->etape . ' ' . $achat->numero_facture . ' annulé(e).');
    }

    public function confirmerCommande(Achat $achat): RedirectResponse
    {
        $this->autoriserAcces($achat);
        if ($achat->estAnnulee()) {
            return back()->with('erreur', 'Cette demande de prix est annulée.');
        }
        if ($achat->etape !== 'Demande de prix') {
            return back()->with('info', 'Le document n\'est pas à l\'étape Demande de prix.');
        }

        DB::transaction(fn () => self::renumeroter($achat, 'Bon de commande'));

        return back()->with('succes', 'Commande fournisseur confirmée : ' . $achat->fresh()->numero_facture . '.');
    }

    /**
     * « Valider & Facturer » une commande fournisseur.
     *
     * - n'entre en stock que ce que la file des réceptions n'a pas déjà fait
     *   entrer : une réception partielle suivie de la facture faisait entrer
     *   la marchandise deux fois ;
     * - le règlement se demande (mode et montant) ; sans réponse, la facture
     *   part à crédit. Le mode « Caisse » posé par défaut à la saisie de la
     *   commande décaissait un paiement que personne n'avait saisi ;
     * - la certification d'un bordereau ne part que pour un bordereau, et non
     *   pour tout fournisseur sans NCC.
     */
    public function facturer(Request $request, Achat $achat): RedirectResponse
    {
        $this->autoriserAcces($achat);
        if ($achat->estAnnulee()) {
            return back()->with('erreur', 'Cette commande est annulée : elle ne se facture pas.');
        }
        if ($achat->etape === 'Facture') {
            return back()->with('info', 'Cette facture est déjà validée.');
        }
        if ($achat->etape !== 'Bon de commande') {
            return back()->with('erreur', 'Confirmez d\'abord la commande : une demande de prix ne se facture pas.');
        }

        $request->validate([
            'mode_paiement'      => ['nullable', 'string', 'max:50'],
            'montant_paye'       => ['nullable', 'numeric', 'min:0'],
            'banque_id'          => ['required_if:mode_paiement,Banque', 'nullable', 'integer', Appartenance::a('codes_journaux', 'id')],
            'moyen_bancaire'     => ['required_if:mode_paiement,Banque', 'nullable', 'string', 'in:carte,virement,cheque'],
            'reference_paiement' => ['required_if:mode_paiement,Banque', 'nullable', 'string', 'max:255'],
            'declaree_par_fournisseur' => ['nullable', 'boolean'],
        ]);

        $mode = $request->input('mode_paiement') ?: 'Crédit';
        $estBanque = $mode === 'Banque';

        DB::transaction(function () use ($achat, $request, $mode, $estBanque) {
            $modeFinal = $mode;
            if ($estBanque && $request->filled('banque_id')) {
                $journal = CodeJournal::where('entreprise_id', Auth::user()->entreprise_id)->findOrFail($request->banque_id);
                $modeFinal = 'Banque : ' . $journal->intitule;
            }

            self::renumeroter($achat, 'Facture');
            $achat->update([
                'mode_paiement'      => $modeFinal,
                'moyen_bancaire'     => $estBanque ? $request->moyen_bancaire : null,
                'reference_paiement' => $estBanque ? $request->reference_paiement : null,
                'declaree_par_fournisseur' => $achat->type_facture !== 'bapa' && $request->filled('declaree_par_fournisseur')
                    ? $request->boolean('declaree_par_fournisseur') : null,
            ]);
            $achat->refresh();

            // 1. N'entre que ce qui reste à recevoir
            foreach ($achat->details as $detail) {
                $produit = $detail->produit;
                $reste = max(0.0, round((float) $detail->quantite - (float) $detail->quantite_receptionnee, 3));
                if ($produit && $produit->estStockable() && $reste > 0) {
                    $detail->update(['quantite_receptionnee' => $detail->quantite]);

                    StockService::entree($produit, (int) $achat->point_de_vente_id, $reste,
                        MouvementStock::RECEPTION,
                        ['piece' => $achat, 'reference' => $achat->numero_facture,
                         'fournisseur_id' => $achat->fournisseur_id,
                         'cout_unitaire' => self::coutDEntree($detail->prix_unitaire, $detail->remise_taux ?? 0)]);
                }
            }

            // 2. Le règlement saisi, jamais plus que le dû
            $net = $achat->netAPayer();
            $montantPaye = 0.0;
            if ($mode !== 'Crédit') {
                $montantPaye = $request->filled('montant_paye') ? (float) $request->montant_paye : $net;
                $montantPaye = round(min(max(0.0, $montantPaye), $net), 2);
            }

            $statut = match (true) {
                $montantPaye <= 0            => 'Crédit',
                $montantPaye >= $net - 0.01  => 'Payé',
                default                      => 'Avance',
            };
            $achat->update(['statut' => $statut]);

            if ($montantPaye > 0) {
                $soldeActuel = TresorerieJournal::where('point_de_vente_id', $achat->point_de_vente_id)
                    ->orderByDesc('created_at')->value('solde_resultat') ?? 0;

                TresorerieJournal::create([
                    'point_de_vente_id'  => $achat->point_de_vente_id,
                    'date_operation'     => now()->toDateString(),
                    'type_operation'     => 'Décaissement',
                    'libelle'            => \App\Modules\Admin\Services\ComptabiliteService::libelleTresorerieAchat($achat),
                    'mode_paiement'      => $modeFinal,
                    'moyen_bancaire'     => $estBanque ? $request->moyen_bancaire : null,
                    'reference_paiement' => $estBanque ? $request->reference_paiement : null,
                    'montant_entree'     => 0,
                    'montant_sortie'     => $montantPaye,
                    'solde_resultat'     => $soldeActuel - $montantPaye,
                    'reference_document' => $achat->numero_facture,
                ]);
            }

            // 3. Écritures comptables : décide seule si achat comptant (aucune
            //    ligne 401) ou achat à crédit (401 pour le solde non payé).
            \App\Modules\Admin\Services\ComptabiliteService::genererEcrituresAchat(
                $achat,
                $montantPaye,
                $modeFinal,
                $achat->date_achat->toDateString(),
                $estBanque ? $request->moyen_bancaire : null,
                $estBanque ? $request->reference_paiement : null
            );
        });

        $achat->refresh();

        // La certification du bordereau : seulement pour un bordereau.
        if ($achat->type_facture === 'bapa' && Auth::user()->entreprise->peutNormaliser()) {
            NormaliserAchatBapaJob::dispatch($achat);
        }

        // Une facture que le fournisseur déclarera, et dont le relevé du
        // portail est déjà rattaché, passe en écriture tout de suite.
        foreach (\App\Modules\Admin\Modeles\PortailFneFactureRecue::where('achat_id', $achat->id)->get() as $recue) {
            \App\Modules\Admin\Services\EcritureFactureRecueService::synchroniser($recue);
        }

        return back()->with('succes', 'Facture d\'achat ' . $achat->numero_facture . ' validée, stock mis à jour '
            . ($achat->estInformative()
                ? '— facture déclarée par le fournisseur : l\'écriture sera passée à la réception de la facture certifiée.'
                : 'et écritures générées.'));
    }


    /**
     * Lot H : Normalisation manuelle DGI/BAPA.
     * Dispatch le job de normalisation pour un achat non encore normalisé.
     */
    public function normaliser(Achat $achat): RedirectResponse
    {
        $this->autoriserAcces($achat);

        if ($achat->normalise) {
            return back()->with('info', 'Cet achat est déjà normalisé.');
        }

        if ($achat->etape !== 'Facture') {
            return back()->with('erreur', 'Seules les factures finalisées peuvent être normalisées.');
        }

        // Seul le bordereau (BAPA) se normalise côté achat (20/10/2026) : une
        // facture d'achat enregistrée a été certifiée — ou non — par le
        // fournisseur, pas par vous.
        if (!$achat->estBapa()) {
            return back()->with('erreur', "{$achat->numero_facture} est une facture d'achat enregistrée, pas un bordereau : elle ne se normalise pas.");
        }

        $manquants = $achat->pointDeVente->entreprise->elementsNormalisationManquants();
        if ($manquants !== []) {
            return back()
                ->with('normalisation_impossible', $manquants)
                ->with('normalisation_impossible_piece', $achat->numero_facture);
        }

        NormaliserAchatBapaJob::dispatchSync($achat);

        $this->journaliser('normalisation_manuelle_achat', 'Achat', $achat->id);

        // Le succès se lit sur la pièce, il ne se suppose pas. Ce message
        // partait en vert quoi qu'il arrive — même quand la DGI refusait le
        // bordereau, même quand la plateforme n'avait pas répondu : un vert
        // rassurant sur un achat resté non normalisé. C'est le défaut corrigé
        // sur les ventes au lot 20 ; il vivait ici aussi.
        if ($achat->fresh()->normalise) {
            return back()->with('succes', 'La normalisation BAPA/DGI a été effectuée avec succès. Le document est maintenant normalisé.');
        }

        $rejet = FneRejet::where('piece_type', 'achat')
            ->where('piece_id', $achat->id)
            ->where('statut', FneRejet::STATUT_OUVERT)
            ->latest('id')
            ->first();

        // La plateforme n'a pas répondu : rien n'a été refusé, rien n'a été
        // examiné, et personne ne rejouera à notre place.
        if ($rejet && $rejet->estReseau()) {
            return back()
                ->with('erreur',
                    "La plateforme FNE est injoignable pour le moment : le bordereau n'a pas été "
                    . "envoyé, et la DGI n'a rien refusé. Réessayez dans un instant — le rejet "
                    . 'se refermera de lui-même dès que la pièce passera.'
                )
                ->with('erreur_action', [[
                    'url'    => route('admin.achats.normaliser', $achat),
                    'label'  => 'Réessayer',
                    'method' => 'post',
                ]]);
        }

        // Un établissement non activé sur l'espace FNE : rien à corriger dans
        // Selflow, ni orthographe ni relevé — il faut le dire tel quel.
        if ($rejet && $rejet->concernePointDeVenteInactif()) {
            return back()
                ->with('erreur', FneRejet::phrasePointDeVenteInactif($achat->pointDeVente?->nom))
                ->with('erreur_action', [[
                    'url'   => route('admin.fne.rejets'),
                    'label' => 'Voir le refus de la DGI',
                ]]);
        }

        if ($rejet && $rejet->cause === FneRejet::CAUSE_DGI) {
            \Illuminate\Support\Facades\Artisan::call('portail-fne:importer');
            $entreprise = $rejet->entreprise ?? $achat->pointDeVente?->entreprise ?? Auth::user()->entreprise;
            if ($entreprise) {
                app(\App\Modules\Admin\Services\PointsDeVentePortailService::class)->importer($entreprise);
            }

            $correcteur = app(\App\Modules\Admin\Services\CorrectionFneService::class);
            $diagnostic = app(\App\Modules\Admin\Services\DiagnosticFneService::class)->diagnostiquer($rejet);
            $rejet->update([
                'diagnostic' => $diagnostic,
                'statut'     => $rejet->statut === FneRejet::STATUT_RESOLU
                    ? FneRejet::STATUT_RESOLU
                    : FneRejet::STATUT_DIAGNOSTIQUE,
            ]);
            $rejet->refresh();

            $correctionDirecte = $correcteur->correctionApplicable($rejet);
            if ($correctionDirecte !== null) {
                $fait = $correcteur->corriger($rejet, synchrone: true);
                if ($fait !== null) {
                    $msg = ($fait['mode'] ?? 'bascule') === 'cree'
                        ? sprintf('Le point de vente « %s » a été créé automatiquement dans Selflow d\'après la DGI, et le document a été normalisé.', $fait['nouveau'])
                        : sprintf('Le document a été rattaché au point de vente « %s » et normalisé avec succès.', $fait['nouveau']);
                    return back()->with('succes', $msg);
                }
            }

            // Si plusieurs points sont déclarés au portail : afficher DIRECTEMENT la liste sélective des points de vente
            $auChoix = $correcteur->nomsAuChoix($rejet);
            if ($auChoix !== []) {
                $boutons = [];
                foreach ($auChoix as $rang => $nom) {
                    $boutons[] = [
                        'url'          => route('admin.fne.rejets.corriger_avec', ['rejet' => $rejet, 'rang' => $rang]),
                        'label'        => $nom,
                        'nom'          => $nom,
                        'action_label' => 'Activer',
                        'method'       => 'post',
                    ];
                }

                return back()
                    ->with('avertissement', "Normalisation impossible car le point de vente sélectionné n'est pas reconnu. Veuillez sélectionner ou écrire avec l'orthographe correcte le point de vente au niveau de la FNE :")
                    ->with('avertissement_action', $boutons);
            }
        }

        return back()
            ->with('avertissement', "La DGI n'a pas certifié le bordereau. Le détail du refus, et "
                . "la correction s'il y en a une à faire, sont sur l'écran des rejets FNE.")
            ->with('avertissement_action', [[
                'url'   => route('admin.fne.rejets'),
                'label' => 'Voir les rejets FNE',
            ]]);
    }

    /** Le motif du refus, le meme partout : une seule phrase a corriger le jour ou la DGI ouvrira. */
    private const AVOIR_BAPA_INTERDIT = "La DGI ne normalise pas encore l'avoir d'un bordereau d'achat "
        . "aux producteurs agricoles (BAPA) : l'operation est indisponible sur cette piece.";





    public function produitsParCategorie(): \Illuminate\Http\JsonResponse
    {
        $user = Auth::user();
        $entrepriseId = $user->entreprise_id;

        $produits = \App\Modules\Admin\Modeles\Produit::with('category')
            ->where('entreprise_id', $entrepriseId)
            ->where('statut', 'actif')
            ->get();

        $grouped = [];
        foreach ($produits as $p) {
            $catNom = $p->category ? $p->category->nom : 'Non Catégorisé';
            $grouped[$catNom][] = [
                'id' => $p->id,
                'nom' => $p->nom,
                'prix_vente' => floatval($p->prix_vente),
                'prix_achat' => floatval($p->prix_achat),
                'unite' => $p->unite ?? 'pcs',
                'est_stockable' => $p->estStockable(),
                'taux_tva' => floatval($p->taux_tva ?? 18.0),
            ];
        }

        return response()->json($grouped);
    }

    public function transmettreB2b(Achat $achat): RedirectResponse
    {
        $this->autoriserAcces($achat);
        $entreprise = Auth::user()->entreprise;

        $dejaEnvoye = B2bNegotiation::where('reference_commande', $achat->numero_facture)->exists();
        if ($dejaEnvoye) {
            return back()->with('erreur', "Cette demande a déjà été transmise en B2B.");
        }

        $fournisseur = $achat->fournisseur;
        if (!$fournisseur || empty($fournisseur->ncc)) {
            return back()->with('erreur', "Ce fournisseur n'a pas de NCC renseigné. La liaison B2B n'est pas possible.");
        }

        $fournisseurEntreprise = Entreprise::where('ncc', $fournisseur->ncc)->first();
        if (!$fournisseurEntreprise) {
            return back()->with('erreur', "Aucune entreprise sur Selflow ne correspond au NCC {$fournisseur->ncc} de ce fournisseur.");
        }

        if ($fournisseurEntreprise->id === $entreprise->id) {
            return back()->with('erreur', "Vous ne pouvez pas initier une relation commerciale B2B avec votre propre entreprise.");
        }

        $negociation = \App\Modules\Admin\Services\B2bService::ouvrirDepuisAchat($achat, $fournisseurEntreprise);

        return redirect()->route('admin.b2b.client.voir', $negociation)
            ->with('succes', $achat->etape === 'Bon de commande'
                ? 'Commande transmise au fournisseur : il la confirmera selon son stock.'
                : 'Demande de prix transmise au fournisseur.');
    }    /*
     * L'avoir fournisseur a été retiré le 25/09/2026.
     *
     * `creerAvoir()`, `creerAvoirNouveau()`, `rechercherFacturesPourAvoir()` et
     * `detailsFacturePourAvoir()` vivaient ici, avec `ecarterLesBapa()` qui ne
     * servait qu'à elles.
     *
     * **Un acheteur n'établit pas l'avoir de son fournisseur.** La DGI ne le
     * prévoit pas : la plateforme ne certifie l'avoir que du côté de celui qui
     * a émis la facture. Selflow offrait donc un document que rien ne rendait
     * opposable, et qui décrémentait pourtant les stocks.
     *
     * Les avoirs déjà enregistrés restent en base et restent lisibles : ils
     * sortent des listes, ils ne sont pas détruits. Ce qui disparaît, c'est la
     * possibilité d'en établir de nouveaux.
     */



    /**
     * Supprimer une facture saisie par erreur (30/11/2026) : l'administrateur
     * de l'entreprise seulement ; stock et écritures contre-passés,
     * règlements retirés, action tracée. Une pièce certifiée est refusée.
     */
    public function supprimerFacture(Achat $achat): RedirectResponse
    {
        abort_unless($achat->pointDeVente?->entreprise_id === Auth::user()->entreprise_id, 404);
        abort_unless(Auth::user()->role === 'admin', 403, 'Seul l\'administrateur de l\'entreprise peut supprimer une facture.');

        if ($refus = \App\Modules\Admin\Services\SuppressionPieceService::refusAchat($achat)) {
            return back()->with('erreur', $refus);
        }

        $numero = $achat->numero_facture;
        \App\Modules\Admin\Services\SuppressionPieceService::supprimerAchat($achat);

        return back()->with('succes', "Facture {$numero} supprimée : stock et écritures contre-passés, règlements retirés.");
    }
}
