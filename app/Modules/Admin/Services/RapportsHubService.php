<?php

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Modeles\Achat;
use App\Modules\Admin\Modeles\EcritureComptable;
use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Admin\Modeles\Produit;
use App\Modules\Admin\Modeles\Vente;
use App\Modules\Admin\Scopes\PeriodeScope;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Les rapports que le FlowHub affiche au dirigeant : « Analyse d'activité » et
 * « Résultat par site », au format commun des rapports du Hub
 * (Hub-a-envoyer/2026-11-23-rapports/CONTRAT-RAPPORTS.md).
 *
 * **Mêmes règles que les indicateurs du Hub** (`Api\DashboardApiController`) :
 * factures seulement (ni devis ni bon de commande), un reçu remplacé par sa
 * facture ne compte qu'une fois, les avoirs se retranchent, et le hors-taxes se
 * prend **après** la remise globale. L'écran « Analyse d'activité » de Selflow
 * (`RapportControleur::analyseActivite`) n'est pas repris : il compte les reçus
 * deux fois, additionne les avoirs et calcule la marge sur des achats TTC.
 *
 * Tout se calcule à partir de l'entreprise passée explicitement : pas de
 * session, pas d'utilisateur connecté. Le filtre de période de session
 * (`PeriodeScope`) est retiré à chaque requête, pour qu'il ne puisse rien
 * restreindre en douce.
 */
class RapportsHubService
{
    public const VERSION = '2026-12-15';

    /** Natures du résultat par site, de la plus précise à la plus large. */
    private const NATURES = [
        // Produits
        'ventes'              => ['Ventes de marchandises et de produits (70)', 'produit', ['70']],
        'autres_produits'     => ["Autres produits d'exploitation (71 à 75)", 'produit', ['71', '72', '73', '74', '75', '76']],
        'produits_financiers' => ['Revenus financiers (77)', 'produit', ['77']],
        'reprises'            => ['Transferts de charges et reprises (78, 79)', 'produit', ['78', '79']],
        // Charges
        'variation_stock'     => ['Variation de stocks (603)', 'charge', ['603']],
        'achats'              => ['Achats (60, hors 603)', 'charge', ['60']],
        'services'            => ['Transports et services extérieurs (61 à 63)', 'charge', ['61', '62', '63']],
        'impots'              => ['Impôts et taxes (64)', 'charge', ['64']],
        'autres_charges'      => ['Autres charges (65)', 'charge', ['65']],
        'personnel'           => ['Charges de personnel (66)', 'charge', ['66']],
        'frais_financiers'    => ['Frais financiers (67)', 'charge', ['67']],
        'dotations'           => ['Dotations aux amortissements et provisions (68, 69)', 'charge', ['68', '69']],
        // Hors activités ordinaires et impôt
        'produits_hao'        => ['Produits hors activités ordinaires (82, 84, 86, 88)', 'produit_hao', ['82', '84', '86', '88']],
        'charges_hao'         => ['Charges hors activités ordinaires (81, 83, 85)', 'charge_hao', ['81', '83', '85']],
        'impot_resultat'      => ['Participation et impôt sur le résultat (87, 89)', 'charge_hao', ['87', '89']],
    ];

    /** @var string[] */
    private array $avertissements = [];

    private ?Collection $sites = null;

    public function __construct(
        private Entreprise $entreprise,
        private Carbon $debut,
        private Carbon $fin,
        private string $libellePeriode,
    ) {
    }

    // ─── Analyse d'activité ──────────────────────────────────────────────

    public function analyseActivite(?int $siteId = null): array
    {
        $this->avertissements = [];
        $site = $siteId ? $this->sites()->firstWhere('id', $siteId) : null;
        $pdvIds = $site ? collect([$site->id]) : $this->sites()->pluck('id');
        $bornes = $this->bornes();

        // Les factures annulées (statut « Annulée ») sont écartées partout.
        $ventes = fn () => $this->factures('vente', $pdvIds, $bornes);
        $achats = fn () => $this->factures('achat', $pdvIds, $bornes);

        // Les classements passent par une sous-requête d'identifiants : une
        // liste en paramètres dépasse vite la limite de MySQL sur une année.
        $pieces = fn () => $ventes()->select('id');

        $signeV = self::signe('ventes');
        $htVente = self::horsTaxesNet('ventes');
        $htAchat = self::horsTaxesNet('achats');

        $totauxVentes = $this->bloc('ventes', fn () => DB::table('ventes')
            ->whereIn('ventes.id', $pieces())
            ->selectRaw("SUM({$signeV} * {$htVente}) as ht")
            ->selectRaw("SUM({$signeV} * ventes.montant_ttc) as ttc")
            ->selectRaw("SUM(CASE WHEN ventes.type_facture = 'avoir' THEN 0 ELSE 1 END) as nb")
            ->selectRaw("COUNT(DISTINCT CASE WHEN ventes.type_facture = 'avoir' THEN NULL ELSE ventes.client_id END) as clients")
            ->first());
        $caHt = (float) ($totauxVentes->ht ?? 0);
        $caTtc = (float) ($totauxVentes->ttc ?? 0);
        $nbFactures = (int) ($totauxVentes->nb ?? 0);

        $achatsHt = (float) $this->bloc('achats', fn () => $achats()->toBase()
            ->sum(DB::raw(self::signe('achats') . " * {$htAchat}")), 0);
        $nbAchats = (int) $this->bloc('achats_nb', fn () => $achats()
            ->where(fn ($q) => $q->whereNull('achats.type_facture')->orWhere('achats.type_facture', '!=', 'avoir'))
            ->count(), 0);
        $marge = $caHt - $achatsHt;

        $cout = $this->bloc('cout_des_ventes', fn () => $this->coutDesVentes($pdvIds, $bornes));
        $caStockable = $cout ? (float) $this->bloc('ventes_stockees', fn () => $this->lignes($pieces)
            ->join('produits as ps', 'ps.id', '=', 'vd.produit_id')
            ->whereIn('ps.type', Produit::TYPES_STOCKABLES)
            ->sum(DB::raw(self::htLigne())), 0) : 0.0;

        $indicateurs = [
            self::indicateur('Chiffre d\'affaires HT', $caHt, 'montant', 'Avoirs déduits, après remise globale'),
            self::indicateur('Achats HT', $achatsHt, 'montant'),
            self::indicateur('Factures d\'achat', $nbAchats, 'nombre', 'Détail dans le rapport « Factures d\'achat »'),
            self::indicateur('Marge brute', $marge, 'montant', 'Ventes HT − achats HT, hors variation de stock'),
            self::indicateur('Taux de marge', $caHt > 0 ? $marge / $caHt * 100 : null, 'pourcentage'),
        ];
        if ($cout) {
            $margeCout = $caStockable - $cout['total'];
            $indicateurs[] = self::indicateur('Marge sur coût des ventes', $margeCout, 'montant',
                'Articles suivis en stock : ' . self::francs($caStockable) . ' de ventes HT − ' . self::francs($cout['total']) . ' de coût de sortie');
        }
        array_push($indicateurs,
            self::indicateur('Factures de vente', $nbFactures, 'nombre', 'Détail dans le rapport « Factures de vente »'),
            self::indicateur('Panier moyen TTC', $nbFactures > 0 ? $caTtc / $nbFactures : null, 'montant'),
            self::indicateur('Clients actifs', (int) ($totauxVentes->clients ?? 0), 'nombre'),
        );

        $tableaux = [];

        if (!$site && $this->sites()->count() > 1) {
            $tableaux[] = $this->bloc('par_site', fn () => $this->activiteParSite($pieces, $achats, $caHt));
        }
        $tableaux[] = $this->bloc('par_categorie', fn () => $this->parCategorie($pieces, $caHt));
        $tableaux[] = $this->bloc('articles', fn () => $this->topArticles($pieces, $caHt, $cout));
        $tableaux[] = $this->bloc('vendeurs', fn () => $this->parVendeur($pieces, $caHt));
        $tableaux[] = $this->bloc('clients', fn () => $this->topClients($pieces, $caHt));
        $tableaux[] = $this->bloc('modes_paiement', fn () => $this->modesDePaiement($pieces, $caTtc));

        $graphique = $this->bloc('graphique', fn () => $this->parMois($pdvIds));

        if ($cout) {
            $this->avertissements[] = 'Deux marges : la marge brute compare les ventes HT aux achats HT de la période ; '
                . 'la marge sur coût des ventes compare les ventes des articles suivis en stock à leur coût de sortie (coût moyen).';
            if ($cout['sans_cout'] > 0) {
                $this->avertissements[] = "{$cout['sans_cout']} sortie(s) de stock n'ont pas de coût enregistré : elles comptent pour zéro dans le coût des ventes.";
            }
        }

        return $this->enveloppe(
            'analyse-activite',
            'Analyse d\'activité',
            $this->libellePeriode . ($site ? ' · ' . $site->nom : ' · tous les sites'),
            $indicateurs,
            array_values(array_filter($tableaux)),
            $graphique ? [$graphique] : [],
        );
    }

