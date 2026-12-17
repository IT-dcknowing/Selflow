<?php

namespace App\Modules\Admin\Controleurs;

use App\Jobs\NormaliserFactureFne;

use App\Modules\Admin\Modeles\Client;
use App\Modules\Admin\Modeles\MouvementStock;
use App\Modules\Admin\Modeles\Produit;
use App\Modules\Admin\Modeles\TresorerieJournal;
use App\Modules\Admin\Modeles\Vente;
use App\Modules\Admin\Modeles\VenteDetail;
use App\Modules\Admin\Modeles\Banque;
use App\Modules\Admin\Modeles\CodeJournal;
use App\Modules\Admin\Modeles\BonLivraison;
use App\Modules\Admin\Modeles\B2bNegotiation;
use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Admin\Modeles\PortailFneFactureRecue;
use App\Modules\Admin\Traits\GereLesChampsFne;
use App\Modules\Admin\Traits\JournaliseActions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use App\Modules\Admin\Regles\Appartenance;
use App\Modules\Admin\Regles\Quantite;
use App\Modules\Admin\Services\StockService;
use App\Modules\Admin\Services\ScraperPortailFneService;
use App\Modules\Admin\Modeles\FneRejet;
use Termwind\Components\Dd;

class VenteControleur
{
    use JournaliseActions;
    use GereLesChampsFne;

    public function nouvelle(): View
    {
        $entreprise = Auth::user()->entreprise;
        $pointDeVenteId = self::siteDeVente($entreprise);
        $clients = Client::obtenirClientsPrioritaires($entreprise->id, (int) $pointDeVenteId ?: null);
        $gestionApporteurs = $entreprise->aAttribution('apporteurs');
        // 24/11/2026 : les clients créés avant l'option ne disent pas s'ils sont
        // patients ou prestataires. Ils sont proposés des deux côtés (les
        // prestataires en tête) ; celui qu'on choisit comme prestataire le devient.
        $apporteurs = $gestionApporteurs
            ? Client::where('entreprise_id', $entreprise->id)->duSite((int) $pointDeVenteId ?: null)
                ->orderByDesc('est_apporteur')->orderBy('nom')->get()
            : collect();
        // Archiver un article, c'est dire qu'on ne le vend plus. La caisse le
        // proposait quand même : le filtre ne vivait que sur l'écran du
        // catalogue.
        $produits = Produit::where('entreprise_id', $entreprise->id)
            ->selectionnables()
            // Chaque point de vente ne propose que ses articles (20/10/2026).
            ->visiblesAuSite($pointDeVenteId)
            // Les ruptures masquées, si l'entreprise l'a réglé (26/10/2026).
            ->when($entreprise->masqueLesRupturesPour(Auth::user()), fn ($q) => $q->sansRuptureAuSite($pointDeVenteId))
            // Le prix du site se lit sur sa fiche : chargée d'un coup.
            ->with(['taxes', 'stocks'])
            ->orderBy('nom')
            ->get();

        $categories = $produits->pluck('categorie')->unique()->sort()->values();
        $banques = CodeJournal::banques()->where('entreprise_id', $entreprise->id)->orderBy('intitule')->get();

        // Un brouillon rouvert (« Passer en facture », 24/11/2026).
        $brouillon = \App\Modules\Admin\Controleurs\BrouillonVenteControleur::pourLaVente(request()->integer('brouillon') ?: null);

        // « Client divers » et les noms déjà facturés sous lui (15/12/2026).
        $clientDiversId = Client::where('entreprise_id', $entreprise->id)->where('numero_tiers', Client::NUMERO_DIVERS)->value('id');
        $nomsDivers = $clientDiversId ? Client::nomsDivers((int) $entreprise->id)->pluck('nom') : collect();

        return view('admin::ventes.nouvelle', compact('clients', 'apporteurs', 'gestionApporteurs', 'produits', 'categories', 'pointDeVenteId', 'banques', 'brouillon', 'clientDiversId', 'nomsDivers'));
    }

    public function enregistrer(Request $request): RedirectResponse
    {
        $entreprise = Auth::user()->entreprise;
        $gestionApporteurs = $entreprise->aAttribution('apporteurs');
        $pointDeVenteId = self::siteDeVente($entreprise);

        // Prestataire externe et patients (24/11/2026, option « Prestataires ») :
        // le prestataire paie ; sans lui, le patient paie ; plusieurs patients
        // sans prestataire = une facture par patient.
        // Les champs viennent du formulaire (toujours envoyés, même vides) :
        // l'API et les autres écrans, qui ne les ont pas, gardent leur logique.
        if ($gestionApporteurs && ($request->has('patients') || $request->has('prestataire_id') || $request->has('prestataire_nom'))) {
            [$prestataireId, $patients] = $this->resoudrePrestataireEtPatients($request, $entreprise, (int) $pointDeVenteId);
            if (! $prestataireId && $patients === []) {
                return back()->withInput()->with('error', 'Choisissez un prestataire externe ou saisissez au moins un patient.');
            }
            if (! $prestataireId && count($patients) > 1 && ! $request->boolean('_par_patient')) {
                return $this->uneFactureParPatient($request, $patients);
            }
            $request->merge(['apporteur_id' => $prestataireId ?: null, 'client_id' => $patients !== [] ? reset($patients) : null]);
            $request->attributes->set('patients_vente', $patients);
        }

        $request->validate(array_merge([
            'client_id' => ['nullable', 'integer', Appartenance::a('clients', 'id')],
            'apporteur_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('clients', 'id')->where('entreprise_id', $entreprise->id)->where('est_apporteur', true)],
            'mode_paiement' => ['required', 'string'],
            'articles' => ['required', 'array', 'min:1'],
            'articles.*.produit_id' => ['nullable', 'integer', Appartenance::a('produits', 'id')],
            'articles.*.libelle_virtuel' => ['nullable', 'string', 'max:255'],
            'articles.*.ajouter_catalogue' => ['nullable', 'boolean'],
            'articles.*.quantite' => Quantite::physique(),
            'articles.*.unite' => ['nullable', 'string', 'max:50'],
            'articles.*.prix_unitaire' => ['nullable', 'numeric', 'min:0'],
            'articles.*.tva' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'type_piece' => ['nullable', 'string', 'in:facture,recu'],
            // La date de la pièce commande aussi la période comptable ;
            // created_at reste l'horodatage de saisie dans la plateforme.
            'date_vente' => ['required', 'date'],
            // Un terme dans le passé ne serait pas une offre, mais une offre
            // déjà caduque au moment où on la remet au client.
            'date_validite' => ['nullable', 'date', 'after_or_equal:today'],
            'articles.*.code_tva' => ['nullable', 'string', 'in:TVA,TVAB,TVAC,TVAD'],
            'articles.*.taxes' => ['nullable', 'array'],
            'articles.*.taxes.*.nom' => ['required_with:articles.*.taxes.*.taux', 'string', 'max:100'],
            'articles.*.taxes.*.taux' => ['required_with:articles.*.taxes.*.nom', 'numeric', 'gt:0', 'max:100'],
        ], self::reglesChampsFne()), array_merge([
                'articles.required' => 'Veuillez ajouter au moins un article au panier.',
            ], self::messagesChampsFne()));

        if ($request->mode_paiement === 'Banque') {
            $request->validate([
                'banque_id' => ['required', 'integer', Appartenance::a('codes_journaux', 'id')],
                'moyen_bancaire' => ['required', 'string', 'in:carte,virement,cheque'],
                // Facultative (30/11/2026, propriétaire) : « pas d'information
                // de paiement par défaut », la référence se saisit si on l'a.
                'reference_paiement' => ['nullable', 'string', 'max:255'],
            ], [
                'banque_id.required' => 'Veuillez sélectionner la banque.',
                'moyen_bancaire.required' => 'Veuillez sélectionner le moyen de paiement bancaire.',
                'reference_paiement.required' => 'Veuillez saisir le numéro ou référence de paiement.',
            ]);
        }

        if ($request->mode_paiement !== 'Crédit') {
            $request->validate([
                // Au centime (ANO-SF-06) : 4 719,99 F se saisit tel quel.
                'montant_paye' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
            ], [
                'montant_paye.numeric' => 'Le montant payé doit être un nombre.',
                'montant_paye.min' => 'Le montant payé doit être supérieur ou égal à 0.',
                'montant_paye.decimal' => 'Le montant payé se saisit au centime près (deux décimales au plus).',
            ]);
        }

        $venteId = null;
        $etapePrevue = $request->input('etape', 'Facture');

        // Les articles de la pièce, lus une fois (audit de performance du
        // 16/10/2026) : chaque ligne était relue trois fois — 160 requêtes
        // pour une vente de dix lignes. Seuls le prix et le taux s'y lisent ;
        // le stock, lui, reste compté en base.
        $catalogue = Produit::whereIn('id', collect((array) $request->articles)->pluck('produit_id')->filter()->unique()->values()->all())
            ->get()
            ->keyBy('id');
        $produitDe = fn ($id) => $catalogue->get((int) $id) ?? Produit::findOrFail($id);

        // Vérification de disponibilité AVANT toute écriture en base : une
        // facturation (décrémentation immédiate du stock) ne doit jamais
        // pouvoir dépasser le stock réellement disponible. Un Devis ou Bon
        // de commande, eux, ne décrémentent rien et ne sont donc pas bloqués
        // ici (ils peuvent réserver plus que le stock actuel, à charge pour
        // l'utilisateur de réapprovisionner avant facturation).
        if ($etapePrevue === 'Facture') {
            foreach ($request->articles as $article) {
                if (empty($article['produit_id']))
                    continue;

                $produit = $catalogue->get((int) $article['produit_id']) ?? Produit::find($article['produit_id']);
                if (!$produit || !$produit->estStockable())
                    continue;

                $stockDisponible = $produit->stockActuel($pointDeVenteId);
                if ($stockDisponible < $article['quantite']) {
                    return back()->withInput()->with(
                        'error',
                        "❌ Stock insuffisant pour « {$produit->nom} » : disponible {$stockDisponible}, demandé {$article['quantite']}."
                        . self::ouEstLeStock($produit, (int) $pointDeVenteId)
                    );
                }

                // **Le lot le plus proche de sa date est le premier que le FEFO
                // propose** — c'est donc lui qui bloque, et il faut le dire
                // avant d'écrire quoi que ce soit. `LotService` refusera de
                // toute façon, mais par une exception : elle protège les
                // données, elle n'explique rien à l'utilisateur.
                if ($perime = self::lotPerimeEnTete($produit, $pointDeVenteId)) {
                    return back()->withInput()->with(
                        'error',
                        "❌ Le lot « {$perime->numero_lot} » de « {$produit->nom} » est périmé depuis le "
                        . $perime->date_peremption->format('d/m/Y')
                        . '. Mettez-le au rebut avant de servir ce qui suit.'
                    );
                }
            }
        }

        // Les refus levés sous le verrou du stock (une vente concurrente a pris
        // la marchandise entre la pré-vérification et ici, un lot non
        // servable) tombaient en page « Panne » : la vente semblait ne pas
        // passer, sans un mot. La transaction est annulée ; on le dit.
        // Un formulaire ne s'enregistre qu'une fois : le second envoi d'un
        // double clic s'arrête ici (urgence du 26/10/2026).
        if (!\App\Modules\Admin\Services\EnvoiUniqueService::reserver($request, 'vente')) {
            $routeListe = request()->routeIs('caissier.*') ? 'caissier.ventes.factures' : 'admin.ventes.factures';
            $retourDouble = \App\Modules\Authentification\Regles\Habilitations::ouvre(Auth::user(), $routeListe)
                ? redirect()->route($routeListe, ['etape' => $request->input('etape', 'Facture')])
                : redirect()->route((request()->routeIs('caissier.*') ? 'caissier' : 'admin') . '.ventes.nouvelle');

            return $retourDouble->with('info', 'Cette vente a déjà été enregistrée : le second envoi a été ignoré, aucun doublon n\'a été créé.');
        }

        $normalisationEcartee = false;
        try {
        DB::transaction(function () use ($request, $pointDeVenteId, &$venteId, $entreprise, &$normalisationEcartee, $produitDe, $gestionApporteurs, $catalogue) {
            // Verrouiller une seule fois chaque fiche produit, dans un ordre stable.
            // Avant : une requête SELECT FOR UPDATE par ligne, même si le même
            // article apparaissait plusieurs fois dans le panier.
            $produitsVerrouilles = $catalogue->isEmpty() ? collect() : Produit::whereIn('id', $catalogue->keys())
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $montantHt = 0;
            $remiseTaux = self::tauxBorne($request->input('remise_taux', 0));
            $etape = $request->input('etape', 'Facture');

            // 1. Précalcul du montant HT total, remises d'article déduites.
            //    Ordre imposé par la FNE : remise de ligne d'abord, remise
            //    globale ensuite sur le total ainsi obtenu.
            foreach ($request->articles as $article) {
                if (!empty($article['produit_id'])) {
                    $produit = $produitDe($article['produit_id']);
                    $prix = isset($article['prix_unitaire']) && $article['prix_unitaire'] !== ''
                        ? (float) $article['prix_unitaire']
                        : (float) $produit->prix_vente;
                } else {
                    $prix = floatval($article['prix_unitaire'] ?? 0);
                }

                $remiseLigne = self::tauxBorne($article['remise_taux'] ?? 0);
                $ht = $article['quantite'] * $prix * (1 - $remiseLigne / 100);
                $montantHt += $ht;
            }

            // La remise globale est saisie en pourcentage (format attendu par
            // la DGI) ; son équivalent en francs reste stocké dans `remise`
            // pour la comptabilité et les modèles d'impression.
            $remise = round($montantHt * $remiseTaux / 100, 2);
            $montantHtNet = max(0, $montantHt - $remise);
            $ratio = $montantHt > 0 ? $montantHtNet / $montantHt : 0;

            // 2. Calcul du montant de TVA total (somme de la TVA nette de chaque article)
            $montantTva = 0;
            foreach ($request->articles as $article) {
                if (!empty($article['produit_id'])) {
                    $produit = $produitDe($article['produit_id']);
                    // Le taux saisi sur la ligne prime sur celui du catalogue
                    $tvaRate = isset($article['tva']) && $article['tva'] !== ''
                        ? self::tauxBorne($article['tva'])
                        : $produit->taux_tva;
                    $prix = isset($article['prix_unitaire']) && $article['prix_unitaire'] !== ''
                        ? (float) $article['prix_unitaire']
                        : (float) $produit->prix_vente;
                } else {
                    // 02/12/2026 : le même taux que la ligne enregistrée plus
                    // bas (régime de l'entreprise). Le total prenait 18 % faute
                    // de taux transmis — les brouillons passés en facture
                    // l'omettent : ligne TVAD à 0 F, mais 27 000 F de TVA en
                    // pied sur 150 000 F d'honoraires d'une entreprise TEE. La
                    // FNE, qui lit les lignes, certifiait 150 000 F.
                    $tvaRate = self::tauxLigneLibre();
                    $prix = floatval($article['prix_unitaire'] ?? 0);
                }

                $remiseLigne = self::tauxBorne($article['remise_taux'] ?? 0);
                $itemHt = $article['quantite'] * $prix * (1 - $remiseLigne / 100);
                $itemHtNet = $itemHt * $ratio;
                $itemTva = $itemHtNet * ($tvaRate / 100);
                $montantTva += $itemTva;
            }

            $montantTtc = $montantHtNet + $montantTva;

            // Taxes parafiscales (GRA, AIRSI, DTD…) : elles s'ajoutent a ce que
            // paie le client sans etre du chiffre d'affaires ni de la TVA.
            $montantAutresTaxes = self::calculerAutresTaxes($request, $montantTtc, $ratio);

            // Déterminer la valeur finale du mode de paiement pour l'enregistrement
            $modePaiementFinal = $request->mode_paiement;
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

            // Génération numéro de facture
            $numero = \App\Modules\Admin\Services\NumerotationService::genererNumeroVente($entreprise->id, $etape, null, (int) $pointDeVenteId);

            // Calcul du montant payé et statut de la vente
            $montantPaye = 0;
            // Posé ici plutôt que dans la seule branche qui l'emploie : un
            // règlement à crédit ne tend rien, et la pièce doit l'enregistrer
            // comme tel sans qu'on ait à se demander si la variable existe.
            $montantTendu = 0.0;
            if ($request->mode_paiement === 'Crédit') {
                $statutVente = 'Crédit';
            } else {
                $netAPayer = $montantTtc + $montantAutresTaxes;
                // Comparé au centime (ANO-SF-06) : le total se calcule en
                // flottant (4 719,9882…) et s'enregistre à 4 719,99 ; c'est
                // ce montant que l'écran affiche et que le caissier saisit.
                // Arrondir les deux côtés sert à comparer, jamais à enregistrer.
                if ($request->filled('montant_paye')
                    && round((float) $request->input('montant_paye'), 2) > round($netAPayer, 2)) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'montant_paye' => 'Le montant payé ne peut pas dépasser le montant total à payer de '
                            . \App\Providers\AppServiceProvider::montant($netAPayer) . ' F CFA.',
                    ]);
                }
                // Ce que le client tend, et qui n'est pas ce qu'on encaisse :
                // une caisse qui reçoit 10 000 F pour une pièce de 6 500 F doit
                // rendre 3 500 F, et n'a encaissé que 6 500 F. Le plafonnement
                // se fait plus bas, sur le net réel — timbre compris.
                // Sur une facture, rien de saisi veut dire « tout payé ». Sur un
                // devis ou une commande, rien de saisi veut dire « aucun
                // acompte » : le défaut inverse marquait le devis « Payé » et
                // portait en caisse un acompte de tout le montant, sans
                // qu'aucun franc n'ait été reçu (recette du 08/10/2026).
                $parDefaut = $etape === 'Facture' ? $netAPayer : 0.0;
                $montantTendu = $request->filled('montant_paye') ? floatval($request->montant_paye) : $parDefaut;
                $montantPaye = $montantTendu;
                if ($montantPaye <= 0) {
                    $statutVente = 'Crédit';
                    $montantPaye = 0;
                } elseif (round($montantPaye, 2) >= round($netAPayer, 2)) {
                    $statutVente = 'Payé';
                } else {
                    $statutVente = 'Avance';
                }
            }

            // Un devis ou une commande sans acompte n'est ni payé ni à crédit :
            // c'est une offre ou un engagement, rien n'est encore dû.
            if ($etape !== 'Facture' && $montantPaye <= 0) {
                $statutVente = 'Brouillon';
            }

            $vente = Vente::create([
                'point_de_vente_id' => $pointDeVenteId,
                'client_id' => $gestionApporteurs && $request->filled('apporteur_id') ? (int) $request->input('apporteur_id') : ($request->client_id ?: null), // le tiers payeur
                'apporteur_id' => $gestionApporteurs && $request->filled('apporteur_id') ? (int) $request->input('apporteur_id') : null,
                'beneficiaire_id' => $gestionApporteurs && $request->filled('apporteur_id') ? ($request->client_id ?: null) : null,
                'numero_facture' => $numero,
                'date_vente' => $request->date('date_vente')->toDateString(),
                // Un devis sans terme engage indéfiniment celui qui l'a fait :
                // il reste présentable des mois plus tard, aux prix du jour où
                // il a été établi. Une facture, elle, n'expire pas.
                'date_validite' => self::termeDeLOffre($request, $etape),
                'mode_paiement' => $modePaiementFinal,
                'moyen_bancaire' => $request->mode_paiement === 'Banque' ? $request->moyen_bancaire : null,
                'reference_paiement' => $request->mode_paiement === 'Banque' ? $request->reference_paiement : null,
                'mobile_money_operateur' => $request->mode_paiement === 'Mobile Money' ? $request->mobile_money_operateur : null,
                'devise' => $request->devise ?: 'XOF',
                'taux_change' => ($request->devise && $request->devise !== 'XOF') ? floatval($request->taux_change) : null,
                'montant_ht' => $montantHt,
                'montant_tva' => $montantTva,
                'remise' => $remise,
                'remise_taux' => $remiseTaux,
                'montant_ttc' => $montantTtc,
                'montant_autres_taxes' => $montantAutresTaxes,
                // La somme tendue. La monnaie rendue s'en déduit : une valeur
                // calculée qu'on enregistrerait finirait par contredire ses
                // termes le jour où l'un d'eux changerait.
                'montant_recu' => $montantTendu > 0 ? $montantTendu : null,
                'statut' => $statutVente,
                'etape' => $etape,
                // Nature du document : facture par defaut. Un encaissement en
                // especes reste une facture ; seul le bouton « Recu » produit
                // un recu.
                'type_piece' => $request->input('type_piece') === Vente::TYPE_RECU
                    ? Vente::TYPE_RECU
                    : Vente::TYPE_FACTURE,
            ] + array_filter([
                // Le duplicata reprend la mention de sa facture d'origine, mois
                // avancé (30/11/2026, propriétaire, exception n° 3) ; jamais
                // depuis un formulaire : seulement l'appel interne du duplicata.
                'autres_mentions' => $request->attributes->get('autres_mentions_duplicata'),
            ]));

            // Le nom du client sous « Client divers » (15/12/2026) : choisi
            // parmi les noms déjà facturés, ou saisi ; il reste sur la facture.
            if ($request->filled('nom_client_origine') && $vente->client_id
                && \App\Support\Structure::aColonne('ventes', 'nom_client_origine')
                && Client::whereKey($vente->client_id)->where('numero_tiers', Client::NUMERO_DIVERS)->exists()) {
                $vente->forceFill(['nom_client_origine' => mb_substr(trim((string) $request->input('nom_client_origine')), 0, 255)])->saveQuietly();
            }

            // Taxes sur le total TTC (champ `customTaxes` de la FNE)
            self::enregistrerTaxesSurTtc($vente, $request->input('taxes_ttc', []), $montantTtc);

            foreach ($request->articles as $article) {
                if (!empty($article['produit_id'])) {
                    $produit = $produitsVerrouilles->get((int) $article['produit_id']);
                    if (!$produit) {
                        throw (new \Illuminate\Database\Eloquent\ModelNotFoundException())->setModel(Produit::class, [$article['produit_id']]);
                    }
                    $prix = isset($article['prix_unitaire']) && $article['prix_unitaire'] !== ''
                        ? (float) $article['prix_unitaire']
                        : (float) $produit->prix_vente;
                    $nomElement = $produit->nom;
                    $tvaRate = isset($article['tva']) && $article['tva'] !== ''
                        ? self::tauxBorne($article['tva'])
                        : $produit->taux_tva;
                } else {
                    $produit = null;
                    $prix = floatval($article['prix_unitaire'] ?? 0);
                    $nomElement = trim((string) ($article['libelle_virtuel'] ?? 'Saisie libre'));

                    // Une saisie libre suit le régime fiscal de l'entreprise :
                    // TEE/TCE/RME sont exonérés légalement, les autres régimes
                    // appliquent le taux normal. Le navigateur ne décide pas du taux.
                    $tvaRate = self::tauxLigneLibre();

                    if (filter_var($article['ajouter_catalogue'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                        $produit = Produit::create([
                            'entreprise_id' => Auth::user()->entreprise_id,
                            'nom' => $nomElement !== '' ? $nomElement : 'Article libre',
                            'type' => 'service',
                            'prix_achat' => 0,
                            'prix_vente' => $prix,
                            'taux_tva' => $tvaRate,
                            'unite' => $article['unite'] ?? 'Unité',
                            'code_tva_manuel' => false,
                            'statut' => 'actif',
                        ]);
                        $nomElement = $produit->nom;
                    }
                }

                $remiseLigne = self::tauxBorne($article['remise_taux'] ?? 0);
                $ht = $article['quantite'] * $prix * (1 - $remiseLigne / 100);
                $tva = $ht * ($tvaRate / 100);

                $detail = VenteDetail::create([
                    'vente_id' => $vente->id,
                    'produit_id' => $produit ? $produit->id : null,
                    'reference_produit' => $produit?->reference,
                    'libelle_virtuel' => $produit ? null : $nomElement,
                    'quantite' => $article['quantite'],
                    'unite' => $article['unite'] ?? 'Unité',
                    'prix_unitaire' => $prix,
                    'remise_taux' => $remiseLigne,
                    'montant_tva' => $tva,
                    'montant_ttc' => $ht + $tva,
                ] + self::intervenantDeLaLigne($article) + self::patientDeLaLigne($article, $request));

                // Taxes de la ligne : celles de la fiche produit, ou celles
                // saisies directement sur une ligne libre.
                self::copierTaxesProduitSurLigne($detail, $produit);
                if (!$produit || !empty($article['ajouter_catalogue'])) {
                    self::enregistrerTaxesDeLigne($detail, $article['taxes'] ?? []);
                }

                if ($produit && $etape === 'Facture' && $produit->estStockable()) {
                    // Controle final sous le verrou de la fiche de stock —
                    // celui-la meme qui servira a la sortie. C'est la seconde
                    // verification, autoritaire cette fois : elle protege des
                    // ventes concurrentes passees entre la pre-verification et
                    // ici.
                    $disponible = StockService::disponible($produit, (int) $pointDeVenteId);

                    if ($disponible < $article['quantite']) {
                        throw new \InvalidArgumentException(
                            "Stock insuffisant pour « {$produit->nom} » (Disponible: {$disponible}, Demandé: {$article['quantite']})."
                        );
                    }

                    // Marquer la ligne comme totalement livrée : la facturation directe
                    // implique une sortie de stock immédiate. Sans cela, cette même
                    // ligne réapparaîtrait dans la file de "Livraisons à valider"
                    // (StockControleur::livraisons()) et son stock serait décrémenté
                    // UNE SECONDE FOIS si un utilisateur validait une "livraison" dessus.
                    $detail->update(['quantite_livree' => $article['quantite']]);

                    StockService::sortie(
                        $produit,
                        (int) $pointDeVenteId,
                        (float) $article['quantite'],
                        MouvementStock::LIVRAISON,
                        ['piece' => $vente, 'reference' => $numero, 'client_id' => $vente->client_id]
                    );
                }
            }

            // Trésorerie et Comptabilité (uniquement si validé en étape Facture)
            // Trésorerie et Comptabilité (uniquement si validé en étape Facture)
            if ($etape === 'Facture') {
                // On n'encaisse jamais plus que le dû. Auparavant la somme
                // tendue partait telle quelle en trésorerie ET en comptabilité :
                // un billet de 10 000 F sur une pièce de 6 500 F gonflait la
                // caisse de la monnaie qu'on venait de rendre.
                $montantPaye = min($montantPaye, $vente->netAPayer());

                // Le reçu part par la même porte que la facture : la procédure
                // d'interfaçage n'expose qu'un seul point d'émission. Ce qui les
                // sépare est le format d'impression, pas l'envoi.
                //
                // La certification suit désormais le réglage de l'entreprise —
                // dès l'émission, ou à la main après vérification. Une pièce
                // certifiée ne se reprenant pas, le choix lui appartient.
                //
                // Sans situation fiscale (NCC, régime, accès FNE), la pièce
                // s'enregistre et reste à normaliser : l'envoyer ne ferait
                // qu'empiler un rejet. Le bouton « Normaliser » dira ce qui
                // manque, au moment où on le demande.
                if ($entreprise->normaliseAutomatiquement($vente)) {
                    if ($entreprise->peutNormaliser()) {
                        // En arrière-plan : n'attendons pas la réponse de la DGI.
                        NormaliserFactureFne::dispatch($vente);
                    } else {
                        $normalisationEcartee = true;
                    }
                }

                // Écritures de facturation (+ règlement immédiat le cas échéant).
                // genererEcrituresVente() décide seule si la vente est comptant
                // (aucune ligne 411) ou à crédit total/partiel (411 pour le solde
                // réellement non couvert) — voir ComptabiliteService pour le détail.
                \App\Modules\Admin\Services\ComptabiliteService::genererEcrituresVente(
                    $vente,
                    $statutVente === 'Crédit' ? 0 : $montantPaye,
                    $modePaiementFinal,
                    $vente->date_vente->toDateString(),
                    $request->mode_paiement === 'Banque' ? $request->moyen_bancaire : null,
                    $request->mode_paiement === 'Banque' ? $request->reference_paiement : null
                );

                if ($statutVente !== 'Crédit' && $montantPaye > 0) {
                    $soldeActuel = TresorerieJournal::where('point_de_vente_id', $pointDeVenteId)
                        ->orderByDesc('created_at')->value('solde_resultat') ?? 0;

                    TresorerieJournal::create([
                        'point_de_vente_id' => $pointDeVenteId,
                        'date_operation' => now()->toDateString(),
                        'type_operation' => 'Encaissement',
                        'libelle' => \App\Modules\Admin\Services\ComptabiliteService::libelleTresorerieVente($vente),
                        'mode_paiement' => $modePaiementFinal,
                        'moyen_bancaire' => $request->mode_paiement === 'Banque' ? $request->moyen_bancaire : null,
                        'reference_paiement' => $request->mode_paiement === 'Banque' ? $request->reference_paiement : null,
                        'montant_entree' => $montantPaye,
                        'montant_sortie' => 0,
                        'solde_resultat' => $soldeActuel + $montantPaye,
                        'reference_document' => $numero,
                    ]);
                }
            } else {
                // Étape Devis : Enregistrer le règlement (acompte) dans la trésorerie si présent
                if ($statutVente !== 'Crédit' && $montantPaye > 0) {
                    $soldeActuel = TresorerieJournal::where('point_de_vente_id', $pointDeVenteId)
                        ->orderByDesc('created_at')->value('solde_resultat') ?? 0;

                    TresorerieJournal::create([
                        'point_de_vente_id' => $pointDeVenteId,
                        'date_operation' => now()->toDateString(),
                        'type_operation' => 'Encaissement',
                        'libelle' => 'Acompte Vente — Devis ' . $numero,
                        'mode_paiement' => $modePaiementFinal,
                        'montant_entree' => $montantPaye,
                        'montant_sortie' => 0,
                        'solde_resultat' => $soldeActuel + $montantPaye,
                        'reference_document' => $numero,
                    ]);
                }
            }

            $venteId = $vente->id;
            self::rattacherLesPatients($vente->id, $request);
        }); // fin DB::transaction
        } catch (\InvalidArgumentException|\DomainException $e) {
            \App\Modules\Admin\Services\EnvoiUniqueService::liberer($request, 'vente');
            return back()->withInput()->with('erreur', 'La vente n\'a pas été enregistrée : ' . $e->getMessage());
        } catch (\Throwable $e) {
            \App\Modules\Admin\Services\EnvoiUniqueService::liberer($request, 'vente');
            throw $e;
        }

