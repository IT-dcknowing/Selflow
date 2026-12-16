<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Admin\Modeles\Achat;
use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Admin\Modeles\Produit;
use App\Modules\Admin\Modeles\SoldeInitial;
use App\Modules\Admin\Modeles\Stock;
use App\Modules\Admin\Modeles\TresorerieJournal;
use App\Modules\Admin\Modeles\Vente;
use Carbon\Carbon;
use Illuminate\Database\Query\Expression;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Les indicateurs que le FlowHub affiche pour une entreprise.
 *
 * **Le Hub doit annoncer les mêmes montants que Selflow.** Cette API comptait
 * à sa façon : devis et bons de commande dans le chiffre d'affaires, avoirs
 * additionnés au lieu d'être retranchés, reçus comptés deux fois avec leur
 * facture, et un statut « Payée » qui n'existe pas — toutes les factures
 * s'affichaient impayées. Les montants suivent désormais les règles du tableau
 * de bord général (`AdminControleur::tableauDeBordGeneral`) et de la page
 * « Créances & Règlements » (`ComptabiliteControleur::creances`).
 *
 * Chaque bloc se calcule à part : si l'un échoue — une base pas encore migrée
 * à qui manque une colonne récente, par exemple —, il est signalé dans
 * `avertissements` et le Hub reçoit quand même tous les autres.
 *
 * Un montant juste peut encore tromper un dirigeant quand la saisie est
 * incomplète : des achats dont aucun règlement n'a été saisi, une trésorerie
 * sans aucune sortie, des seuils d'alerte jamais réglés. Ces cas ne sont pas
 * des erreurs de calcul ; ils sont décrits dans `qualite_donnees` (et repris
 * dans `avertissements`) pour que le Hub les dise au lieu de les taire.
 */
class DashboardApiController extends Controller
{
    private const STATUTS_A_REGLER = ['Crédit', 'Avance'];

    /**
     * Le seuil d'alerte que Selflow pose sur une fiche de stock que personne
     * n'a réglée : défaut de la colonne `stocks.stock_minimum` et valeur des
     * écrans de création (ProduitControleur, StockService, PointDeVente…).
     */
    private const SEUIL_PAR_DEFAUT = 5;

    /** @var string[] */
    private array $avertissements = [];

    /** @var array<int, array{code: string, bloc: string, message: string}> */
    private array $qualite = [];

    /**
     * Les années qui portent des ventes, de la plus récente à la plus ancienne.
     */
    public function getExercices(Request $request)
    {
        $this->avertissements = [];
        $pdvIds = $this->pointsDeVente($request);
        $anneeCourante = (int) date('Y');

        $premiereVente = $this->bloc('exercices', fn () => Vente::whereIn('point_de_vente_id', $pdvIds)->min('date_vente'));
        $depuis = $premiereVente ? (int) Carbon::parse($premiereVente)->year : $anneeCourante - 1;
        // Une date saisie de travers (an 1900) ne doit pas dérouler un siècle d'exercices.
        $depuis = max(min($depuis, $anneeCourante), $anneeCourante - 10);

        return response()->json([
            'status' => 'success',
            'data'   => array_map(
                fn ($annee) => ['id' => (string) $annee, 'name' => (string) $annee],
                range($anneeCourante, $depuis)
            ),
        ]);
    }