    private function activiteParSite(\Closure $pieces, \Closure $achats, float $caHt): array
    {
        $signeV = self::signe('ventes');
        $htVente = self::horsTaxesNet('ventes');
        $signeA = self::signe('achats');
        $htAchat = self::horsTaxesNet('achats');

        $ventes = DB::table('ventes')
            ->whereIn('ventes.id', $pieces())
            ->groupBy('ventes.point_de_vente_id')
            ->select('ventes.point_de_vente_id')
            ->selectRaw("SUM({$signeV} * {$htVente}) as ht")
            ->selectRaw("SUM(CASE WHEN ventes.type_facture = 'avoir' THEN 0 ELSE 1 END) as nb")
            ->get()->keyBy('point_de_vente_id');
        $achatsParSite = $achats()->toBase()
            ->groupBy('point_de_vente_id')
            ->select('point_de_vente_id')
            ->selectRaw("SUM({$signeA} * {$htAchat}) as ht")
            ->get()->keyBy('point_de_vente_id');

        $lignes = $this->sites()->map(function ($site) use ($ventes, $achatsParSite, $caHt) {
            $ca = (float) ($ventes[$site->id]->ht ?? 0);
            $ach = (float) ($achatsParSite[$site->id]->ht ?? 0);

            return ['ca' => $ca, 'valeurs' => [
                'site'       => $site->nom,
                'factures'   => (int) ($ventes[$site->id]->nb ?? 0),
                'ca_ht'      => self::f($ca),
                'achats_ht'  => self::f($ach),
                'marge'      => self::f($ca - $ach),
                'taux_marge' => $ca > 0 ? self::p(($ca - $ach) / $ca * 100) : null,
                'part_ca'    => $caHt > 0 ? self::p($ca / $caHt * 100) : null,
            ]];
        })->sortByDesc('ca')->values();

        $totalAchats = $lignes->sum(fn ($l) => $l['valeurs']['achats_ht']);

        return self::tableau('Activité par site', [
            self::col('site', 'Site'),
            self::col('factures', 'Factures', 'nombre'),
            self::col('ca_ht', 'CA HT', 'montant'),
            self::col('achats_ht', 'Achats HT', 'montant'),
            self::col('marge', 'Marge brute', 'montant'),
            self::col('taux_marge', 'Taux de marge', 'pourcentage'),
            self::col('part_ca', 'Part du CA', 'pourcentage'),
        ], array_merge(
            $lignes->map(fn ($l) => self::ligne($l['valeurs']))->all(),
            [self::ligne([
                'site'       => 'Total',
                'factures'   => $lignes->sum(fn ($l) => $l['valeurs']['factures']),
                'ca_ht'      => self::f($caHt),
                'achats_ht'  => $totalAchats,
                'marge'      => self::f($caHt) - $totalAchats,
                'taux_marge' => $caHt > 0 ? self::p(($caHt - $totalAchats) / $caHt * 100) : null,
                'part_ca'    => $caHt > 0 ? 100.0 : null,
            ], 'total')]
        ));
    }

    private function parCategorie(\Closure $pieces, float $caHt): array
    {
        $signe = self::signe('v');
        $lignes = $this->lignes($pieces)
            ->leftJoin('produits as p', 'p.id', '=', 'vd.produit_id')
            ->leftJoin('categories as c', 'c.id', '=', 'p.categorie_id')
            ->groupBy('c.id', 'c.nom')
            ->select('c.nom')
            ->selectRaw("SUM({$signe} * vd.quantite) as quantite")
            ->selectRaw('SUM(' . self::htLigne() . ') as ca')
            ->get()
            ->sortByDesc(fn ($l) => (float) $l->ca)
            ->values();

        $rangs = $lignes->map(fn ($l) => self::ligne([
            'categorie' => $l->nom ?? 'Sans catégorie (dont lignes libres)',
            'quantite'  => round((float) $l->quantite, 3),
            'ca_ht'     => self::f((float) $l->ca),
            'part'      => $caHt > 0 ? self::p((float) $l->ca / $caHt * 100) : null,
        ]))->all();

        // Une pièce sans détail (ou un détail qui ne retombe pas sur l'en-tête)
        // laisserait la somme des catégories en deçà du chiffre d'affaires sans
        // rien dire : l'écart est montré.
        $ecart = $caHt - (float) $lignes->sum('ca');
        if (abs($ecart) >= 1) {
            $rangs[] = self::ligne([
                'categorie' => 'Non détaillé (pièces sans lignes d\'articles)',
                'quantite'  => null,
                'ca_ht'     => self::f($ecart),
                'part'      => $caHt > 0 ? self::p($ecart / $caHt * 100) : null,
            ]);
        }
        $rangs[] = self::ligne(['categorie' => 'Total', 'quantite' => null, 'ca_ht' => self::f($caHt), 'part' => $caHt > 0 ? 100.0 : null], 'total');

        return self::tableau('Ventes par catégorie', [
            self::col('categorie', 'Catégorie'),
            self::col('quantite', 'Quantité', 'nombre'),
            self::col('ca_ht', 'CA HT', 'montant'),
            self::col('part', 'Part du CA', 'pourcentage'),
        ], $rangs);
    }

    private function topArticles(\Closure $pieces, float $caHt, ?array $cout): array
    {
        $signe = self::signe('v');
        $articles = $this->lignes($pieces)
            ->leftJoin('produits as p', 'p.id', '=', 'vd.produit_id')
            ->groupBy('vd.produit_id', 'p.nom', 'p.type', 'vd.libelle_virtuel')
            ->select('vd.produit_id', 'p.nom', 'p.type', 'vd.libelle_virtuel')
            ->selectRaw("SUM({$signe} * vd.quantite) as quantite")
            ->selectRaw('SUM(' . self::htLigne() . ') as ca')
            ->orderByDesc('ca')
            ->limit(15)
            ->get();

        $colonnes = [
            self::col('article', 'Article'),
            self::col('quantite', 'Quantité', 'nombre'),
            self::col('ca_ht', 'CA HT', 'montant'),
            self::col('part', 'Part du CA', 'pourcentage'),
        ];
        if ($cout) {
            array_push($colonnes,
                self::col('cout', 'Coût des ventes', 'montant'),
                self::col('marge', 'Marge', 'montant'),
                self::col('taux_marge', 'Taux de marge', 'pourcentage'),
            );
        }

        $lignes = $articles->map(function ($a) use ($caHt, $cout) {
            $ca = (float) $a->ca;
            $valeurs = [
                'article'  => $a->nom ?? $a->libelle_virtuel ?? 'Article',
                'quantite' => round((float) $a->quantite, 3),
                'ca_ht'    => self::f($ca),
                'part'     => $caHt > 0 ? self::p($ca / $caHt * 100) : null,
            ];
            if ($cout) {
                // Un service ou une ligne libre n'a pas de coût de sortie : la
                // marge y resterait égale au chiffre d'affaires, ce qui tromperait.
                $suivi = $a->produit_id && in_array($a->type, Produit::TYPES_STOCKABLES, true);
                $c = $suivi ? (float) ($cout['par_produit'][$a->produit_id] ?? 0) : null;
                $valeurs['cout'] = $c === null ? null : self::f($c);
                $valeurs['marge'] = $c === null ? null : self::f($ca - $c);
                $valeurs['taux_marge'] = $c === null || $ca == 0.0 ? null : self::p(($ca - $c) / $ca * 100);
            }

            return self::ligne($valeurs);
        })->all();

        return self::tableau('Articles les plus vendus', $colonnes, $lignes);
    }

    private function parVendeur(\Closure $pieces, float $caHt): array
    {
        $signe = self::signe('ventes');
        $ht = self::horsTaxesNet('ventes');
        $vendeurs = DB::table('ventes')
            // Une pièce sans vendeur (compte supprimé, import) reste comptée.
            ->leftJoin('utilisateurs', 'utilisateurs.id', '=', 'ventes.utilisateur_id')
            ->whereIn('ventes.id', $pieces())
            ->groupBy('ventes.utilisateur_id', 'utilisateurs.prenom', 'utilisateurs.nom')
            ->select('utilisateurs.prenom', 'utilisateurs.nom')
            ->selectRaw("SUM({$signe} * {$ht}) as ca")
            ->selectRaw("SUM(CASE WHEN ventes.type_facture = 'avoir' THEN 0 ELSE 1 END) as nb")
            ->orderByDesc('ca')
            ->get();

        return self::tableau('Ventes par vendeur', [
            self::col('vendeur', 'Vendeur'),
            self::col('factures', 'Factures', 'nombre'),
            self::col('ca_ht', 'CA HT', 'montant'),
            self::col('panier_moyen', 'Panier moyen HT', 'montant'),
            self::col('part', 'Part du CA', 'pourcentage'),
        ], $vendeurs->map(fn ($v) => self::ligne([
            // Le nom se compose en PHP : `CONCAT()` manque aux anciens SQLite.
            'vendeur'      => trim(($v->prenom ?? '') . ' ' . ($v->nom ?? '')) ?: 'Non attribué',
            'factures'     => (int) $v->nb,
            'ca_ht'        => self::f((float) $v->ca),
            'panier_moyen' => (int) $v->nb > 0 ? self::f((float) $v->ca / (int) $v->nb) : null,
            'part'         => $caHt > 0 ? self::p((float) $v->ca / $caHt * 100) : null,
        ]))->all());
    }