        // ── Envoi B2B automatique pour "Bon de commande" ───────────────────────
        // Si le client a un NCC qui correspond à une entreprise enregistrée dans
        // Selflow, on crée automatiquement un bon de commande dans son espace B2B.
        //
        // La vente se relit après la transaction : le bloc testait `$vente` et
        // `$etape`, qui ne vivaient que dans la closure, et l'envoi ne partait
        // jamais.
        $venteCreee = $venteId ? Vente::find($venteId) : null;
        if ($venteCreee && $venteCreee->etape === 'Bon de commande') {
            self::transmettreLaCommandeEnB2b($venteCreee);
        }

        // Journaliser la création de la vente
        $this->journaliser('creation_vente', 'Vente', $venteId ?? null);

        $routeRetour = request()->routeIs('caissier.*') ? 'caissier.ventes.factures' : 'admin.ventes.factures';
        $etape = $request->input('etape', 'Facture');
        $libelles = ['Facture' => 'Facture', 'Devis' => 'Devis', 'Bon de commande' => 'Bon de commande'];
        $piece = ($libelles[$etape] ?? $etape) . ($venteCreee ? ' ' . $venteCreee->numero_facture : '');

        // Le retest de production : « il n'y a pas de message pour confirmer
        // la validation de l'enregistrement ». Le message nomme la pièce et
        // disparaît en trois secondes.
        // La pièce s'affiche aussitôt, prête à imprimer (retour du
        // 18/10/2026) : qui n'a pas la liste des factures revient à l'écran de
        // vente, et la facture s'y ouvre quand même.
        // Le brouillon devenu facture disparaît de la liste des brouillons.
        if ($venteCreee && $request->filled('brouillon_id') && \App\Support\Structure::aTable('brouillons_vente')) {
            \App\Modules\Admin\Modeles\BrouillonVente::where('entreprise_id', $entreprise->id)->whereKey((int) $request->input('brouillon_id'))->delete();
        }

        $prefixe = request()->routeIs('caissier.*') ? 'caissier' : 'admin';
        $retour = \App\Modules\Authentification\Regles\Habilitations::ouvre(Auth::user(), $routeRetour)
            ? redirect()->route($routeRetour, ['etape' => $etape])
            : redirect()->route($prefixe . '.ventes.nouvelle');

        if ($venteCreee) {
            $retour->with('piece_a_imprimer', [
                'numero'  => $venteCreee->numero_facture,
                'libelle' => $libelles[$etape] ?? $etape,
                'facture' => route($prefixe . '.ventes.imprimer', [$venteCreee, 'integre' => 1]),
                'ticket'  => route($prefixe . '.ventes.ticket', [$venteCreee, 'integre' => 1]),
            ]);
        }