    public function getKpis(Request $request)
    {
        // La route garde son contrôleur d'une requête à l'autre dans un même
        // processus (épreuves, Octane) : sans remise à zéro, les signalements
        // d'un appel se retrouvaient dans le suivant.
        $this->avertissements = [];
        $this->qualite = [];

        $companyId = $request->query('company_id') ?? $request->header('X-Company-Id');
        $pdvIds    = $this->pointsDeVente($request);
        [$debut, $fin, $libelle] = $this->periode($request);
        // Des dates seules : `date_vente` et `date_achat` sont des DATE, et une
        // borne « 00:00:00 » écarterait le premier jour sous SQLite.
        $bornes = [$debut->toDateString(), $fin->toDateString() . ' 23:59:59'];

        $entreprise = $companyId
            ? $this->bloc('entreprise', fn () => Entreprise::select('id', 'nom', 'regime_imposition')->find($companyId))
            : null;

        // Les factures de la période, comme au tableau de bord général : ni
        // devis ni bon de commande, et un reçu remplacé par sa facture ne
        // compte qu'une fois.
        $ventes = fn () => Vente::sansDoublonRecu()
            ->whereIn('point_de_vente_id', $pdvIds)
            ->where('etape', 'Facture')
            ->whereBetween('date_vente', $bornes);
        $achats = fn () => Achat::whereIn('point_de_vente_id', $pdvIds)
            ->where('etape', 'Facture')
            ->whereBetween('date_achat', $bornes);

        $activite = $this->bloc('activite', function () use ($ventes, $achats) {
            $ventesTtc    = self::netDesAvoirs($ventes(), 'montant_ttc');
            $ventesHt     = self::netDesAvoirs($ventes(), self::horsTaxesNet('ventes'));
            $ventesHtBrut = self::netDesAvoirs($ventes(), 'montant_ht');
            $achatsTtc    = self::netDesAvoirs($achats(), 'montant_ttc');
            $achatsHt     = self::netDesAvoirs($achats(), self::horsTaxesNet('achats'));
            $achatsHtBrut = self::netDesAvoirs($achats(), 'montant_ht');
            $nbVentes     = $ventes()->where('type_facture', '!=', 'avoir')->count();
            // La marge se compte hors taxes des deux côtés : la TVA supportée à
            // l'achat est récupérable, ce n'est pas une charge (lot 35.3).
            $marge = $ventesHt - $achatsHt;

            return [
                'ventes_ttc'     => $ventesTtc,
                // Hors taxes **après** la remise globale. `montant_ht` est
                // porté avant elle (ComptabiliteService, VenteControleur) :
                // le sommer tel quel donnait, sur un commerce exonéré qui
                // accorde des remises, un hors-taxes supérieur au TTC.
                'ventes_ht'      => $ventesHt,
                'nb_ventes'      => $nbVentes,
                'panier_moyen'   => $nbVentes > 0 ? round($ventesTtc / $nbVentes, 2) : 0,
                'achats_ttc'     => $achatsTtc,
                'achats_ht'      => $achatsHt,
                'marge_brute'    => $marge,
                'taux_marge'     => $ventesHt > 0 ? round($marge / $ventesHt * 100, 1) : 0,
                'remises_ventes' => round($ventesHtBrut - $ventesHt, 2),
                'remises_achats' => round($achatsHtBrut - $achatsHt, 2),
            ];
        });

        $fiscalite = $this->bloc('fiscalite', function () use ($ventes, $achats) {
            $collectee  = self::netDesAvoirs($ventes(), 'montant_tva');
            $deductible = self::netDesAvoirs($achats(), 'montant_tva');

            return [
                'tva_collectee'           => $collectee,
                'tva_deductible'          => $deductible,
                'tva_nette'               => $collectee - $deductible,
                'autres_taxes_collectees' => self::netDesAvoirs($ventes(), 'montant_autres_taxes'),
            ];
        });

        $tresorerie = $this->bloc('tresorerie', fn () => $this->tresorerie($pdvIds, $bornes));

        $creances = $this->bloc('creances_clients', fn () => $this->restesARegler(
            Vente::with('client')
                ->whereIn('point_de_vente_id', $pdvIds)
                ->where('etape', 'Facture')
                ->where(fn ($q) => $q->whereNull('type_facture')->orWhere('type_facture', '!=', 'avoir'))
                ->whereIn('statut', self::STATUTS_A_REGLER)
                ->get(),
            'montant_entree',
            // Le dû comprend les taxes parafiscales et le timbre, que le client
            // règle aussi — comme à la page « Créances & Règlements ».
            fn (Vente $v) => (float) $v->montant_ttc + (float) $v->montant_autres_taxes + (float) $v->timbre_quittance,
            fn (Vente $v) => $v->client?->nom ?? 'Client de passage',
            $companyId ? $this->soldesDeDepart((int) $companyId, 'client') : collect()
        ));

        $dettes = $this->bloc('dettes_fournisseurs', fn () => $this->dettesFournisseurs($companyId, $pdvIds));

        $stock = $this->bloc('stock', fn () => $this->stock($companyId, $pdvIds));

        // Les classements se calculent dans la base, sur une sous-requête : une
        // liste d'identifiants en paramètres dépasse vite la limite de MySQL
        // (65 535) sur une année de caisse.
        $factures = fn () => $ventes()->where('type_facture', '!=', 'avoir')->select('id');
        $pieces   = fn () => $ventes()->select('id');

        // Le palmarès des articles ne retient que les factures : une ligne
        // d'avoir n'est pas une vente.
        $topProduits = $this->bloc('top_produits', fn () => DB::table('vente_details')
            ->leftJoin('produits', 'produits.id', '=', 'vente_details.produit_id')
            ->whereIn('vente_details.vente_id', $factures())
            ->select(
                DB::raw('COALESCE(produits.nom, vente_details.libelle_virtuel) as nom'),
                DB::raw('SUM(vente_details.quantite) as quantite'),
                DB::raw('SUM(vente_details.montant_ttc) as ca')
            )
            ->groupBy('produits.nom', 'vente_details.libelle_virtuel')
            ->orderByDesc('ca')
            ->limit(5)
            ->get()
            ->map(fn ($l) => ['nom' => $l->nom, 'quantite' => (float) $l->quantite, 'ca' => (float) $l->ca]), collect());

        // Par site et par vendeur, les avoirs se retranchent comme au chiffre
        // d'affaires : la somme des sites redonne `activite.ventes_ttc`. Un avoir
        // compte pour celui qui l'a établi, comme au tableau de bord personnel.
        $netTtc = "SUM(CASE WHEN ventes.type_facture = 'avoir' THEN -ventes.montant_ttc ELSE ventes.montant_ttc END)";
        $nbFactures = "SUM(CASE WHEN ventes.type_facture = 'avoir' THEN 0 ELSE 1 END)";

        $caParSite = $this->bloc('ca_par_point_de_vente', fn () => DB::table('ventes')
            ->join('points_de_vente', 'points_de_vente.id', '=', 'ventes.point_de_vente_id')
            ->whereIn('ventes.id', $pieces())
            ->select('points_de_vente.nom', DB::raw("{$netTtc} as ca"), DB::raw("{$nbFactures} as nb"))
            ->groupBy('ventes.point_de_vente_id', 'points_de_vente.nom')
            ->orderByDesc('ca')
            ->get()
            ->map(fn ($l) => ['nom' => $l->nom, 'ca' => (float) $l->ca, 'nb' => (int) $l->nb]), collect());

        $topVendeurs = $this->bloc('top_vendeurs', fn () => DB::table('ventes')
            // Une pièce sans vendeur (compte supprimé, import) reste comptée.
            ->leftJoin('utilisateurs', 'utilisateurs.id', '=', 'ventes.utilisateur_id')
            ->whereIn('ventes.id', $pieces())
            ->select('utilisateurs.prenom', 'utilisateurs.nom', DB::raw("{$netTtc} as total"), DB::raw("{$nbFactures} as nb"))
            ->groupBy('ventes.utilisateur_id', 'utilisateurs.prenom', 'utilisateurs.nom')
            ->orderByDesc('total')
            ->limit(5)
            ->get()
            // Le nom se compose en PHP : `CONCAT()` n'existe pas dans les
            // SQLite antérieurs à 3.44, où tournent les épreuves.
            ->map(fn ($l) => [
                'nom'       => trim(($l->prenom ?? '') . ' ' . ($l->nom ?? '')) ?: 'Non attribué',
                'total'     => (float) $l->total,
                'nb_ventes' => (int) $l->nb,
            ]), collect());

        $dernieresFactures = $this->bloc('dernieres_factures', fn () => $ventes()
            ->with('client')
            ->orderByDesc('date_vente')
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(fn (Vente $v) => [
                'ref'     => $v->numero_facture,
                'date'    => $v->date_vente?->toDateString(),
                'client'  => $v->client?->nom ?? 'Client de passage',
                'montant' => (float) $v->montant_ttc,
                'statut'  => $v->type_facture === 'avoir' ? 'avoir'
                    : (in_array($v->statut, self::STATUTS_A_REGLER, true) ? 'impayee' : 'payee'),
            ]), collect());

        // La courbe couvre toujours l'exercice entier, même quand un mois est
        // choisi : elle sert à situer ce mois dans l'année.
        $graphique = $this->bloc('graphique', fn () => $this->parMois((int) $debut->year, $pdvIds));

        return response()->json([
            'status' => 'success',
            'data'   => [
                'company_name'      => $entreprise->nom ?? null,
                'regime_imposition' => $entreprise->regime_imposition ?? null,
                'periode_label'     => $libelle,
                'periode'           => ['debut' => $debut->toDateString(), 'fin' => $fin->toDateString()],

                // Les clés que lisent les versions du Hub antérieures à celle-ci.
                'total_ventes'            => $activite['ventes_ttc'] ?? 0,
                'total_achats'            => $activite['achats_ttc'] ?? 0,
                'factures_impayees'       => $creances['total'] ?? 0,
                'produits_stock_critique' => $stock['nb_alertes'] ?? 0,
                'top_produits'            => $topProduits,
                'dernieres_factures'      => $dernieresFactures,
                'chart_ventes'            => ['labels' => $graphique['labels'] ?? [], 'data' => $graphique['ventes'] ?? []],

                'activite'              => $activite,
                'fiscalite'             => $fiscalite,
                'tresorerie'            => $tresorerie,
                'creances_clients'      => $creances,
                'dettes_fournisseurs'   => $dettes,
                'stock'                 => $stock,
                'ca_par_point_de_vente' => $caParSite,
                'top_vendeurs'          => $topVendeurs,
                'chart_achats'          => ['labels' => $graphique['labels'] ?? [], 'data' => $graphique['achats'] ?? []],

                // Repris ici : le Hub lit `data` et ne voyait pas ceux de la racine.
                'avertissements'  => $this->avertissements,
                'qualite_donnees' => $this->qualite,
            ],
            'avertissements' => $this->avertissements,
        ]);
    }

