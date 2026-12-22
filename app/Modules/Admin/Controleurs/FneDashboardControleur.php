<?php

namespace App\Modules\Admin\Controleurs;

use App\Modules\Admin\Modeles\Vente;
use App\Modules\Admin\Modeles\Achat;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Admin\Modeles\TresorerieJournal;
use App\Modules\Admin\Modeles\OrdreProduction;
use App\Modules\Admin\Modeles\TransfertStock;
use App\Modules\Admin\Modeles\EcritureComptable;
use App\Modules\Admin\Modeles\TaxConfiguration;
use App\Modules\Admin\Modeles\PortailFneFactureRecue;
use App\Modules\Admin\Services\FiltrePeriodeService;
use App\Modules\Admin\Services\ImportAvoirsService;
use App\Modules\Admin\Services\ImportFacturesRecuesService;
use App\Modules\Admin\Services\ImportFacturesEmisesService;
use App\Modules\Admin\Services\ScraperPortailFneService;
use App\Modules\Admin\Modeles\PortailFneImport;
use Illuminate\Support\Facades\Cache;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Carbon\Carbon;

/**
 * Module <GESTION FNE> — 3 pages informatives (aucun traitement, uniquement
 * de la consultation/analyse) :
 *   1. Gestion FNE       : KPI restreints aux documents NORMALISÉS DGI
 *      (miroir de la plateforme FNE elle-même).
 *   2. Situation Générale : KPI sur TOUTE l'activité réelle de l'entreprise
 *      (normalisée + non normalisée), + mouvements de stock.
 *   3. Factures & Reçus   : registre complet, consultable/téléchargeable,
 *      TOUTES les factures (normalisées ou non — voir correctif demandé).
 *
 * Conventions retenues faute de concept "Reçu" natif dans Selflow (voir
 * commentaires inline) :
 *   - Une vente sans client identifié (client_id null, "client de passage")
 *     est traitée comme un "Reçu" plutôt qu'une "Facture".
 *   - Côté achat, un BAPA (type_facture='bapa') est traité comme un document
 *     "émis" par Selflow (l'entreprise établit elle-même le document faute
 *     de facture fournisseur), les factures normales reçues comme "reçues".
 *
 * Indicateurs 100% propres à la plateforme DGI (solde stickers, timbres —
 * données qu'on ne peut obtenir que via un futur appel API dédié, non
 * disponible actuellement) : affichés à 0, comme dans la maquette validée.
 */
class FneDashboardControleur
{
    // ─────────────────────────────────────────────────────────────────
    // PAGE 1 — GESTION FNE (documents normalisés uniquement)
    // ─────────────────────────────────────────────────────────────────

    public function gestion(Request $request): View
    {
        $entreprise    = Auth::user()->entreprise;
        $pointsDeVente = PointDeVente::where('entreprise_id', $entreprise->id)->orderBy('nom')->get();
        $taxConfig     = TaxConfiguration::where('entreprise_id', $entreprise->id)->first();

        return view('admin::fne.gestion', [
            'entreprise'    => $entreprise,
            'pointsDeVente' => $pointsDeVente,
            'taxConfig'     => $taxConfig,
            'kpis'          => $this->calculerKpisGestionFne($request, $entreprise->id),
            'connexionPortail' => \App\Modules\Admin\Services\ScraperPortailFneService::etatConnexion(
                \App\Modules\Admin\Modeles\FneCredential::where('entreprise_id', $entreprise->id)->value('ncc_associe') ?: $entreprise->ncc
            ),
        ]);
    }

    public function gestionJson(Request $request): JsonResponse
    {
        $entreprise = Auth::user()->entreprise;
        return response()->json($this->calculerKpisGestionFne($request, $entreprise->id));
    }