        return $retour
            ->with('succes', $piece . ' enregistré(e) avec succès.'
                . (!empty($normalisationEcartee) ? ' Non normalisée : informations fiscales à compléter.' : ''))
            ->with('succes_duree', 3000)
            ->with('vente_enregistree', true);
    }

    /**
     * Le bon de commande transmis au client, quand ce client est lui-même
     * inscrit dans Selflow (même NCC) : il le trouve dans son espace B2B.
     */
    private static function transmettreLaCommandeEnB2b(Vente $vente): void
    {
        $clientNcc = $vente->client_id ? Client::where('id', $vente->client_id)->value('ncc') : null;
        if (!$clientNcc) {
            return;
        }

        $entrepriseDestinataire = Entreprise::where('ncc', $clientNcc)->first();
        $emettrice = $vente->pointDeVente->entreprise_id;
        if (!$entrepriseDestinataire || $entrepriseDestinataire->id === $emettrice) {
            return;
        }

        // La vente est déjà enregistrée : un incident côté B2B ne doit pas
        // la faire passer pour un échec. Il est consigné.
        try {
            \App\Modules\Admin\Services\B2bService::ouvrirDepuisVente($vente, $entrepriseDestinataire);
        } catch (\Throwable $e) {
            logger()->error('Transmission B2B du bon de commande ' . $vente->numero_facture . ' : ' . $e->getMessage());
        }
    }

    public function factures(): View
    {
        // Les réponses du robot du portail se lisent à l'ouverture de la liste
        // (02/12/2026) : sans cela, elles attendaient la tâche planifiée, et
        // une facture restait « En attente du robot » des heures durant si
        // celle-ci ne passait pas. Lecture de quelques fichiers, sans appel.
        if (\App\Modules\Admin\Services\NormalisationParRobotService::actif()) {
            try {
                \App\Modules\Admin\Services\NormalisationParRobotService::importerResultats();
                \App\Modules\Admin\Services\NormalisationParRobotService::surveiller();
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('[normalisation robot] lecture des résultats impossible : ' . $e->getMessage());
            }
        }

        $entreprise = Auth::user()->entreprise;
        $pointDeVenteId = Auth::user()->estCaissier()
            ? Auth::user()->point_de_vente_id
            : session('point_de_vente_actif_id');

        $etapeActive = request('etape', 'Facture');
        $type = request('type');
        $voirArchives = request('archives') === '1';

        // Calcul des totaux par étape (non archivés seulement)
        $compteQuery = Vente::where(function ($q) {
            $q->whereNull('type_facture')->orWhere('type_facture', '!=', 'avoir');
        })->where('archived', false);
        if ($pointDeVenteId) {
            $compteQuery->where('point_de_vente_id', $pointDeVenteId);
        } else {
            $compteQuery->whereHas('pointDeVente', fn($q) => $q->where('entreprise_id', $entreprise->id));
        }

        $totaux = $compteQuery->select('etape', \Illuminate\Support\Facades\DB::raw('count(*) as total'))
            ->groupBy('etape')
            ->pluck('total', 'etape')
            ->toArray();

        $nbDV = $totaux['Devis'] ?? 0;
        $nbBC = $totaux['Bon de commande'] ?? 0;
        $nbFacture = $totaux['Facture'] ?? 0;

        // Calcul du total des Bons de Livraison actifs
        $blCompteQuery = BonLivraison::whereNotIn('statut', ['facture']);
        if ($pointDeVenteId) {
            $blCompteQuery->where('point_de_vente_id', $pointDeVenteId);
        } else {
            $blCompteQuery->whereHas('pointDeVente', fn($q) => $q->where('entreprise_id', $entreprise->id));
        }
        $nbBL = $blCompteQuery->count();

        if ($etapeActive === 'Bon de livraison') {
            $blQuery = BonLivraison::with(['bonDeCommande.details.taxes', 'bonDeCommande.taxesPersonnalisees', 'details', 'client', 'pointDeVente', 'facture'])
                ->whereHas('pointDeVente', fn($q) => $q->where('entreprise_id', $entreprise->id));
            if ($pointDeVenteId) {
                $blQuery->where('point_de_vente_id', $pointDeVenteId);
            }
            if (request()->filled('statut')) {
                $blQuery->where('statut', request('statut'));
            }
            $ventes = $blQuery->latest()->paginate(20);
        } else {
            $baseQuery = Vente::with(['client', 'pointDeVente', 'details.produit', 'pieceLiee', 'rejets', 'bonsLivraison']);

            if ($type === 'avoir') {
                $baseQuery->where('type_facture', 'avoir');
                $etapeActive = 'Facture';
            } else {
                $baseQuery->where(function ($q) {
                    $q->whereNull('type_facture')->orWhere('type_facture', '!=', 'avoir');
                });
                $baseQuery->where('etape', $etapeActive);
            }

            // Filtrage archives : par défaut on exclut les archivés
            if ($voirArchives) {
                $baseQuery->where('archived', true);
            } else {
                $baseQuery->where('archived', false);
            }

            if ($pointDeVenteId) {
                $baseQuery->where('point_de_vente_id', $pointDeVenteId);
            } else {
                $baseQuery->whereHas('pointDeVente', fn($q) => $q->where('entreprise_id', $entreprise->id));
            }

            // Filtres additionnels (recherche, statut, période) — appliqués
            // automatiquement dès la saisie côté vue, aucun bouton requis.
            if (request()->filled('recherche')) {
                $recherche = request('recherche');
                $baseQuery->where(function ($q) use ($recherche) {
                    $q->where('numero_facture', 'like', "%{$recherche}%")
                        ->orWhere('numero_fne', 'like', "%{$recherche}%")
                        ->orWhereHas('client', fn($qc) => $qc->where('nom', 'like', "%{$recherche}%"));
                });
            }
            if (request()->filled('statut_filtre')) {
                // « Confirmé » couvre aussi les avoirs enregistrés « Payé »
                // avant le 17/12/2026 : c'est ainsi que l'écran les montre.
                if (request('statut_filtre') === Vente::STATUT_AVOIR) {
                    $baseQuery->where('type_facture', 'avoir')->whereIn('statut', [Vente::STATUT_AVOIR, 'Payé']);
                } else {
                    $baseQuery->where('statut', request('statut_filtre'));
                }
            }
            if (request()->filled('apporteur_filtre') && Auth::user()->entreprise?->aAttribution('apporteurs')) {
                $baseQuery->where('apporteur_id', (int) request('apporteur_filtre'));
            }
            if (request()->filled('dgi_filtre')) {
                $dgiFiltre = request('dgi_filtre');
                $baseQuery->where('normalise', $dgiFiltre === 'oui');
            }
            if (request()->filled('date_debut')) {
                $baseQuery->whereDate('date_vente', '>=', request('date_debut'));
            }
            if (request()->filled('date_fin')) {
                $baseQuery->whereDate('date_vente', '<=', request('date_fin'));
            }

            $ventes = $baseQuery->latest()->paginate(20)->appends(request()->query());
        }

        $facturesDispo = collect();
        if ($type === 'avoir') {
            $facturesDispoQuery = Vente::with('client')
                ->whereHas('pointDeVente', fn($queryPdv) => $queryPdv->where('entreprise_id', $entreprise->id))
                ->avoirables();
            if ($pointDeVenteId) {
                $facturesDispoQuery->where('point_de_vente_id', $pointDeVenteId);
            }
            $facturesDispo = $facturesDispoQuery->latest()->get();
        }

        $gestionApporteurs = $entreprise->aAttribution('apporteurs');
        $apporteurs = $gestionApporteurs ? Client::where('entreprise_id', $entreprise->id)->where('est_apporteur', true)->orderBy('nom')->get() : collect();
        $banques = \App\Modules\Admin\Modeles\CodeJournal::banques()->where('entreprise_id', $entreprise->id)->orderBy('intitule')->get();

        $kpiFactures = ($etapeActive === 'Facture' && $type !== 'avoir')
            ? self::kpiDesFactures($entreprise->id, $pointDeVenteId, $voirArchives)
            : [];

        // Registre des factures de vente certifiées au portail FNE pendant
        // l'année civile en cours. Ce relevé reste documentaire : il ne crée
        // aucune Vente et ne déclenche aucune normalisation.
        $facturesFnePortail = collect();
        if ($etapeActive === 'Facture' && $type !== 'avoir' && !$voirArchives) {
            $facturesFnePortail = PortailFneFactureRecue::query()
                ->where('entreprise_id', $entreprise->id)
                ->where('login', trim((string) $entreprise->ncc))
                ->where('liste_portail', 'issued')
                ->where('subtype', 'normal')
                ->whereBetween('date_facture', [now()->startOfYear(), now()->endOfYear()])
                ->orderByDesc('date_facture')
                ->get();

            $references = $facturesFnePortail->pluck('reference')->filter()->unique()->values();
            $ventesLocales = $references->isEmpty()
                ? collect()
                : Vente::query()
                    ->whereHas('pointDeVente', fn ($q) => $q->where('entreprise_id', $entreprise->id))
                    ->whereIn('numero_fne', $references)
                    ->get()
                    ->keyBy('numero_fne');

            $facturesFnePortail->each(function ($document) use ($ventesLocales) {
                $document->setAttribute('vente_locale', $ventesLocales->get($document->reference));
            });
        }

        return view('admin::ventes.factures', compact('ventes', 'etapeActive', 'nbDV', 'nbBC', 'nbBL', 'nbFacture', 'type', 'voirArchives', 'facturesDispo', 'banques', 'kpiFactures', 'gestionApporteurs', 'apporteurs', 'facturesFnePortail'));
    }



    /**
     * Les KPI de la liste des factures (19/10/2026) : vendu, annulé, normalisé,
     * non normalisé — en nombre et en montant TTC, sur la période, le site et
     * les dates affichés. Les avoirs n'y entrent pas ; une facture annulée ne
     * compte que dans « Annulées ».
     *
     * @return array<int, array<string, mixed>>
     */
    private static function kpiDesFactures(int $entrepriseId, ?int $pointDeVenteId, bool $archives): array
    {
        $base = Vente::where(fn ($q) => $q->whereNull('type_facture')->orWhere('type_facture', '!=', 'avoir'))
            ->where('etape', 'Facture')
            ->where('archived', $archives)
            ->when($pointDeVenteId,
                fn ($q) => $q->where('point_de_vente_id', $pointDeVenteId),
                fn ($q) => $q->whereHas('pointDeVente', fn ($p) => $p->where('entreprise_id', $entrepriseId)))
            ->when(request()->filled('date_debut'), fn ($q) => $q->whereDate('date_vente', '>=', request('date_debut')))
            ->when(request()->filled('date_fin'), fn ($q) => $q->whereDate('date_vente', '<=', request('date_fin')));

        $mesure = fn ($requete) => [
            'nombre'  => (clone $requete)->count(),
            'montant' => (float) (clone $requete)->sum('montant_ttc'),
        ];
        $actives = (clone $base)->where(fn ($q) => $q->whereNull('statut')->orWhere('statut', '!=', Vente::STATUT_ANNULEE));

        return [
            ['libelle' => 'Ventes', 'couleur' => '#2563eb', 'icone' => 'fa-cart-shopping'] + $mesure($actives),
            ['libelle' => 'Annulées', 'couleur' => '#dc2626', 'icone' => 'fa-ban'] + $mesure((clone $base)->where('statut', Vente::STATUT_ANNULEE)),
            ['libelle' => 'Normalisées', 'couleur' => '#16a34a', 'icone' => 'fa-certificate'] + $mesure((clone $actives)->where('normalise', true)),
            ['libelle' => 'Non normalisées', 'couleur' => '#d97706', 'icone' => 'fa-hourglass-half'] + $mesure((clone $actives)->where(fn ($q) => $q->where('normalise', false)->orWhereNull('normalise'))),
        ];
    }

    /**
     * « Voir la dernière facture » (20/10/2026) : le vendeur qui n'a pas la
     * liste des ventes retrouve la dernière pièce qu'il a établie, dans la
     * fenêtre qui suit l'enregistrement, prête à imprimer.
     */
    public function derniereFacture(): RedirectResponse
    {
        $prefixe = request()->routeIs('caissier.*') ? 'caissier' : 'admin';
        $derniere = Vente::where('utilisateur_id', Auth::id())
            ->where(fn ($q) => $q->whereNull('type_facture')->orWhere('type_facture', '!=', 'avoir'))
            ->whereHas('pointDeVente', fn ($q) => $q->where('entreprise_id', Auth::user()->entreprise_id))
            ->latest('id')
            ->first();

        $retour = redirect()->route($prefixe . '.ventes.nouvelle');
        if (!$derniere) {
            return $retour->with('info', 'Vous n\'avez encore établi aucune facture.');
        }

        return $retour->with('piece_a_imprimer', [
            'numero'  => $derniere->numero_facture,
            'libelle' => $derniere->etape === 'Facture' ? 'Facture' : $derniere->etape,
            'facture' => route($prefixe . '.ventes.imprimer', [$derniere, 'integre' => 1]),
            'ticket'  => route($prefixe . '.ventes.ticket', [$derniere, 'integre' => 1]),
        ]);
    }

    /**
     * Qui peut lire et imprimer cette pièce.
     *
     * Toujours : la pièce doit être de l'entreprise. Ensuite, qui tient
     * « Factures vente » les lit toutes ; qui n'a que « Nouvelle vente »
     * n'imprime que **les siennes** — la facture qu'il vient d'établir pour
     * le client devant lui (retour du 18/10/2026), et pas celles des autres.
     */
    private static function verifierLAccesALaPiece(Vente $vente): void
    {
        $utilisateur = Auth::user();

        abort_unless($vente->pointDeVente->entreprise_id === $utilisateur->entreprise_id, 404);

        if (! $utilisateur->aHabilitation('factures_vente')) {
            abort_unless((int) $vente->utilisateur_id === (int) $utilisateur->id, 404);
        }
    }

    public function imprimer(Vente $vente): View
    {
        self::verifierLAccesALaPiece($vente);

        $vendeur = $vente->utilisateur;

        // Le document affiche les taxes de chaque ligne et celles de la pièce
        $vente->load(['details.produit', 'details.taxes', 'taxesPersonnalisees', 'client', 'apporteur', 'beneficiaire', 'pointDeVente.entreprise']);

        // Calculer ce qui a été effectivement payé
        $dejaPaye = TresorerieJournal::encaissePour($vente);

        // Les banques, pour le règlement saisi à « Valider & Facturer ».
        $banques = CodeJournal::banques()->where('entreprise_id', Auth::user()->entreprise_id)->orderBy('intitule')->get();

        // Le solde du client, si l'entreprise l'imprime (26/10/2026).
        $soldeClient = \App\Modules\Admin\Services\SoldeClientService::pourFacture($vente);

        // Un avoir enregistré « Payé » avant le 17/12/2026 s'imprime
        // « Confirmé ». En mémoire seulement : la pièce n'est pas réenregistrée,
        // et ce statut ne part pas à la DGI.
        $vente->setAttribute('statut', $vente->libelleStatut());

        return view('admin::factures.vente', compact('vente', 'vendeur', 'dejaPaye', 'banques', 'soldeClient'));
    }

    /**
     * La pièce, en PDF véritable.
     *
     * Et non la boîte d'impression du navigateur, ni une page HTML enregistrée :
     * un fichier `.pdf`, établi côté serveur, qui s'archive et se joint à un
     * courriel. Voir `DocumentPdfService` pour ce qui sépare ce rendu de celui
     * de l'écran, et pourquoi les deux ne peuvent pas être le même.
     */
    public function pdf(Vente $vente, \App\Modules\Admin\Services\DocumentPdfService $pdf): \Symfony\Component\HttpFoundation\Response
    {
        self::verifierLAccesALaPiece($vente);

        $vente->load(['details.produit', 'details.taxes', 'taxesPersonnalisees', 'client', 'apporteur', 'beneficiaire', 'pointDeVente.entreprise', 'parent']);
        $dejaPaye = TresorerieJournal::encaissePour($vente);

        // Le modele choisi a l'ecran suit la piece : on telechargeait
        // toujours le premier, quel que soit l'onglet actif.
        $modele = (int) request()->query('modele', 1);

        return response($pdf->vente($vente, (float) $dejaPaye, $modele), 200, [
            'Content-Type' => 'application/pdf',
            // `attachment` et non `inline` : le bouton dit « Télécharger », et
            // c'est un fichier qu'il doit remettre.
            'Content-Disposition' => 'attachment; filename="'
                . \App\Modules\Admin\Services\DocumentPdfService::nomDuFichier($vente) . '"',
        ]);
    }

    /**
     * Le reçu, en PDF, au format du ticket.
     */
    public function pdfTicket(Vente $vente, \App\Modules\Admin\Services\DocumentPdfService $pdf): \Symfony\Component\HttpFoundation\Response
    {
        self::verifierLAccesALaPiece($vente);

        $vente->load(['details.produit', 'client', 'pointDeVente.entreprise']);
        $dejaPaye = TresorerieJournal::encaissePour($vente);

        return response($pdf->recuDeVente($vente, (float) $dejaPaye), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'
                . \App\Modules\Admin\Services\DocumentPdfService::nomDuFichier($vente, '-recu') . '"',
        ]);
    }

    public function imprimerTicket(Vente $vente): View
    {
        self::verifierLAccesALaPiece($vente);

        $vendeur = $vente->utilisateur;
        $dejaPaye = TresorerieJournal::encaissePour($vente);

        // Le bon de livraison imprimé avec le ticket : celui de cette vente —
        // le bon qu'elle facture, ou un bon de la commande qu'elle solde —, et
        // jamais un bon pris par son seul numéro de ligne : n'importe quel
        // numéro donnait le bon d'une autre entreprise.
        $bl = null;
        if (request()->filled('bl')) {
            $bl = BonLivraison::with('details.produit')
                ->whereKey((int) request('bl'))
                ->whereHas('pointDeVente', fn ($q) => $q->where('entreprise_id', Auth::user()->entreprise_id))
                ->where(function ($q) use ($vente) {
                    $q->where('facture_vente_id', $vente->id)
                      ->orWhere('vente_id', $vente->id)
                      ->orWhere('id', $vente->bon_livraison_id);
                })
                ->first();
        }

        return view('admin::factures.ticket', compact('vente', 'vendeur', 'dejaPaye', 'bl'));
    }


    /**
     * Formulaire de modification d'une vente.
     */
    public function modifierFormulaire(Vente $vente): View
    {
        abort_unless(
            $vente->pointDeVente->entreprise_id === Auth::user()->entreprise_id,
            404
        );

        if ($vente->normalise) {
            abort(403, 'Cette facture a été normalisée et ne peut plus être modifiée.');
        }

        if ($vente->estFige()) {
            abort(403, self::pourquoiFige($vente));
        }

        $entreprise = Auth::user()->entreprise;
        $clients = Client::obtenirClientsPrioritaires($entreprise->id, (int) $vente->point_de_vente_id ?: null);
        $gestionApporteurs = $entreprise->aAttribution('apporteurs');
        $apporteurs = $gestionApporteurs ? Client::where('entreprise_id', $entreprise->id)->where('est_apporteur', true)->duSite((int) $vente->point_de_vente_id ?: null)->orderBy('nom')->get() : collect();
        if ($gestionApporteurs) { $clients = $clients->where('est_apporteur', false)->values(); }
        // Load details with products
        $vente->load(['details.produit', 'client']);

        // Le catalogue n'offre plus que ce qui se vend encore — mais un devis
        // établi avant l'archivage porte peut-être un article rangé depuis. Le
        // taire ici retirerait la ligne du formulaire, donc de la pièce, à la
        // première modification. Les articles déjà portés restent proposés.
        $dejaPortes = $vente->details->pluck('produit_id')->filter()->all();

        $produits = Produit::where('entreprise_id', $entreprise->id)
            ->where(fn($q) => $q->where(fn ($v) => $v->selectionnables()->visiblesAuSite($vente->point_de_vente_id))->orWhereIn('id', $dejaPortes))
            ->orderBy('nom')
            ->get();
        $categories = $produits->pluck('categorie')->unique()->sort()->values();
        $banques = CodeJournal::banques()->where('entreprise_id', $entreprise->id)->orderBy('intitule')->get();

        return view('admin::ventes.modifier', compact('vente', 'clients', 'apporteurs', 'gestionApporteurs', 'produits', 'categories', 'banques'));
    }

    /**
     * Enregistrer la modification d'une vente.
     */
    public function enregistrerModification(Vente $vente, Request $request): RedirectResponse
    {
        $gestionApporteurs = Auth::user()->entreprise?->aAttribution('apporteurs') ?? false;
        abort_unless(
            $vente->pointDeVente->entreprise_id === Auth::user()->entreprise_id,
            404
        );

        if ($vente->normalise) {
            abort(403, 'Cette facture a été normalisée et ne peut plus être modifiée.');
        }

        // **Une offre acceptée ou convertie se relit, elle ne se réécrit pas.**
        // C'est ce qui fait la différence entre un document opposable et une
        // note : un devis dont les prix changent après l'accord du client ne
        // prouve plus rien, et la commande qui en découle facturerait autre
        // chose que ce qui a été convenu. La correction passe par un nouveau
        // devis, ce qui laisse les deux versions lisibles.
        if ($vente->estFige()) {
            abort(403, self::pourquoiFige($vente));
        }

        $request->validate(array_merge([
            'client_id' => ['nullable', 'integer', Appartenance::a('clients', 'id')],
            'apporteur_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('clients', 'id')->where('entreprise_id', Auth::user()->entreprise_id)->where('est_apporteur', true)],
            'mode_paiement' => ['required', 'string'],
            'articles' => ['required', 'array', 'min:1'],
            'articles.*.produit_id' => ['nullable', 'integer', Appartenance::a('produits', 'id')],
            'articles.*.libelle_virtuel' => ['nullable', 'string', 'max:255'],
            'articles.*.quantite' => Quantite::physique(),
            'articles.*.unite' => ['nullable', 'string', 'max:50'],
            'articles.*.prix_unitaire' => ['nullable', 'numeric', 'min:0'],
            'articles.*.tva' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'type_piece' => ['nullable', 'string', 'in:facture,recu'],
            // La date de la pièce commande aussi la période comptable ;
            // created_at reste l'horodatage de saisie dans la plateforme.
            'date_vente' => ['required', 'date'],
            // Un terme dans le passé ne serait pas une offre, mais une offre
            // déjà caduque au moment où on la remet au client.
            'date_validite' => ['nullable', 'date', 'after_or_equal:today'],
            'articles.*.code_tva' => ['nullable', 'string', 'in:TVA,TVAB,TVAC,TVAD'],
            'articles.*.taxes' => ['nullable', 'array'],
            'articles.*.taxes.*.nom' => ['required_with:articles.*.taxes.*.taux', 'string', 'max:100'],
            'articles.*.taxes.*.taux' => ['required_with:articles.*.taxes.*.nom', 'numeric', 'gt:0', 'max:100'],
        ], self::reglesChampsFne()), array_merge([
                'articles.required' => 'Veuillez ajouter au moins un article au panier.',
            ], self::messagesChampsFne()));

        if ($request->mode_paiement === 'Banque') {
            $request->validate([
                'banque_id' => ['required', 'integer', Appartenance::a('codes_journaux', 'id')],
                'moyen_bancaire' => ['required', 'string', 'in:carte,virement,cheque'],
                // Facultative (30/11/2026, propriétaire) : « pas d'information
                // de paiement par défaut », la référence se saisit si on l'a.
                'reference_paiement' => ['nullable', 'string', 'max:255'],
            ], [
                'banque_id.required' => 'Veuillez sélectionner la banque.',
                'moyen_bancaire.required' => 'Veuillez sélectionner le moyen de paiement bancaire.',
                'reference_paiement.required' => 'Veuillez saisir le numéro ou référence de paiement.',
            ]);
        }

        DB::transaction(function () use ($vente, $request, $gestionApporteurs) {
            $pointDeVenteId = $vente->point_de_vente_id;

            $etaitFacturee = $vente->etape === 'Facture';

            // 1. Restituer les stocks anciens — UNIQUEMENT si la vente était déjà
            //    facturée (le stock n'a jamais été décrémenté pour un Devis ou un
            //    Bon de commande ; l'incrémenter ici serait une fuite de stock fictive).
            //
            // La contre-passation restitue le stock ET garde l'histoire. Le code
            // faisait deux choses distinctes : il ré-incrémentait à la main, puis
            // effaçait les mouvements par
            //     MouvementStock::where('reference_document', ...)->delete()
            // Le stock revenait juste, mais la sortie de dix sacs disparaissait
            // du journal — et avec elle toute chance d'expliquer un écart
            // d'inventaire six mois plus tard. Le modèle refuse désormais cette
            // suppression ; c'est une écriture de sens inverse qui corrige.
            $oldDetails = VenteDetail::where('vente_id', $vente->id)->with('produit')->get();
            if ($etaitFacturee) {
                StockService::contrePasserLaPiece($vente, ['reference' => $vente->numero_facture]);
            }

            // 2. Supprimer les anciens détails et écritures de trésorerie
            VenteDetail::where('vente_id', $vente->id)->delete();
            TresorerieJournal::deLEntreprise(TresorerieJournal::entrepriseDeLaPiece($vente))->where('reference_document', $vente->numero_facture)->delete();

            // 3. Recalculer avec les nouveaux articles
            $montantHt = 0;
            $remiseTaux = self::tauxBorne($request->input('remise_taux', 0));

            // 3.1 Précalcul du montant HT total, remises d'article déduites
            foreach ($request->articles as $article) {
                if (!empty($article['produit_id'])) {
                    $produit = Produit::findOrFail($article['produit_id']);
                    $prix = isset($article['prix_unitaire']) && $article['prix_unitaire'] !== ''
                        ? (float) $article['prix_unitaire']
                        : (float) $produit->prix_vente;
                } else {
                    $prix = floatval($article['prix_unitaire'] ?? 0);
                }
                $remiseLigne = self::tauxBorne($article['remise_taux'] ?? 0);
                $ht = $article['quantite'] * $prix * (1 - $remiseLigne / 100);
                $montantHt += $ht;
            }

            $remise = round($montantHt * $remiseTaux / 100, 2);
            $montantHtNet = max(0, $montantHt - $remise);
            $ratio = $montantHt > 0 ? $montantHtNet / $montantHt : 0;

            // 3.2 Calcul du montant de TVA total
            $montantTva = 0;
            foreach ($request->articles as $article) {
                if (!empty($article['produit_id'])) {
                    $produit = Produit::findOrFail($article['produit_id']);
                    // Le taux saisi sur la ligne prime sur celui du catalogue
                    $tvaRate = isset($article['tva']) && $article['tva'] !== ''
                        ? self::tauxBorne($article['tva'])
                        : $produit->taux_tva;
                    $prix = isset($article['prix_unitaire']) && $article['prix_unitaire'] !== ''
                        ? (float) $article['prix_unitaire']
                        : (float) $produit->prix_vente;
                } else {
                    $tvaRate = self::tauxBorne($article['tva'] ?? 18);
                    $prix = floatval($article['prix_unitaire'] ?? 0);
                }

                $remiseLigne = self::tauxBorne($article['remise_taux'] ?? 0);
                $itemHt = $article['quantite'] * $prix * (1 - $remiseLigne / 100);
                $itemHtNet = $itemHt * $ratio;
                $itemTva = $itemHtNet * ($tvaRate / 100);
                $montantTva += $itemTva;
            }

            $montantTtc = $montantHtNet + $montantTva;

            // Déterminer le mode de paiement final
            $modePaiementFinal = $request->mode_paiement;
            if ($request->mode_paiement === 'Banque' && $request->filled('banque_id')) {
                $codeJournal = CodeJournal::where('entreprise_id', Auth::user()->entreprise_id)->findOrFail($request->banque_id);
                $modePaiementFinal = 'Banque : ' . $codeJournal->intitule;
            }

            // Statut et montants
            $montantPaye = 0;
            if ($request->mode_paiement === 'Crédit') {
                $statutVente = 'Crédit';
            } else {
                $montantPaye = $request->filled('montant_paye') ? floatval($request->montant_paye) : $montantTtc;
                if ($montantPaye <= 0) {
                    $statutVente = 'Crédit';
                    $montantPaye = 0;
                } elseif (round($montantPaye, 2) >= round($montantTtc, 2)) {
                    $statutVente = 'Payé';
                } else {
                    $statutVente = 'Avance';
                }
            }

            // Mettre à jour la vente
            $vente->update([
                'client_id' => $gestionApporteurs ? ($request->input('apporteur_id') ?: ($request->client_id ?: null)) : $vente->client_id,
                'apporteur_id' => $gestionApporteurs ? ($request->filled('apporteur_id') ? (int) $request->input('apporteur_id') : null) : $vente->apporteur_id,
                'beneficiaire_id' => $gestionApporteurs ? ($request->filled('apporteur_id') ? ($request->client_id ?: null) : null) : $vente->beneficiaire_id,
                'mode_paiement' => $modePaiementFinal,
                'moyen_bancaire' => $request->mode_paiement === 'Banque' ? $request->moyen_bancaire : null,
                'reference_paiement' => $request->mode_paiement === 'Banque' ? $request->reference_paiement : null,
                'montant_ht' => $montantHt,
                'montant_tva' => $montantTva,
                'remise' => $remise,
                'remise_taux' => $remiseTaux,
                'montant_ttc' => $montantTtc,
                'statut' => $statutVente,
                'date_vente' => $request->date('date_vente')->toDateString(),
                'type_piece' => $request->input('type_piece') === Vente::TYPE_RECU
                    ? Vente::TYPE_RECU
                    : $vente->type_piece,
            ]);

            self::enregistrerTaxesSurTtc($vente, $request->input('taxes_ttc', []), $montantTtc);

            // Re-créer les détails et mouvements
            foreach ($request->articles as $article) {
                if (!empty($article['produit_id'])) {
                    $produit = Produit::lockForUpdate()->findOrFail($article['produit_id']);
                    $prix = isset($article['prix_unitaire']) && $article['prix_unitaire'] !== ''
                        ? (float) $article['prix_unitaire']
                        : (float) $produit->prix_vente;
                    $nomElement = $produit->nom;
                    $tvaRate = isset($article['tva']) && $article['tva'] !== ''
                        ? self::tauxBorne($article['tva'])
                        : $produit->taux_tva;
                } else {
                    $produit = null;
                    $prix = floatval($article['prix_unitaire'] ?? 0);
                    $nomElement = $article['libelle_virtuel'] ?? 'Saisie libre';
                    $tvaRate = self::tauxBorne($article['tva'] ?? 18);
                }

                $remiseLigne = self::tauxBorne($article['remise_taux'] ?? 0);
                $ht = $article['quantite'] * $prix * (1 - $remiseLigne / 100);
                $tva = $ht * ($tvaRate / 100);

                $detail = VenteDetail::create([
                    'coupon_id' => null,
                    'vente_id' => $vente->id,
                    'produit_id' => $produit ? $produit->id : null,
                    'reference_produit' => $produit?->reference,
                    'libelle_virtuel' => $produit ? null : $nomElement,
                    'quantite' => $article['quantite'],
                    'unite' => $article['unite'] ?? 'Unité',
                    'prix_unitaire' => $prix,
                    'remise_taux' => $remiseLigne,
                    'montant_tva' => $tva,
                    'montant_ttc' => $ht + $tva,
                ] + self::intervenantDeLaLigne($article) + self::patientDeLaLigne($article, $request));

                self::copierTaxesProduitSurLigne($detail, $produit);
                if (!$produit) {
                    self::enregistrerTaxesDeLigne($detail, $article['taxes'] ?? []);
                }

                if ($produit && $etaitFacturee && $produit->estStockable()) {
                    $disponible = StockService::disponible($produit, (int) $pointDeVenteId);

                    if ($disponible < $article['quantite']) {
                        throw new \InvalidArgumentException(
                            "Stock insuffisant pour « {$produit->nom} » (Disponible: {$disponible}, Demandé: {$article['quantite']})."
                        );
                    }

                    // Voir explication dans store() : évite le double décrément via la
                    // file "Livraisons à valider" (StockControleur::livraisons()).
                    VenteDetail::where('vente_id', $vente->id)
                        ->where('produit_id', $produit->id)
                        ->latest('id')
                        ->limit(1)
                        ->update(['quantite_livree' => $article['quantite']]);

                    StockService::sortie(
                        $produit,
                        (int) $pointDeVenteId,
                        (float) $article['quantite'],
                        MouvementStock::LIVRAISON,
                        [
                            'piece' => $vente,
                            'reference' => $vente->numero_facture,
                            'client_id' => $vente->client_id
                        ]
                    );
                }
            }

            // Trésorerie
            if ($statutVente !== 'Crédit' && $montantPaye > 0) {
                $soldeActuel = TresorerieJournal::where('point_de_vente_id', $pointDeVenteId)
                    ->orderByDesc('created_at')->value('solde_resultat') ?? 0;

                TresorerieJournal::create([
                    'point_de_vente_id' => $pointDeVenteId,
                    'date_operation' => now()->toDateString(),
                    'type_operation' => 'Encaissement',
                    'libelle' => 'Modification Vente — Facture ' . $vente->numero_facture,
                    'mode_paiement' => $modePaiementFinal,
                    'moyen_bancaire' => $request->mode_paiement === 'Banque' ? $request->moyen_bancaire : null,
                    'reference_paiement' => $request->mode_paiement === 'Banque' ? $request->reference_paiement : null,
                    'montant_entree' => $montantPaye,
                    'montant_sortie' => 0,
                    'solde_resultat' => $soldeActuel + $montantPaye,
                    'reference_document' => $vente->numero_facture,
                ]);
            }

            // La comptabilité suit la modification : les anciennes écritures
            // sont contre-passées, les nouvelles passées sur les montants
            // corrigés (16/10/2026). Sans cela, les livres — et Comptaflow —
            // gardaient le montant d'avant la correction.
            if ($etaitFacturee) {
                \App\Modules\Admin\Services\ComptabiliteService::contrePasserLaVente($vente);
            }
            if ($vente->fresh()->etape === 'Facture') {
                \App\Modules\Admin\Services\ComptabiliteService::genererEcrituresVente(
                    $vente->fresh(),
                    $statutVente === 'Crédit' ? 0 : $montantPaye,
                    $modePaiementFinal,
                    $vente->fresh()->date_vente->toDateString(), // date de la pièce, non celle de la correction
                    $request->mode_paiement === 'Banque' ? $request->moyen_bancaire : null,
                    $request->mode_paiement === 'Banque' ? $request->reference_paiement : null
                );
            }
        });

        $routeRetour = request()->routeIs('caissier.*') ? 'caissier.ventes.factures' : 'admin.ventes.factures';

        return redirect()->route($routeRetour)
            ->with('succes', 'Facture ' . $vente->numero_facture . ' modifiée avec succès.');
    }

    /**
     * Le lot périmé qui bloquerait la sortie, s'il y en a un.
     *
     * Le FEFO — *First Expired, First Out* — sert d'abord ce qui périme le plus
     * tôt : c'est donc le premier lot de la file qui décide. Un lot périmé plus
     * loin dans la file ne gêne pas, parce qu'on ne l'atteindra pas.
     *
     * **Vendre un produit périmé engage la responsabilité du commerçant**, et
     * aucun écran ne rattrape cela après coup. La marchandise périmée quitte le
     * stock par le rebut, qui la trace comme une perte.
     */
    private static function lotPerimeEnTete(Produit $produit, int $pointDeVenteId): ?\App\Modules\Admin\Modeles\Lot
    {
        if (!$produit->suivi_par_lot) {
            return null;
        }

        $premier = \App\Modules\Admin\Modeles\Lot::where('produit_id', $produit->id)
            ->where('point_de_vente_id', $pointDeVenteId)
            ->nonVides()
            ->fefo()
            ->first();

        return $premier && $premier->estPerime() ? $premier : null;
    }

    /**
     * Le terme de l'offre, à l'enregistrement.
     *
     * Une facture n'a pas de terme : elle engage dès son émission et
     * n'expire pas. Un devis sans terme, lui, engage indéfiniment celui qui
     * l'a fait — il reste présentable des mois plus tard, aux prix du jour où
     * il a été établi, et le client qui l'accepte a raison de le faire.
     */
    private static function termeDeLOffre(Request $request, string $etape): ?string
    {
        if (!in_array($etape, Vente::ETAPES_OFFRE, true)) {
            return null;
        }

        return $request->filled('date_validite')
            ? $request->date('date_validite')->toDateString()
            : now()->addDays(Vente::VALIDITE_PAR_DEFAUT)->toDateString();
    }

    /**
     * Ce qui fige une offre, dit à l'utilisateur.
     */
    private static function pourquoiFige(Vente $offre): string
    {
        if ($offre->estConverti() && $offre->etape === 'Bon de commande') {
            return 'Cette commande a été facturée (' . ($offre->convertiEn?->numero_facture ?? 'facture')
                . ') : elle ne se modifie plus. Une correction passe par un avoir.';
        }

        if (!$offre->estConverti() && $offre->aDesLivraisons()) {
            return 'Cette commande a déjà été livrée, au moins en partie : elle ne se modifie plus. '
                . 'Ses lignes sont celles que le client a reçues.';
        }

        if ($offre->estConverti()) {
            return 'Ce document a été converti en ' . ($offre->convertiEn?->numero_facture ?? 'une autre pièce')
                . ' : il ne se modifie plus. Modifiez la pièce qui en est issue.';
        }

        return 'Ce document a été accepté le ' . $offre->date_acceptation->format('d/m/Y')
            . ' : le modifier ferait dire à un accord ce qu\'il ne disait pas. '
            . 'Établissez un nouveau devis.';
    }

    /**
     * Ce qui interdit de convertir une offre, ou `null` si rien ne s'y oppose.
     *
     * Deux motifs, et le premier a produit de vraies doubles livraisons :
     * `archived` disait qu'une conversion avait eu lieu sans dire en quoi, et
     * rien n'empêchait la seconde. Le second est ce que le terme veut dire :
     * une offre dépassée ne lie plus personne, et la reprendre telle quelle
     * facturerait aux prix d'un mois révolu.
     */
    private static function obstacleALaConversion(Vente $offre): ?string
    {
        if ($offre->estConverti()) {
            $nee = $offre->convertiEn?->numero_facture;

            return 'Ce document a déjà été converti'
                . ($nee ? " en {$nee}" : '')
                . '. Le convertir une seconde fois créerait une commande en double.';
        }

        if ($offre->estExpire()) {
            return 'Ce devis a expiré le ' . $offre->date_validite->format('d/m/Y')
                . ' : ses prix ne vous engagent plus. Prolongez sa validité ou '
                . 'établissez-en un nouveau avant de le convertir.';
        }

        return null;
    }

    /**
     * Ce qui interdit de facturer une commande en bloc, ou `null`.
     *
     * Une commande dont un bon de livraison est déjà facturé se facture par
     * ses bons : la facturer en bloc reprendrait ce qui figure déjà sur une
     * facture. Le terme, lui, ne bloque pas une commande déjà livrée — la
     * marchandise est chez le client, elle doit être facturée.
     */
    private static function obstacleALaFacturation(Vente $commande): ?string
    {
        if ($commande->estConverti()) {
            return self::obstacleALaConversion($commande);
        }

        if ($commande->aUnBonDeLivraisonFacture()) {
            return 'Un bon de livraison de cette commande est déjà facturé : la commande se facture '
                . 'par ses bons de livraison. Facturez les bons restants depuis leur page.';
        }

        if (!$commande->aDesLivraisons() && ($obstacle = self::obstacleALaConversion($commande))) {
            return $obstacle;
        }

        return null;
    }

    /**
     * Enregistrer l'acceptation du client.
     *
     * C'est ce qu'on oppose en cas de contestation : la date, et le nom de qui
     * a accepté du côté du client. Sans cela, un devis « accepté » ne repose
     * que sur la mémoire de deux personnes.
     */
    public function accepterOffre(Request $request, Vente $vente): RedirectResponse
    {
        abort_unless($vente->pointDeVente->entreprise_id === Auth::user()->entreprise_id, 404);
        abort_unless($vente->estUneOffre(), 403);
        if ($r = self::refusSiAnnulee($vente)) {
            return $r;
        }

        $request->validate([
            'accepte_par' => ['nullable', 'string', 'max:190'],
            'date_acceptation' => ['nullable', 'date', 'before_or_equal:today'],
        ], [
            'date_acceptation.before_or_equal' => 'Une acceptation ne se date pas dans le futur.',
        ]);

        if ($vente->estAccepte()) {
            return back()->with('info', 'Ce document est déjà accepté.');
        }

        // Une offre expirée ne lie plus personne : l'accepter après coup
        // ferait croire à un engagement qui n'existe pas.
        if ($vente->estExpire()) {
            return back()->with(
                'erreur',
                'Ce devis a expiré le ' . $vente->date_validite->format('d/m/Y')
                . ' : il ne peut plus être accepté en l\'état.'
            );
        }

        $vente->update([
            'date_acceptation' => $request->filled('date_acceptation')
                ? $request->date('date_acceptation')->toDateString()
                : now()->toDateString(),
            'accepte_par' => $request->input('accepte_par') ?: $vente->client?->nom,
            'statut' => 'Accepté',
        ]);

        return back()->with('succes', 'Acceptation enregistrée. Le document est désormais figé.');
    }

    /**
     * Repousser le terme d'une offre qui n'a pas encore produit son effet.
     *
     * Prolonger, c'est refaire l'offre : c'est un geste explicite, tracé, et
     * qui reste impossible sur un document déjà converti.
     */
    public function prolongerOffre(Request $request, Vente $vente): RedirectResponse
    {
        abort_unless($vente->pointDeVente->entreprise_id === Auth::user()->entreprise_id, 404);
        abort_unless($vente->estUneOffre(), 403);
        if ($r = self::refusSiAnnulee($vente)) {
            return $r;
        }

        $request->validate([
            'date_validite' => ['required', 'date', 'after_or_equal:today'],
        ], [
            'date_validite.after_or_equal' => 'Prolonger une offre, c\'est lui donner un terme à venir.',
        ]);

        if ($vente->estConverti()) {
            return back()->with(
                'erreur',
                'Ce document a déjà été converti : son terme n\'a plus d\'objet.'
            );
        }

        $vente->update(['date_validite' => $request->date('date_validite')->toDateString()]);

        return back()->with(
            'succes',
            'Validité prolongée jusqu\'au ' . $vente->fresh()->date_validite->format('d/m/Y') . '.'
        );
    }

    /**
     * « Confirmer la commande », depuis la page du devis.
     *
     * Même geste que « → Commande » de la liste : un bon de commande naît
     * sous son propre numéro `BC-`, et le devis dit ce qu'il est devenu. Le
     * bouton basculait l'étape sur place, et la commande gardait le numéro
     * `DV-` du devis.
     */
    public function confirmerCommande(Vente $vente): RedirectResponse
    {
        abort_unless($vente->pointDeVente->entreprise_id === Auth::user()->entreprise_id, 404);
        if ($r = self::refusSiAnnulee($vente)) {
            return $r;
        }
        if ($vente->etape !== 'Devis') {
            return back()->with('info', 'Le document n\'est pas à l\'étape Devis.');
        }

        if ($obstacle = self::obstacleALaConversion($vente)) {
            return back()->with('erreur', $obstacle);
        }

        $commande = self::copierEnCommande($vente);

        $route = request()->routeIs('caissier.*') ? 'caissier.ventes.imprimer' : 'admin.ventes.imprimer';

        return redirect()->route($route, $commande)
            ->with('succes', 'Commande client confirmée : bon de commande ' . $commande->numero_facture . '.');
    }

    /**
     * Les quantités et le règlement que la facturation reçoit de la requête.
     */
    private static function reglementDeLaRequete(Request $request): array
    {
        $request->validate([
            'mode_paiement'      => ['nullable', 'string', 'max:50'],
            'montant_paye'       => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
            'banque_id'          => ['required_if:mode_paiement,Banque', 'nullable', 'integer', Appartenance::a('codes_journaux', 'id')],
            'moyen_bancaire'     => ['required_if:mode_paiement,Banque', 'nullable', 'string', 'in:carte,virement,cheque'],
            'reference_paiement' => ['required_if:mode_paiement,Banque', 'nullable', 'string', 'max:255'],
        ], [
            'banque_id.required_if' => 'Veuillez sélectionner la banque.',
            'moyen_bancaire.required_if' => 'Veuillez sélectionner le moyen de paiement bancaire.',
            'reference_paiement.required_if' => 'Veuillez saisir le numéro ou référence de paiement.',
        ]);

        return [
            'mode'               => $request->input('mode_paiement'),
            'montant'            => $request->input('montant_paye'),
            'banque_id'          => $request->input('banque_id'),
            'moyen_bancaire'     => $request->input('moyen_bancaire'),
            'reference_paiement' => $request->input('reference_paiement'),
        ];
    }

    /**
     * Facture une commande en bloc : la facture naît sous son propre numéro,
     * ce que la commande n'a pas encore livré part à l'instant, ses bons de
     * livraison sont rattachés à la facture, et la commande se clôt.
     */
    private function facturerLaCommande(Request $request, Vente $commande): RedirectResponse
    {
        abort_unless($commande->pointDeVente->entreprise_id === Auth::user()->entreprise_id, 404);
        if ($r = self::refusSiAnnulee($commande)) {
            return $r;
        }

        if ($commande->etape === 'Facture') {
            return back()->with('info', 'Cette facture est déjà validée.');
        }
        if ($commande->etape !== 'Bon de commande') {
            return back()->with('erreur', 'Ce document n\'est pas un bon de commande.');
        }

        if ($obstacle = self::obstacleALaFacturation($commande)) {
            return back()->with('erreur', $obstacle);
        }

        $reglement = self::reglementDeLaRequete($request);

        $commande->load('details.produit', 'details.taxes', 'taxesPersonnalisees');
        if ($commande->details->isEmpty()) {
            return back()->with('erreur', 'Cette commande ne porte aucune ligne : il n\'y a rien à facturer.');
        }
        if ($manque = \App\Modules\Admin\Services\FacturationCommandeService::manqueDeStockPourLeReste($commande)) {
            return back()->with('erreur', '❌ ' . $manque);
        }

        $facture = DB::transaction(function () use ($commande, $reglement) {
            $bons = BonLivraison::where('vente_id', $commande->id)->whereNull('facture_vente_id')->get();

            $facture = \App\Modules\Admin\Services\FacturationCommandeService::etablir(
                $commande,
                \App\Modules\Admin\Services\FacturationCommandeService::quantitesDeLaCommande($commande),
                $reglement,
                [
                    'bon_livraison_id'  => $bons->count() === 1 ? $bons->first()->id : null,
                    'expedier_le_reste' => true,
                ]
            );

            // Les bons déjà établis sont couverts par cette facture : ils ne
            // se factureront pas une seconde fois.
            BonLivraison::whereIn('id', $bons->pluck('id'))
                ->update(['statut' => 'facture', 'facture_vente_id' => $facture->id]);

            \App\Modules\Admin\Services\FacturationCommandeService::clore($commande, $facture);

            return $facture;
        });

        $this->journaliser('facturation_commande', 'Vente', $facture->id);

        $route = request()->routeIs('caissier.*') ? 'caissier.ventes.imprimer' : 'admin.ventes.imprimer';

        return redirect()->route($route, $facture)
            ->with('succes', 'Facture ' . $facture->numero_facture . ' établie depuis la commande '
                . $commande->numero_facture . ' : stock mis à jour et écritures comptables générées.');
    }

    /**
     * « Valider & Facturer », depuis la page du bon de commande.
     */
    public function facturer(Request $request, Vente $vente): RedirectResponse
    {
        return $this->facturerLaCommande($request, $vente);
    }

    /**
     * Générer un avoir sur une facture de vente
     */
    /**
     * Le remboursement en espèces d'un avoir : sortie de caisse **et**
     * écriture. Seule la sortie de caisse était posée, et du TTC seulement —
     * la comptabilité ne voyait pas l'argent rendu, et le client gardait les
     * taxes parafiscales d'une vente annulée (le timbre, lui, reste dû).
     */
    private static function rembourserLAvoirEnEspeces(Vente $avoir, Vente $facture): void
    {
        $mode = strtolower((string) $facture->mode_paiement);
        if (! str_contains($mode, 'espèces') && ! str_contains($mode, 'especes') && ! str_contains($mode, 'caisse')) {
            return;
        }

        $montant = \App\Modules\Admin\Services\ComptabiliteService::montantsDeLAvoirVente($avoir)['net'];
        if ($montant <= 0) {
            return;
        }

        $soldeActuel = TresorerieJournal::where('point_de_vente_id', $facture->point_de_vente_id)
            ->orderByDesc('created_at')->value('solde_resultat') ?? 0;

        TresorerieJournal::create([
            'point_de_vente_id' => $facture->point_de_vente_id,
            'date_operation' => now()->toDateString(),
            'type_operation' => 'Décaissement',
            'libelle' => 'Remboursement Avoir client ' . $avoir->numero_facture,
            'mode_paiement' => $facture->mode_paiement,
            'montant_entree' => 0,
            'montant_sortie' => $montant,
            'solde_resultat' => $soldeActuel - $montant,
            'reference_document' => $avoir->numero_facture,
        ]);

        \App\Modules\Admin\Services\ComptabiliteService::genererEcritureRemboursementAvoirVente($avoir, $montant, (string) $facture->mode_paiement);
    }

    public function creerAvoir(Request $request, Vente $vente): RedirectResponse
    {
        abort_unless($vente->pointDeVente->entreprise_id === Auth::user()->entreprise_id, 404);
        abort_if($vente->type_facture === 'avoir', 400, "Impossible de générer un avoir sur une facture d'avoir.");

        // Un avoir corrige une facture. Établi sur un devis ou un bon de
        // commande, il faisait entrer en stock une marchandise qui n'en était
        // jamais sortie, et passait des écritures inverses d'une vente qui
        // n'avait pas eu lieu. Même règle que la liste des factures avoirables.
        if ($vente->etape !== 'Facture' || $vente->archived) {
            return back()->with('erreur', 'Un avoir ne s\'établit que sur une facture : ce document est '
                . ($vente->etape === 'Facture' ? 'archivé' : 'un ' . strtolower($vente->libelleEtape())) . '.');
        }

        $request->validate([
            'raison' => ['required', 'string', 'max:255'],
        ]);

        // L'avoir total reprend la facture entière. Si un avoir partiel l'a
        // déjà entamée, l'établir rendrait au client plus qu'il n'a payé
        // (chantier 8.1) : c'est le reste qui doit être crédité, par l'avoir
        // ligne à ligne.
        if ($vente->resteAAvoirer() + Vente::TOLERANCE_AVOIR < (float) $vente->montant_ttc) {
            return back()->withErrors([
                'items' => sprintf(
                    "Cette facture a déjà été avoirée en partie : il reste %s F sur %s F. "
                    . "Établissez un avoir sur le reste, ligne par ligne.",
                    \App\Providers\AppServiceProvider::montant($vente->resteAAvoirer()),
                    \App\Providers\AppServiceProvider::montant((float) $vente->montant_ttc)
                ),
            ]);
        }

        if (!Vente::whereKey($vente->id)->avoirables()->exists()) {
            return back()->with('erreur', 'Cette facture ne peut plus recevoir d\'avoir.');
        }

        $avoirId = self::etablirUnAvoirTotal($vente, (string) $request->raison);

        $this->journaliser('creation_avoir_vente', 'Vente', $avoirId);

        return redirect()->route(request()->routeIs('caissier.*') ? 'caissier.ventes.imprimer' : 'admin.ventes.imprimer', $avoirId)
            ->with('succes', "Facture d'avoir générée avec succès ! Les stocks et écritures comptables inverses ont été validés.");
    }

    /**
     * Le taux d'une saisie libre : TEE/TCE/RME sont exonérés légalement, les
     * autres régimes appliquent le taux normal. Une seule règle pour la ligne
     * et pour le total de la facture.
     */
    private static function tauxLigneLibre(): float
    {
        $regimeFiscal = Auth::user()->entreprise?->regime_imposition;

        return in_array($regimeFiscal, Produit::REGIMES_EXONERATION_LEGALE, true) ? 0.0 : 18.0;
    }

    /** Le refus opposé à tout geste sur une pièce annulée (26/10/2026). */
    private static function refusSiAnnulee(Vente $vente): ?RedirectResponse
    {
        return $vente->estAnnulee()
            ? back()->with('erreur', $vente->libelleEtape() . ' ' . $vente->numero_facture . ' est annulé(e) : plus rien ne s\'y fait.')
            : null;
    }

    /**
     * Annuler un devis ou un bon de commande (26/10/2026).
     *
     * Rien n'est en jeu : la marchandise ne sort qu'à la livraison, et un
     * devis comme une commande n'ont ni écriture ni certification. La pièce
     * reste dans la liste, marquée « Annulée » avec son motif ; elle n'engage
     * plus le stock et ne se livre plus. Une commande déjà livrée, même en
     * partie, ou déjà facturée, ne s'annule pas : ce qui est parti se règle
     * par la facture et l'avoir.
     */
    public function annulerCommande(Request $request, Vente $vente): RedirectResponse
    {
        abort_unless($vente->pointDeVente->entreprise_id === Auth::user()->entreprise_id, 404);

        $donnees = $request->validate([
            'motif' => ['required', 'string', 'max:200'],
        ], ['motif.required' => 'Indiquez le motif de l\'annulation.']);

        $refus = match (true) {
            !in_array($vente->etape, ['Devis', 'Bon de commande'], true) => 'Seuls un devis ou un bon de commande s\'annulent ici.',
            $vente->estAnnulee() => 'Ce document est déjà annulé.',
            $vente->estConverti() => 'Ce document a déjà été transformé : annulez la pièce qui en est née.',
            $vente->aDesLivraisons() => 'Cette commande a déjà été livrée, au moins en partie : elle ne s\'annule plus.',
            default => null,
        };
        if ($refus) {
            return back()->with('erreur', $refus);
        }

        $vente->forceFill(['statut' => Vente::STATUT_ANNULEE]
            + (\App\Support\Structure::aColonne('ventes', 'motif_annulation') ? ['motif_annulation' => $donnees['motif']] : []))
            ->save();

        $this->journaliser('annulation_commande_vente', 'Vente', $vente->id);

        return back()->with('succes', $vente->libelleEtape() . ' ' . $vente->numero_facture . ' annulé(e).');
    }

    /**
     * Annuler une facture **non normalisée** (16/10/2026).
     *
     * C'est courant : une vente saisie par erreur, un client qui se rétracte
     * au comptoir. La marchandise revient en stock comme si elle n'avait pas
     * quitté l'entrepôt, au coût de sa sortie ; les écritures sont
     * contre-passées ; un paiement en espèces est rendu. Tout passe par un
     * avoir total interne, pour que chaque total (chiffre d'affaires, caisse,
     * Comptaflow) le retranche de lui-même — sans jamais partir à la DGI.
     *
     * Une facture normalisée ne s'annule pas : la DGI l'a certifiée, seul un
     * avoir la corrige.
     */
    public function annuler(Request $request, Vente $vente): RedirectResponse
    {
        abort_unless($vente->pointDeVente->entreprise_id === Auth::user()->entreprise_id, 404);

        $donnees = $request->validate([
            'motif' => ['required', 'string', 'max:200'],
        ], ['motif.required' => 'Indiquez le motif de l\'annulation.']);

        $refus = match (true) {
            $vente->normalise => 'Cette facture est normalisée : la DGI l\'a certifiée, elle ne s\'annule pas. Établissez un avoir.',
            $vente->type_facture === 'avoir' => 'Un avoir ne s\'annule pas.',
            $vente->etape !== 'Facture' || $vente->archived => 'Seule une facture en cours s\'annule.',
            $vente->estAnnulee() => 'Cette facture est déjà annulée.',
            $vente->resteAAvoirer() + Vente::TOLERANCE_AVOIR < (float) $vente->montant_ttc => 'Cette facture a déjà reçu un avoir : corrigez le reste par un avoir.',
            default => null,
        };
        if ($refus) {
            return back()->with('erreur', $refus);
        }

        // Trois tentatives : l'annulation verrouille les fiches de stock que
        // la caisse, au même instant, peut tenir pour une vente du même
        // article. MySQL tranche alors en sacrifiant l'une des deux (erreur
        // 1213, constatée en production le 16/10/2026) ; Laravel ne rejoue la
        // transaction que si on le lui demande. Rien ne sort de la base ici
        // (pas d'appel à la DGI), rejouer est donc sans risque.
        DB::transaction(function () use ($vente, $donnees) {
            self::etablirUnAvoirTotal($vente, 'Annulation : ' . $donnees['motif']);
            $vente->update(['statut' => Vente::STATUT_ANNULEE]);
        }, 3);

        $this->journaliser('annulation_facture_vente', 'Vente', $vente->id);

        return back()->with('succes', "Facture {$vente->numero_facture} annulée : le stock est réinjecté"
            . (Auth::user()->entreprise?->comptabiliteOuverte() ? ' et les écritures contre-passées.' : '.'));
    }

    /**
     * L'avoir total d'une facture : la pièce d'avoir, le retour de la
     * marchandise au coût de sa sortie, la contre-passation et, si la facture
     * a été payée en espèces, le remboursement. Partagé par l'avoir et par
     * l'annulation d'une facture non normalisée (16/10/2026).
     */
    public static function etablirUnAvoirTotal(Vente $vente, string $raison): int
    {
        $avoirId = null;

        DB::transaction(function () use ($vente, $raison, &$avoirId) {
            $numAvoir = \App\Modules\Admin\Services\NumerotationService::genererNumeroVente(
                $vente->pointDeVente->entreprise_id,
                'Facture',
                'avoir',
                (int) $vente->point_de_vente_id
            );

            // 1. Création de la facture d'avoir
            $avoir = Vente::create([
                'point_de_vente_id' => $vente->point_de_vente_id,
                'client_id' => $vente->client_id,
                'utilisateur_id' => Auth::id(),
                'numero_facture' => $numAvoir,
                'date_vente' => now()->toDateString(),
                'mode_paiement' => $vente->mode_paiement,
                'moyen_bancaire' => $vente->moyen_bancaire,
                'reference_paiement' => $raison, // Raison de l'avoir
                'montant_ht' => $vente->montant_ht,
                'montant_tva' => $vente->montant_tva,
                'remise' => $vente->remise,
                'remise_taux' => $vente->remise_taux,
                'montant_ttc' => $vente->montant_ttc,
                'statut' => Vente::STATUT_AVOIR,
                'type_facture' => 'avoir',
                'etape' => 'Facture',
                'parent_id' => $vente->id,
                'raison_avoir' => $raison,
                'autres_mentions' => $vente->autres_mentions,
                'pied_de_page' => $vente->pied_de_page,
            ]);

            // 2. Copie des détails et retour en stock
            foreach ($vente->details as $detail) {
                VenteDetail::create([
                    'vente_id' => $avoir->id,
                    'produit_id' => $detail->produit_id,
                    'reference_produit' => $detail->reference_produit ?: $detail->produit?->reference,
                    'libelle_virtuel' => $detail->libelle_virtuel,
                    'quantite' => $detail->quantite,
                    'unite' => $detail->unite,
                    'prix_unitaire' => $detail->prix_unitaire,
                    'remise_taux' => $detail->remise_taux,
                    'montant_tva' => $detail->montant_tva,
                    'montant_ttc' => $detail->montant_ttc,
                    'fne_invoice_item_id' => $detail->fne_invoice_item_id,
                ]);

                // Retour de la marchandise en stock vendable.
                //
                // Un avoir total annule la vente entiere : la marchandise
                // revient telle quelle. L'avoir partiel, lui, laisse le choix
                // ligne par ligne — voir `retournerLaMarchandise()`.
                if ($detail->produit && $detail->produit->estStockable()) {
                    StockService::entree(
                        $detail->produit,
                        (int) $vente->point_de_vente_id,
                        (float) $detail->quantite,
                        MouvementStock::RETOUR_CLIENT,
                        ['piece' => $avoir, 'reference' => $numAvoir, 'client_id' => $vente->client_id]
                            + self::coutDeLaSortieDOrigine($vente, $detail->produit)
                    );
                }
            }

            // 3. Écritures comptables
            \App\Modules\Admin\Services\ComptabiliteService::genererEcritureAvoirVente($avoir);

            // 4. Facture payée en espèces : le client est remboursé de ce que
            // l'avoir lui rend, taxes parafiscales comprises.
            self::rembourserLAvoirEnEspeces($avoir, $vente);

            $avoirId = $avoir->id;
        }, 3); // rejouée en cas de deadlock, comme l'annulation

        return (int) $avoirId;
    }

    /**
     * Lot H : Normalisation manuelle DGI/FNE.
     * Dispatch le job de normalisation pour une facture de vente non encore normalisée.
     */
    public function normaliser(Vente $vente): RedirectResponse
    {

        abort_unless(
            $vente->pointDeVente->entreprise_id === Auth::user()->entreprise_id,
            404
        );

        if ($vente->normalise) {
            return back()->with('info', 'Cette facture est déjà normalisée.');
        }

        if ($vente->etape !== 'Facture') {
            return back()->with('erreur', 'Seules les factures finalisées peuvent être normalisées.');
        }

        // Une facture annulée, et l'avoir interne qui l'annule, ne partent pas
        // à la DGI : la plateforme ne peut créditer qu'une pièce certifiée.
        if ($vente->estAnnulee() || $vente->estAnnulationInterne()) {
            return back()->with('erreur', 'Cette pièce relève d\'une annulation avant normalisation : elle ne part pas à la DGI.');
        }

        // Ce qui manque est dit, avec de quoi le remplir : la saisie n'exige
        // aucune information fiscale, la normalisation si.
        $manquants = $vente->pointDeVente->entreprise->elementsNormalisationManquants();
        if ($manquants !== []) {
            return back()
                ->with('normalisation_impossible', $manquants)
                ->with('normalisation_impossible_piece', $vente->numero_facture);
        }

        NormaliserFactureFne::dispatchSync($vente);

        $this->journaliser('normalisation_manuelle_vente', 'Vente', $vente->id);

        if ($vente->fresh()->normalise) {
            return back()->with('succes', 'La normalisation DGI a été effectuée avec succès. Le document est maintenant normalisé.');
        }

        // Non normalisée : le job a consigné un rejet. On le relit pour dire à
        // l'utilisateur ce qui s'est passé, et — si la DGI a examiné puis
        // refusé la pièce — on lance la relève du portail sans attendre le
        // passage horaire, pour aller chercher le nom réellement déclaré.
        $rejet = FneRejet::where('piece_type', 'vente')
            ->where('piece_id', $vente->id)
            ->where('statut', FneRejet::STATUT_OUVERT)
            ->latest('id')
            ->first();

        // Un établissement non activé sur l'espace FNE : rien à corriger dans
        // Selflow, ni orthographe ni relevé — il faut le dire tel quel.
        if ($rejet && $rejet->concernePointDeVenteInactif()) {
            return back()
                ->with('erreur', FneRejet::phrasePointDeVenteInactif($vente->pointDeVente?->nom))
                ->with('erreur_action', [[
                    'url'   => route('admin.fne.rejets'),
                    'label' => 'Voir le refus de la DGI',
                ]]);
        }

        if ($rejet && $rejet->cause === FneRejet::CAUSE_DGI) {
            ScraperPortailFneService::relancerApresRejet($rejet->login);

            // Importer les relevés disponibles et créer automatiquement tout point de vente FNE manquant dans Selflow
            \Illuminate\Support\Facades\Artisan::call('portail-fne:importer');
            $entreprise = $rejet->entreprise ?? $vente->pointDeVente?->entreprise ?? Auth::user()->entreprise;
            if ($entreprise) {
                app(\App\Modules\Admin\Services\PointsDeVentePortailService::class)->importer($entreprise);
            }

            // Diagnostiquer immédiatement le rejet et sauvegarder en base
            $correcteur = app(\App\Modules\Admin\Services\CorrectionFneService::class);
            $diagnostic = app(\App\Modules\Admin\Services\DiagnosticFneService::class)->diagnostiquer($rejet);
            $rejet->update([
                'diagnostic' => $diagnostic,
                'statut'     => $rejet->statut === FneRejet::STATUT_RESOLU
                    ? FneRejet::STATUT_RESOLU
                    : FneRejet::STATUT_DIAGNOSTIQUE,
            ]);
            $rejet->refresh();

            // S'il n'y a qu'un seul nom au portail : corriger directement sans étape humaine
            $correctionDirecte = $correcteur->correctionApplicable($rejet);
            if ($correctionDirecte !== null) {
                $fait = $correcteur->corriger($rejet, synchrone: true);
                if ($fait !== null) {
                    $msg = ($fait['mode'] ?? 'bascule') === 'cree'
                        ? sprintf('Le point de vente « %s » a été créé automatiquement dans Selflow d\'après la DGI, et la facture a été normalisée.', $fait['nouveau'])
                        : sprintf('La facture a été rattachée au point de vente « %s » et normalisée avec succès.', $fait['nouveau']);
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

            $champs = $rejet->nomsDesChamps();
            $precision = $champs ? ' (' . implode(', ', $champs) . ')' : '';

            return back()
                ->with('avertissement', sprintf(
                    "Normalisation impossible car le point de vente sélectionné n'est pas reconnu%s : le point de vente n'est pas déclaré à "
                    . "l'identique sur votre espace FNE. Veuillez sélectionner ou écrire avec l'orthographe correcte le point de vente au niveau de la FNE. Récupération des points de vente sur le portail en cours...",
                    $precision
                ))
                ->with('rejet_en_cours_id', $rejet->id)
                ->with('avertissement_action', [
                    [
                        'url' => route('admin.fne.rejets'),
                        'label' => 'Voir les rejets FNE',
                    ],
                ]);
        }

        if ($rejet && $rejet->estReseau()) {
            // Une coupure n'est pas un refus : la DGI n'a rien vu de la pièce.
            // Et rien ne la reprendra tout seul — aucune tâche planifiée ne
            // rejoue les rejets « réseau », et le job lancé par ce bouton n'a
            // pas de file derrière lui pour le rejouer. Le message promettait
            // une reprise automatique qui n'existe pas : on rend la main, avec
            // le bouton qui permet de la reprendre.
            return back()
                ->with(
                    'erreur',
                    "La plateforme FNE est injoignable pour le moment : la facture n'a pas été "
                    . "envoyée, et la DGI n'a rien refusé. Réessayez dans un instant — le rejet "
                    . 'se refermera de lui-même dès que la pièce passera.'
                )
                ->with('erreur_action', [
                    [
                        'url' => request()->routeIs('caissier.*')
                            ? route('caissier.ventes.normaliser', $vente)
                            : route('admin.ventes.normaliser', $vente),
                        'label' => 'Réessayer',
                        'method' => 'post',
                    ]
                ]);
        }

        return back()->with(
            'erreur',
            "La normalisation n'a pas abouti."
            . ($rejet?->message ? ' Motif rendu : ' . \Illuminate\Support\Str::limit($rejet->message, 300) : '')
            . " Le détail est sur l'écran des rejets FNE."
        );
    }

    // ──────────────────────────────────────────────────────────────────────────
    // WORKFLOW DEVIS → COMMANDE → FACTURE
    // ──────────────────────────────────────────────────────────────────────────

    /**
     * Passer un devis/commande au statut Envoyé.
     */
    /**
     * Le prestataire externe et les patients saisis (24/11/2026). Un nom
     * nouveau devient un tiers : prestataire (hôpital, clinique) ou patient.
     *
     * @return array{0: ?int, 1: array<string, int>} [prestataire, clé saisie => patient]
     */
    private function resoudrePrestataireEtPatients(Request $request, $entreprise, int $siteId): array
    {
        $prestataireId = null;
        if ($request->filled('prestataire_id')) {
            $choisi = Client::where('entreprise_id', $entreprise->id)->whereKey((int) $request->input('prestataire_id'))->first();
            if ($choisi) {
                // Un client existant choisi comme prestataire le devient.
                if (! $choisi->est_apporteur) {
                    $choisi->forceFill(['est_apporteur' => true])->save();
                }
                $prestataireId = $choisi->id;
            }
        }
        if (! $prestataireId && trim((string) $request->input('prestataire_nom')) !== '') {
            $prestataireId = $this->tiersParNom($entreprise, trim((string) $request->input('prestataire_nom')), true);
        }

        $patients = [];
        foreach ((array) $request->input('patients', []) as $cle) {
            $cle = trim((string) $cle);
            if (str_starts_with($cle, 'id:')) {
                $id = Client::where('entreprise_id', $entreprise->id)->whereKey((int) substr($cle, 3))->value('id');
            } elseif (str_starts_with($cle, 'nom:') && trim(substr($cle, 4)) !== '') {
                $id = $this->tiersParNom($entreprise, mb_substr(trim(substr($cle, 4)), 0, 150), false);
            } else {
                $id = null;
            }
            if ($id) {
                $patients[$cle] = (int) $id;
            }
        }

        return [$prestataireId ? (int) $prestataireId : null, $patients];
    }

    /** Le tiers de ce nom, ou un nouveau, numéroté comme tout client. */
    private function tiersParNom($entreprise, string $nom, bool $prestataire): int
    {
        $existant = Client::where('entreprise_id', $entreprise->id)->where('nom', $nom)
            ->where('est_apporteur', $prestataire)->value('id');
        if ($existant) {
            return (int) $existant;
        }
        $compte = \App\Modules\Admin\Services\ImputationService::compteDeTiers($entreprise, 'client', null);

        return (int) Client::create([
            'entreprise_id' => $entreprise->id,
            'nom' => $nom,
            'type_facturation' => $prestataire ? 'B2B' : 'B2C',
            'compte_comptable' => $compte,
            'numero_tiers' => \App\Modules\Admin\Services\NumerotationTiersService::pourClient($entreprise, (string) $compte, $nom),
            'est_apporteur' => $prestataire,
        ])->id;
    }

    /**
     * Plusieurs patients sans prestataire : une facture par patient, avec les
     * lignes affectées à chacun (24/11/2026, choix du propriétaire).
     */
    private function uneFactureParPatient(Request $request, array $patients): RedirectResponse
    {
        $articles = array_values((array) $request->input('articles', []));
        $sansPatient = array_filter($articles, fn ($a) => ! isset($patients[(string) ($a['patient'] ?? '')]));
        if ($sansPatient !== []) {
            return back()->withInput()->with('error', 'Sans prestataire externe, chaque patient reçoit sa propre facture : affectez chaque analyse à un patient (« Pour : … »).');
        }

        $faites = 0;
        $derniere = null;
        foreach ($patients as $cle => $id) {
            $lignes = array_values(array_filter($articles, fn ($a) => (string) ($a['patient'] ?? '') === (string) $cle));
            if ($lignes === []) {
                continue;
            }
            $sous = $request->duplicate();
            $sous->setLaravelSession($request->session());
            $sous->setUserResolver($request->getUserResolver());
            $sous->setRouteResolver($request->getRouteResolver());
            $sous->merge(['patients' => ['id:' . $id], 'prestataire_id' => null, 'prestataire_nom' => null,
                'articles' => array_map(fn ($a) => array_merge($a, ['patient' => 'id:' . $id]), $lignes), '_par_patient' => 1, 'montant_paye' => null,
                // Un jeton anti-double-envoi par facture de patient : le même
                // jeton aurait fait refuser la deuxième.
                'jeton_envoi' => $request->filled('jeton_envoi') ? substr((string) $request->input('jeton_envoi'), 0, 50) . '-p' . $id : null]);
            $avant = Vente::withoutGlobalScopes()->max('id');
            $derniere = $this->enregistrer($sous);
            if ((int) Vente::withoutGlobalScopes()->max('id') > (int) $avant) {
                $faites++;
            } else {
                return $derniere;
            }
        }

        return ($derniere ?? back())->with('succes', $faites . ' facture(s) établie(s) : une par patient.');
    }

    /** Les patients d'une facture (table `vente_patients`). */
    private static function rattacherLesPatients(int $venteId, Request $request): void
    {
        $patients = (array) $request->attributes->get('patients_vente', []);
        if ($patients === [] || ! \App\Support\Structure::aTable('vente_patients')) {
            return;
        }
        foreach (array_unique(array_values($patients)) as $clientId) {
            \App\Modules\Admin\Modeles\VentePatient::firstOrCreate(['vente_id' => $venteId, 'client_id' => (int) $clientId]);
        }
    }

    /** Le patient de la ligne (« Pour : … »), s'il est l'un des patients de la facture. */
    private static function patientDeLaLigne(array $article, Request $request): array
    {
        $patients = (array) $request->attributes->get('patients_vente', []);
        $cle = (string) ($article['patient'] ?? '');
        if ($patients === [] || ! \App\Support\Structure::aColonne('vente_details', 'patient_id')) {
            return [];
        }
        if (isset($patients[$cle])) {
            return ['patient_id' => $patients[$cle]];
        }

        // Un seul patient : toutes ses lignes sont les siennes.
        return count($patients) === 1 ? ['patient_id' => reset($patients)] : [];
    }

    /**
     * Qui a réalisé la prestation de cette ligne (module « prestataires » de
     * l'espace sur mesure, 23/11/2026). Seulement un prestataire de
     * l'entreprise ; sinon rien n'est écrit.
     */
    private static function intervenantDeLaLigne(array $article): array
    {
        $entreprise = Auth::user()?->entreprise;
        if (empty($article['intervenant_id']) || ! \App\Modules\Admin\Modeles\Intervenant::moduleActif($entreprise)) {
            return [];
        }
        $id = \App\Modules\Admin\Modeles\Intervenant::where('entreprise_id', $entreprise->id)->whereKey((int) $article['intervenant_id'])->value('id');

        return $id ? ['intervenant_id' => (int) $id] : [];
    }

    /**
     * Le site où se fait la vente (23/11/2026, O'Super prix).
     *
     * La fiche article disait 13 sacs, la vente « disponible 0 » : le site de
     * la vente n'était pas un vrai site. Un caissier sans affectation n'en
     * avait aucun ; un administrateur en affichage « Tous les sites » vendait
     * sur le site « tout ». Le stock se cherchait donc là où il n'y en a pas.
     *
     * Ordre : le site du membre affecté ; sinon le site actif s'il est un vrai
     * site de l'entreprise ; sinon le site d'ouverture ; sinon, s'il n'y en a
     * qu'un, le seul site de l'entreprise ; sinon le premier par nom (jamais un
     * site inventé : son nom part à la DGI).
     */
    private static function siteDeVente($entreprise): ?int
    {
        $utilisateur = Auth::user();
        $sites = PointDeVente::where('entreprise_id', $entreprise->id);
        $estDeLEntreprise = fn ($id) => $id && is_numeric($id) && (clone $sites)->whereKey((int) $id)->exists();

        if ($utilisateur->estCaissier() || $utilisateur->estAffecteAUnSite()) {
            if ($estDeLEntreprise($utilisateur->point_de_vente_id)) {
                return (int) $utilisateur->point_de_vente_id;
            }
        } else {
            foreach ([session('point_de_vente_actif_id'), $utilisateur->pointDeVenteDOuverture()] as $candidat) {
                if ($estDeLEntreprise($candidat)) {
                    return (int) $candidat;
                }
            }
        }

        $id = (clone $sites)->orderBy('nom')->value('id');

        return $id ? (int) $id : null;
    }

    /**
     * Où se trouve le stock qui manque ici (23/11/2026, O'Super prix) : la
     * fiche article montrait 13, la vente disait 0. Le stock est tenu par
     * site ; l'entrée avait été faite sur un autre site que celui de la vente.
     * Le message le dit, avec le site, pour qu'on sache quoi faire.
     */
    private static function ouEstLeStock(Produit $produit, int $pointDeVenteId): string
    {
        $site = PointDeVente::whereKey($pointDeVenteId)->value('nom');
        $ailleurs = \App\Modules\Admin\Modeles\Stock::where('produit_id', $produit->id)
            ->where('point_de_vente_id', '!=', $pointDeVenteId)
            ->where('quantite_disponible', '>', 0)
            ->with('pointDeVente:id,nom')
            ->get()
            ->map(fn ($s) => rtrim(rtrim(number_format((float) $s->quantite_disponible, 3, ',', ' '), '0'), ',') . ' sur « ' . ($s->pointDeVente?->nom ?? 'un autre site') . ' »');

        $texte = $site ? " Vente sur le site « {$site} »." : '';
        if ($ailleurs->isNotEmpty()) {
            $texte .= ' Le stock est ailleurs : ' . $ailleurs->implode(', ') . '. Faites un transfert vers ce site, ou vendez depuis le site qui a le stock.';
        }

        return $texte;
    }

    /** La facture envoyée au client par e-mail, en PDF (23/11/2026). */
    public function envoyerParEmail(Vente $vente): RedirectResponse
    {
        abort_unless($vente->pointDeVente->entreprise_id === Auth::user()->entreprise_id, 404);

        [$ok, $message] = app(\App\Modules\Admin\Services\EnvoiFactureClientService::class)->envoyer($vente);
        if ($ok) {
            $this->journaliser('facture_envoyee_client', 'Vente', $vente->id);
        }

        return back()->with($ok ? 'succes' : 'erreur', $message);
    }

    public function envoyer(Vente $vente): RedirectResponse
    {
        abort_unless($vente->pointDeVente->entreprise_id === Auth::user()->entreprise_id, 404);
        abort_unless(in_array($vente->etape, ['Devis', 'Bon de commande']), 403);
        if ($r = self::refusSiAnnulee($vente)) {
            return $r;
        }

        $vente->update(['statut' => 'Envoyé']);

        return back()->with('succes', ucfirst(strtolower($vente->etape)) . ' marqué comme envoyé.');
    }

    /**
     * Le bon de commande né d'un devis : une pièce nouvelle, sous son propre
     * numéro, et le devis archivé qui dit ce qu'il est devenu.
     */
    private static function copierEnCommande(Vente $vente): Vente
    {
        $commande = DB::transaction(function () use ($vente) {
            // 1. Cloner en Bon de commande
            $entrepriseId = $vente->pointDeVente->entreprise_id;
            $nouveauNumero = \App\Modules\Admin\Services\NumerotationService::genererNumeroVente($entrepriseId, 'Bon de commande', null, (int) $vente->point_de_vente_id);

            $clone = $vente->replicate(['archived', 'normalise', 'numero_fne', 'signature_dgi', 'qr_code_data']);
            $clone->numero_facture = $nouveauNumero;
            $clone->etape = 'Bon de commande';
            $clone->statut = 'Brouillon';
            $clone->archived = false;
            $clone->normalise = false;
            $clone->numero_fne = null;
            $clone->signature_dgi = null;
            $clone->qr_code_data = null;

            // **La pièce naît aujourd'hui.** `replicate()` recopiait la date du
            // devis : une commande de juin issue d'un devis de janvier était
            // datée de janvier, se rangeait dans la période de janvier, et la
            // facture qui en découlait entrait dans la déclaration du mauvais
            // mois. L'acceptation du client, elle, appartient au devis : elle
            // ne se recopie pas non plus.
            $clone->date_vente = now()->toDateString();
            $clone->date_validite = now()->addDays(Vente::VALIDITE_PAR_DEFAUT)->toDateString();
            $clone->date_acceptation = null;
            $clone->accepte_par = null;
            $clone->converti_en_id = null;
            $clone->save();

            // 2. Cloner les lignes de détail, avec leurs taxes
            foreach ($vente->details()->with('taxes')->get() as $detail) {
                $newDetail = $detail->replicate(['fne_invoice_item_id']);
                $newDetail->vente_id = $clone->id;
                $newDetail->quantite_livree = 0;
                $newDetail->save();

                foreach ($detail->taxes as $taxe) {
                    $newDetail->taxes()->create(['nom' => $taxe->nom, 'taux' => $taxe->taux]);
                }
            }

            foreach ($vente->taxesPersonnalisees as $taxe) {
                $clone->taxesPersonnalisees()->create([
                    'nom' => $taxe->nom, 'taux' => $taxe->taux, 'montant' => $taxe->montant,
                ]);
            }

            // 3. Le devis d'origine dit ce qu'il est devenu. `archived` seul ne
            //    le disait pas, et n'empêchait pas une seconde conversion : le
            //    même devis produisait deux commandes, donc deux livraisons.
            $vente->update(['archived' => true, 'converti_en_id' => $clone->id]);

            return $clone;
        });

        self::transmettreLaCommandeEnB2b($commande);

        return $commande;
    }

    /**
     * Convertir un devis en bon de commande.
     * L'original est archivé, un clone est créé à l'étape Bon de commande.
     */
    public function convertirEnCommande(Vente $vente): RedirectResponse
    {
        abort_unless($vente->pointDeVente->entreprise_id === Auth::user()->entreprise_id, 404);
        if ($r = self::refusSiAnnulee($vente)) {
            return $r;
        }
        if ($vente->etape !== 'Devis') {
            return back()->with('erreur', 'Ce document n\'est pas un devis.');
        }

        if ($obstacle = self::obstacleALaConversion($vente)) {
            return back()->with('erreur', $obstacle);
        }

        self::copierEnCommande($vente);

        return back()->with('succes', 'Le devis a été converti en bon de commande et archivé.');
    }

    /**
     * « → Facture », depuis la liste des bons de commande.
     *
     * Une vraie facturation, et la même que « Valider & Facturer » : la
     * conversion produisait une facture sans écriture comptable ni
     * certification, et renvoyait vers l'écran de modification, qui reprenait
     * les prix du catalogue du jour au lieu de ceux de la commande.
     */
    public function convertirEnFacture(Request $request, Vente $vente): RedirectResponse
    {
        abort_unless($vente->pointDeVente->entreprise_id === Auth::user()->entreprise_id, 404);
        if ($r = self::refusSiAnnulee($vente)) {
            return $r;
        }
        if ($vente->etape !== 'Bon de commande') {
            return back()->with('erreur', 'Ce document n\'est pas un bon de commande.');
        }

        return $this->facturerLaCommande($request, $vente);
    }

    /**
     * Établir la facture correspondant à un reçu déjà émis.
     *
     * C'est le seul sens prévu par la DGI : les champs `isRne` et `rne` de
     * l'API désignent « le numéro du reçu pour lequel la facture est émise ».
     * Rien ne permet en revanche de rattacher un reçu à une facture antérieure,
     * aussi ce sens n'est-il pas proposé.
     *
     * Le reçu d'origine est conservé tel quel — il a pu être remis au client :
     * on ne le réécrit pas. La facture reprend ses informations, les deux
     * pièces se pointent mutuellement, et la facture naît non normalisée
     * puisqu'elle doit obtenir sa propre certification.
     */
    public function convertirPiece(Vente $vente): RedirectResponse
    {
        abort_unless($vente->pointDeVente->entreprise_id === Auth::user()->entreprise_id, 404);
        if ($r = self::refusSiAnnulee($vente)) {
            return $r;
        }

        if ($vente->type_facture === 'avoir') {
            return back()->with('erreur', 'Un avoir ne peut pas être converti.');
        }

        if ($vente->etape !== 'Facture') {
            return back()->with('erreur', 'Seule une pièce validée peut être convertie.');
        }

        if (!$vente->estRecu()) {
            return back()->with('erreur', "Seul un reçu peut donner lieu à une facture. La DGI ne prévoit pas l'opération inverse.");
        }

        if ($vente->pieceLiee) {
            return back()->with('erreur', 'Ce reçu a déjà donné lieu à la facture ' . $vente->pieceLiee->numero_facture . '.');
        }

        $versRecu = false;
        $nouvelleCle = null;

        DB::transaction(function () use ($vente, $versRecu, &$nouvelleCle) {
            $entrepriseId = $vente->pointDeVente->entreprise_id;

            $clone = $vente->replicate([
                'archived',
                'normalise',
                'numero_fne',
                'signature_dgi',
                'qr_code_data',
                'fichier_fne_pdf_url',
                'fne_invoice_id',
            ]);
            $clone->numero_facture = \App\Modules\Admin\Services\NumerotationService::genererNumeroVente($entrepriseId, 'Facture', null, (int) $clone->point_de_vente_id);
            $clone->type_piece = Vente::TYPE_FACTURE;
            $clone->type_facture = 'proformat';
            $clone->piece_liee_id = $vente->id;
            $clone->archived = false;
            $clone->normalise = false;
            $clone->numero_fne = null;
            $clone->signature_dgi = null;
            $clone->qr_code_data = null;
            $clone->fichier_fne_pdf_url = null;
            $clone->fne_invoice_id = null;
            $clone->save();

            // Les lignes sont recopiées sans les identifiants FNE de la pièce
            // d'origine : ils appartiennent à sa certification, pas à celle-ci.
            foreach ($vente->details as $detail) {
                $nouveauDetail = $detail->replicate(['fne_invoice_item_id']);
                $nouveauDetail->vente_id = $clone->id;
                $nouveauDetail->fne_invoice_item_id = null;
                $nouveauDetail->save();

                foreach ($detail->taxes as $taxe) {
                    $nouveauDetail->taxes()->create(['nom' => $taxe->nom, 'taux' => $taxe->taux]);
                }
            }

            foreach ($vente->taxesPersonnalisees as $taxe) {
                $clone->taxesPersonnalisees()->create([
                    'nom' => $taxe->nom,
                    'taux' => $taxe->taux,
                    'montant' => $taxe->montant,
                ]);
            }

            // Lien symétrique : chaque pièce désigne sa contrepartie
            $vente->update(['piece_liee_id' => $clone->id]);

            $nouvelleCle = $clone->getRouteKey();
        });

        $route = request()->routeIs('caissier.*') ? 'caissier.ventes.imprimer' : 'admin.ventes.imprimer';

        return redirect()->route($route, $nouvelleCle)
            ->with('succes', "La facture du reçu « {$vente->numero_facture} » a été établie. Elle reste à normaliser auprès de la DGI.");
    }

    /**
     * Supprimer définitivement une vente archivée.
     */
    public function supprimer(Vente $vente): RedirectResponse
    {
        abort_unless($vente->pointDeVente->entreprise_id === Auth::user()->entreprise_id, 404);
        abort_if($vente->type_facture === 'avoir', 403, "Impossible de supprimer une facture d'avoir.");
        abort_unless($vente->archived, 403, 'Seuls les documents archivés peuvent être supprimés.');

        // Une offre convertie est le premier maillon d'une chaîne : la
        // supprimer laisse la commande, puis la facture, sans l'accord qui les
        // fonde. C'est précisément ce qu'on oppose en cas de contestation.
        abort_if(
            $vente->estConverti(),
            403,
            'Ce document a été converti en ' . ($vente->convertiEn?->numero_facture ?? 'une autre pièce')
            . " : il fonde la pièce qui en découle et ne peut pas être supprimé."
        );

        $etape = $vente->etape;
        $vente->details()->delete();
        $vente->delete();

        $routeParam = match ($etape) {
            'Devis' => '?etape=Devis&archives=1',
            'Bon de commande' => '?etape=Bon+de+commande&archives=1',
            default => '?archives=1',
        };

        $baseRoute = request()->routeIs('caissier.*') ? 'caissier.ventes.factures' : 'admin.ventes.factures';
        return redirect()->route($baseRoute)->withInput(['etape' => $etape, 'archives' => '1'])
            ->with('succes', 'Document supprimé définitivement.');
    }

    public function rechercherFacturesPourAvoir(Request $request): \Illuminate\Http\JsonResponse
    {
        $entreprise = Auth::user()->entreprise;
        $q = $request->query('q');

        $query = Vente::with('client')
            ->whereHas('pointDeVente', fn($queryPdv) => $queryPdv->where('entreprise_id', $entreprise->id))
            ->avoirables();

        if ($q) {
            $query->where(function ($querySearch) use ($q) {
                $querySearch->where('numero_facture', 'like', "%{$q}%")
                    ->orWhere('numero_fne', 'like', "%{$q}%")
                    ->orWhereHas('client', fn($queryClient) => $queryClient->where('nom', 'like', "%{$q}%"));
            });
        }

        $factures = $query->latest()->limit(10)->get()->map(function ($f) {
            return [
                // L'identifiant public, celui que les adresses portent depuis
                // que les URL ne montrent plus les identifiants de base. Le
                // numérique était renvoyé ici, et l'écran le remettait ensuite
                // dans une adresse qui attend un uuid : la requête tombait sur
                // un 404 (Not Found — introuvable), et le script, qui lisait la
                // réponse en JSON, recevait la page d'erreur en HTML.
                'id' => $f->uuid,
                'text' => $f->libellePourAvoir(),
                'reste' => round(max(0, (float) $f->montant_ttc - (float) ($f->deja_avoire ?? 0)), 2),
            ];
        });

        return response()->json($factures);
    }

    public function detailsFacturePourAvoir(Vente $vente): \Illuminate\Http\JsonResponse
    {
        abort_unless($vente->pointDeVente->entreprise_id === Auth::user()->entreprise_id, 404);
        $vente->load(['details.produit', 'client']);

        // Une facture peut recevoir plusieurs avoirs successifs : la modale
        // doit proposer ce qui reste à créditer, pas la quantité vendue.
        $dejaCredite = self::quantitesDejaCreditees($vente);

        return response()->json([
            // L'identifiant public : c'est lui que le formulaire d'avoir
            // renvoie ensuite comme pièce d'origine. Rendre le numérique le
            // publiait dans une page, et le formulaire le refusait.
            'id' => $vente->uuid,
            'numero_facture' => $vente->numero_facture,
            'client_nom' => $vente->client ? $vente->client->nom : 'Client de passage',
            'montant_ttc' => $vente->montant_ttc,
            'reste_a_avoirer' => $vente->resteAAvoirer(),
            'autres_mentions' => $vente->autres_mentions,
            'pied_de_page' => $vente->pied_de_page,
            'details' => $vente->details->map(function ($d) use ($dejaCredite) {
                $credite = (float) ($dejaCredite[$d->id] ?? 0);
                $restante = max(0, (float) $d->quantite - $credite);

                return [
                    'id' => $d->id,
                    'produit_id' => $d->produit_id,
                    'libelle' => $d->produit ? $d->produit->nom : $d->libelle_virtuel,
                    'quantite' => $d->quantite,
                    'quantite_creditee' => $credite,
                    'quantite_restante' => $restante,
                    'prix_unitaire' => $d->prix_unitaire,
                    'remise_taux' => (float) ($d->remise_taux ?? 0),
                    'taux_tva' => self::tauxTvaDeLaLigne($d),
                    'montant_tva' => $d->montant_tva,
                    'montant_ttc' => $d->montant_ttc,
                    'unite' => $d->unite ?? 'pcs',
                    'est_stockable' => $d->produit ? $d->produit->estStockable() : false,
                ];
            })
        ]);
    }

    /**
     * Le coût auquel la marchandise est sortie pour cette facture.
     *
     * Le retour entrait au CUMP (Coût Unitaire Moyen Pondéré) du jour : si
     * des achats l'avaient fait bouger depuis la vente, le coût des ventes
     * (603x) ne revenait pas à zéro — l'avoir annulait la vente mais pas
     * exactement son coût. Sans sortie retrouvée, le CUMP du jour reste.
     *
     * @return array{cout_unitaire?: float}
     */
    private static function coutDeLaSortieDOrigine(Vente $facture, Produit $produit): array
    {
        $sorties = MouvementStock::where('produit_id', $produit->id)
            ->where('point_de_vente_id', $facture->point_de_vente_id)
            ->where('type_mouvement', MouvementStock::SORTIE)
            ->where(function ($q) use ($facture) {
                $q->where(fn ($w) => $w->where('piece_type', $facture->getMorphClass())->where('piece_id', $facture->id))
                  ->orWhere('reference_document', $facture->numero_facture);
            })
            ->get(['quantite', 'cout_unitaire']);

        $quantite = (float) $sorties->sum('quantite');
        if ($quantite <= 0) {
            return [];
        }

        $valeur = $sorties->sum(fn ($m) => (float) $m->quantite * (float) $m->cout_unitaire);

        return ['cout_unitaire' => $valeur / $quantite];
    }

    /**
     * Le sort de la marchandise rendue, choisi ligne par ligne sur l'avoir.
     *
     * Trois cas, et trois seulement :
     *
     * - **`reinject`** — elle revient vendable. Une entrée, motif « retour
     *   client ».
     * - **`scrap`** — elle revient inutilisable. Deux écritures : elle est
     *   bien rentrée, puis elle est sortie au rebut. Le stock ne bouge pas au
     *   total, mais l'histoire est vraie, et le rebut apparaît là où on le
     *   cherche — c'est aussi ce qui permettra de l'imputer en perte.
     * - **`none`** — elle n'est pas revenue. Geste commercial, marchandise
     *   restée chez le client : rien à écrire.
     *
     * Le choix était auparavant consigné dans une clé `notes` que
     * `mouvements_stock` n'a pas : Eloquent la laissait tomber sans rien dire.
     * Et le rebut écrivait une entrée fantôme — quantité N, `stock_avant` 0,
     * `stock_apres` 0 — qui ne changeait rien mais se lisait comme une entrée.
     * Un retour défectueux et un retour vendable étaient donc indiscernables à
     * l'écran, et le rebut invisible.
     */
    private static function retournerLaMarchandise(
        ?Produit $produit,
        Vente $venteOrigine,
        Vente $avoir,
        string $numAvoir,
        float $quantite,
        string $sort
    ): void {
        if (!$produit || !$produit->estStockable() || $quantite <= 0 || $sort === 'none') {
            return;
        }

        $contexte = [
            'piece' => $avoir,
            'reference' => $numAvoir,
            'client_id' => $venteOrigine->client_id,
        ] + self::coutDeLaSortieDOrigine($venteOrigine, $produit);

        $pointDeVenteId = (int) $venteOrigine->point_de_vente_id;

        StockService::entree($produit, $pointDeVenteId, $quantite, MouvementStock::RETOUR_CLIENT, $contexte);

        if ($sort === 'scrap') {
            StockService::sortie($produit, $pointDeVenteId, $quantite, MouvementStock::REBUT, $contexte);
        }
    }

    /**
     * Taux de TVA réellement appliqué à une ligne, reconstitué depuis les
     * montants enregistrés.
     *
     * `vente_details` ne stocke ni le taux ni le HT : seuls la quantité, le
     * prix unitaire, la remise et la TVA en valeur sont conservés. Le taux se
     * retrouve donc en divisant la TVA par le HT net de remise.
     */
    private static function tauxTvaDeLaLigne(VenteDetail $detail): float
    {
        $remise = (float) ($detail->remise_taux ?? 0);
        $htNet = (float) $detail->quantite * (float) $detail->prix_unitaire * (1 - $remise / 100);

        if ($htNet <= 0) {
            return 0.0;
        }

        return round((float) $detail->montant_tva / $htNet * 100, 2);
    }

    /**
     * Quantités déjà créditées par les avoirs existants d'une facture, par
     * ligne d'origine.
     *
     * Une facture peut recevoir plusieurs avoirs — un retour partiel
     * aujourd'hui, un autre demain. Mais la somme des quantités créditées ne
     * peut pas dépasser ce qui a été vendu, sans quoi on rembourserait plus
     * que la facture ne portait.
     *
     * @return array<int,float> quantité déjà créditée, indexée par id de ligne d'origine
     */
    private static function quantitesDejaCreditees(Vente $facture): array
    {
        $lignesOrigine = $facture->details()->get(['id', 'produit_id', 'libelle_virtuel']);

        // Hors du filtre de période : même raison que `Vente::resteAAvoirer()`.
        $avoirs = Vente::withoutGlobalScopes()->where('parent_id', $facture->id)
            ->where('type_facture', 'avoir')
            ->with('details')
            ->get();

        $deja = [];
        foreach ($lignesOrigine as $ligne) {
            $deja[$ligne->id] = 0.0;
        }

        foreach ($avoirs as $avoir) {
            foreach ($avoir->details as $ligneAvoir) {
                // Le rattachement se fait sur le produit, ou sur le libellé
                // pour une ligne de saisie libre. Une ligne ajoutée à l'avoir
                // sans correspondance dans la facture n'entre pas au compteur.
                $origine = $lignesOrigine->first(function ($o) use ($ligneAvoir) {
                    return $ligneAvoir->produit_id
                        ? $o->produit_id === $ligneAvoir->produit_id
                        : $o->libelle_virtuel === $ligneAvoir->libelle_virtuel;
                });

                if ($origine) {
                    $deja[$origine->id] += (float) $ligneAvoir->quantite;
                }
            }
        }

        return $deja;
    }

    public function creerAvoirNouveau(Request $request): RedirectResponse
    {
        $request->validate([
            // La pièce d'origine est désignée par son identifiant public, celui
            // que l'écran a reçu et que les adresses portent. Le numérique était
            // attendu ici : il n'est plus publié nulle part.
            'parent_id' => ['required', 'uuid', Appartenance::a('ventes', 'uuid')],
            'raison' => ['required', 'string', 'max:255'],
            'items' => ['required', 'array'],
            // L'article d'une ligne ajoutée à l'avoir doit être de l'entreprise
            // connectée (17/12/2026) : celui d'une autre entrait en stock chez
            // elle, au coût de sa propre sortie, que l'écran révélait.
            'items.*.produit_id' => ['nullable', 'integer', Appartenance::a('produits')],
            // Le prix se saisit au centime (ANO-SF-08) : 1 234,56 F est un
            // prix, 1 234,567 n'en est pas un. Jamais négatif.
            'items.*.prix_unitaire' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
        ], [
            'items.*.produit_id.exists' => 'Un article de l\'avoir est inconnu.',
            'items.*.prix_unitaire.required' => 'Chaque ligne de l\'avoir porte un prix unitaire.',
            'items.*.prix_unitaire.numeric' => 'Le prix unitaire d\'une ligne de l\'avoir doit être un nombre.',
            'items.*.prix_unitaire.min' => 'Le prix unitaire d\'une ligne de l\'avoir ne peut pas être négatif.',
            'items.*.prix_unitaire.decimal' => 'Le prix unitaire d\'une ligne de l\'avoir se saisit au centime (deux décimales au plus).',
        ]);

        $parent = Vente::where('uuid', $request->parent_id)->firstOrFail();
        abort_unless($parent->pointDeVente->entreprise_id === Auth::user()->entreprise_id, 404);
        abort_if($parent->type_facture === 'avoir', 400, "Impossible de générer un avoir sur une facture d'avoir.");

        // La facture d'origine se verrouille comme pour toute transformation
        // (26/10/2026) : deux clics simultanés recréditaient deux fois.
        $verrou = \Illuminate\Support\Facades\Cache::lock('piece:Vente:' . $parent->id, 120);
        if (!$verrou->get()) {
            return back()->with('info', 'Cette facture est déjà en cours de traitement : le second clic a été ignoré, aucun avoir n\'a été créé en double.');
        }

        try {
            return $this->etablirAvoirNouveau($request, $parent->fresh());
        } finally {
            $verrou->release();
        }
    }

    /** L'avoir partiel ou total d'une facture, sous le verrou de celle-ci. */
    private function etablirAvoirNouveau(Request $request, Vente $parent): RedirectResponse
    {
        // Plusieurs avoirs peuvent se succéder sur une même facture, mais leur
        // cumul ne peut pas dépasser les quantités vendues : au-delà, on
        // recréditerait au client davantage que ce qu'il a payé.
        $dejaCredite = self::quantitesDejaCreditees($parent);
        $depassements = [];

        foreach ($request->items as $itemId => $itemData) {
            if (!empty($itemData['est_nouveau'])) {
                continue; // ligne ajoutée à l'avoir, sans origine à plafonner
            }

            $ligne = $parent->details->firstWhere('id', (int) $itemId);
            if (!$ligne) {
                continue;
            }

            $restante = (float) $ligne->quantite - (float) ($dejaCredite[$ligne->id] ?? 0);
            $demandee = floatval($itemData['quantite'] ?? 0);

            if ($demandee > $restante + 0.001) {
                $depassements[] = sprintf(
                    '%s : %s demandé(s), %s restant(s) à créditer',
                    $ligne->produit?->nom ?? $ligne->libelle_virtuel ?? 'Article',
                    rtrim(rtrim(number_format($demandee, 2, ',', ' '), '0'), ','),
                    rtrim(rtrim(number_format(max(0, $restante), 2, ',', ' '), '0'), ',')
                );
            }
        }

        if (!empty($depassements)) {
            return back()->withErrors([
                'items' => 'Cette facture a déjà fait l\'objet d\'un ou plusieurs avoirs. '
                    . 'Les quantités demandées dépassent ce qui reste à créditer — '
                    . implode(' ; ', $depassements) . '.',
            ])->withInput();
        }

        $avoirId = null;

        try {
        DB::transaction(function () use ($parent, $request, &$avoirId) {
            $numAvoir = \App\Modules\Admin\Services\NumerotationService::genererNumeroVente(
                $parent->pointDeVente->entreprise_id,
                'Facture',
                'avoir',
                (int) $parent->point_de_vente_id
            );

            // 1. Création de la facture d'avoir
            $avoir = Vente::create([
                'point_de_vente_id' => $parent->point_de_vente_id,
                'client_id' => $parent->client_id,
                'utilisateur_id' => Auth::id(),
                'numero_facture' => $numAvoir,
                'date_vente' => now()->toDateString(),
                'mode_paiement' => $parent->mode_paiement,
                'moyen_bancaire' => $parent->moyen_bancaire,
                'reference_paiement' => $request->raison,
                'statut' => Vente::STATUT_AVOIR,
                'type_facture' => 'avoir',
                'etape' => 'Facture',
                'parent_id' => $parent->id,
                'raison_avoir' => $request->raison,
                'montant_ht' => 0,
                'montant_tva' => 0,
                'remise' => 0,
                'remise_taux' => 0,
                'montant_ttc' => 0,
            ]);

            $totalHt = 0;
            $totalTva = 0;
            $totalTtc = 0;

            // 2. Traitement des lignes
            foreach ($request->items as $itemId => $itemData) {
                $isNouveau = isset($itemData['est_nouveau']) && $itemData['est_nouveau'] == 1;
                $qteAvoir = floatval($itemData['quantite']);
                $prixUnit = floatval($itemData['prix_unitaire']);

                if ($qteAvoir <= 0)
                    continue;

                if ($isNouveau) {
                    $produitId = $itemData['produit_id'] ?? null;
                    $libelle = $itemData['libelle_virtuel'] ?? 'Article';

                    // Cloisonné ici aussi : l'article se cherche dans
                    // l'entreprise de la facture, jamais par son seul numéro.
                    $produit = null;
                    if ($produitId) {
                        $produit = \App\Modules\Admin\Modeles\Produit::where('entreprise_id', $parent->pointDeVente->entreprise_id)
                            ->findOrFail($produitId);
                    }

                    $tvaRate = (floatval($itemData['taux_tva'] ?? 18.0)) / 100;
                    $unite = $produit ? $produit->unite : 'pcs';

                    $itemHt = $qteAvoir * $prixUnit;
                    $itemTva = $itemHt * $tvaRate;
                    $itemTtc = $itemHt + $itemTva;

                    VenteDetail::create([
                        'vente_id' => $avoir->id,
                        'produit_id' => $produitId,
                        'reference_produit' => $produit?->reference,
                        'libelle_virtuel' => $libelle,
                        'quantite' => $qteAvoir,
                        'unite' => $unite,
                        'prix_unitaire' => $prixUnit,
                        'montant_tva' => $itemTva,
                        'montant_ttc' => $itemTtc,
                    ]);

                    $totalHt += $itemHt;
                    $totalTva += $itemTva;
                    $totalTtc += $itemTtc;

                    self::retournerLaMarchandise(
                        $produit,
                        $parent,
                        $avoir,
                        $numAvoir,
                        (float) $qteAvoir,
                        $itemData['stock_action'] ?? 'none'
                    );
                } else {
                    $detail = VenteDetail::where('vente_id', $parent->id)->where('id', $itemId)->first();
                    if (!$detail)
                        continue;

                    // Un avoir reprend la ligne d'origine telle qu'elle a été
                    // facturée : même taux de TVA, même remise, mêmes taxes.
                    //
                    // Le taux était auparavant calculé ainsi :
                    //     ($detail->montant_ttc - $detail->montant_ht) > 0 ? 0.18 : 0
                    // Or `vente_details` n'a pas de colonne `montant_ht` : la
                    // soustraction portait sur null, la condition était donc
                    // toujours vraie et TOUTES les lignes repartaient à 18 %,
                    // y compris celles exonérées. La remise de ligne, elle,
                    // n'était pas reprise du tout. L'avoir imprimé affichait
                    // ainsi un montant supérieur à celui de la facture qu'il
                    // annulait — et à celui de l'avoir certifié par la DGI.
                    $remiseLigne = (float) ($detail->remise_taux ?? 0);
                    $tauxTva = self::tauxTvaDeLaLigne($detail);

                    $itemHt = $qteAvoir * $prixUnit * (1 - $remiseLigne / 100);
                    $itemTva = $itemHt * $tauxTva / 100;
                    $itemTtc = $itemHt + $itemTva;

                    $ligneAvoir = VenteDetail::create([
                        'vente_id' => $avoir->id,
                        'produit_id' => $detail->produit_id,
                        'libelle_virtuel' => $detail->libelle_virtuel,
                        'quantite' => $qteAvoir,
                        'unite' => $detail->unite,
                        'prix_unitaire' => $prixUnit,
                        'remise_taux' => $remiseLigne,
                        'montant_tva' => $itemTva,
                        'montant_ttc' => $itemTtc,
                        'fne_invoice_item_id' => $detail->fne_invoice_item_id,
                    ]);

                    // Taxes personnalisées de la ligne d'origine : elles ont été
                    // facturées au client, elles doivent lui être recréditées.
                    foreach ($detail->taxes as $taxe) {
                        $ligneAvoir->taxes()->create([
                            'nom' => $taxe->nom,
                            'taux' => $taxe->taux,
                        ]);
                    }

                    $totalHt += $itemHt;
                    $totalTva += $itemTva;
                    $totalTtc += $itemTtc;

                    self::retournerLaMarchandise(
                        $detail->produit,
                        $parent,
                        $avoir,
                        $numAvoir,
                        (float) $qteAvoir,
                        $itemData['stock_action'] ?? 'none'
                    );
                }
            }

            // Le plafond en montant, au serveur (chantier 8.1). Les quantités
            // sont plafonnées plus haut ; le prix unitaire, lui, vient de la
            // modale, et une ligne ajoutée n'a pas d'origine à plafonner.
            // Le reste se lit avant cet avoir, posé à zéro tant qu'il n'est
            // pas chiffré.
            $reste = $parent->resteAAvoirer();

            if ($totalTtc > $reste + Vente::TOLERANCE_AVOIR) {
                throw new \App\Exceptions\AvoirExcessif($totalTtc, $reste, (float) $parent->montant_ttc);
            }

            $avoir->update([
                'montant_ht' => $totalHt,
                'montant_tva' => $totalTva,
                'montant_ttc' => $totalTtc,
            ]);

            // 3. Écritures comptables
            \App\Modules\Admin\Services\ComptabiliteService::genererEcritureAvoirVente($avoir);

            // 4. Facture payée en espèces : le client est remboursé.
            self::rembourserLAvoirEnEspeces($avoir, $parent);

            $avoirId = $avoir->id;
        });
        } catch (\App\Exceptions\AvoirExcessif $refus) {
            return back()->withErrors(['items' => $refus->getMessage()])->withInput();
        }

        $this->journaliser('creation_avoir_vente', 'Vente', $avoirId);

        $route = request()->routeIs('caissier.*') ? 'caissier.ventes.factures' : 'admin.ventes.factures';
        return redirect()->route($route, ['type' => 'avoir'])
            ->with('succes', "Facture d'avoir générée avec succès.");
    }

    public function produitsParCategorie(): \Illuminate\Http\JsonResponse
    {
        $user = Auth::user();
        $entrepriseId = $user->entreprise_id;

        $produits = \App\Modules\Admin\Modeles\Produit::with('category')
            ->where('entreprise_id', $entrepriseId)
            ->where('statut', 'actif')
            ->visiblesAuSite(session('point_de_vente_actif_id'))
            ->when($user->entreprise?->masqueLesRupturesPour($user), fn ($q) => $q->sansRuptureAuSite(session('point_de_vente_actif_id')))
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

    /**
     * Supprimer une facture saisie par erreur (30/11/2026) : l'administrateur
     * de l'entreprise seulement ; stock et écritures contre-passés,
     * règlements retirés, action tracée. Une pièce certifiée est refusée.
     */
    public function supprimerFacture(Vente $vente): RedirectResponse
    {
        abort_unless($vente->pointDeVente?->entreprise_id === Auth::user()->entreprise_id, 404);
        abort_unless(Auth::user()->role === 'admin', 403, 'Seul l\'administrateur de l\'entreprise peut supprimer une facture.');

        if ($refus = \App\Modules\Admin\Services\SuppressionPieceService::refusVente($vente)) {
            return back()->with('erreur', $refus);
        }

        $numero = $vente->numero_facture;
        \App\Modules\Admin\Services\SuppressionPieceService::supprimerVente($vente);

        return back()->with('succes', "Facture {$numero} supprimée : stock et écritures contre-passés, règlements retirés.");
    }
}