    public function getCompanies(Request $request)
    {
        $entreprises = Entreprise::select('id', 'nom')
            ->orderBy('nom')
            ->get()
            ->map(function ($e) {
                return [
                    'id' => $e->id,
                    'name' => $e->nom, // on renomme "nom" -> "name" pour matcher le format attendu par le Hub
                ];
            });

        return response()->json([
            'status' => 'success',
            'data' => $entreprises,
        ]);
    }

    /**
     * Calcule un bloc d'indicateurs sans faire échouer les autres.
     */
    private function bloc(string $nom, callable $calcul, $defaut = null)
    {
        try {
            return $calcul();
        } catch (\Throwable $e) {
            Log::warning("[Hub] indicateur SellFlow « {$nom} » indisponible : " . $e->getMessage());
            $this->avertissements[] = "{$nom} : " . Str::limit($e->getMessage(), 160);

            return $defaut;
        }
    }

    /**
     * Signale une saisie incomplète qui rend un indicateur trompeur, sans
     * qu'aucun calcul ne soit faux.
     */
    private function signaler(string $code, string $bloc, string $message): void
    {
        $this->qualite[] = ['code' => $code, 'bloc' => $bloc, 'message' => $message];
        $this->avertissements[] = "{$bloc} : {$message}";
    }