    private function calculerKpisGestionFne(Request $request, int $entrepriseId): array
    {
        $ent = \App\Modules\Admin\Modeles\Entreprise::find($entrepriseId);
        $taxConfig = TaxConfiguration::where('entreprise_id', $entrepriseId)->first();

        // 1. Calculer les stickers consommés (quantité) à vie (toutes périodes confondues)
        $totalVentesNormalisees = Vente::whereHas('pointDeVente', fn($q) => $q->where('entreprise_id', $entrepriseId))
            ->where('etape', 'Facture')
            ->where('normalise', true)
            ->count();

        $totalAchatsNormalises = Achat::whereHas('pointDeVente', fn($q) => $q->where('entreprise_id', $entrepriseId))
            ->where('type_facture', 'bapa')
            ->where('etape', 'Facture')
            ->where('normalise', true)
            ->count();

        $stickers_consommes = $totalVentesNormalisees + $totalAchatsNormalises;

        // 2. Mode de facturation constaté chez la DGI et solde correspondant.
        //    Le mode (stickers ou provision en francs) se coche dans les
        //    paramètres de la plateforme et l'API n'expose aucun champ pour le
        //    lire. Il se déduit du solde renvoyé à la dernière certification :
        //    `balance_sticker` d'un côté, `balance_funds` de l'autre. Tant
        //    qu'aucune pièce n'a été normalisée, le mode reste inconnu — et on
        //    le dit, plutôt que d'afficher un zéro qui ressemble à une panne.
        $mode_facturation = $ent?->fne_mode_facturation;
        $stickers_solde   = intval($ent?->fne_sticker_balance ?? 0);
        $solde_provision  = (float) ($ent?->fne_solde_provision ?? 0);
        $solde_maj_at     = $ent?->fne_solde_maj_at;

        // 3. Solde exprime dans les deux unites.
        //
        //    La plateforme renvoie soit un nombre de vignettes, soit une
        //    provision en francs — jamais les deux. Le prix unitaire n'etant
        //    transmis nulle part, la conversion s'appuie sur le tarif inscrit
        //    en configuration (20 F). C'est donc une equivalence, pas un relevé,
        //    et l'affichage le presente comme telle.
        $prixSticker = max(1, (float) config('selflow.sticker_prix_unitaire', 20));

        if ($mode_facturation === 'provision') {
            $solde_valeur   = $solde_provision;
            $stickers_solde = (int) floor($solde_provision / $prixSticker);
        } else {
            $solde_valeur = $stickers_solde * $prixSticker;
        }

        // Stickers achetes = solde + consommes, dans les deux modes.
        $stickers_achats = $stickers_solde + $stickers_consommes;

        [$debut, $fin] = $this->resoudrePeriode($request);
        $pdvId = $request->input('pdv_id');

        // Un recu deja remplace par sa facture ne doit pas compter deux fois
        $ventesQuery = Vente::sansDoublonRecu()
            ->whereHas('pointDeVente', fn($q) => $q->where('entreprise_id', $entrepriseId))
            ->where('etape', 'Facture')
            ->where('normalise', true);
        $this->filtrerPeriode($ventesQuery, 'date_vente', $request);
        if ($pdvId && $pdvId !== 'tous') $ventesQuery->where('point_de_vente_id', $pdvId);

        $achatsQuery = Achat::whereHas('pointDeVente', fn($q) => $q->where('entreprise_id', $entrepriseId))
            ->where('etape', 'Facture')
            ->where('normalise', true);
        $this->filtrerPeriode($achatsQuery, 'date_achat', $request);
        if ($pdvId && $pdvId !== 'tous') $achatsQuery->where('point_de_vente_id', $pdvId);

        // 4. Timbre de quittance de la période.
        //
        //    Seule la DGI le décide. Le payload de certification ne comporte
        //    aucun champ de timbre — `fiscalStamp` n'apparaît que dans la
        //    RÉPONSE — et le déclenchement dépend d'un réglage coché sur la
        //    plateforme, que l'API n'expose pas.
        //
        //    L'estimation locale (montant TTC × taux) a donc été retirée :
        //    elle produisait des chiffres démentis par les pièces certifiées.
        //    Sur les factures de contrôle du 4 août 2026, la DGI a appliqué
        //    100 F sur un TTC de 16 700 comme sur un TTC de 29 382 — un
        //    montant forfaitaire, là où le calcul local annonçait 250 F et
        //    441 F. Une facture Cash de 270 900 F n'a, elle, reçu aucun
        //    timbre : la règle « espèces au-delà du seuil » ne suffit pas
        //    à prédire le déclenchement.
        //
        //    On ne rapporte donc que ce que la plateforme a réellement retenu.
        $timbreDgi = (clone $ventesQuery)->whereNotNull('fne_timbre_fiscal');
        $timbre_montant  = (float) (clone $timbreDgi)->sum('fne_timbre_fiscal');
        $timbre_quantite = (clone $timbreDgi)->where('fne_timbre_fiscal', '>', 0)->count();

        // Pièces certifiées dont la réponse ne portait pas encore ce retour :
        // leur timbre éventuel est inconnu, et le compteur le signale.
        $timbre_inconnu = (clone $ventesQuery)->whereNull('fne_timbre_fiscal')->count();

        // Montants compares : ceux de Selflow et ceux retenus par la DGI, sur
        // les seules pieces dont la reponse de certification les a rapportes.
        $comparables = (clone $ventesQuery)->whereNotNull('fne_montant_ttc');
        $ttcSelflow  = (float) (clone $comparables)->sum('montant_ttc');
        $ttcDgi      = (float) (clone $comparables)->sum('fne_montant_ttc');

        // Timbre retenu sur ces memes pieces. La carte le montre a cote de
        // l'ecart : le droit de timbre est du par le debiteur en sus du prix
        // (art. 875 du CGI) et Selflow ne le porte pas dans `montant_ttc`. Sans
        // ce reperage, un ecart parfaitement legitime etait presente comme
        // « une divergence de calcul a corriger ».
        $timbreComparables = (float) (clone $comparables)->sum('fne_timbre_fiscal');

        $comparablesTva = (clone $ventesQuery)->whereNotNull('fne_montant_tva');
        $tvaSelflow     = (float) (clone $comparablesTva)->sum('montant_tva');
        $tvaDgi         = (float) (clone $comparablesTva)->sum('fne_montant_tva');

        // La distinction facture / reçu vient de `type_piece`. Elle était
        // auparavant deduite de la presence d'un client, si bien qu'une vente
        // au comptant gonflait le compteur des reçus.
        $facturesVente = (clone $ventesQuery)->where(function($q) { $q->whereNull('type_facture')->orWhere('type_facture', '!=', 'avoir'); })
            ->where('type_piece', '!=', Vente::TYPE_RECU);
        $recusVente = (clone $ventesQuery)->where(function($q) { $q->whereNull('type_facture')->orWhere('type_facture', '!=', 'avoir'); })
            ->where('type_piece', Vente::TYPE_RECU);
        $avoirsVente = (clone $ventesQuery)->where('type_facture', 'avoir');

        // Proforma : devis et bons de commande de la periode. Ils ne sont pas
        // normalises, donc hors de $ventesQuery ; le compteur restait a zero.
        $proformaVente = Vente::whereHas('pointDeVente', fn($q) => $q->where('entreprise_id', $entrepriseId))
            ->whereIn('etape', ['Devis', 'Bon de commande']);
        $this->filtrerPeriode($proformaVente, 'date_vente', $request);
        if ($pdvId && $pdvId !== 'tous') $proformaVente->where('point_de_vente_id', $pdvId);

        $facturesAchat = (clone $achatsQuery)->where(function($q) { $q->whereNull('type_facture')->orWhereNotIn('type_facture', ['avoir', 'bapa']); });
        $avoirsAchat = (clone $achatsQuery)->where('type_facture', 'avoir');

        $totalHtVente = (clone $ventesQuery)->where('type_facture', '!=', 'avoir')->sum('montant_ht');
        $totalTvaVente = (clone $ventesQuery)->where('type_facture', '!=', 'avoir')->sum('montant_tva');
        $totalTtcVente = (clone $ventesQuery)->where('type_facture', '!=', 'avoir')->sum('montant_ttc');
        $totalRemiseVente = (clone $ventesQuery)->where('type_facture', '!=', 'avoir')->sum('remise');

        // Les factures de la période qui ne sont pas (encore) certifiées.
        // Tout ce que la page montre — timbre, solde, stickers — vient des
        // réponses de certification : sans pièce certifiée, tout est vide, et
        // la page ne disait pas pourquoi (retest d'octobre 2026).
        $nonCertifiees = Vente::whereHas('pointDeVente', fn($q) => $q->where('entreprise_id', $entrepriseId))
            ->where('etape', 'Facture')
            ->where(fn ($q) => $q->where('normalise', false)->orWhereNull('normalise'));
        $this->filtrerPeriode($nonCertifiees, 'date_vente', $request);
        if ($pdvId && $pdvId !== 'tous') $nonCertifiees->where('point_de_vente_id', $pdvId);

        return [
            'periode' => ['debut' => $debut->toDateString(), 'fin' => $fin->toDateString(), 'libelle' => FiltrePeriodeService::libelle($request)],
            'factures_non_certifiees' => (clone $nonCertifiees)->count(),
            'factures_certifiees_total' => $totalVentesNormalisees + $totalAchatsNormalises,

            // Indicateurs propres à la plateforme DGI
            'mode_facturation'  => $mode_facturation,
            'solde_provision'   => $solde_provision,
            'solde_valeur'      => round($solde_valeur, 2),
            'sticker_prix'      => $prixSticker,
            'stickers_consommes_valeur' => round($stickers_consommes * $prixSticker, 2),
            'stickers_achats_valeur'    => round($stickers_achats * $prixSticker, 2),
            'solde_maj_at'      => $solde_maj_at?->toDateTimeString(),
            'stickers_solde'    => $stickers_solde,
            'stickers_achats'   => $stickers_achats,
            'stickers_consommes'=> $stickers_consommes,
            'timbre_quittance'  => $timbre_montant,
            'timbre_quantite'   => $timbre_quantite,
            'timbre_inconnu'    => $timbre_inconnu,

            // Indicateurs tires des reponses de certification
            'alertes_stickers'  => (clone $ventesQuery)->where('fne_alerte_stickers', true)->count()
                                   + (clone $achatsQuery)->where('fne_alerte_stickers', true)->count(),
            // Ecarts avec la plateforme. Les deux termes de la comparaison sont
            // exposes, pas seulement leur difference : un ecart de 2 637 F ne
            // dit rien tant qu'on ignore s'il porte sur 10 000 F ou sur deux
            // millions, ni de quel cote penche la divergence.
            'tva_selflow'       => round($tvaSelflow, 2),
            'tva_dgi'           => round($tvaDgi, 2),
            'ecart_tva_dgi'     => round($tvaDgi - $tvaSelflow, 2),
            'ttc_selflow'       => round($ttcSelflow, 2),
            'ttc_dgi'           => round($ttcDgi, 2),
            'ecart_ttc_dgi'     => round($ttcDgi - $ttcSelflow, 2),
            'timbre_comparables' => round($timbreComparables, 2),
            'pieces_controlees' => (clone $ventesQuery)->whereNotNull('fne_montant_ttc')->count(),

            'ventes' => [
                'factures' => ['nombre' => (clone $facturesVente)->count(), 'montant' => (clone $facturesVente)->sum('montant_ttc')],
                'avoirs'   => ['nombre' => (clone $avoirsVente)->count(),   'montant' => (clone $avoirsVente)->sum('montant_ttc')],
                'recus'    => ['nombre' => (clone $recusVente)->count(),     'montant' => (clone $recusVente)->sum('montant_ttc')],
                'proforma' => ['nombre' => (clone $proformaVente)->count(), 'montant' => (clone $proformaVente)->sum('montant_ttc')],
                'total_ht'      => $totalHtVente,
                'total_tva'     => $totalTvaVente,
                'total_ttc'     => $totalTtcVente,
                'total_remises' => $totalRemiseVente,
            ],

            'achats' => [
                'factures'           => ['nombre' => (clone $facturesAchat)->count(), 'montant' => (clone $facturesAchat)->sum('montant_ttc')],
                'avoirs'             => ['nombre' => (clone $avoirsAchat)->count(),   'montant' => (clone $avoirsAchat)->sum('montant_ttc')],
                'total_ht'           => (clone $achatsQuery)->where('type_facture', '!=', 'avoir')->sum('montant_ht'),
                'total_tva_deductible'=> (clone $achatsQuery)->where('type_facture', '!=', 'avoir')->sum('montant_tva'),
                'total_ttc'          => (clone $achatsQuery)->where('type_facture', '!=', 'avoir')->sum('montant_ttc'),
                'ca_ht'              => (clone $achatsQuery)->where('type_facture', '!=', 'avoir')->sum('montant_ht'),
                'ca_ttc'             => (clone $achatsQuery)->where('type_facture', '!=', 'avoir')->sum('montant_ttc'),
            ],
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    // CONFIGURATION FISCALE (TSE / TDT / TVA)
    // ─────────────────────────────────────────────────────────────────

    /**
     * Retourner la configuration fiscale courante en JSON.
     */
    public function obtenirConfig(): JsonResponse
    {
        $entreprise = Auth::user()->entreprise;
        $config     = TaxConfiguration::where('entreprise_id', $entreprise->id)->first();

        $regime    = $config?->regime     ?? $entreprise->regime_imposition;
        $categorie = TaxConfiguration::categorieDepuisRegime($regime);

        return response()->json([
            'regime'     => $regime,
            'categorie'  => $categorie,
            'label_categorie' => $categorie === 'CAS_A' ? 'CAS A — Assujetti TVA (RNI / RSI)' : 'CAS B — Non-assujetti (TEE, TCE, RME…)',
            'tva_active' => $config?->tva_active ?? false,
            'tva_taux'   => $config?->tva_taux   ?? 18.00,
            'tse_active' => $config?->tse_active ?? false,
            'tse_taux'   => $config?->tse_taux   ?? 0.10,
            'tdt_active' => $config?->tdt_active ?? false,
            'tdt_taux'   => $config?->tdt_taux   ?? 1.50,
            'tdt_seuil'  => $config?->tdt_seuil  ?? 5000.00,
        ]);
    }

    /**
     * Sauvegarder la configuration fiscale (POST AJAX).
     */
    public function sauvegarderConfig(Request $request): JsonResponse
    {
        $entreprise = Auth::user()->entreprise;

        $validated = $request->validate([
            'tva_active' => ['boolean'],
            'tva_taux'   => ['numeric', 'min:0', 'max:100'],
            'tse_active' => ['boolean'],
            'tse_taux'   => ['numeric', 'min:0', 'max:100'],
            'tdt_active' => ['boolean'],
            'tdt_taux'   => ['numeric', 'min:0', 'max:100'],
            'tdt_seuil'  => ['numeric', 'min:0'],
        ]);

        $regime    = $entreprise->regime_imposition;
        $categorie = TaxConfiguration::categorieDepuisRegime($regime);

        // Règle métier : TSE interdite en CAS B (non-assujettis)
        if ($categorie === 'CAS_B') {
            $validated['tse_active'] = false;
        }

        // Règle métier : TVA masquée en CAS B
        if ($categorie === 'CAS_B') {
            $validated['tva_active'] = false;
        }

        $config = TaxConfiguration::updateOrCreate(
            ['entreprise_id' => $entreprise->id],
            array_merge($validated, [
                'regime'    => $regime,
                'categorie' => $categorie,
            ])
        );

        return response()->json([
            'success'   => true,
            'message'   => 'Configuration fiscale enregistrée avec succès.',
            'categorie' => $categorie,
            'config'    => [
                'tva_active' => $config->tva_active,
                'tse_active' => $config->tse_active,
                'tdt_active' => $config->tdt_active,
            ],
        ]);
    }

    // ─────────────────────────────────────────────────────────────────
    // PAGE 2 — SITUATION GÉNÉRALE (toute l'activité réelle)
    // ─────────────────────────────────────────────────────────────────

    public function situation(Request $request): View
    {
        $entreprise = Auth::user()->entreprise;
        $pointsDeVente = PointDeVente::where('entreprise_id', $entreprise->id)->orderBy('nom')->get();

        return view('admin::fne.situation', [
            'entreprise' => $entreprise,
            'pointsDeVente' => $pointsDeVente,
            'kpis' => $this->calculerKpisSituation($request, $entreprise->id),
        ]);
    }

    public function situationJson(Request $request): JsonResponse
    {
        $entreprise = Auth::user()->entreprise;
        return response()->json($this->calculerKpisSituation($request, $entreprise->id));
    }

    private function calculerKpisSituation(Request $request, int $entrepriseId): array
    {
        [$debut, $fin] = $this->resoudrePeriode($request);
        $pdvId = $request->input('pdv_id');

        // `sansDoublonRecu` manquait ici, alors qu'il est applique partout
        // ailleurs : un recu deja remplace par sa facture etait compte deux fois.
        $ventesQuery = Vente::sansDoublonRecu()
            ->whereHas('pointDeVente', fn($q) => $q->where('entreprise_id', $entrepriseId))
            ->where('etape', 'Facture');
        $this->filtrerPeriode($ventesQuery, 'date_vente', $request);
        if ($pdvId && $pdvId !== 'tous') $ventesQuery->where('point_de_vente_id', $pdvId);

        $achatsQuery = Achat::whereHas('pointDeVente', fn($q) => $q->where('entreprise_id', $entrepriseId))
            ->where('etape', 'Facture');
        $this->filtrerPeriode($achatsQuery, 'date_achat', $request);
        if ($pdvId && $pdvId !== 'tous') $achatsQuery->where('point_de_vente_id', $pdvId);

        $caReel = (clone $ventesQuery)->where('type_facture', '!=', 'avoir')->sum('montant_ttc')
                - (clone $ventesQuery)->where('type_facture', 'avoir')->sum('montant_ttc');
        $achatsReel = (clone $achatsQuery)->where('type_facture', '!=', 'avoir')->sum('montant_ttc')
                    - (clone $achatsQuery)->where('type_facture', 'avoir')->sum('montant_ttc');

        // Trésorerie nette encaissée sur la période (entrées - sorties réellement mouvementées)
        $tresoQuery = TresorerieJournal::whereHas('pointDeVente', fn($q) => $q->where('entreprise_id', $entrepriseId));
        $this->filtrerPeriode($tresoQuery, 'date_operation', $request);
        if ($pdvId && $pdvId !== 'tous') $tresoQuery->where('point_de_vente_id', $pdvId);
        $entrees = (clone $tresoQuery)->sum('montant_entree');
        $sorties = (clone $tresoQuery)->sum('montant_sortie');

        // Taux de conformite : part des ventes certifiees dans les ventes emises.
        //
        // Il etait rapporte au chiffre d'affaires reel, dont les avoirs sont
        // deduits, alors que son numerateur les ignore. Avec 502 382 F d'avoirs
        // sur la periode, le rapport montait a 145,9 % — un taux de conformite
        // superieur a 100 % n'ayant aucun sens. Les deux termes portent
        // desormais sur le meme perimetre : les ventes hors avoirs.
        $ventesNormalisees = (clone $ventesQuery)->where('normalise', true)->where('type_facture', '!=', 'avoir')->sum('montant_ttc');
        $ventesEmises      = (clone $ventesQuery)->where('type_facture', '!=', 'avoir')->sum('montant_ttc');
        $tauxConformite    = $ventesEmises > 0 ? round(($ventesNormalisees / $ventesEmises) * 100, 1) : 0;

        // Déclaré vs non déclaré (vente)
        $venteNormaliseesCount = (clone $ventesQuery)->where('normalise', true)->where('type_facture', '!=', 'avoir')->count();
        $venteNonNormaliseesCount = (clone $ventesQuery)->where('normalise', false)->where('type_facture', '!=', 'avoir')->count();
        $venteNonNormaliseesMontant = (clone $ventesQuery)->where('normalise', false)->where('type_facture', '!=', 'avoir')->sum('montant_ttc');
        // Total de la ligne : la somme de ses deux colonnes. Le chiffre
        // d'affaires reel y figurait, avoirs deduits, si bien que le total
        // etait inferieur a la somme affichee juste a sa gauche.
        $venteTotalMontant = $ventesNormalisees + $venteNonNormaliseesMontant;

        // Déclaré vs non déclaré (achat)
        $achatNormaliseesCount = (clone $achatsQuery)->where('normalise', true)->where('type_facture', '!=', 'avoir')->count();
        $achatNonNormaliseesCount = (clone $achatsQuery)->where('normalise', false)->where('type_facture', '!=', 'avoir')->count();
        $achatNonNormaliseesMontant = (clone $achatsQuery)->where('normalise', false)->where('type_facture', '!=', 'avoir')->sum('montant_ttc');
        $achatNormaliseesMontant = (clone $achatsQuery)->where('normalise', true)->where('type_facture', '!=', 'avoir')->sum('montant_ttc');
        $achatTotalMontant = $achatNormaliseesMontant + $achatNonNormaliseesMontant;

        // Stock : ordres de production (comptés + valorisés via les écritures de production)
        $ordresProduction = OrdreProduction::whereHas('pointDeVente', fn($q) => $q->where('entreprise_id', $entrepriseId));
        $this->filtrerPeriode($ordresProduction, 'date_production', $request);
        if ($pdvId && $pdvId !== 'tous') $ordresProduction->where('point_de_vente_id', $pdvId);
        $nbOrdresProduction = (clone $ordresProduction)->count();

        $valeurProduite = EcritureComptable::whereHas('operation', function ($q) use ($entrepriseId, $request) {
                $q->where('entreprise_id', $entrepriseId)
                  ->where('type_operation', 'Production');
                $this->filtrerPeriode($q, 'date_operation', $request);
            })
            ->where('compte_debit', '351100')
            ->sum('debit');

        $transfertsQuery = TransfertStock::whereHas('produit', fn($q) => $q->where('entreprise_id', $entrepriseId))
            ->where('statut', 'Validé');
        $this->filtrerPeriode($transfertsQuery, 'approuve_le', $request);
        $nbTransferts = (clone $transfertsQuery)->count();

        return [
            'periode' => ['debut' => $debut->toDateString(), 'fin' => $fin->toDateString(), 'libelle' => FiltrePeriodeService::libelle($request)],

            'ca_reel' => $caReel,
            'achats_reel' => $achatsReel,
            'tresorerie_nette' => $entrees - $sorties,
            'tresorerie_entrees' => $entrees,
            'tresorerie_sorties' => $sorties,
            'taux_conformite_fne' => $tauxConformite,

            'declaration' => [
                'ventes' => [
                    'normalisees' => ['nombre' => $venteNormaliseesCount, 'montant' => $ventesNormalisees],
                    'non_normalisees' => ['nombre' => $venteNonNormaliseesCount, 'montant' => $venteNonNormaliseesMontant],
                    'total' => ['nombre' => $venteNormaliseesCount + $venteNonNormaliseesCount, 'montant' => $venteTotalMontant],
                ],
                'achats' => [
                    'normalises' => ['nombre' => $achatNormaliseesCount, 'montant' => $achatNormaliseesMontant],
                    'non_normalises' => ['nombre' => $achatNonNormaliseesCount, 'montant' => $achatNonNormaliseesMontant],
                    'total' => ['nombre' => $achatNormaliseesCount + $achatNonNormaliseesCount, 'montant' => $achatTotalMontant],
                ],
            ],

            'stock' => [
                'nb_ordres_production' => $nbOrdresProduction,
                'valeur_produite' => (float) $valeurProduite,
                'nb_transferts' => $nbTransferts,
                'pertes' => 0, // Non tracké dans Selflow actuellement (aucun type de mouvement "Perte" dédié)
            ],
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    // PAGE 3 — FACTURES & REÇUS (registre complet, normalisé ou non)
    // ─────────────────────────────────────────────────────────────────

    /** Déclenche le relevé des factures d'achat reçues au portail FNE. */
    public function actualiserAchats(): JsonResponse
    {
        $entreprise = Auth::user()?->entreprise;
        $login = trim((string) ($entreprise?->ncc ?? ''));

        if ($login === '') {
            return $this->erreurReleve('NCC de l’entreprise introuvable.', 422);
        }

        if ($attente = $this->attenteAvantActualisation($login)) {
            return $attente;
        }

        if (Cache::has(ScraperPortailFneService::verrouAchats($login))) {
            return response()->json(['status' => 'success', 'en_cours' => true, 'message' => 'Un relevé des achats est déjà en cours.']);
        }

        if (!ScraperPortailFneService::lancerAchats($login)) {
            return $this->erreurReleve('Le relevé des factures d’achat n’a pas pu être lancé. Vérifiez la configuration du scraper FNE.', 503);
        }

        $this->marquerActualisation($login);

        return response()->json(['status' => 'success', 'en_cours' => true, 'message' => 'Récupération des factures d’achat FNE lancée.']);
    }

    /** Attend le scraper puis importe uniquement les fichiers du NCC connecté. */
    public function statutActualisationAchats(): JsonResponse
    {
        $entreprise = Auth::user()?->entreprise;
        $login = trim((string) ($entreprise?->ncc ?? ''));

        if ($login === '') {
            return $this->erreurReleve('NCC de l’entreprise introuvable.', 422);
        }

        $processus = ScraperPortailFneService::etatProcessus(ScraperPortailFneService::verrouAchats($login));
        if ($processus && !array_key_exists('exit_code', $processus)) {
            return response()->json(['status' => 'success', 'termine' => false, 'message' => 'Le relevé FNE est toujours en cours.']);
        }
        if ($processus && (int) $processus['exit_code'] !== 0) {
            Cache::forget(ScraperPortailFneService::verrouAchats($login));
            return $this->erreurReleve((!empty($processus['interrompu'])
                    ? 'Le scraper des factures d’achat s’est arrêté sans terminer (plantage au démarrage ou navigateur interrompu par le serveur).'
                    : 'Le scraper des factures d’achat s’est terminé en erreur (code ' . (int) $processus['exit_code'] . ').')
                    . ' Consultez storage/logs/achat/ (journal du jour).', 502);
        }
        $verrou = ScraperPortailFneService::verrouAchats($login);
        if ($processus) {
            Cache::put($verrou, ['import_en_cours' => true], now()->addMinutes(5));
        } elseif (!Cache::add($verrou, ['import_en_cours' => true], now()->addMinutes(5))) {
            return response()->json(['status' => 'success', 'termine' => false, 'message' => 'Les relevés FNE sont en cours d’intégration.']);
        }

        try {
            $rapport = app(ImportFacturesRecuesService::class)->importerDossier(null, $login);
        } finally {
            Cache::forget($verrou);
        }

        if (empty($rapport['details'])) {
            return $this->erreurReleve("Le scraper n'a déposé aucun relevé de factures d'achat pour le NCC {$login}. Vérifiez les identifiants FNE et le journal du scraper.", 502);
        }

        return response()->json([
            'status' => 'success',
            'termine' => true,
            'import' => [
                'importes' => $rapport['importes'] ?? 0,
                'modifies' => $rapport['inchanges'] ?? 0,
                'ignores' => $rapport['ignores'] ?? 0,
                'erreurs' => $rapport['erreurs'] ?? 0,
            ],
        ]);
    }

    /** Déclenche le relevé des factures de vente émises sur le portail FNE. */
    public function actualiserVentes(): JsonResponse
    {
        $entreprise = Auth::user()?->entreprise;
        $login = trim((string) ($entreprise?->ncc ?? ''));

        if ($login === '') {
            return $this->erreurReleve('NCC de l’entreprise introuvable.', 422);
        }

        if ($attente = $this->attenteAvantActualisation($login)) {
            return $attente;
        }

        if (Cache::has(ScraperPortailFneService::verrouVentes($login))) {
            return response()->json(['status' => 'success', 'en_cours' => true, 'message' => 'Un relevé des ventes est déjà en cours.']);
        }

        if (!ScraperPortailFneService::lancerVentes($login)) {
            return $this->erreurReleve('Le relevé des factures de vente FNE n’a pas pu être lancé. Vérifiez la configuration du scraper.', 503);
        }

        $this->marquerActualisation($login);

        return response()->json(['status' => 'success', 'en_cours' => true, 'message' => 'Récupération des factures de vente FNE lancée.']);
    }

    /** Importe les factures de vente du seul NCC connecté après le passage du scraper. */
    public function statutActualisationVentes(): JsonResponse
    {
        $entreprise = Auth::user()?->entreprise;
        $login = trim((string) ($entreprise?->ncc ?? ''));

        if ($login === '') {
            return $this->erreurReleve('NCC de l’entreprise introuvable.', 422);
        }

        $processus = ScraperPortailFneService::etatProcessus(ScraperPortailFneService::verrouVentes($login));
        if ($processus && !array_key_exists('exit_code', $processus)) {
            return response()->json(['status' => 'success', 'termine' => false, 'message' => 'Le relevé FNE est toujours en cours.']);
        }
        if ($processus && (int) $processus['exit_code'] !== 0) {
            Cache::forget(ScraperPortailFneService::verrouVentes($login));
            return $this->erreurReleve((!empty($processus['interrompu'])
                    ? 'Le scraper des factures de vente s’est arrêté sans terminer (plantage au démarrage ou navigateur interrompu par le serveur).'
                    : 'Le scraper des factures de vente s’est terminé en erreur (code ' . (int) $processus['exit_code'] . ').')
                    . ' Consultez storage/logs/vente/ (journal du jour).', 502);
        }
        $verrou = ScraperPortailFneService::verrouVentes($login);
        if ($processus) {
            Cache::put($verrou, ['import_en_cours' => true], now()->addMinutes(5));
        } elseif (!Cache::add($verrou, ['import_en_cours' => true], now()->addMinutes(5))) {
            return response()->json(['status' => 'success', 'termine' => false, 'message' => 'Les relevés FNE sont en cours d’intégration.']);
        }

        try {
            $rapport = app(ImportFacturesEmisesService::class)->importerDossier(null, $login);
        } finally {
            Cache::forget($verrou);
        }

        if (empty($rapport['details'])) {
            return $this->erreurReleve("Le scraper n'a déposé aucun relevé de ventes FNE pour le NCC {$login}. Vérifiez les identifiants FNE et le journal du scraper.", 502);
        }

        return response()->json([
            'status' => 'success',
            'termine' => true,
            'import' => [
                'importes' => $rapport['importes'] ?? 0,
                'modifies' => $rapport['inchanges'] ?? 0,
                'ignores' => $rapport['ignores'] ?? 0,
                'erreurs' => $rapport['erreurs'] ?? 0,
            ],
        ]);
    }

    /** Déclenche uniquement le relevé des avoirs fournisseurs reçus. */
    public function actualiserAvoirsFournisseurs(): JsonResponse
    {
        $entreprise = Auth::user()?->entreprise;
        $login = trim((string) ($entreprise?->ncc ?? ''));

        if ($login === '') {
            return $this->erreurReleve('NCC de l’entreprise introuvable.', 422);
        }

        if ($attente = $this->attenteAvantActualisation($login)) {
            return $attente;
        }

        if (Cache::has(ScraperPortailFneService::verrouAvoirs($login))) {
            return response()->json(['status' => 'success', 'en_cours' => true, 'message' => 'Un relevé des avoirs est déjà en cours.']);
        }

        if (!ScraperPortailFneService::lancerAvoirs($login, 'received')) {
            return $this->erreurReleve('Le relevé des avoirs fournisseurs n’a pas pu être lancé. Vérifiez la configuration du scraper FNE.', 503);
        }

        $this->marquerActualisation($login);

        return response()->json(['status' => 'success', 'en_cours' => true, 'message' => 'Récupération des avoirs fournisseurs FNE lancée.']);
    }

    /**
     * Déclenche le relevé des avoirs du portail pour l'entreprise connectée.
     */
    public function actualiserAvoirs(): JsonResponse
    {
        $entreprise = Auth::user()?->entreprise;
        $login = trim((string) ($entreprise?->ncc ?? ''));

        if ($login === '') {
            return $this->erreurReleve('NCC de l’entreprise introuvable.', 422);
        }

        if ($attente = $this->attenteAvantActualisation($login)) {
            return $attente;
        }

        if (Cache::has(ScraperPortailFneService::verrouAvoirs($login))) {
            return response()->json(['status' => 'success', 'en_cours' => true, 'message' => 'Un relevé est déjà en cours.']);
        }

        if (!ScraperPortailFneService::lancerAvoirs($login)) {
            return $this->erreurReleve('Le relevé n’a pas pu être lancé. Vérifiez que le scraper FNE est activé et configuré.', 503);
        }

        $this->marquerActualisation($login);

        return response()->json(['status' => 'success', 'en_cours' => true, 'message' => 'Relevé des avoirs lancé.']);
    }

    /**
     * Attend la fin du processus détaché, puis importe les fichiers déposés.
     */
    public function statutActualisationAvoirs(): JsonResponse
    {
        $entreprise = Auth::user()?->entreprise;
        $login = trim((string) ($entreprise?->ncc ?? ''));

        if ($login === '') {
            return $this->erreurReleve('NCC de l’entreprise introuvable.', 422);
        }

        $processus = ScraperPortailFneService::etatProcessus(ScraperPortailFneService::verrouAvoirs($login));
        if ($processus && !array_key_exists('exit_code', $processus)) {
            return response()->json(['status' => 'success', 'termine' => false, 'message' => 'Le relevé FNE est toujours en cours.']);
        }
        if ($processus && (int) $processus['exit_code'] !== 0) {
            Cache::forget(ScraperPortailFneService::verrouAvoirs($login));
            return $this->erreurReleve((!empty($processus['interrompu'])
                    ? 'Le scraper des avoirs s’est arrêté sans terminer (plantage au démarrage ou navigateur interrompu par le serveur).'
                    : 'Le scraper des avoirs s’est terminé en erreur (code ' . (int) $processus['exit_code'] . ').')
                    . ' Consultez storage/logs/avoir/ (journal du jour).', 502);
        }
        $verrou = ScraperPortailFneService::verrouAvoirs($login);
        if ($processus) {
            Cache::put($verrou, ['import_en_cours' => true], now()->addMinutes(5));
        } elseif (!Cache::add($verrou, ['import_en_cours' => true], now()->addMinutes(5))) {
            return response()->json(['status' => 'success', 'termine' => false, 'message' => 'Les relevés FNE sont en cours d’intégration.']);
        }

        try {
            $rapport = app(ImportAvoirsService::class)->importerDossier(null, $login);
        } finally {
            Cache::forget($verrou);
        }

        if (empty($rapport['details'])) {
            return $this->erreurReleve("Le scraper n'a déposé aucun relevé d'avoirs FNE pour le NCC {$login}. Vérifiez les identifiants FNE et le journal du scraper.", 502);
        }

        $dernier = PortailFneImport::query()
            ->where('login', $login)
            ->where('type', ImportAvoirsService::TYPE)
            ->latest('id')
            ->first();

        return response()->json([
            'status' => 'success',
            'termine' => true,
            'import' => [
                'importes' => $rapport['importes'] ?? 0,
                'modifies' => $rapport['inchanges'] ?? 0,
                'ignores' => $rapport['ignores'] ?? 0,
                'erreurs' => $rapport['erreurs'] ?? 0,
                'dernier_releve' => $dernier?->date_scraping?->toDateString(),
                'message' => $dernier?->message,
            ],
        ]);
    }

    /** Cinq minutes entre deux actualisations du portail, par entreprise (23/11/2026). */
    private const DELAI_ACTUALISATION_SECONDES = 300;

    private static function cleActualisation(string $login): string
    {
        return 'fne_actualisation_' . strtoupper(trim($login));
    }

    /**
     * Refuse une actualisation lancée moins de cinq minutes après la
     * précédente. Chaque clic ouvre un Chromium sur un hébergement plafonné
     * en processus : un second clic impatient suffisait à le saturer.
     */
    private function attenteAvantActualisation(string $login): ?JsonResponse
    {
        $depuis = Cache::get(self::cleActualisation($login));

        if (!$depuis) {
            return null;
        }

        $reste = self::DELAI_ACTUALISATION_SECONDES - (now()->getTimestamp() - (int) $depuis);

        if ($reste <= 0) {
            return null;
        }

        return response()->json([
            'status'            => 'attente',
            'attendre_secondes' => $reste,
            'message'           => "Veuillez patienter {$reste} s avant une nouvelle actualisation.",
        ], 429);
    }

    private function marquerActualisation(string $login): void
    {
        Cache::put(self::cleActualisation($login), now()->getTimestamp(), now()->addSeconds(self::DELAI_ACTUALISATION_SECONDES));
    }

    /**
     * « Actualiser » des écrans Gestion FNE, Situation générale et Factures &
     * Reçus : tout le portail d'un coup — ventes, achats, avoirs (23/11/2026).
     * Le bouton ne faisait que relire la base. Les trois relevés passent l'un
     * après l'autre, par le verrou du navigateur.
     */
    /**
     * Le login du portail : le NCC de l'entreprise, sinon celui de son compte
     * FNE (24/11/2026 : une entreprise sans NCC sur sa fiche ne se relevait pas).
     */
    private static function loginDuPortail(): string
    {
        $entreprise = Auth::user()?->entreprise;
        $ncc = trim((string) ($entreprise?->ncc ?? ''));

        return $ncc !== '' ? $ncc : trim((string) \App\Modules\Admin\Modeles\FneCredential::where('entreprise_id', (int) $entreprise?->id)->value('ncc_associe'));
    }

    public function actualiserTout(): JsonResponse
    {
        $login = self::loginDuPortail();

        if ($login === '') {
            return $this->erreurReleve('NCC de l’entreprise introuvable.', 422);
        }

        if ($attente = $this->attenteAvantActualisation($login)) {
            return $attente;
        }

        $lances = array_filter([
            // 24/11/2026 : la fiche « Paramétrage » aussi (IDU, commune,
            // quartier, local, mentions, pied de page, points de facturation).
            // Sans elle, ces champs restaient vides dans Selflow.
            'fiche' => ScraperPortailFneService::lancerPourLogin($login, true),
            'ventes' => ScraperPortailFneService::lancerVentes($login),
            'achats' => ScraperPortailFneService::lancerAchats($login),
            'avoirs' => ScraperPortailFneService::lancerAvoirs($login),
        ]);

        $enCours = collect([
            ScraperPortailFneService::verrouVentes($login),
            ScraperPortailFneService::verrouAchats($login),
            ScraperPortailFneService::verrouAvoirs($login),
        ])->contains(fn ($verrou) => Cache::has($verrou));

        if ($lances === [] && !$enCours) {
            return $this->erreurReleve('Aucun relevé du portail n’a pu être lancé (ventes, achats, avoirs).', 503);
        }

        $this->marquerActualisation($login);

        return response()->json([
            'status'   => 'success',
            'en_cours' => true,
            'lances'   => array_keys($lances),
            'message'  => 'Actualisation du portail FNE lancée : ventes, achats et avoirs.',
        ]);
    }

    /** Suit les trois relevés, puis range ce qu'ils ont déposé. */
    public function statutActualisationTout(): JsonResponse
    {
        $login = self::loginDuPortail();

        if ($login === '') {
            return $this->erreurReleve('NCC de l’entreprise introuvable.', 422);
        }

        $verrous = [
            'ventes' => ScraperPortailFneService::verrouVentes($login),
            'achats' => ScraperPortailFneService::verrouAchats($login),
            'avoirs' => ScraperPortailFneService::verrouAvoirs($login),
        ];

        $echecs = [];
        foreach ($verrous as $type => $verrou) {
            $etat = ScraperPortailFneService::etatProcessus($verrou);

            if ($etat && !array_key_exists('exit_code', $etat) && empty($etat['import_en_cours'])) {
                return response()->json(['status' => 'success', 'termine' => false, 'message' => 'Relevé du portail FNE en cours…']);
            }

            if ($etat && (int) ($etat['exit_code'] ?? 0) !== 0) {
                $echecs[] = $type;
            }
        }

        $rapports = [
            'ventes' => app(ImportFacturesEmisesService::class)->importerDossier(null, $login),
            'achats' => app(ImportFacturesRecuesService::class)->importerDossier(null, $login),
            'avoirs' => app(ImportAvoirsService::class)->importerDossier(null, $login),
        ];

        // Les verrous des relevés réussis sont rendus ; ceux des relevés en
        // échec gardent leur pause (voir ScraperPortailFneService).
        foreach ($verrous as $type => $verrou) {
            if (!in_array($type, $echecs, true)) {
                Cache::forget($verrou);
            }
        }

        if (count($echecs) === count($verrous)) {
            return $this->erreurReleve('Les trois relevés du portail ont échoué : ' . implode(', ', $echecs) . '.', 502);
        }

        if ($echecs !== []) {
            Log::warning('[relevé FNE] actualisation partielle, en échec : ' . implode(', ', $echecs), ['login' => $login]);
        }

        // Ce qui attend dans « Factures FNE à intégrer » (24/11/2026) : les
        // factures relevées ne comptent dans Selflow qu'une fois intégrées.
        $aIntegrer = 0;
        try {
            $aIntegrer = app(\App\Modules\Admin\Services\IntegrationFacturePortailService::class)->enAttente(Auth::user()->entreprise)->count();
        } catch (\Throwable) {
        }

        return response()->json([
            'status'  => 'success',
            'termine' => true,
            'a_integrer' => $aIntegrer,
            'lien_integration' => \Illuminate\Support\Facades\Route::has('admin.ventes.portail_fne.index') ? route('admin.ventes.portail_fne.index') : null,
            'import'  => collect($rapports)->map(fn ($r) => [
                'importes' => $r['importes'] ?? 0,
                'erreurs'  => $r['erreurs'] ?? 0,
            ])->all(),
        ]);
    }

    /**
     * L'échec d'un relevé du portail, dit à l'utilisateur sans son détail.
     *
     * Le 23/11/2026, l'écran affichait « le scraper s'est arrêté sans terminer…
     * consultez storage/logs/vente/ (journal du jour) » : rien que l'utilisateur
     * puisse faire, et un chemin du serveur qu'il n'a pas à voir. Le détail
     * part au journal, avec l'entreprise et l'utilisateur ; l'écran ne reçoit
     * que le message de l'assistance.
     */
    private function erreurReleve(string $detail, int $code): JsonResponse
    {
        try {
            Log::warning('[relevé FNE] ' . $detail, [
                'utilisateur_id' => Auth::id(),
                'entreprise_id'  => Auth::user()?->entreprise_id,
                'http'           => $code,
            ]);
        } catch (\Throwable) {
            // Une panne de journal ne doit pas changer la réponse.
        }

        return response()->json([
            'status'  => 'error',
            'message' => 'Une erreur s’est produite. Veuillez réessayer plus tard ou contacter le service assistance au '
                . config('selflow.assistance_telephone') . '.',
        ], $code);
    }

    public function factures(Request $request): View
    {
        $entreprise = Auth::user()->entreprise;
        $pointsDeVente = PointDeVente::where('entreprise_id', $entreprise->id)->orderBy('nom')->get();

        return view('admin::fne.factures', [
            'entreprise' => $entreprise,
            'pointsDeVente' => $pointsDeVente,
        ]);
    }

    /**
     * Endpoint JSON paginé/filtré consommé par la page Factures & Reçus
     * (rendu instantané côté client, sans recharger la page).
     *
     * Paramètres attendus : flux (ventes|achats), categorie, filtre_mois,
     * filtre_semaine, filtre_jour, pdv_id, recherche, page.
     */
    public function facturesJson(Request $request): JsonResponse
    {
        $entreprise = Auth::user()->entreprise;
        $flux = $request->input('flux', 'ventes');
        $categorie = $request->input('categorie', 'emis');
        $pdvId = $request->input('pdv_id');
        $recherche = trim((string) $request->input('recherche', ''));
        $parPage = 20;

        if ($flux === 'ventes') {
            $query = Vente::with(['client', 'pointDeVente', 'parent', 'pieceLiee', 'details'])
                ->whereHas('pointDeVente', fn($q) => $q->where('entreprise_id', $entreprise->id))
                ->where('etape', 'Facture');
            $this->filtrerPeriode($query, 'date_vente', $request);

            /*
             * **Cet écran est le registre de ce que la DGI a certifié.**
             *
             * Il listait tout — normalisé ou non — et proposait un bouton
             * « Normaliser » sur ce qui ne l'était pas. Il faisait donc deux
             * métiers : un registre fiscal et un poste de travail. Les écrans
             * des ventes et des achats sont là pour le second, avec leurs
             * filtres et leurs états ; celui-ci répond à une seule question —
             * qu'est-ce que la plateforme détient à mon nom ?
             *
             * L'onglet « Reçus (comptant) » est parti avec la même logique : le
             * reçu n'est plus une pièce distincte depuis le lot 30, c'est la
             * facture mise en page pour le ticket. Un onglet pour lui aurait
             * montré la même pièce une seconde fois.
             */
            $query->where('normalise', true);

            $query = match ($categorie) {
                'avoir_client' => $query->where('type_facture', 'avoir'),
                // « Factures émises » porte tout le reste : la facture et son
                // reçu sont une seule pièce.
                default        => $query->where(function ($q) { $q->whereNull('type_facture')->orWhere('type_facture', '!=', 'avoir'); }),
            };

            if ($pdvId && $pdvId !== 'tous') $query->where('point_de_vente_id', $pdvId);
            if ($recherche !== '') {
                $query->where(function ($q) use ($recherche) {
                    $q->where('numero_facture', 'like', "%{$recherche}%")
                      ->orWhere('numero_fne', 'like', "%{$recherche}%")
                      ->orWhereHas('client', fn($qc) => $qc->where('nom', 'like', "%{$recherche}%"));
                });
            }

            // Les totaux portent sur tout le résultat, et non sur la page
            // affichée (22/12/2026).
            $totaux = ['ht' => (float) (clone $query)->sum('montant_ht'), 'ttc' => (float) (clone $query)->sum('montant_ttc')];
            $documents = $query->orderByDesc('date_vente')->orderByDesc('id')->paginate($parPage);

            $lignes = $documents->getCollection()->map(function (Vente $v) {
                $dgiUrl = $v->fichier_fne_pdf_url;

                return [
                    'id' => $v->id,
                    'type_doc' => $v->libelleTypeDocument(),
                    'is_recu' => $v->estRecu(),
                    // Reçu dont la facture est issue, ou facture issue du reçu
                    'recu_lie' => $v->pieceLiee?->estRecu() ? $v->pieceLiee->numero_facture : null,
                    'recu_lie_url' => $v->pieceLiee?->estRecu()
                        ? route('admin.ventes.ticket', $v->pieceLiee)
                        : null,
                    'fichier_recu_url' => $v->estRecu()
                        ? route('admin.ventes.ticket', $v)
                        : null,
                    'num_piece' => $v->numero_facture,
                    'num_fne' => $v->numero_fne,
                    'tiers' => $v->client?->nom ?? 'Client de passage',
                    'num_fne_court' => self::numeroFneCourt($v->numero_fne),
                    'ht' => (float) $v->montant_ht,
                    'tva' => self::tvaDeLaVente($v),
                    'timbre' => (float) $v->timbre_quittance,
                    'ttc' => (float) $v->montant_ttc,
                    'normalise' => (bool) $v->normalise,
                    'date' => $v->date_vente?->toDateString(),
                    'pdv' => $v->pointDeVente?->nom,
                    'facture_origine' => $v->type_facture === 'avoir' ? $v->parent?->numero_facture : null,
                    'voir_url' => $dgiUrl,
                    'telechargement_url' => $dgiUrl,
                    // Les adresses du tableau de bord FNE se liaient par le
                    // numéro de ligne : « voir » et « normaliser » répondaient
                    // 404 (Not Found — introuvable) sur chaque ligne.
                    'local_url' => route('admin.ventes.imprimer', $v),
                    'normaliser_url' => route('admin.ventes.normaliser', $v),
                ];
            });
        } else {
            $query = Achat::with(['fournisseur', 'pointDeVente', 'parent'])
                ->whereHas('pointDeVente', fn($q) => $q->where('entreprise_id', $entreprise->id))
                ->where('etape', 'Facture');
            $this->filtrerPeriode($query, 'date_achat', $request);

            // Les achats que le portail certifie : leur facture reçue leur est
            // rattachée. Lu avant le tri des onglets, qui s'en sert.
            $certifiesParLePortail = PortailFneFactureRecue::recues()
                ->where('entreprise_id', $entreprise->id)
                ->where('subtype', '!=', 'refund')
                ->whereNotNull('achat_id')
                ->pluck('achat_id');

            /*
             * Les trois onglets d'achat, et ce que chacun porte.
             *
             * | Onglet | Ce qui s'y range |
             * |---|---|
             * | Factures reçues | **uniquement ce que le relèvement rapporte** : des pièces certifiées par un fournisseur |
             * | BAPA | nos bordereaux, **normalisés seulement** — ce sont les seules pièces d'achat que nous déclarons |
             * | Avoirs fournisseurs | les avoirs **reçus et déjà certifiés par la FNE** |
             *
             * « Factures reçues » listait aussi les factures d'achat saisies
             * dans Selflow, qui ne partent jamais à la DGI : elles s'y
             * affichaient « non normalisées » pour toujours, à côté de pièces
             * que la plateforme détient. Deux natures dans une même liste, dont
             * une qui n'a rien à y faire.
             */
            $query = match ($categorie) {
                'avoir_fournisseur' => $query->whereRaw('1 = 0'), // Les avoirs fournisseurs viennent du listing FNE reçu, jamais d'une normalisation Selflow.
                'emis'              => $query->where('type_facture', 'bapa')->where('normalise', true),
                /*
                 * Le relevé, et ce qu'il a déjà rapproché.
                 *
                 * Les pièces du portail non rattachées arrivent par
                 * `facturesDuPortail()`. Mais une fois **rapprochée** d'un
                 * achat — ce que le lot 33 fait tout seul —, la facture
                 * reçue quitte cette liste : elle porte désormais un
                 * `achat_id`. Sans la ligne ci-dessous, elle disparaîtrait
                 * **entielèrement du registre** le jour où on la range, alors
                 * que la DGI la détient toujours.
                 *
                 * On reprend donc les achats de Selflow que le portail
                 * certifie, et eux seuls : une facture d'achat ordinaire, que
                 * rien ne certifie, n'a rien à faire ici.
                 */
                default             => $certifiesParLePortail->isEmpty()
                    ? $query->whereRaw('1 = 0')
                    : $query->whereIn('id', $certifiesParLePortail),
            };

            if ($pdvId && $pdvId !== 'tous') $query->where('point_de_vente_id', $pdvId);
            if ($recherche !== '') {
                $query->where(function ($q) use ($recherche) {
                    $q->where('numero_facture', 'like', "%{$recherche}%")
                      ->orWhere('numero_fne', 'like', "%{$recherche}%")
                      ->orWhereHas('fournisseur', fn($qf) => $qf->where('nom', 'like', "%{$recherche}%"));
                });
            }

            // La certification d'un achat par la pièce que la DGI détient : un
            // achat saisi ici et retrouvé au portail n'est pas « non normalisé »,
            // il est certifié par le fournisseur. Chargé en une fois, et non par
            // ligne, pour ne pas rouvrir la table à chaque document affiché.
            $certifiees = PortailFneFactureRecue::recues()
                ->where('entreprise_id', $entreprise->id)
                ->where('subtype', '!=', 'refund')
                ->whereNotNull('achat_id')
                ->pluck('reference', 'achat_id');

            $enLigne = function (Achat $a) use ($certifiees) {
                $dgiUrl = $a->fichier_fne_pdf_url;

                return [
                    'id' => $a->id,
                    'type_doc' => $a->type_facture === 'avoir' ? 'Avoir fournisseur' : ($a->type_facture === 'bapa' ? 'BAPA' : 'Facture'),
                    'is_recu' => false,
                    'num_piece' => $a->numero_facture,
                    // Le numéro que la DGI détient prime sur celui que Selflow a
                    // émis : c'est lui qui identifie la pièce devant un contrôle.
                    'num_fne' => $a->numero_fne ?: ($certifiees[$a->id] ?? null),
                    'tiers' => $a->fournisseur?->nom ?? '—',
                    'ht' => (float) $a->montant_ht,
                    'num_fne_court' => self::numeroFneCourt($a->numero_fne ?: ($certifiees[$a->id] ?? null)),
                    'tva' => (float) $a->montant_tva,
                    'timbre' => \App\Modules\Admin\Services\TimbreQuittanceService::pourAchat($a),
                    'ttc' => (float) $a->montant_ttc,
                    'normalise' => (bool) $a->normalise || isset($certifiees[$a->id]),
                    'date' => $a->date_achat?->toDateString(),
                    'pdv' => $a->pointDeVente?->nom,
                    'facture_origine' => $a->type_facture === 'avoir' ? $a->parent?->numero_facture : null,
                    'voir_url' => $dgiUrl,
                    'telechargement_url' => $dgiUrl,
                    'local_url' => route('admin.achats.imprimer', $a),
                    'normaliser_url' => route('admin.achats.normaliser', $a),
                    'origine' => isset($certifiees[$a->id]) ? 'selflow_dgi' : 'selflow',
                ];
            };

            // Les factures reçues ordinaires et les avoirs fournisseurs ont
            // chacun leur onglet ; les documents émis par nous restent exclus.
            $portail = $this->facturesDuPortail($entreprise->id, $categorie, $pdvId, $recherche, $request);

            if ($portail === null) {
                $totaux = ['ht' => (float) (clone $query)->sum('montant_ht'), 'ttc' => (float) (clone $query)->sum('montant_ttc')];
                $documents = $query->orderByDesc('date_achat')->orderByDesc('id')->paginate($parPage);
                $lignes = $documents->getCollection()->map($enLigne);
            } else {
                // Deux sources, un seul registre : l'ordre se fait en mémoire
                // faute de pouvoir trier deux tables sans rapport par une seule
                // requête. Il se fait sur des lignes légères (date, numéro,
                // montants) ; seules les pièces de la page se lisent en entier,
                // avec leurs lignes (22/12/2026) : trois mille factures reçues
                // étaient chargées pour en montrer vingt.
                $index = (clone $query)->setEagerLoads([])
                    ->get(['id', 'date_achat', 'numero_facture', 'montant_ht', 'montant_ttc'])
                    ->map(fn (Achat $a) => ['de' => 'achat', 'id' => $a->id, 'date' => $a->date_achat?->toDateString() ?? '', 'num' => (string) $a->numero_facture, 'ht' => (float) $a->montant_ht, 'ttc' => (float) $a->montant_ttc])
                    ->toBase()
                    ->concat((clone $portail)->setEagerLoads([])
                        ->get(['id', 'date_facture', 'montant_ht', 'montant_ttc'])
                        ->map(fn (PortailFneFactureRecue $f) => ['de' => 'portail', 'id' => $f->id, 'date' => $f->date_facture?->toDateString() ?? '', 'num' => '—', 'ht' => (float) $f->montant_ht, 'ttc' => (float) $f->montant_ttc]))
                    ->sortByDesc(fn (array $d) => [$d['date'], $d['num'], $d['id']])
                    ->values();

                $totaux = ['ht' => $index->sum('ht'), 'ttc' => $index->sum('ttc')];
                $pageDemandee = max(1, (int) $request->input('page', 1));
                $deLaPage = $index->forPage($pageDemandee, $parPage)->values();
                $achatsDeLaPage = $query->whereIn('id', $deLaPage->where('de', 'achat')->pluck('id'))->get()->keyBy('id');
                $recuesDeLaPage = $portail->whereIn('id', $deLaPage->where('de', 'portail')->pluck('id'))->get()->keyBy('id');

                $lignes = $deLaPage->map(function (array $d) use ($achatsDeLaPage, $recuesDeLaPage, $enLigne) {
                    if ($d['de'] === 'achat') {
                        $achat = $achatsDeLaPage->get($d['id']);

                        return $achat ? $enLigne($achat) : null;
                    }
                    $recue = $recuesDeLaPage->get($d['id']);

                    return $recue ? self::ligneDuPortail($recue) : null;
                })->filter()->values();

                $documents = new LengthAwarePaginator($lignes, $index->count(), $parPage, $pageDemandee);
            }
        }

        return response()->json([
            'documents' => $lignes,
            'pagination' => [
                'page_courante' => $documents->currentPage(),
                'derniere_page' => $documents->lastPage(),
                'total' => $documents->total(),
                'de' => $documents->firstItem() ?? 0,
                'a' => $documents->lastItem() ?? 0,
            ],
            'totaux' => $totaux,
        ]);
    }

    /**
     * Les factures reçues relevées au portail, mises en forme comme un achat.
     *
     * ## Pourquoi elles n'apparaissaient pas
     *
     * L'onglet « Factures Reçues » ne lisait que la table `achats` : il montrait
     * ce que **Selflow avait saisi**, jamais ce que **la DGI détient**. Une
     * facture certifiée par un fournisseur au NCC de l'entreprise, relevée par
     * le scraper et rangée en base, n'était visible que sur un écran séparé.
     *
     * ## Ce qui n'est pas répété
     *
     * Une facture du portail déjà rattachée à un achat n'est pas rendue ici :
     * c'est le même document, et le compter deux fois gonflerait le total TTC
     * affiché sous le tableau. C'est la ligne de l'achat qui le porte, marquée
     * comme certifiée. Une facture écartée à la main ne revient pas non plus.
     *
     * ## Le point de vente
     *
     * Il vient de `point_de_vente_id`, que **l'entreprise a affecté** — à
     * l'import quand elle n'a qu'un site, au rattachement quand la facture
     * rejoint un achat, à la main sinon. Jamais du relevé : les champs
     * `clientEstablishment` et `clientPointOfSale` du portail décrivent
     * l'**émetteur**, `FneService` envoyant symétriquement nos propres
     * `establishment` et `pointOfSale` quand c'est nous qui émettons.
     *
     * Un filtre sur un site précis ne rend donc que ce qui lui est affecté. Une
     * facture que personne n'a encore rangée n'appartient à aucun site : l'y
     * verser gonflerait son total TTC d'un montant dont rien ne dit qu'il lui
     * revient. Elle reste visible sur « Tous », et sur l'écran des achats qui,
     * lui, ne totalise pas et propose de l'affecter.
     *
     * @return \Illuminate\Database\Eloquent\Builder|null  les pièces reçues des
     *         onglets « Factures Reçues » et « Avoirs fournisseurs », avec les
     *         filtres affichés ; `null` pour l'onglet de nos bordereaux.
     */
    private function facturesDuPortail(
        int $entrepriseId,
        string $categorie,
        ?string $pdvId,
        string $recherche,
        Request $request
    ): ?\Illuminate\Database\Eloquent\Builder {
        if ($categorie === 'emis') {
            return null;
        }

        if ($categorie === 'avoir_fournisseur') {
            // Les avoirs reçus restent dans le registre même après leur
            // rapprochement : achat_id désigne la facture d'origine, pas un
            // document à retirer de l'onglet des avoirs fournisseurs.
            $query = PortailFneFactureRecue::query()
                ->where('entreprise_id', $entrepriseId)
                ->where('liste_portail', 'received')
                ->where('subtype', 'refund')
                ->where('statut_rapprochement', '!=', PortailFneFactureRecue::ECARTEE)
                ->with('pointDeVente');
        } else {
            // Les factures reçues ordinaires, sans les avoirs fournisseurs ni
            // les pièces émises par l'entreprise.
            $query = PortailFneFactureRecue::recues()
                ->where('entreprise_id', $entrepriseId)
                ->whereNull('achat_id')
                ->where('subtype', '!=', 'refund')
                ->where('statut_rapprochement', '!=', PortailFneFactureRecue::ECARTEE)
                ->with('pointDeVente');
        }

        // Un site précis ne montre que ce qui lui est affecté. Une facture que
        // personne n'a encore rangée n'appartient à aucun site : la verser dans
        // celui-ci gonflerait son total TTC d'un montant dont rien ne dit qu'il
        // lui revient. Elle reste visible sur « Tous », et sur l'écran des
        // achats qui, lui, ne totalise pas.
        if ($pdvId && $pdvId !== 'tous') {
            $query->where('point_de_vente_id', $pdvId);
        }

        $this->filtrerPeriode($query, 'date_facture', $request);

        if ($recherche !== '') {
            $query->where(function ($q) use ($recherche) {
                $q->where('reference', 'like', "%{$recherche}%")
                  ->orWhere('emetteur_nom', 'like', "%{$recherche}%")
                  ->orWhere('emetteur_ncc', 'like', "%{$recherche}%");
            });
        }

        return $query->with('lignes');
    }

    /** Une facture reçue du portail, comme une ligne du registre. */
    private static function ligneDuPortail(PortailFneFactureRecue $f): array
    {
        return [
            'id' => $f->id,
            'type_doc' => $f->subtype === 'refund' ? 'Avoir fournisseur' : $f->libelleDuSousType(),
            'is_recu' => (bool) $f->est_rne,
            // Aucun numéro de pièce interne : Selflow ne l'a pas saisie. Mettre
            // le numéro FNE dans les deux colonnes le ferait lire comme une
            // référence interne qui n'existe pas.
            'num_piece' => '—',
            'num_fne' => $f->reference,
            'tiers' => $f->emetteur_nom ?: ($f->emetteur_ncc ?: '—'),
            'num_fne_court' => self::numeroFneCourt($f->reference),
            'ht' => (float) $f->montant_ht,
            'tva' => self::tvaDuPortail($f),
            'timbre' => (float) ($f->timbre_fiscal ?? 0),
            'ttc' => (float) $f->montant_ttc,
            // Certifiée, mais par le fournisseur : c'est bien une pièce que la
            // DGI détient, et l'afficher « non normalisée » serait faux.
            'normalise' => true,
            'date' => $f->date_facture?->toDateString(),
            // Le site que l'entreprise a affecté, et non un site déduit du
            // relevé : le portail n'en donne aucun qui nous concerne.
            'pdv' => $f->pointDeVente?->nom,
            'facture_origine' => $f->subtype === 'refund'
                ? ($f->contenu_brut['parentReference'] ?? $f->contenu_brut['numero_facture_initiale'] ?? null)
                : null,
            'recu_lie' => null,
            'recu_lie_url' => null,
            'fichier_recu_url' => null,
            // La pièce n'est pas la nôtre : rien à imprimer depuis Selflow, rien
            // à normaliser. Mais elle est consultable chez la DGI, qui la
            // détient — l'adresse se reconstruit à partir du code de
            // vérification du relevé.
            'voir_url' => $f->urlDeVerification(),
            'telechargement_url' => $f->urlDeVerification(),
            // Le document tel que Selflow le reconstitue — la colonne « Facture
            // origine » s'en sert pour l'œil et le téléchargement, exactement
            // comme pour une pièce que nous avons émise.
            'local_url' => route('admin.achats.factures_recues.imprimer', $f->id),
            'normaliser_url' => null,
            'origine' => 'portail',
            'statut_rapprochement' => $f->statut_rapprochement,
            'rapprocher_url' => route('admin.achats.factures', ['etape' => 'Facture', 'section' => $f->subtype === 'refund' ? 'avoirs_fournisseur' : 'dgi']),
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    // HELPER PARTAGÉ — résolution de la période sélectionnée par les filtres
    // ─────────────────────────────────────────────────────────────────

    /**
     * Restreindre une requete a la periode retenue.
     *
     * Les ecrans FNE prenaient auparavant un type de periode et une date de
     * reference, sans considerer l'exercice comptable ouvert : deux pages
     * ouvertes cote a cote annoncaient des chiffres differents pour ce que
     * l'utilisateur croyait etre le meme perimetre. Ils passent desormais par
     * le meme resolveur que le tableau de bord general.
     *
     * @param  \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Query\Builder  $query
     */
    private function filtrerPeriode($query, string $colonneDate, Request $request)
    {
        return FiltrePeriodeService::appliquer($query, $colonneDate, $request);
    }

    /**
     * Bornes englobantes de la periode, pour l'afficher — jamais pour filtrer.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    private function resoudrePeriode(Request $request): array
    {
        return FiltrePeriodeService::intervalle($request);
    }

    // ─────────────────────────────────────────────────────────────────
    // TRAITEMENTS PAR LOT & PLANIFICATION
    // ─────────────────────────────────────────────────────────────────

    public function batchNormaliser(Request $request): JsonResponse
    {
        $entreprise = Auth::user()->entreprise;
        $ids = $request->input('ids', []);
        $flux = $request->input('flux', 'ventes');

        if (empty($ids) || !is_array($ids)) {
            return response()->json([
                'success' => false,
                'message' => 'Aucune facture sélectionnée.'
            ], 400);
        }

        if (count($ids) > 15) {
            return response()->json([
                'success' => false,
                'message' => 'La sélection ne peut pas dépasser 15 factures.'
            ], 400);
        }

        // La saisie n'exige aucune information fiscale ; la normalisation si.
        $manquants = $entreprise->elementsNormalisationManquants();
        if ($manquants !== []) {
            return response()->json([
                'success'   => false,
                'manquants' => $manquants,
                'message'   => 'Informations fiscales non renseignées : '
                    . implode(' · ', array_column($manquants, 'libelle'))
                    . '. Complétez-les dans Paramètres › Fiscalité avant de normaliser.',
            ], 422);
        }

        $successCount = 0;
        $errors = [];

        // Une pièce en échec ne fait plus tomber le lot entier : l'erreur est
        // relevée et le traitement passe à la suivante. Auparavant, une seule
        // facture non conforme suffisait à interrompre toute la série, sans
        // que rien n'indique que les pièces restantes n'avaient pas été vues.
        foreach ($ids as $id) {
            try {
                if ($flux === 'ventes') {
                    // Sans `withoutGlobalScopes`, une piece hors de la periode
                    // active en session est introuvable et le lot s'arrete.
                    $vente = Vente::withoutGlobalScopes()
                        ->whereHas('pointDeVente', fn($q) => $q->where('entreprise_id', $entreprise->id))
                        ->find($id);

                    if (!$vente) {
                        $errors[] = "Vente #{$id} introuvable.";
                        continue;
                    }

                    if ($vente->normalise) {
                        $successCount++;
                        continue;
                    }

                    // Annulée avant normalisation : elle ne part pas à la DGI.
                    if ($vente->estAnnulee() || $vente->estAnnulationInterne()) {
                        $errors[] = "{$vente->numero_facture} : annulée avant normalisation, elle ne part pas à la DGI.";
                        continue;
                    }

                    // Route « robot » : la vente part au robot, pas à l'API (01/12/2026).
                    if (\App\Modules\Admin\Services\NormalisationParRobotService::aLaPlaceDeLApi($vente)) {
                        $errors[] = "{$vente->numero_facture} : confiée au robot du portail (route robot de l'entreprise).";
                        continue;
                    }
                    $fneResult = \App\Modules\Admin\Services\FneService::normaliserFacture($vente);

                    if ($fneResult['success']) {
                        $updateData = [
                            'normalise'     => true,
                            'numero_fne'    => $fneResult['numero_recu'],
                            'signature_dgi' => $fneResult['signature'] ?? null,
                            'qr_code_data'  => $fneResult['qr_code_data'],
                            'fichier_fne_pdf_url' => $fneResult['pdf_url'] ?? null,
                        ];

                        if ($vente->type_facture !== 'avoir') {
                            $updateData['type_facture'] = 'normale';
                        }

                        if (!empty($fneResult['invoice_id'])) {
                            $updateData['fne_invoice_id'] = $fneResult['invoice_id'];
                        }

                        $updateData += \App\Modules\Admin\Services\FneService::colonnesRetoursFne($fneResult);

                        $vente->update($updateData);

                        if (!empty($fneResult['fne_item_ids']) && is_array($fneResult['fne_item_ids'])) {
                            foreach ($fneResult['fne_item_ids'] as $detailId => $itemId) {
                                \App\Modules\Admin\Modeles\VenteDetail::where('id', $detailId)->update(['fne_invoice_item_id' => $itemId]);
                            }
                        }

                        \App\Modules\Admin\Modeles\FneRejet::resoudre($vente);
                        $successCount++;
                    } else {
                        \App\Modules\Admin\Modeles\FneRejet::consigner($vente, $fneResult);
                        $errors[] = "Erreur sur la facture {$vente->numero_facture} : " . \App\Modules\Admin\Modeles\FneRejet::motifLisible($fneResult, $vente->pointDeVente?->nom);
                        continue;
                    }
                } else {
                    $achat = Achat::withoutGlobalScopes()
                        ->whereHas('pointDeVente', fn($q) => $q->where('entreprise_id', $entreprise->id))
                        ->find($id);

                    if (!$achat) {
                        $errors[] = "Achat #{$id} introuvable.";
                        continue;
                    }

                    if ($achat->normalise) {
                        $successCount++;
                        continue;
                    }

                    // Seul le bordereau se normalise (20/10/2026).
                    if (!$achat->estBapa()) {
                        $errors[] = "{$achat->numero_facture} : facture d'achat enregistrée, pas un bordereau — elle ne se normalise pas.";
                        continue;
                    }

                    if (\App\Modules\Admin\Services\NormalisationParRobotService::aLaPlaceDeLApiAchat($achat)) {
                        $errors[] = "{$achat->numero_facture} : confié au robot du portail (route robot de l'entreprise).";
                        continue;
                    }
                    $fneResult = \App\Modules\Admin\Services\FneService::normaliserAchatBapa($achat);

                    if ($fneResult['success']) {
                        // Les retours de la plateforme — timbre applique, montants
                        // retenus, alerte de stickers, horodatage — etaient conserves
                        // pour les ventes mais perdus pour les bordereaux. Or la DGI
                        // applique aussi un timbre aux bordereaux : sans cela, le
                        // document continuait d'afficher l'estimation au bareme au
                        // lieu du montant reellement retenu.
                        $achat->update([
                            'normalise'     => true,
                            'numero_fne'    => $fneResult['numero_recu'],
                            'signature_dgi' => $fneResult['signature'] ?? null,
                            'qr_code_data'  => $fneResult['qr_code_data'],
                            'fichier_fne_pdf_url' => $fneResult['pdf_url'] ?? null,
                        ] + \App\Modules\Admin\Services\FneService::colonnesRetoursFne($fneResult));
                        \App\Modules\Admin\Modeles\FneRejet::resoudre($achat);
                        $successCount++;
                    } else {
                        \App\Modules\Admin\Modeles\FneRejet::consigner($achat, $fneResult);
                        $errors[] = "Erreur sur l'achat {$achat->numero_facture} : " . \App\Modules\Admin\Modeles\FneRejet::motifLisible($fneResult, $achat->pointDeVente?->nom);
                        continue;
                    }
                }
            } catch (\Exception $e) {
                $errors[] = "Exception : " . $e->getMessage();
                continue;
            }
        }

        return response()->json([
            'success' => empty($errors),
            'success_count' => $successCount,
            'total' => count($ids),
            'errors' => $errors
        ]);
    }

    /**
     * Préparer une normalisation par période.
     *
     * Le traitement passait par une file d'attente : sans worker
     * (`php artisan queue:work`), le job n'était jamais consommé et l'écran
     * restait indéfiniment sur « En attente de traitement ». On renvoie
     * désormais la liste des pièces concernées, que l'interface fait traiter
     * par tranches successives via `batchNormaliser` — le même chemin,
     * synchrone et éprouvé, que la sélection manuelle.
     */
    public function scheduleBatch(Request $request): JsonResponse
    {
        $entreprise = Auth::user()->entreprise;
        $flux = $request->input('flux', 'ventes');
        $dateDebut = $request->input('date_debut');
        $dateFin = $request->input('date_fin');
        $batchSize = intval($request->input('batch_size', 15));

        if (empty($dateDebut) || empty($dateFin)) {
            return response()->json([
                'success' => false,
                'message' => 'Les dates de début et de fin sont obligatoires.'
            ], 400);
        }

        // Un lancement porte au plus 15 documents : c'est la limite deja
        // appliquee a la selection manuelle.
        if ($batchSize < 1 || $batchSize > 15) {
            return response()->json([
                'success' => false,
                'message' => 'Le nombre de documents à normaliser doit être compris entre 1 et 15.',
            ], 422);
        }

        // `withoutGlobalScopes` neutralise le filtre de période stocké en
        // session, qui restreindrait la plage de dates saisie au formulaire.
        $ids = $flux === 'ventes'
            ? Vente::withoutGlobalScopes()
                ->where('normalise', false)
                ->where('etape', 'Facture')
                ->whereHas('pointDeVente', fn ($q) => $q->where('entreprise_id', $entreprise->id))
                ->whereBetween('date_vente', [$dateDebut . ' 00:00:00', $dateFin . ' 23:59:59'])
                ->orderBy('date_vente')->orderBy('id')
                ->limit($batchSize)
                ->pluck('id')
            : Achat::withoutGlobalScopes()
                ->where('normalise', false)
                ->where('type_facture', 'bapa')
                ->where('etape', 'Facture')
                ->whereHas('pointDeVente', fn ($q) => $q->where('entreprise_id', $entreprise->id))
                ->whereBetween('date_achat', [$dateDebut . ' 00:00:00', $dateFin . ' 23:59:59'])
                ->orderBy('date_achat')->orderBy('id')
                ->limit($batchSize)
                ->pluck('id');

        if ($ids->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Aucun document non normalisé sur cette période.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'flux'    => $flux,
            'ids'     => $ids->values(),
            'total'   => $ids->count(),
        ]);
    }

    public function batchStatus(Request $request): JsonResponse
    {
        $entreprise = Auth::user()->entreprise;
        $statusPath = storage_path("app/fne_batch_{$entreprise->id}.json");

        if ($request->input('cancel') === '1') {
            if (file_exists($statusPath)) {
                $data = json_decode(file_get_contents($statusPath), true);
                $data['status'] = 'cancelled';
                $data['last_updated'] = now()->toDateTimeString();
                file_put_contents($statusPath, json_encode($data));
                return response()->json(['success' => true, 'message' => 'Demande d\'annulation prise en compte.']);
            }

            return response()->json(['success' => true, 'message' => 'Aucun traitement en cours.']);
        }

        // Purge du suivi : permet a l'interface de repartir d'un etat neutre
        // apres un traitement termine, annule ou en echec.
        if ($request->input('reset') === '1') {
            if (file_exists($statusPath)) {
                unlink($statusPath);
            }

            return response()->json(['status' => 'idle', 'processed_count' => 0, 'total_to_process' => 0]);
        }

        if (!file_exists($statusPath)) {
            return response()->json([
                'status' => 'idle',
                'processed_count' => 0,
                'total_to_process' => 0
            ]);
        }

        $data = json_decode(file_get_contents($statusPath), true) ?: [];

        // Un lot qui reste « queued » signifie qu'aucun worker de file
        // d'attente ne tourne : le job attendra indefiniment. On le dit
        // clairement plutot que de laisser la barre de progression tourner.
        if (($data['status'] ?? null) === 'queued' && !empty($data['queued_at'])) {
            $attenteSecondes = now()->diffInSeconds(\Carbon\Carbon::parse($data['queued_at']));
            $data['waiting_seconds'] = $attenteSecondes;

            if ($attenteSecondes > 30 && config('queue.default') !== 'sync') {
                $data['worker_missing'] = true;
                $data['error'] = 'Le traitement est en file d\'attente mais aucun worker ne le consomme. '
                    . 'Lancez « php artisan queue:work » sur le serveur, ou passez QUEUE_CONNECTION=sync.';
            }
        }

        return response()->json($data);
    }

    /**
     * La TVA d'une vente, lue sur ses lignes.
     *
     * L'en-tête d'une pièce intégrée depuis le portail porte le total des
     * taxes de la plateforme, timbre compris : la colonne TVA affichait alors
     * le timbre sur des ventes sans TVA, voire une TVA plus forte que le HT.
     * Les lignes, elles, portent la TVA de leur taux. La remise globale en
     * pourcentage s'applique comme sur la facture ; une pièce sans ligne garde
     * l'en-tête.
     */
    public static function tvaDeLaVente(Vente $v): float
    {
        if ($v->relationLoaded('details') ? $v->details->isEmpty() : !$v->details()->exists()) {
            return (float) $v->montant_tva;
        }

        $tva = (float) $v->details->sum('montant_tva') * (1 - (float) ($v->remise_taux ?? 0) / 100);

        return round(max(0, $tva), 2);
    }

    /** La TVA d'une pièce du portail : ses lignes d'abord, l'en-tête sans le timbre sinon. */
    public static function tvaDuPortail(PortailFneFactureRecue $f): float
    {
        $lignes = $f->relationLoaded('lignes') ? $f->lignes : $f->lignes()->get();
        if ($lignes->isNotEmpty() && $lignes->contains(fn ($l) => $l->montant_tva !== null)) {
            return round((float) $lignes->sum('montant_tva'), 2);
        }

        return round(max(0, (float) $f->montant_tva - (float) ($f->timbre_fiscal ?? 0)), 2);
    }

    /** Le numéro FNE sans le NCC qui le préfixe (« 2504485H26000000012 » → « 26000000012 »). */
    public static function numeroFneCourt(?string $numero): ?string
    {
        if ($numero === null || $numero === '') {
            return null;
        }

        return preg_replace('/^\d{7}[A-Z]/', '', $numero) ?: $numero;
    }
}
