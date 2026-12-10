<?php

namespace App\Console\Commands;

use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Admin\Modeles\Produit;
use App\Modules\Admin\Modeles\Stock;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Des articles ont disparu d'un point de vente — retour du 10/12/2026.
 *
 * Un site ne propose en caisse, en stock et au catalogue que les articles qu'il
 * **référence** (`stocks.reference = true`). Deux chemins écartent un article
 * d'un site :
 *
 * - la reprise du 20/10/2026 (migration `l_article_reference_au_point_de_vente`)
 *   a retiré d'un site tout article à quantité nulle, sans mouvement, dès lors
 *   qu'il avait servi ailleurs : un site neuf, qui n'avait encore rien reçu,
 *   a perdu une partie de son catalogue ;
 * - la création d'un article ne le référence que sur le site actif de la
 *   session, ou un site créé sans initialisation de fiches (`stocks` absentes)
 *   n'a pas de ligne référencée alors que d'autres sites en portent une.
 *
 * Sans `--appliquer`, la commande **constate seulement** : elle liste, par
 * entreprise et par site, les articles actifs et stockables non référencés ou
 * sans fiche sur le site. Avec `--appliquer`, elle les référence de nouveau
 * sans jamais toucher aux quantités ni aux prix existants.
 *
 *   php artisan selflow:rereferencer-produits
 *   php artisan selflow:rereferencer-produits 28
 *   php artisan selflow:rereferencer-produits 28 --site=34 --appliquer
 *   php artisan selflow:rereferencer-produits --appliquer
 */
class RereferencerProduitsParSite extends Command
{
    protected $signature = 'selflow:rereferencer-produits
                            {entreprise? : identifiant ou nom (omis : toutes les entreprises)}
                            {--site= : identifiant du point de vente (tous par défaut)}
                            {--appliquer : référencer de nouveau (sans cette option : simple constat)}';

    protected $description = 'Articles actifs non référencés par site : constat, puis remise au référentiel du site (--appliquer).';