    private static function francs(float $montant): string
    {
        return number_format($montant, 0, ',', ' ') . ' F';
    }

    /** Les points de vente de l'entreprise demandée ; tous, sans entreprise précisée. */
    private function pointsDeVente(Request $request): Collection
    {
        $companyId = $request->query('company_id') ?? $request->header('X-Company-Id');

        return PointDeVente::query()
            ->when($companyId, fn ($q) => $q->where('entreprise_id', $companyId))
            ->pluck('id');
    }

    /**
     * [début, fin, libellé] de la période demandée : l'exercice (une année
     * civile) entier, ou l'un de ses mois.
     *
     * Le Hub envoie `month=3` avec un exercice et `month=2026-03` sans
     * exercice, comme à RHFlow : les deux formes sont acceptées.
     */
    private function periode(Request $request): array
    {
        $annee = (int) ($request->query('exercice_id') ?: date('Y'));
        $mois  = (string) $request->query('month', '');

        if (str_contains($mois, '-')) {
            [$annee, $mois] = array_map('intval', explode('-', $mois, 2));
        }
        $mois = (int) $mois;

        if ($mois >= 1 && $mois <= 12) {
            $debut = Carbon::create($annee, $mois, 1)->startOfMonth();

            return [$debut, $debut->copy()->endOfMonth(), Str::ucfirst($debut->translatedFormat('F Y'))];
        }

        $debut = Carbon::create($annee, 1, 1)->startOfYear();

        return [$debut, $debut->copy()->endOfYear(), "Exercice {$annee}"];
    }