    private function topClients(\Closure $pieces, float $caHt): array
    {
        $signe = self::signe('ventes');
        $ht = self::horsTaxesNet('ventes');
        $clients = DB::table('ventes')
            ->leftJoin('clients', 'clients.id', '=', 'ventes.client_id')
            ->whereIn('ventes.id', $pieces())
            ->groupBy('ventes.client_id', 'clients.nom')
            ->select('clients.nom')
            ->selectRaw("SUM({$signe} * {$ht}) as ca")
            ->selectRaw("SUM(CASE WHEN ventes.type_facture = 'avoir' THEN 0 ELSE 1 END) as nb")
            ->orderByDesc('ca')
            ->limit(10)
            ->get();

        return self::tableau('Meilleurs clients', [
            self::col('client', 'Client facturé'),
            self::col('factures', 'Factures', 'nombre'),
            self::col('ca_ht', 'CA HT', 'montant'),
            self::col('part', 'Part du CA', 'pourcentage'),
        ], $clients->map(fn ($c) => self::ligne([
            'client'   => $c->nom ?? 'Client de passage',
            'factures' => (int) $c->nb,
            'ca_ht'    => self::f((float) $c->ca),
            'part'     => $caHt > 0 ? self::p((float) $c->ca / $caHt * 100) : null,
        ]))->all());
    }

    private function modesDePaiement(\Closure $pieces, float $caTtc): array
    {
        $signe = self::signe('ventes');
        $modes = DB::table('ventes')
            ->whereIn('ventes.id', $pieces())
            ->groupBy('ventes.mode_paiement')
            ->select('ventes.mode_paiement')
            ->selectRaw("SUM({$signe} * ventes.montant_ttc) as ttc")
            ->selectRaw("SUM(CASE WHEN ventes.type_facture = 'avoir' THEN 0 ELSE 1 END) as nb")
            ->orderByDesc('ttc')
            ->get();

        return self::tableau('Modes de paiement indiqués sur les factures', [
            self::col('mode', 'Mode de paiement'),
            self::col('factures', 'Factures', 'nombre'),
            self::col('montant_ttc', 'Montant TTC', 'montant'),
            self::col('part', 'Part', 'pourcentage'),
        ], $modes->map(fn ($m) => self::ligne([
            'mode'        => $m->mode_paiement ?: 'Non précisé',
            'factures'    => (int) $m->nb,
            'montant_ttc' => self::f((float) $m->ttc),
            'part'        => $caTtc > 0 ? self::p((float) $m->ttc / $caTtc * 100) : null,
        ]))->all());
    }

    /**
     * Ventes et achats HT de chaque mois de l'année de la période, avoirs
     * déduits ; `null` pour les mois pas encore commencés.
     */
    private function parMois(Collection $pdvIds): array
    {
        $annee = (int) $this->debut->year;
        $bornes = ["{$annee}-01-01", "{$annee}-12-31 23:59:59"];
        // `SUBSTR` existe sous MySQL comme sous SQLite, où tournent les épreuves.
        $ventes = $this->factures('vente', $pdvIds, $bornes)
            ->selectRaw('SUBSTR(date_vente, 1, 7) as mois')
            ->selectRaw('SUM(' . self::signe('ventes') . ' * ' . self::horsTaxesNet('ventes') . ') as total')
            ->groupBy('mois')->toBase()->pluck('total', 'mois');
        $achats = $this->factures('achat', $pdvIds, $bornes)
            ->selectRaw('SUBSTR(date_achat, 1, 7) as mois')
            ->selectRaw('SUM(' . self::signe('achats') . ' * ' . self::horsTaxesNet('achats') . ') as total')
            ->groupBy('mois')->toBase()->pluck('total', 'mois');

        $moisCourant = now()->format('Y-m');
        $etiquettes = $serieVentes = $serieAchats = [];
        for ($m = 1; $m <= 12; $m++) {
            $cle = sprintf('%d-%02d', $annee, $m);
            $etiquettes[] = Carbon::create($annee, $m, 1)->locale('fr')->translatedFormat('M');
            $futur = $cle > $moisCourant;
            $serieVentes[] = $futur ? null : self::f((float) ($ventes[$cle] ?? 0));
            $serieAchats[] = $futur ? null : self::f((float) ($achats[$cle] ?? 0));
        }

        return [
            'titre'      => "Chiffre d'affaires et achats HT par mois ({$annee})",
            'type'       => 'bar',
            'etiquettes' => $etiquettes,
            'series'     => [
                ['nom' => 'CA HT', 'valeurs' => $serieVentes],
                ['nom' => 'Achats HT', 'valeurs' => $serieAchats],
            ],
        ];
    }