    public function handle(): int
    {
        $cle = trim((string) ($this->argument('entreprise') ?? ''));
        $siteFiltre = $this->option('site') ? (int) $this->option('site') : null;
        $appliquer = (bool) $this->option('appliquer');

        if ($cle !== '') {
            $entreprise = ctype_digit($cle)
                ? Entreprise::find((int) $cle)
                : (Entreprise::where('nom', $cle)->first()
                    ?? Entreprise::where('nom', 'like', '%' . $cle . '%')->first());

            if (!$entreprise) {
                $this->error("Entreprise introuvable : {$cle}");

                return self::FAILURE;
            }

            $entreprises = collect([$entreprise]);
        } else {
            $entreprises = Entreprise::orderBy('id')->get();
        }

        if ($entreprises->isEmpty()) {
            $this->info('Aucune entreprise enregistrée.');

            return self::SUCCESS;
        }

        $aColonneNumero = Schema::hasColumn('stocks', 'numero_produit');
        $modeGlobal = ($cle === '');
        $lignes = [];
        $total = 0;

        foreach ($entreprises as $entreprise) {
            $sites = PointDeVente::where('entreprise_id', $entreprise->id)
                ->when($siteFiltre, fn ($q) => $q->whereKey($siteFiltre))
                ->orderBy('nom')
                ->get();

            if ($sites->isEmpty()) {
                if (!$modeGlobal) {
                    $this->error('Aucun point de vente correspondant.');

                    return self::FAILURE;
                }
                continue;
            }

            foreach ($sites as $site) {
                // 1. Fiches existantes mais déréférencées (`stocks.reference = false`).
                $reqDereferences = DB::table('stocks')
                    ->join('produits', 'produits.id', '=', 'stocks.produit_id')
                    ->where('stocks.point_de_vente_id', $site->id)
                    ->where('stocks.reference', false)
                    ->where('produits.entreprise_id', $entreprise->id)
                    ->where('produits.statut', 'actif')
                    ->whereIn('produits.type', Produit::TYPES_STOCKABLES);

                $idsDereferences = (clone $reqDereferences)->pluck('stocks.produit_id');

                // 2. Articles stockables actifs qui ont déjà au moins une fiche
                // ailleurs dans l'entreprise, mais aucune fiche sur ce site :
                // `visiblesAuSite($site->id)` les masque tant qu'ils n'ont pas
                // de ligne `stocks` référencée sur ce site.
                $idsSansFiche = DB::table('produits')
                    ->where('produits.entreprise_id', $entreprise->id)
                    ->where('produits.statut', 'actif')
                    ->whereIn('produits.type', Produit::TYPES_STOCKABLES)
                    ->whereExists(function ($q) {
                        $q->select(DB::raw(1))
                            ->from('stocks')
                            ->whereColumn('stocks.produit_id', 'produits.id');
                    })
                    ->whereNotExists(function ($q) use ($site) {
                        $q->select(DB::raw(1))
                            ->from('stocks')
                            ->whereColumn('stocks.produit_id', 'produits.id')
                            ->where('stocks.point_de_vente_id', $site->id);
                    })
                    ->pluck('produits.id');

                $nbDereferences = $idsDereferences->count();
                $nbSansFiche = $idsSansFiche->count();
                $nombre = $nbDereferences + $nbSansFiche;

                if ($modeGlobal && $nombre === 0) {
                    continue;
                }

                $tousIds = $idsDereferences->merge($idsSansFiche)->unique()->values();
                $exemples = $tousIds->isNotEmpty()
                    ? DB::table('produits')
                        ->whereIn('id', $tousIds->all())
                        ->orderBy('nom')
                        ->limit(5)
                        ->pluck('nom')
                        ->implode(', ')
                    : '—';

                if ($appliquer && $nombre > 0) {
                    DB::transaction(function () use ($site, $idsDereferences, $idsSansFiche, $aColonneNumero) {
                        $maintenant = now();
                        $prochainNumero = $aColonneNumero
                            ? (((int) DB::table('stocks')->where('point_de_vente_id', $site->id)->max('numero_produit')) + 1)
                            : null;

                        if ($idsDereferences->isNotEmpty()) {
                            $idsDereferences->chunk(500)->each(function ($paquet) use ($site, $maintenant) {
                                DB::table('stocks')
                                    ->where('point_de_vente_id', $site->id)
                                    ->where('reference', false)
                                    ->whereIn('produit_id', $paquet->all())
                                    ->update(['reference' => true, 'updated_at' => $maintenant]);
                            });

                            if ($aColonneNumero) {
                                $aNumeroter = DB::table('stocks')
                                    ->where('point_de_vente_id', $site->id)
                                    ->where('reference', true)
                                    ->whereNull('numero_produit')
                                    ->whereIn('produit_id', $idsDereferences->all())
                                    ->orderBy('id')
                                    ->pluck('id');

                                foreach ($aNumeroter as $stockId) {
                                    DB::table('stocks')
                                        ->where('id', $stockId)
                                        ->update(['numero_produit' => $prochainNumero++]);
                                }
                            }
                        }

                        if ($idsSansFiche->isNotEmpty()) {
                            $idsSansFiche->chunk(500)->each(function ($paquet) use ($site, $maintenant, $aColonneNumero, &$prochainNumero) {
                                $lignesInsert = $paquet->map(function ($produitId) use ($site, $maintenant, $aColonneNumero, &$prochainNumero) {
                                    $ligne = [
                                        'produit_id'          => $produitId,
                                        'point_de_vente_id'   => $site->id,
                                        'quantite_disponible' => 0,
                                        'stock_minimum'       => 5,
                                        'stock_maximum'       => 100,
                                        'reference'           => true,
                                        'created_at'          => $maintenant,
                                        'updated_at'          => $maintenant,
                                    ];
                                    if ($aColonneNumero) {
                                        $ligne['numero_produit'] = $prochainNumero++;
                                    }

                                    return $ligne;
                                })->values()->all();

                                Stock::insert($lignesInsert);
                            });
                        }
                    });
                }

                $total += $nombre;
                $lignes[] = [
                    $entreprise->id . ' — ' . $entreprise->nom,
                    $site->id,
                    $site->nom,
                    $nbDereferences,
                    $nbSansFiche,
                    $nombre,
                    $exemples,
                ];
            }
        }

        $titre = $modeGlobal ? 'Toutes les entreprises' : $entreprises->first()->nom;
        $this->info("{$titre} — " . ($appliquer ? 'remise au référentiel' : 'constat (rien n\'est modifié)'));

        if ($lignes === []) {
            $this->info('Aucun article actif stockable manquant ou déréférencé sur les points de vente contrôlés.');

            return self::SUCCESS;
        }

        $this->table(
            ['Entreprise', 'Site Id', 'Point de vente', 'Déréférencés', 'Sans fiche', $appliquer ? 'Référencés à nouveau' : 'Total à remettre', 'Exemples'],
            $lignes
        );
        $this->line($appliquer
            ? "{$total} fiche(s) remise(s) au référentiel."
            : "{$total} fiche(s) à remettre — relancer avec --appliquer pour les référencer.");

        return self::SUCCESS;
    }
}