    /**
     * Somme d'une colonne, avoirs déduits — la règle de `AdminControleur`.
     */
    private static function netDesAvoirs($requete, string|Expression $colonne): float
    {
        return (float) (clone $requete)->where('type_facture', '!=', 'avoir')->sum($colonne)
             - (float) (clone $requete)->where('type_facture', 'avoir')->sum($colonne);
    }

    /**
     * Le hors-taxes d'une pièce après sa remise globale.
     *
     * `montant_ht` est porté avant la remise globale, `remise` en garde le
     * montant en francs, et `montant_ttc` part du hors-taxes net
     * (VenteControleur, AchatControleur, VenteApiControleur ; même lecture dans
     * ComptabiliteService). Une base sans la colonne `remise` n'a pas de remise.
     */
    private static function horsTaxesNet(string $table): string|Expression
    {
        static $avecRemise = [];
        $avecRemise[$table] ??= Schema::hasColumn($table, 'remise');

        return $avecRemise[$table] ? DB::raw('(montant_ht - COALESCE(remise, 0))') : 'montant_ht';
    }

    /**
     * Les mouvements de caisse et de banque.
     *
     * Selflow ne connaît pas de solde d'ouverture de caisse ni de banque
     * (`SoldeInitial` ne porte que des clients et des fournisseurs) : le solde
     * est celui du journal, entrées moins sorties depuis la première
     * opération, comme à la page « Journal de trésorerie »
     * (`TresorerieControleur::journal`). Ce n'est l'argent disponible que si
     * tout ce qui sort est saisi.
     */
    private function tresorerie(Collection $pdvIds, array $bornes): array
    {
        $journal = fn () => TresorerieJournal::whereIn('point_de_vente_id', $pdvIds);

        $periode = $journal()->whereBetween('date_operation', $bornes);
        $encaissements = (float) (clone $periode)->sum('montant_entree');
        $decaissements = (float) (clone $periode)->sum('montant_sortie');

        $jusquAuTerme = $journal()->where('date_operation', '<=', $bornes[1]);
        $encaissementsCumules = (float) (clone $jusquAuTerme)->sum('montant_entree');
        $decaissementsCumules = (float) (clone $jusquAuTerme)->sum('montant_sortie');
        $solde = $encaissementsCumules - $decaissementsCumules;
        $premiere = $journal()->min('date_operation');

        if ($encaissementsCumules > 0 && $decaissementsCumules <= 0) {
            $this->signaler('tresorerie_sans_decaissement', 'tresorerie',
                'Aucune sortie de caisse ni de banque n\'est enregistrée dans Selflow : le solde du journal ('
                . self::francs($solde) . ') additionne les encaissements, ce n\'est pas l\'argent disponible.');
        }

        return [
            'encaissements' => $encaissements,
            'decaissements' => $decaissements,
            'flux_net'      => $encaissements - $decaissements,
            // Gardé pour les Hub qui le lisent ; même valeur que `solde_journal`.
            'solde_a_date'  => $solde,
            'solde_journal' => $solde,
            'encaissements_cumules'  => $encaissementsCumules,
            'decaissements_cumules'  => $decaissementsCumules,
            'premiere_operation'     => $premiere ? Carbon::parse($premiere)->toDateString() : null,
            'sans_solde_d_ouverture' => true,
        ];
    }