    /**
     * Le coût des ventes d'après les sorties de stock, au coût moyen inscrit
     * sur chaque mouvement.
     *
     * Sorties de livraison moins retours clients, sans les mouvements
     * contre-passés ni leurs contre-passations (les deux s'annulent). La date
     * est celle de la vente quand le mouvement en vient, sinon celle de
     * l'enregistrement — un mouvement de stock ne porte pas de date métier.
     *
     * `null` quand aucune sortie n'a eu lieu sur la période : il n'y a alors
     * pas de coût des ventes à montrer, et une marge « sur coût » égale au
     * chiffre d'affaires tromperait.
     *
     * @return array{total: float, par_produit: array<int, float>, sans_cout: int}|null
     */
    private function coutDesVentes(Collection $pdvIds, array $bornes): ?array
    {
        if (!Schema::hasTable('mouvements_stock') || !Schema::hasColumn('mouvements_stock', 'cout_unitaire')) {
            return null;
        }

        $mouvements = DB::table('mouvements_stock as m')
            ->leftJoin('ventes as v', function ($j) {
                $j->on('v.id', '=', 'm.piece_id')->where('m.piece_type', '=', Vente::class);
            })
            ->whereIn('m.point_de_vente_id', $pdvIds)
            ->where(function ($q) {
                $q->where(fn ($s) => $s->where('m.type_mouvement', 'Sortie')->where('m.sous_type', 'livraison'))
                  ->orWhere(fn ($e) => $e->where('m.type_mouvement', 'Entrée')->where('m.sous_type', 'retour_client'));
            })
            // Une sortie pour un devis ou un bon de commande n'est pas une vente.
            ->where(fn ($q) => $q->whereNull('v.id')->orWhere('v.etape', 'Facture'))
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))->from('mouvements_stock as cp')->whereColumn('cp.contrepasse_id', 'm.id');
            })
            ->whereRaw('COALESCE(v.date_vente, SUBSTR(m.created_at, 1, 10)) BETWEEN ? AND ?', [$bornes[0], substr($bornes[1], 0, 10)])
            ->groupBy('m.produit_id')
            ->select('m.produit_id')
            ->selectRaw("SUM(CASE WHEN m.type_mouvement = 'Sortie' THEN m.quantite * COALESCE(m.cout_unitaire, 0) ELSE -m.quantite * COALESCE(m.cout_unitaire, 0) END) as cout")
            ->selectRaw("SUM(CASE WHEN m.type_mouvement = 'Sortie' THEN 1 ELSE 0 END) as sorties")
            ->selectRaw("SUM(CASE WHEN m.type_mouvement = 'Sortie' AND m.cout_unitaire IS NULL THEN 1 ELSE 0 END) as sans_cout")
            ->get();

        if ((int) $mouvements->sum('sorties') === 0) {
            return null;
        }

        return [
            'total'       => (float) $mouvements->sum('cout'),
            'par_produit' => $mouvements->mapWithKeys(fn ($m) => [(int) $m->produit_id => (float) $m->cout])->all(),
            'sans_cout'   => (int) $mouvements->sum('sans_cout'),
        ];
    }

    /** Les lignes d'articles des pièces retenues, jointes à leur pièce (`v`). */
    private function lignes(\Closure $pieces)
    {
        return DB::table('vente_details as vd')
            ->join('ventes as v', 'v.id', '=', 'vd.vente_id')
            ->whereIn('v.id', $pieces());
    }

    /**
     * Le hors-taxes net d'une ligne, signé : la ligne porte son TTC et sa TVA
     * **avant** la remise globale de la pièce, qu'on lui applique au prorata.
     */
    private static function htLigne(): string
    {
        $remise = self::aLaColonne('ventes', 'remise') ? 'COALESCE(v.remise, 0)' : '0';

        // `* 1.0` : SQLite divise des entiers en entiers (63 000 / 70 000 = 0).
        return '(vd.montant_ttc - COALESCE(vd.montant_tva, 0))'
            . " * (CASE WHEN v.montant_ht > 0 THEN (v.montant_ht - {$remise}) * 1.0 / v.montant_ht ELSE 1 END)"
            . ' * ' . self::signe('v');
    }

    // ─── Factures de vente et factures d'achat ───────────────────────────

    /** Les factures dont SellFlow attend encore le règlement (les autres sont payées comptant). */
    private const STATUTS_A_REGLER = ['Crédit', 'Avance'];

    /** Une facture annulée (non normalisée, contre-passée) ne compte nulle part. */
    private const STATUTS_ANNULES = ['Annulée', 'Annulé'];

    /** Tranches d'ancienneté des restes à régler, en jours depuis la date de la facture. */
    private const TRANCHES = [[0, 30, '0 à 30 jours'], [31, 60, '31 à 60 jours'], [61, 90, '61 à 90 jours'], [91, null, 'Plus de 90 jours']];

    /** Ce qui change d'un sens à l'autre ; le calcul, lui, est le même. */
    private const SENS = [
        'vente' => [
            'cle' => 'factures-vente', 'titre' => 'Factures de vente',
            'table' => 'ventes', 'date' => 'date_vente', 'tiers' => 'client_id', 'table_tiers' => 'clients',
            'details' => 'vente_details', 'cle_detail' => 'vente_id', 'reglement' => 'montant_entree',
            'montant' => "Chiffre d'affaires HT", 'tva' => 'TVA collectée', 'actifs' => 'Clients facturés',
            'reste' => 'Reste à encaisser', 'taux' => "Taux d'encaissement", 'regle' => 'Encaissé',
            'tiers_col' => 'Client', 'tiers_defaut' => 'Client de passage', 'tiers_titre' => 'Principaux clients',
            'non_soldees' => 'Factures restant à encaisser', 'articles' => 'Articles les plus vendus',
            'serie' => 'CA HT',
        ],
        'achat' => [
            'cle' => 'factures-achat', 'titre' => "Factures d'achat",
            'table' => 'achats', 'date' => 'date_achat', 'tiers' => 'fournisseur_id', 'table_tiers' => 'fournisseurs',
            'details' => 'achat_details', 'cle_detail' => 'achat_id', 'reglement' => 'montant_sortie',
            'montant' => 'Achats HT', 'tva' => 'TVA déductible', 'actifs' => 'Fournisseurs facturés',
            'reste' => 'Reste à payer', 'taux' => 'Taux de paiement', 'regle' => 'Payé',
            'tiers_col' => 'Fournisseur', 'tiers_defaut' => 'Fournisseur non précisé', 'tiers_titre' => 'Principaux fournisseurs',
            'non_soldees' => 'Factures restant à payer', 'articles' => 'Articles les plus achetés',
            'serie' => 'Achats HT',
        ],
    ];

    public function facturesDeVente(?int $siteId = null): array
    {
        return $this->analyseFactures('vente', $siteId);
    }

    public function facturesDAchat(?int $siteId = null): array
    {
        return $this->analyseFactures('achat', $siteId);
    }

    /**
     * Les indicateurs d'un côté de la facturation, ventes ou achats, avec les
     * règles de l'Analyse d'activité (factures seulement, reçu remplacé compté
     * une fois, avoirs déduits, HT après remise globale) et sans les factures
     * annulées. Le reste à régler suit la règle des indicateurs du Hub : une
     * facture « Crédit » ou « Avance » doit son montant moins les règlements
     * inscrits en trésorerie sous son numéro ; une facture « Payé » ne doit rien.
     */
    private function analyseFactures(string $sens, ?int $siteId): array
    {
        $this->avertissements = [];
        $s = self::SENS[$sens];
        $t = $s['table'];
        $site = $siteId ? $this->sites()->firstWhere('id', $siteId) : null;
        $pdvIds = $site ? collect([$site->id]) : $this->sites()->pluck('id');
        $bornes = $this->bornes();
        $plusieursSites = !$site && $this->sites()->count() > 1;

        $pieces = fn () => $this->factures($sens, $pdvIds, $bornes)->select("{$t}.id");
        $signe = self::signe($t);
        $ht = self::horsTaxesNet($t);

        $totaux = $this->bloc('totaux', fn () => DB::table($t)
            ->whereIn("{$t}.id", $pieces())
            ->selectRaw("SUM({$signe} * {$ht}) as ht")
            ->selectRaw("SUM({$signe} * {$t}.montant_ttc) as ttc")
            ->selectRaw("SUM({$signe} * COALESCE({$t}.montant_tva, 0)) as tva")
            ->selectRaw("SUM(CASE WHEN {$t}.type_facture = 'avoir' THEN 0 ELSE 1 END) as nb")
            ->selectRaw("SUM(CASE WHEN {$t}.type_facture = 'avoir' THEN 0 ELSE {$t}.montant_ttc END) as ttc_factures")
            ->selectRaw("SUM(CASE WHEN {$t}.type_facture = 'avoir' THEN 1 ELSE 0 END) as nb_avoirs")
            ->selectRaw("SUM(CASE WHEN {$t}.type_facture = 'avoir' THEN {$ht} ELSE 0 END) as ht_avoirs")
            ->selectRaw("COUNT(DISTINCT CASE WHEN {$t}.type_facture = 'avoir' THEN NULL ELSE {$t}.{$s['tiers']} END) as tiers")
            ->first());
        $montantHt = (float) ($totaux->ht ?? 0);
        $nb = (int) ($totaux->nb ?? 0);
        $nbAvoirs = (int) ($totaux->nb_avoirs ?? 0);

        $annulees = $this->bloc('annulees', fn () => $this->factures($sens, $pdvIds, $bornes, annulees: true)
            ->toBase()
            ->selectRaw('COUNT(*) as nb')
            ->selectRaw("SUM({$t}.montant_ttc) as ttc")
            ->first());
        $nbAnnulees = (int) ($annulees->nb ?? 0);

        // Une ligne par facture (avoirs exclus) : dû, réglé, reste, ancienneté.
        $suivi = $this->bloc('reglements', fn () => $this->suiviDesReglements($sens, $pieces), collect());
        $du = (float) $suivi->sum('du');
        $nonSoldees = $suivi->filter(fn ($f) => $f['reste'] > 0.5)->sortBy('date')->values();
        $reste = (float) $nonSoldees->sum('reste');

        $detailHt = 'Avoirs déduits, après remise globale';
        if ($nbAvoirs > 0) {
            $detailHt .= " · {$nbAvoirs} avoir(s) : " . self::francs((float) $totaux->ht_avoirs) . ' HT';
        }

        $indicateurs = [
            self::indicateur($s['montant'], $montantHt, 'montant', $detailHt),
            self::indicateur('Montant TTC', (float) ($totaux->ttc ?? 0), 'montant'),
            self::indicateur($s['tva'], (float) ($totaux->tva ?? 0), 'montant'),
            self::indicateur('Nombre de factures', $nb, 'nombre', $nbAvoirs > 0 ? "Hors {$nbAvoirs} avoir(s)" : null),
            self::indicateur('Facture moyenne TTC', $nb > 0 ? (float) $totaux->ttc_factures / $nb : null, 'montant'),
            self::indicateur($s['actifs'], (int) ($totaux->tiers ?? 0), 'nombre'),
            self::indicateur($s['reste'], $reste, 'montant',
                $nonSoldees->count() . ' facture(s) non soldée(s) sur ' . $nb . ', d\'après les règlements enregistrés'),
            self::indicateur($s['taux'], $du > 0 ? ($du - $reste) / $du * 100 : null, 'pourcentage', 'Part du montant facturé déjà réglée'),
        ];
        if ($nbAnnulees > 0) {
            $indicateurs[] = self::indicateur('Factures annulées', $nbAnnulees, 'nombre',
                'Pour ' . self::francs((float) $annulees->ttc) . ' TTC ; écartées de ce rapport');
        }

        $tableaux = [
            $this->bloc('non_soldees', fn () => $this->tableauNonSoldees($s, $nonSoldees, $plusieursSites)),
            $this->bloc('anciennete', fn () => $this->tableauAnciennete($s, $nonSoldees)),
            $this->bloc('tiers', fn () => $this->tableauTiers($s, $pieces, $suivi, $montantHt)),
            $this->bloc('statuts', fn () => $this->tableauStatuts($s, $suivi)),
            $this->bloc('articles', fn () => $this->tableauArticles($sens, $pieces, $montantHt)),
        ];
        if ($plusieursSites) {
            $tableaux[] = $this->bloc('sites', fn () => $this->tableauSitesFactures($s, $pieces, $suivi, $montantHt));
        }
        $tableaux[] = $this->bloc('modes', fn () => $this->tableauModes($s, $pieces, (float) ($totaux->ttc ?? 0)));

        $graphiques = array_values(array_filter([
            $this->bloc('graphique', fn () => $this->facturesParMois($sens, $pdvIds)),
            $reste > 0.5 ? $this->bloc('graphique_anciennete', fn () => [
                'titre'      => 'Ancienneté du ' . Str::lcfirst($s['reste']),
                'type'       => 'anneau',
                'etiquettes' => array_column(self::TRANCHES, 2),
                'series'     => [['nom' => $s['reste'], 'valeurs' => array_map(
                    fn ($tr) => self::f((float) $nonSoldees->filter(fn ($f) => self::dansTranche($f['age'], $tr))->sum('reste')),
                    self::TRANCHES
                )]],
                'couleurs'   => ['#10b981', '#f59e0b', '#f97316', '#ef4444'],
            ]) : null,
        ]));

        if ($du > 0 && $reste > 0.5 && !Schema::hasTable('tresorerie_journal')) {
            $this->avertissements[] = 'Journal de trésorerie absent : les factures à crédit sont comptées comme entièrement dues.';
        }

        return $this->enveloppe(
            $s['cle'],
            $s['titre'],
            $this->libellePeriode . ($site ? ' · ' . $site->nom : ' · tous les sites'),
            $indicateurs,
            array_values(array_filter($tableaux)),
            $graphiques,
        );
    }

    /**
     * Les factures de la période (ni devis ni bon de commande ; à la vente, un
     * reçu remplacé par sa facture ne compte qu'une fois), annulées écartées —
     * ou seulement elles avec `$annulees`.
     */
    private function factures(string $sens, Collection $pdvIds, array $bornes, bool $annulees = false)
    {
        $s = self::SENS[$sens];
        $requete = $sens === 'vente'
            ? Vente::withoutGlobalScope(PeriodeScope::class)->sansDoublonRecu()
            : Achat::withoutGlobalScope(PeriodeScope::class);

        $requete->whereIn("{$s['table']}.point_de_vente_id", $pdvIds)
            ->where("{$s['table']}.etape", 'Facture')
            ->whereBetween("{$s['table']}.{$s['date']}", $bornes);

        return $annulees
            ? $requete->whereIn("{$s['table']}.statut", self::STATUTS_ANNULES)
            : self::sansAnnulees($requete, $s['table']);
    }

    private static function sansAnnulees($requete, string $table)
    {
        return $requete->where(fn ($q) => $q->whereNull("{$table}.statut")->orWhereNotIn("{$table}.statut", self::STATUTS_ANNULES));
    }

    /**
     * Le montant que le tiers règle : à la vente, les taxes parafiscales et le
     * timbre s'ajoutent au TTC (comme à « Créances & Règlements »).
     */
    private static function montantDu(string $sens, string $t): string
    {
        $du = "{$t}.montant_ttc";
        if ($sens === 'vente') {
            foreach (['montant_autres_taxes', 'timbre_quittance'] as $colonne) {
                if (self::aLaColonne('ventes', $colonne)) {
                    $du .= " + COALESCE({$t}.{$colonne}, 0)";
                }
            }
        }

        return "({$du})";
    }

    /**
     * Chaque facture de la période (avoirs exclus) : date, numéro, tiers, site,
     * montant dû, réglé, reste et ancienneté en jours à la fin de la période
     * (ou à aujourd'hui pour la période en cours).
     *
     * Les règlements sont lus dans la trésorerie des sites de l'entreprise,
     * sous le numéro de la facture : deux entreprises peuvent avoir le même.
     */
    private function suiviDesReglements(string $sens, \Closure $pieces): Collection
    {
        $s = self::SENS[$sens];
        $t = $s['table'];

        $lignes = DB::table($t)
            ->leftJoin("{$s['table_tiers']} as tiers", 'tiers.id', '=', "{$t}.{$s['tiers']}")
            ->whereIn("{$t}.id", $pieces())
            ->where(fn ($q) => $q->whereNull("{$t}.type_facture")->orWhere("{$t}.type_facture", '!=', 'avoir'))
            ->select("{$t}.id", "{$t}.numero_facture", "{$t}.{$s['date']} as date", "{$t}.statut", "{$t}.point_de_vente_id", "{$t}.{$s['tiers']} as tiers_id", 'tiers.nom as tiers')
            ->selectRaw(self::montantDu($sens, $t) . ' as du')
            ->get();

        $aRegler = $lignes->filter(fn ($l) => in_array($l->statut, self::STATUTS_A_REGLER, true));
        // Par paquets : une liste en paramètres dépasse vite la limite de MySQL.
        // Les numéros restent des clés texte (un numéro tout en chiffres ne doit pas être renuméroté).
        $regles = [];
        if ($aRegler->isNotEmpty() && Schema::hasTable('tresorerie_journal')) {
            foreach ($aRegler->pluck('numero_facture')->filter()->unique()->chunk(500) as $numeros) {
                $totaux = DB::table('tresorerie_journal')
                    ->whereIn('point_de_vente_id', $this->sites()->pluck('id'))
                    ->whereIn('reference_document', $numeros->values())
                    ->groupBy('reference_document')
                    ->select('reference_document', DB::raw("SUM({$s['reglement']}) as total"))
                    ->get();
                foreach ($totaux as $r) {
                    $regles[(string) $r->reference_document] = (float) $r->total;
                }
            }
        }

        $reference = $this->fin->copy()->min(now()->startOfDay());
        $nomsSites = $this->sites()->pluck('nom', 'id');

        return $lignes->map(function ($l) use ($regles, $reference, $nomsSites, $s) {
            $du = (float) $l->du;
            $aRegler = in_array($l->statut, self::STATUTS_A_REGLER, true);
            $regle = $aRegler ? min($du, (float) ($regles[(string) $l->numero_facture] ?? 0)) : $du;
            $date = Carbon::parse($l->date)->startOfDay();

            return [
                'id'       => (int) $l->id,
                'numero'   => $l->numero_facture,
                'date'     => $date->toDateString(),
                'tiers_id' => $l->tiers_id,
                'tiers'    => $l->tiers ?: $s['tiers_defaut'],
                'site_id'  => (int) $l->point_de_vente_id,
                'site'     => $nomsSites[$l->point_de_vente_id] ?? '',
                'statut'   => $l->statut ?: 'Non précisé',
                'du'       => $du,
                'regle'    => $regle,
                'reste'    => round($du - $regle, 2),
                'age'      => max(0, (int) $date->diffInDays($reference, false)),
            ];
        });
    }

    private static function dansTranche(int $age, array $tranche): bool
    {
        return $age >= $tranche[0] && ($tranche[1] === null || $age <= $tranche[1]);
    }

    private function tableauNonSoldees(array $s, Collection $nonSoldees, bool $plusieursSites): array
    {
        $max = 50;
        if ($nonSoldees->count() > $max) {
            $this->avertissements[] = "{$s['non_soldees']} : les {$max} plus anciennes sur {$nonSoldees->count()} sont listées ; le total les compte toutes.";
        }

        $colonnes = array_values(array_filter([
            self::col('date', 'Date', 'date'),
            self::col('numero', 'N° de facture'),
            self::col('tiers', $s['tiers_col']),
            $plusieursSites ? self::col('site', 'Site') : null,
            self::col('du', 'Montant dû', 'montant'),
            self::col('regle', $s['regle'], 'montant'),
            self::col('reste', 'Reste', 'montant'),
            self::col('age', 'Ancienneté (jours)', 'nombre'),
        ]));

        $rang = function (array $valeurs, string $type = 'ligne') use ($plusieursSites) {
            if (!$plusieursSites) {
                unset($valeurs['site']);
            }

            return self::ligne($valeurs, $type);
        };

        $lignes = $nonSoldees->take($max)->map(fn ($f) => $rang([
            'date'   => $f['date'],
            'numero' => $f['numero'],
            'tiers'  => $f['tiers'],
            'site'   => $f['site'],
            'du'     => self::f($f['du']),
            'regle'  => self::f($f['regle']),
            'reste'  => self::f($f['reste']),
            'age'    => $f['age'],
        ]))->all();

        if ($nonSoldees->isNotEmpty()) {
            $lignes[] = $rang([
                'date'   => null,
                'numero' => 'Total (' . $nonSoldees->count() . ' facture(s))',
                'tiers'  => null,
                'site'   => null,
                'du'     => self::f((float) $nonSoldees->sum('du')),
                'regle'  => self::f((float) $nonSoldees->sum('regle')),
                'reste'  => self::f((float) $nonSoldees->sum('reste')),
                'age'    => null,
            ], 'total');
        }

        return self::tableau($s['non_soldees'], $colonnes, $lignes);
    }

    private function tableauAnciennete(array $s, Collection $nonSoldees): array
    {
        $total = (float) $nonSoldees->sum('reste');
        $lignes = array_map(function ($tr) use ($nonSoldees, $total) {
            $dans = $nonSoldees->filter(fn ($f) => self::dansTranche($f['age'], $tr));

            return self::ligne([
                'tranche'  => $tr[2],
                'factures' => $dans->count(),
                'reste'    => self::f((float) $dans->sum('reste')),
                'part'     => $total > 0 ? self::p((float) $dans->sum('reste') / $total * 100) : null,
            ]);
        }, self::TRANCHES);
        $lignes[] = self::ligne(['tranche' => 'Total', 'factures' => $nonSoldees->count(), 'reste' => self::f($total), 'part' => $total > 0 ? 100.0 : null], 'total');

        return self::tableau('Ancienneté du ' . Str::lcfirst($s['reste']), [
            self::col('tranche', 'Depuis la date de facture'),
            self::col('factures', 'Factures', 'nombre'),
            self::col('reste', 'Reste', 'montant'),
            self::col('part', 'Part', 'pourcentage'),
        ], $lignes);
    }

    private function tableauTiers(array $s, \Closure $pieces, Collection $suivi, float $montantHt): array
    {
        $t = $s['table'];
        $signe = self::signe($t);
        $ht = self::horsTaxesNet($t);
        $parTiers = DB::table($t)
            ->leftJoin("{$s['table_tiers']} as tiers", 'tiers.id', '=', "{$t}.{$s['tiers']}")
            ->whereIn("{$t}.id", $pieces())
            ->groupBy("{$t}.{$s['tiers']}", 'tiers.nom')
            ->select("{$t}.{$s['tiers']} as tiers_id", 'tiers.nom')
            ->selectRaw("SUM({$signe} * {$ht}) as ht")
            ->selectRaw("SUM({$signe} * {$t}.montant_ttc) as ttc")
            ->selectRaw("SUM(CASE WHEN {$t}.type_facture = 'avoir' THEN 0 ELSE 1 END) as nb")
            ->orderByDesc('ht')
            ->get();
        $restes = $suivi->groupBy(fn ($f) => (string) $f['tiers_id'])->map(fn ($g) => (float) $g->sum('reste'));

        $ligne = fn (string $nom, int $nbF, float $h, float $ttc, float $r, string $type = 'ligne') => self::ligne([
            'tiers'    => $nom,
            'factures' => $nbF,
            'ht'       => self::f($h),
            'ttc'      => self::f($ttc),
            'part'     => $montantHt > 0 ? self::p($h / $montantHt * 100) : null,
            'reste'    => self::f($r),
        ], $type);

        $premiers = $parTiers->take(10);
        $autres = $parTiers->slice(10);
        $lignes = $premiers->map(fn ($p) => $ligne($p->nom ?? $s['tiers_defaut'], (int) $p->nb, (float) $p->ht, (float) $p->ttc,
            (float) ($restes[(string) $p->tiers_id] ?? 0)))->all();
        if ($autres->isNotEmpty()) {
            $lignes[] = $ligne("Autres ({$autres->count()})", (int) $autres->sum('nb'), (float) $autres->sum('ht'), (float) $autres->sum('ttc'),
                (float) $autres->sum(fn ($p) => $restes[(string) $p->tiers_id] ?? 0));
        }
        if ($parTiers->isNotEmpty()) {
            $lignes[] = $ligne('Total', (int) $parTiers->sum('nb'), (float) $parTiers->sum('ht'), (float) $parTiers->sum('ttc'), (float) $restes->sum(), 'total');
        }

        return self::tableau($s['tiers_titre'], [
            self::col('tiers', $s['tiers_col']),
            self::col('factures', 'Factures', 'nombre'),
            self::col('ht', 'Montant HT', 'montant'),
            self::col('ttc', 'Montant TTC', 'montant'),
            self::col('part', 'Part du HT', 'pourcentage'),
            self::col('reste', 'Reste', 'montant'),
        ], $lignes);
    }

    private function tableauStatuts(array $s, Collection $suivi): array
    {
        $libelles = ['Payé' => 'Payées comptant', 'Crédit' => 'À crédit', 'Avance' => 'Avec avance'];
        $lignes = $suivi->groupBy('statut')->map(fn ($g, $statut) => [
            'statut'   => $libelles[$statut] ?? $statut,
            'factures' => $g->count(),
            'du'       => (float) $g->sum('du'),
            'regle'    => (float) $g->sum('regle'),
            'reste'    => (float) $g->sum('reste'),
        ])->sortByDesc('du')->values();

        $rang = fn (array $l, string $type = 'ligne') => self::ligne([
            'statut' => $l['statut'], 'factures' => $l['factures'],
            'du' => self::f($l['du']), 'regle' => self::f($l['regle']), 'reste' => self::f($l['reste']),
        ], $type);
        $rangs = $lignes->map(fn ($l) => $rang($l))->all();
        if ($lignes->isNotEmpty()) {
            $rangs[] = $rang(['statut' => 'Total', 'factures' => $lignes->sum('factures'), 'du' => $lignes->sum('du'),
                'regle' => $lignes->sum('regle'), 'reste' => $lignes->sum('reste')], 'total');
        }

        return self::tableau('Règlement des factures', [
            self::col('statut', 'Statut de paiement'),
            self::col('factures', 'Factures', 'nombre'),
            self::col('du', 'Montant dû', 'montant'),
            self::col('regle', $s['regle'], 'montant'),
            self::col('reste', 'Reste', 'montant'),
        ], $rangs);
    }

    private function tableauArticles(string $sens, \Closure $pieces, float $montantHt): ?array
    {
        $s = self::SENS[$sens];
        $t = $s['table'];
        $remise = self::aLaColonne($t, 'remise') ? 'COALESCE(p.remise, 0)' : '0';
        // La ligne porte son TTC et sa TVA avant la remise globale, appliquée au prorata.
        $htLigne = '(d.montant_ttc - COALESCE(d.montant_tva, 0))'
            . " * (CASE WHEN p.montant_ht > 0 THEN (p.montant_ht - {$remise}) * 1.0 / p.montant_ht ELSE 1 END)"
            . ' * ' . self::signe('p');
        $libre = self::aLaColonne($s['details'], 'libelle_virtuel') ? 'd.libelle_virtuel' : 'NULL';

        $articles = DB::table("{$s['details']} as d")
            ->join("{$t} as p", 'p.id', '=', "d.{$s['cle_detail']}")
            ->leftJoin('produits as pr', 'pr.id', '=', 'd.produit_id')
            ->whereIn('p.id', $pieces())
            ->groupBy('d.produit_id', 'pr.nom', DB::raw($libre))
            ->select('d.produit_id', 'pr.nom')
            ->selectRaw("{$libre} as libre")
            ->selectRaw('SUM(' . self::signe('p') . ' * d.quantite) as quantite')
            ->selectRaw("SUM({$htLigne}) as ht")
            ->orderByDesc('ht')
            ->limit(15)
            ->get();
        // Des factures saisies sans lignes d'articles : pas de tableau vide.
        if ($articles->isEmpty()) {
            return null;
        }

        return self::tableau($s['articles'], [
            self::col('article', 'Article'),
            self::col('quantite', 'Quantité', 'nombre'),
            self::col('ht', 'Montant HT', 'montant'),
            self::col('prix_moyen', 'Prix moyen HT', 'montant'),
            self::col('part', 'Part du HT', 'pourcentage'),
        ], $articles->map(fn ($a) => self::ligne([
            'article'    => $a->nom ?? $a->libre ?? 'Article',
            'quantite'   => round((float) $a->quantite, 3),
            'ht'         => self::f((float) $a->ht),
            'prix_moyen' => (float) $a->quantite != 0.0 ? self::f((float) $a->ht / (float) $a->quantite) : null,
            'part'       => $montantHt > 0 ? self::p((float) $a->ht / $montantHt * 100) : null,
        ]))->all());
    }

    private function tableauSitesFactures(array $s, \Closure $pieces, Collection $suivi, float $montantHt): array
    {
        $t = $s['table'];
        $signe = self::signe($t);
        $ht = self::horsTaxesNet($t);
        $parSite = DB::table($t)
            ->whereIn("{$t}.id", $pieces())
            ->groupBy("{$t}.point_de_vente_id")
            ->select("{$t}.point_de_vente_id")
            ->selectRaw("SUM({$signe} * {$ht}) as ht")
            ->selectRaw("SUM({$signe} * {$t}.montant_ttc) as ttc")
            ->selectRaw("SUM(CASE WHEN {$t}.type_facture = 'avoir' THEN 0 ELSE 1 END) as nb")
            ->get()->keyBy('point_de_vente_id');
        $restes = $suivi->groupBy('site_id')->map(fn ($g) => (float) $g->sum('reste'));

        $lignes = $this->sites()->map(fn ($site) => [
            'site'     => $site->nom,
            'factures' => (int) ($parSite[$site->id]->nb ?? 0),
            'ht'       => (float) ($parSite[$site->id]->ht ?? 0),
            'ttc'      => (float) ($parSite[$site->id]->ttc ?? 0),
            'reste'    => (float) ($restes[$site->id] ?? 0),
        ])->sortByDesc('ht')->values();

        $rang = fn (array $l, string $type = 'ligne') => self::ligne([
            'site' => $l['site'], 'factures' => $l['factures'], 'ht' => self::f($l['ht']), 'ttc' => self::f($l['ttc']),
            'part' => $montantHt > 0 ? self::p($l['ht'] / $montantHt * 100) : null, 'reste' => self::f($l['reste']),
        ], $type);

        return self::tableau('Par site', [
            self::col('site', 'Site'),
            self::col('factures', 'Factures', 'nombre'),
            self::col('ht', 'Montant HT', 'montant'),
            self::col('ttc', 'Montant TTC', 'montant'),
            self::col('part', 'Part du HT', 'pourcentage'),
            self::col('reste', 'Reste', 'montant'),
        ], array_merge($lignes->map(fn ($l) => $rang($l))->all(), [$rang([
            'site' => 'Total', 'factures' => $lignes->sum('factures'), 'ht' => $lignes->sum('ht'),
            'ttc' => $lignes->sum('ttc'), 'reste' => $lignes->sum('reste'),
        ], 'total')]));
    }

    private function tableauModes(array $s, \Closure $pieces, float $ttc): array
    {
        $t = $s['table'];
        $signe = self::signe($t);
        $modes = DB::table($t)
            ->whereIn("{$t}.id", $pieces())
            ->groupBy("{$t}.mode_paiement")
            ->select("{$t}.mode_paiement")
            ->selectRaw("SUM({$signe} * {$t}.montant_ttc) as ttc")
            ->selectRaw("SUM(CASE WHEN {$t}.type_facture = 'avoir' THEN 0 ELSE 1 END) as nb")
            ->orderByDesc('ttc')
            ->get();

        return self::tableau('Modes de paiement indiqués sur les factures', [
            self::col('mode', 'Mode de paiement'),
            self::col('factures', 'Factures', 'nombre'),
            self::col('montant_ttc', 'Montant TTC', 'montant'),
            self::col('part', 'Part', 'pourcentage'),
        ], $modes->map(fn ($m) => self::ligne([
            'mode'        => $m->mode_paiement ?: 'Non précisé',
            'factures'    => (int) $m->nb,
            'montant_ttc' => self::f((float) $m->ttc),
            'part'        => $ttc > 0 ? self::p((float) $m->ttc / $ttc * 100) : null,
        ]))->all());
    }

    /** Montant HT et nombre de factures de chaque mois de l'année de la période ; `null` pour les mois à venir. */
    private function facturesParMois(string $sens, Collection $pdvIds): array
    {
        $s = self::SENS[$sens];
        $t = $s['table'];
        $annee = (int) $this->debut->year;
        $parMois = $this->factures($sens, $pdvIds, ["{$annee}-01-01", "{$annee}-12-31 23:59:59"])
            ->toBase()
            ->selectRaw("SUBSTR({$t}.{$s['date']}, 1, 7) as mois")
            ->selectRaw('SUM(' . self::signe($t) . ' * ' . self::horsTaxesNet($t) . ') as total')
            ->groupBy('mois')
            ->pluck('total', 'mois');

        $moisCourant = now()->format('Y-m');
        $etiquettes = $valeurs = [];
        for ($m = 1; $m <= 12; $m++) {
            $cle = sprintf('%d-%02d', $annee, $m);
            $etiquettes[] = Carbon::create($annee, $m, 1)->locale('fr')->translatedFormat('M');
            $valeurs[] = $cle > $moisCourant ? null : self::f((float) ($parMois[$cle] ?? 0));
        }

        return [
            'titre'      => "{$s['serie']} par mois ({$annee})",
            'type'       => 'bar',
            'etiquettes' => $etiquettes,
            'series'     => [['nom' => $s['serie'], 'valeurs' => $valeurs]],
            'couleur'    => $sens === 'vente' ? 0 : 1,
        ];
    }

    // ─── Résultat par site ───────────────────────────────────────────────

    public function resultatParSite(): array
    {
        $this->avertissements = [];
        $sites = $this->sites();

        $montants = $this->bloc('ecritures', fn () => $this->montantsParSiteEtNature(), []);

        $colonnesSites = $sites->map(fn ($s) => ['cle' => 'site_' . $s->id, 'id' => $s->id, 'nom' => $s->nom])->all();
        if (isset($montants[0]) && array_sum(array_map('abs', $montants[0])) >= 1) {
            $colonnesSites[] = ['cle' => 'sans_site', 'id' => 0, 'nom' => 'Sans site'];
        }

        $total = fn (int $site, array $natures) => array_sum(array_map(fn ($n) => $montants[$site][$n] ?? 0.0, $natures));
        $natures = fn (string ...$sens) => array_keys(array_filter(self::NATURES, fn ($n) => in_array($n[1], $sens, true)));

        $synthese = [];
        foreach ($colonnesSites as $col) {
            $produits = $total($col['id'], $natures('produit'));
            $charges = $total($col['id'], $natures('charge'));
            $hao = $total($col['id'], $natures('produit_hao')) - $total($col['id'], $natures('charge_hao'));
            $synthese[$col['cle']] = [
                'nom' => $col['nom'],
                'produits' => $produits,
                'charges' => $charges,
                'resultat_ao' => $produits - $charges,
                'hao' => $hao,
                'resultat' => $produits - $charges + $hao,
            ];
        }
        $somme = fn (string $cle) => array_sum(array_column($synthese, $cle));
        $avecHao = abs($somme('hao')) >= 1 || collect($synthese)->contains(fn ($s) => abs($s['hao']) >= 1);

        // Les mêmes produits et charges que l'écran « Résultat par site » de
        // Selflow : un écart dirait que les deux calculs ont divergé.
        $this->bloc('controle', function () use ($synthese) {
            $reference = AnalytiqueService::parSite($this->entreprise->id, $this->debut->toDateString(), $this->fin->toDateString());
            $ecart = abs($reference['totaux']['produits'] - array_sum(array_column($synthese, 'produits')))
                + abs($reference['totaux']['charges'] - array_sum(array_column($synthese, 'charges')));
            if ($ecart >= 1) {
                $this->avertissements[] = 'Écart de ' . self::francs($ecart) . " avec l'écran « Résultat par site » de Selflow : à signaler.";
            }
        });

        // Synthèse : une ligne par site.
        $colonnes = [
            self::col('site', 'Site'),
            self::col('produits', 'Produits', 'montant'),
            self::col('charges', 'Charges', 'montant'),
        ];
        if ($avecHao) {
            array_push($colonnes,
                self::col('resultat_ao', 'Résultat des activités ordinaires', 'montant'),
                self::col('hao', 'HAO et impôt', 'montant'),
            );
        }
        array_push($colonnes,
            self::col('resultat', $avecHao ? 'Résultat net' : 'Résultat', 'montant'),
            self::col('taux', 'Résultat / produits', 'pourcentage'),
        );
        $ligneSynthese = fn (array $s, string $type = 'ligne') => self::ligne(array_merge([
            'site'     => $s['nom'],
            'produits' => self::f($s['produits']),
            'charges'  => self::f($s['charges']),
        ], $avecHao ? ['resultat_ao' => self::f($s['resultat_ao']), 'hao' => self::f($s['hao'])] : [], [
            'resultat' => self::f($s['resultat']),
            'taux'     => $s['produits'] > 0 ? self::p($s['resultat'] / $s['produits'] * 100) : null,
        ]), $type);

        $tableauSynthese = self::tableau('Résultat par site', $colonnes, array_merge(
            collect($synthese)->sortByDesc('resultat')->map(fn ($s) => $ligneSynthese($s))->values()->all(),
            [$ligneSynthese([
                'nom' => 'Total entreprise', 'produits' => $somme('produits'), 'charges' => $somme('charges'),
                'resultat_ao' => $somme('resultat_ao'), 'hao' => $somme('hao'), 'resultat' => $somme('resultat'),
            ], 'total')]
        ));

        // Détail : les natures en lignes, les sites en colonnes.
        $colonnesDetail = [self::col('nature', 'Nature')];
        foreach ($colonnesSites as $col) {
            $colonnesDetail[] = self::col($col['cle'], $col['nom'], 'montant');
        }
        $colonnesDetail[] = self::col('total', 'Total', 'montant');

        $rang = function (string $libelle, callable $valeur, string $type = 'ligne', int $niveau = 1) use ($colonnesSites) {
            $valeurs = ['nature' => $libelle];
            $t = 0.0;
            foreach ($colonnesSites as $col) {
                $v = $valeur($col['id']);
                $valeurs[$col['cle']] = self::f($v);
                $t += $v;
            }
            $valeurs['total'] = self::f($t);

            return ['ligne' => self::ligne($valeurs, $type, $niveau), 'total' => $t];
        };
        $detail = [];
        $section = function (string $titre, array $cles, string $libelleTotal) use (&$detail, $rang, $montants, $total) {
            $lignes = [];
            foreach ($cles as $cle) {
                $r = $rang(self::NATURES[$cle][0], fn ($site) => $montants[$site][$cle] ?? 0.0);
                if (abs($r['total']) >= 1 || collect($montants)->contains(fn ($m) => abs($m[$cle] ?? 0) >= 1)) {
                    $lignes[] = $r['ligne'];
                }
            }
            $detail[] = self::ligne(['nature' => $titre], 'titre', 0);
            array_push($detail, ...$lignes);
            $detail[] = $rang($libelleTotal, fn ($site) => $total($site, $cles), 'sous_total', 0)['ligne'];
        };
        $section('Produits', $natures('produit'), 'Total des produits');
        $section('Charges', $natures('charge'), 'Total des charges');
        $detail[] = $rang('Résultat des activités ordinaires',
            fn ($site) => $total($site, $natures('produit')) - $total($site, $natures('charge')), $avecHao ? 'sous_total' : 'total', 0)['ligne'];
        if ($avecHao) {
            $section('Hors activités ordinaires et impôt', array_merge($natures('produit_hao'), $natures('charge_hao')), 'Solde HAO et impôt');
            // Le solde se lit produits − charges, alors que la section additionne :
            // la ligne est recalculée avec le bon signe.
            array_pop($detail);
            $detail[] = $rang('Solde HAO et impôt',
                fn ($site) => $total($site, $natures('produit_hao')) - $total($site, $natures('charge_hao')), 'sous_total', 0)['ligne'];
            $detail[] = $rang('Résultat net',
                fn ($site) => $total($site, $natures('produit')) - $total($site, $natures('charge'))
                    + $total($site, $natures('produit_hao')) - $total($site, $natures('charge_hao')), 'total', 0)['ligne'];
        }

        $tableauDetail = self::tableau('Détail par nature de produits et de charges', $colonnesDetail, $detail);

        // Avertissements.
        $achats = array_sum(array_map(fn ($m) => $m['achats'] ?? 0.0, $montants));
        $variation = array_sum(array_map(fn ($m) => abs($m['variation_stock'] ?? 0.0), $montants));
        if ($achats >= 1 && $variation < 1) {
            $message = "Aucune variation de stock (603) n'est comptabilisée sur la période : les charges comptent les achats "
                . "de la période et non le coût des marchandises vendues. Un site qui a acheté pour constituer du stock paraît moins rentable qu'il n'est.";
            if (self::aLaColonne('entreprises', 'comptabilite_stock_active')) {
                $depuis = $this->entreprise->comptabilite_stock_date_debut
                    ? Carbon::parse($this->entreprise->comptabilite_stock_date_debut)
                    : null;
                $message .= match (true) {
                    !$this->entreprise->comptabilite_stock_active => ' La comptabilisation du stock n\'est pas activée pour cette entreprise.',
                    $depuis && $depuis->gt($this->fin) => ' La comptabilisation du stock n\'a commencé que le ' . $depuis->format('d/m/Y') . ', après cette période.',
                    // Elle se passe en fin de période d'inventaire : un mois en
                    // cours n'a pas encore la sienne.
                    default => ' La comptabilisation du stock est active' . ($depuis ? ' depuis le ' . $depuis->format('d/m/Y') : '')
                        . " : l'inventaire de cette période n'a pas encore été comptabilisé.",
                };
            }
            $this->avertissements[] = $message;
        }
        if ($sites->count() > 1) {
            $this->avertissements[] = 'Les charges communes (siège, loyer, salaires…) restent sur le site où elles ont été saisies : Selflow ne les répartit pas entre les sites.';
        }
        if (collect($colonnesSites)->contains('cle', 'sans_site')) {
            $this->avertissements[] = 'Des écritures n\'ont pas de site : elles figurent sous « Sans site », pour que le total soit celui de l\'entreprise.';
        }
        if (!$montants) {
            $this->avertissements[] = 'Aucune écriture de produits ou de charges sur la période.';
        }

        $deficitaires = collect($synthese)->filter(fn ($s, $cle) => $cle !== 'sans_site' && $s['resultat'] < 0)->count();

        return $this->enveloppe(
            'resultat-par-site',
            'Résultat par site',
            $this->libellePeriode,
            [
                self::indicateur('Produits', $somme('produits'), 'montant', 'Classe 7'),
                self::indicateur('Charges', $somme('charges'), 'montant', 'Classe 6'),
                self::indicateur($avecHao ? 'Résultat net' : 'Résultat', $somme('resultat'), 'montant'),
                self::indicateur('Sites en perte', $deficitaires, 'nombre', 'sur ' . $sites->count() . ' site(s)'),
            ],
            [$tableauSynthese, $tableauDetail],
            [[
                'titre'      => 'Produits, charges et résultat par site',
                'type'       => 'bar',
                'etiquettes' => array_column($colonnesSites, 'nom'),
                'series'     => [
                    ['nom' => 'Produits', 'valeurs' => array_map(fn ($c) => self::f($synthese[$c['cle']]['produits']), $colonnesSites)],
                    ['nom' => 'Charges', 'valeurs' => array_map(fn ($c) => self::f($synthese[$c['cle']]['charges']), $colonnesSites)],
                    ['nom' => $avecHao ? 'Résultat net' : 'Résultat', 'valeurs' => array_map(fn ($c) => self::f($synthese[$c['cle']]['resultat']), $colonnesSites)],
                ],
            ]],
        );
    }

    /**
     * Les montants de la période par site (0 = sans site) et par nature, d'après
     * les écritures de Selflow : un produit au crédit, une charge au débit, et
     * l'avoir ou la contre-passation qui écrit dans l'autre sens retranche.
     *
     * Deux passes, une par colonne de compte, comme `AnalytiqueService` : une
     * écriture porte son compte au débit **ou** au crédit sur la même ligne.
     *
     * @return array<int, array<string, float>>
     */
    private function montantsParSiteEtNature(): array
    {
        $soldes = []; // [site][prefixe 3] = débit − crédit
        foreach (['compte_debit' => 'debit', 'compte_credit' => 'credit'] as $colonne => $sens) {
            $lignes = EcritureComptable::withoutGlobalScope(PeriodeScope::class)
                ->where('entreprise_id', $this->entreprise->id)
                ->whereDate('date_ecriture', '>=', $this->debut->toDateString())
                ->whereDate('date_ecriture', '<=', $this->fin->toDateString())
                ->whereNotNull($colonne)
                ->where(fn ($q) => $q->where($colonne, 'like', '6%')->orWhere($colonne, 'like', '7%')->orWhere($colonne, 'like', '8%'))
                ->groupBy('point_de_vente_id', DB::raw("SUBSTR({$colonne}, 1, 3)"))
                ->toBase()
                ->get([
                    'point_de_vente_id',
                    DB::raw("SUBSTR({$colonne}, 1, 3) as prefixe"),
                    DB::raw("SUM({$sens}) as montant"),
                ]);

            foreach ($lignes as $l) {
                $site = (int) ($l->point_de_vente_id ?? 0);
                $soldes[$site][$l->prefixe] = ($soldes[$site][$l->prefixe] ?? 0.0)
                    + ($sens === 'debit' ? (float) $l->montant : -(float) $l->montant);
            }
        }

        $montants = [];
        foreach ($soldes as $site => $parPrefixe) {
            foreach ($parPrefixe as $prefixe => $solde) {
                $nature = self::nature((string) $prefixe);
                $sensNature = self::NATURES[$nature][1];
                // Produits : crédit − débit ; charges : débit − crédit.
                $montant = in_array($sensNature, ['produit', 'produit_hao'], true) ? -$solde : $solde;
                $montants[$site][$nature] = ($montants[$site][$nature] ?? 0.0) + $montant;
            }
        }

        return $montants;
    }

    private static function nature(string $prefixe): string
    {
        foreach ([3, 2] as $longueur) {
            foreach (self::NATURES as $cle => [, , $prefixes]) {
                if (in_array(substr($prefixe, 0, $longueur), $prefixes, true)) {
                    return $cle;
                }
            }
        }

        // Un compte hors nomenclature : rangé selon sa classe.
        return match ($prefixe[0] ?? '') {
            '7'     => 'autres_produits',
            '6'     => 'autres_charges',
            default => ((int) ($prefixe[1] ?? 1)) % 2 === 0 ? 'produits_hao' : 'charges_hao',
        };
    }

    // ─── Outils communs ──────────────────────────────────────────────────

    /** Les sites de l'entreprise, par nom. */
    public function sites(): Collection
    {
        return $this->sites ??= PointDeVente::where('entreprise_id', $this->entreprise->id)
            ->orderBy('nom')
            ->get(['id', 'nom']);
    }

    private function enveloppe(string $cle, string $titre, string $sousTitre, array $indicateurs, array $tableaux, array $graphiques): array
    {
        return [
            'rapport'        => $cle,
            'titre'          => $titre,
            'sous_titre'     => $sousTitre,
            'entreprise'     => $this->entreprise->nom,
            'periode'        => [
                'debut'   => $this->debut->toDateString(),
                'fin'     => $this->fin->toDateString(),
                'libelle' => 'du ' . $this->debut->format('d/m/Y') . ' au ' . $this->fin->format('d/m/Y'),
            ],
            'unite'          => 'FCFA',
            'indicateurs'    => $indicateurs,
            'tableaux'       => $tableaux,
            'graphiques'     => $graphiques,
            'options'        => [
                'site' => $this->sites()->map(fn ($s) => ['valeur' => (string) $s->id, 'libelle' => $s->nom])->values()->all(),
            ],
            'pagination'     => null,
            'avertissements' => array_values(array_unique($this->avertissements)),
        ];
    }

    /**
     * Calcule une partie du rapport sans faire échouer les autres : l'échec
     * est dit dans les avertissements.
     */
    private function bloc(string $nom, callable $calcul, $defaut = null)
    {
        try {
            return $calcul();
        } catch (\Throwable $e) {
            Log::warning("[Hub] rapport SellFlow, partie « {$nom} » indisponible : " . $e->getMessage());
            $this->avertissements[] = "Partie « {$nom} » non calculée : " . Str::limit($e->getMessage(), 160);

            return $defaut;
        }
    }

    private function bornes(): array
    {
        // Des dates seules : `date_vente` et `date_achat` sont des DATE, et une
        // borne « 00:00:00 » écarterait le premier jour sous SQLite.
        return [$this->debut->toDateString(), $this->fin->toDateString() . ' 23:59:59'];
    }

    /** +1, ou −1 pour un avoir. */
    private static function signe(string $table): string
    {
        return "(CASE WHEN {$table}.type_facture = 'avoir' THEN -1 ELSE 1 END)";
    }

    /**
     * Le hors-taxes d'une pièce après sa remise globale : `montant_ht` est
     * porté avant elle, `remise` en garde le montant (règle des indicateurs).
     */
    private static function horsTaxesNet(string $table): string
    {
        return self::aLaColonne($table, 'remise')
            ? "({$table}.montant_ht - COALESCE({$table}.remise, 0))"
            : "{$table}.montant_ht";
    }

    private static function aLaColonne(string $table, string $colonne): bool
    {
        static $connues = [];

        return $connues["{$table}.{$colonne}"] ??= Schema::hasColumn($table, $colonne);
    }

    private static function tableau(string $titre, array $colonnes, array $lignes): array
    {
        return ['titre' => $titre, 'colonnes' => $colonnes, 'lignes' => $lignes];
    }

    private static function col(string $cle, string $libelle, string $format = 'texte'): array
    {
        return ['cle' => $cle, 'libelle' => $libelle, 'format' => $format];
    }

    private static function ligne(array $valeurs, string $type = 'ligne', int $niveau = 0): array
    {
        return ['type' => $type, 'niveau' => $niveau, 'valeurs' => $valeurs];
    }

    private static function indicateur(string $libelle, $valeur, string $format, ?string $detail = null): array
    {
        if ($valeur !== null) {
            $valeur = match ($format) {
                'montant'     => self::f((float) $valeur),
                'pourcentage' => self::p((float) $valeur),
                default       => $valeur,
            };
        }

        return ['libelle' => $libelle, 'valeur' => $valeur, 'format' => $format, 'detail' => $detail];
    }

    /** Un montant en francs entiers. */
    private static function f(float $montant): int
    {
        return (int) round($montant);
    }

    private static function p(float $pourcentage): float
    {
        return round($pourcentage, 1);
    }

    private static function francs(float $montant): string
    {
        return number_format($montant, 0, ',', ' ') . ' F';
    }
}