    /**
     * Les factures d'achat qui restent à payer, comme à la page « Créances &
     * Règlements », et ce que Selflow sait des règlements fournisseurs.
     */
    private function dettesFournisseurs($companyId, Collection $pdvIds): array
    {
        $resultat = $this->restesARegler(
            Achat::with('fournisseur')
                ->whereIn('point_de_vente_id', $pdvIds)
                ->where('etape', 'Facture')
                ->whereIn('statut', self::STATUTS_A_REGLER)
                ->get(),
            'montant_sortie',
            fn (Achat $a) => (float) $a->montant_ttc,
            fn (Achat $a) => $a->fournisseur?->nom ?? 'Inconnu',
            $companyId ? $this->soldesDeDepart((int) $companyId, 'fournisseur') : collect()
        );

        // Un règlement se rattache à sa facture par son numéro
        // (`reference_document`), à l'achat comptant comme au règlement différé.
        $numeros = Achat::whereIn('point_de_vente_id', $pdvIds)->where('etape', 'Facture')->select('numero_facture');
        $nbReglements = TresorerieJournal::whereIn('reference_document', $numeros)->where('montant_sortie', '>', 0)->count();
        $avecAchats = Achat::whereIn('point_de_vente_id', $pdvIds)->where('etape', 'Facture')->exists();

        $resultat['nb_reglements_enregistres']  = $nbReglements;
        $resultat['aucun_reglement_enregistre'] = $avecAchats && $nbReglements === 0;

        if ($resultat['aucun_reglement_enregistre'] && $resultat['total'] > 0) {
            $this->signaler('dettes_sans_reglement', 'dettes_fournisseurs',
                "Aucun règlement fournisseur n'est enregistré dans Selflow : les {$resultat['nb_pieces']} facture(s) d'achat restent dues en totalité ("
                . self::francs($resultat['total']) . '). Si elles ont été payées, les règlements n\'ont pas été saisis.');
        }

        return $resultat;
    }

    /**
     * Ce qui reste à régler sur des pièces, d'après la trésorerie, soldes de
     * départ compris : total, nombre de pièces et les cinq plus gros tiers.
     */
    private function restesARegler(Collection $pieces, string $colonneReglement, callable $du, callable $tiers, Collection $soldesDeDepart): array
    {
        $regles = TresorerieJournal::whereIn('reference_document', $pieces->pluck('numero_facture')->filter())
            ->groupBy('reference_document')
            ->select('reference_document', DB::raw("SUM({$colonneReglement}) as total"))
            ->pluck('total', 'reference_document');

        $parTiers = [];
        $nb = 0;
        foreach ($pieces as $piece) {
            $reste = round($du($piece) - (float) ($regles[$piece->numero_facture] ?? 0), 2);
            // Moins d'un demi-franc : un arrondi, pas une dette.
            if ($reste <= 0.5) {
                continue;
            }
            $nb++;
            $parTiers[$tiers($piece)] = ($parTiers[$tiers($piece)] ?? 0) + $reste;
        }

        foreach ($soldesDeDepart as $nom => $reste) {
            $nb++;
            $parTiers[$nom] = ($parTiers[$nom] ?? 0) + $reste;
        }

        arsort($parTiers);

        return [
            'total'      => round(array_sum($parTiers), 2),
            'nb_pieces'  => $nb,
            'principaux' => collect($parTiers)->take(5)
                ->map(fn ($montant, $nom) => ['nom' => $nom, 'montant' => round($montant, 2)])
                ->values(),
        ];
    }

    /**
     * Les soldes de départ encore dus, par tiers (`$type` : 'client' ou
     * 'fournisseur', les valeurs de `SoldeInitial::CLIENT` et `::FOURNISSEUR`).
     *
     * Le modèle et sa table sont récents (19/10/2026) : un serveur qui ne les a
     * pas encore n'a simplement pas de solde de départ. Les constantes ne sont
     * pas lues ici pour la même raison — sans la classe, les lire échouerait.
     */
    private function soldesDeDepart(int $entrepriseId, string $type): Collection
    {
        if (!class_exists(SoldeInitial::class) || !Schema::hasTable('soldes_initiaux')) {
            return collect();
        }

        return SoldeInitial::with(['client', 'fournisseur'])
            ->where('entreprise_id', $entrepriseId)
            ->where('type', $type)
            ->get()
            ->map(fn (SoldeInitial $s) => ['nom' => $s->nomDuTiers(), 'reste' => $s->reste()])
            ->filter(fn ($s) => $s['reste'] > 0.5)
            ->groupBy('nom')
            ->map(fn ($lot) => $lot->sum('reste'));
    }

    /**
     * Les articles sous leur seuil, comptés sur la requête entière — le
     * compteur ne plafonne pas à la longueur de la liste (lot 35.2) —, et la
     * valeur du stock au coût moyen.
     *
     * Un article est en alerte dès qu'un de ses sites est sous son seuil — la
     * règle du tableau de bord général. La liste ne montre que ces sites-là :
     * elle additionnait toutes les fiches de l'article, si bien qu'un site vide
     * et un site bien pourvu s'affichaient « 14 pour un minimum de 10 », un
     * article critique au-dessus de son seuil.
     */
    private function stock($companyId, Collection $pdvIds): array
    {
        // `stocks.reference` (20/10/2026) : un article non référencé sur un
        // site n'y est pas en rupture.
        $parReference = Schema::hasColumn('stocks', 'reference');

        $fichesSuivies = function ($q) use ($pdvIds, $parReference) {
            $q->whereIn('stocks.point_de_vente_id', $pdvIds);
            if ($parReference) {
                $q->where('stocks.reference', true);
            }
        };
        $articles = fn () => Produit::query()
            ->when($companyId, fn ($q) => $q->where('entreprise_id', $companyId))
            ->stockables()
            ->selectionnables();

        $alertes = $articles()->whereHas('stocks', function ($q) use ($fichesSuivies) {
            $fichesSuivies($q);
            $q->whereRaw('quantite_disponible <= stock_minimum');
        });

        $nbAlertes  = (clone $alertes)->count();
        $nbRuptures = $articles()->whereHas('stocks', function ($q) use ($fichesSuivies) {
            $fichesSuivies($q);
            $q->where('quantite_disponible', '<=', 0);
        })->count();

        $liste = $alertes
            ->with(['stocks' => function ($q) use ($fichesSuivies) {
                $fichesSuivies($q);
                $q->with('pointDeVente:id,nom');
            }])
            ->orderBy('nom')
            ->limit(8)
            ->get()
            ->map(function (Produit $p) {
                $enAlerte = $p->stocks->filter(fn ($s) => (float) $s->quantite_disponible <= (float) $s->stock_minimum);

                return [
                    'nom'             => $p->nom,
                    'quantite'        => (float) $enAlerte->sum('quantite_disponible'),
                    'minimum'         => (float) $enAlerte->sum('stock_minimum'),
                    'quantite_totale' => (float) $p->stocks->sum('quantite_disponible'),
                    'sites'           => $enAlerte->map(fn ($s) => [
                        'point_de_vente' => $s->pointDeVente?->nom,
                        'quantite'       => (float) $s->quantite_disponible,
                        'minimum'        => (float) $s->stock_minimum,
                    ])->values(),
                ];
            });

        // Des seuils jamais réglés font des alertes qui ne trient rien : un
        // seuil unique pour tout le catalogue, ou celui posé à la création.
        $nbSuivis = $articles()->whereHas('stocks', $fichesSuivies)->count();
        $seuils = Stock::query()
            ->whereIn('point_de_vente_id', $pdvIds)
            ->when($parReference, fn ($q) => $q->where('stocks.reference', true))
            ->whereHas('produit', fn ($q) => $q
                ->when($companyId, fn ($p) => $p->where('entreprise_id', $companyId))
                ->stockables()
                ->selectionnables())
            ->distinct()
            ->pluck('stock_minimum')
            ->map(fn ($m) => (float) $m)
            ->unique()
            ->values();
        $seuilUnique = $seuils->count() === 1 ? $seuils->first() : null;
        $nbSeuilParDefaut = $articles()
            ->whereHas('stocks', function ($q) use ($fichesSuivies) {
                $fichesSuivies($q);
                $q->where('stock_minimum', self::SEUIL_PAR_DEFAUT);
            })
            ->whereDoesntHave('stocks', function ($q) use ($fichesSuivies) {
                $fichesSuivies($q);
                $q->where('stock_minimum', '!=', self::SEUIL_PAR_DEFAUT);
            })
            ->count();

        if ($nbSuivis > 1 && $seuilUnique !== null) {
            $this->signaler('seuils_stock_uniformes', 'stock',
                "Les {$nbSuivis} articles suivis ont tous le même seuil d'alerte (" . (0 + $seuilUnique) . ')'
                . ((int) $seuilUnique === self::SEUIL_PAR_DEFAUT ? ', celui que Selflow pose par défaut' : '')
                . " : les seuils ne sont pas réglés article par article, et les {$nbAlertes} alerte(s) ne distinguent pas l'urgent du courant.");
        }

        $valeur = Schema::hasColumn('stocks', 'cump')
            ? (float) Stock::whereIn('point_de_vente_id', $pdvIds)
                ->whereHas('produit', fn ($q) => $q->stockables())
                ->sum(DB::raw('quantite_disponible * COALESCE(cump, 0)'))
            : null;

        return [
            'nb_alertes'                   => $nbAlertes,
            'alertes'                      => $liste,
            'valeur'                       => $valeur,
            'nb_ruptures'                  => $nbRuptures,
            'nb_produits_suivis'           => $nbSuivis,
            'seuil_unique'                 => $seuilUnique,
            'seuil_par_defaut'             => self::SEUIL_PAR_DEFAUT,
            'nb_produits_seuil_par_defaut' => $nbSeuilParDefaut,
        ];
    }

    /**
     * Ventes et achats de chaque mois de l'exercice, avoirs déduits.
     */
    private function parMois(int $annee, Collection $pdvIds): array
    {
        $bornes = ["{$annee}-01-01", "{$annee}-12-31 23:59:59"];
        // `SUBSTR` existe sous MySQL comme sous SQLite, où tournent les épreuves.
        $totaux = fn ($requete, string $colonneDate) => $requete
            ->whereBetween($colonneDate, $bornes)
            ->selectRaw("SUBSTR({$colonneDate}, 1, 7) as mois")
            ->selectRaw("SUM(CASE WHEN type_facture = 'avoir' THEN -montant_ttc ELSE montant_ttc END) as total")
            ->groupBy('mois')
            ->toBase()
            ->pluck('total', 'mois');

        $ventes = $totaux(Vente::sansDoublonRecu()->whereIn('point_de_vente_id', $pdvIds)->where('etape', 'Facture'), 'date_vente');
        $achats = $totaux(Achat::whereIn('point_de_vente_id', $pdvIds)->where('etape', 'Facture'), 'date_achat');

        $resultat = ['labels' => [], 'ventes' => [], 'achats' => []];
        for ($m = 1; $m <= 12; $m++) {
            $cle = sprintf('%d-%02d', $annee, $m);
            $resultat['labels'][] = Carbon::create($annee, $m, 1)->translatedFormat('M');
            $resultat['ventes'][] = (float) ($ventes[$cle] ?? 0);
            $resultat['achats'][] = (float) ($achats[$cle] ?? 0);
        }

        return $resultat;
    }
}
