<?php

namespace App\Modules\Admin\Controleurs;

use App\Modules\Admin\Modeles\Achat;
use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\MouvementStock;
use App\Modules\Admin\Modeles\Operation;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Admin\Modeles\TresorerieJournal;
use App\Modules\Admin\Modeles\Vente;
use App\Modules\Admin\Modeles\VenteDetail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class SuperadminNettoyageControleur
{
    use \App\Modules\Admin\Traits\JournaliseActions;

    public function index(): View
    {
        $entreprises = Entreprise::withoutGlobalScopes()->orderBy('nom')->get();
        $stats = [];

        foreach ($entreprises as $entreprise) {
            $pieces = fn (string $type, bool $archive) => Vente::withoutGlobalScopes()
                ->whereHas('pointDeVente', fn ($q) => $q->where('entreprise_id', $entreprise->id))
                ->where('archived', $archive)
                ->where(function ($q) use ($type) {
                    $type === 'avoir'
                        ? $q->where('type_facture', 'avoir')
                        : $q->where(fn ($v) => $v->whereNull('type_facture')->orWhere('type_facture', '!=', 'avoir'));
                })->count();

            $stats[$entreprise->id] = [
                'ventes_actives' => $pieces('vente', false),
                'ventes_archivees' => $pieces('vente', true),
                'avoirs_actifs' => $pieces('avoir', false),
                'avoirs_archives' => $pieces('avoir', true),
                'achats_actifs' => Achat::withoutGlobalScopes()->whereHas('pointDeVente', fn ($q) => $q->where('entreprise_id', $entreprise->id))->where('archived', false)->count(),
                'achats_archives' => Achat::withoutGlobalScopes()->whereHas('pointDeVente', fn ($q) => $q->where('entreprise_id', $entreprise->id))->where('archived', true)->count(),
                'points_de_vente' => PointDeVente::where('entreprise_id', $entreprise->id)->count(),
            ];
        }

        return view('admin::superadmin.nettoyage.index', compact('entreprises', 'stats'));
    }

    public function executer(Request $request): RedirectResponse
    {
        $request->validate([
            'entreprise_id' => ['required', 'integer', 'exists:entreprises,id'],
            'cible' => ['required', 'in:ventes,avoirs,achats,produits,points_de_vente,tout'],
            'etat' => ['nullable', 'in:actifs,archives,tous,ouverts,fermes'],
            'action' => ['required', 'in:archiver,restaurer,purger,purge_total,fermer,ouvrir,supprimer'],
            'confirmation' => ['required', 'string', 'max:150'],
            'confirmer' => ['accepted'],
        ]);

        $entreprise = Entreprise::withoutGlobalScopes()->findOrFail($request->integer('entreprise_id'));
        abort_unless(hash_equals((string) $entreprise->nom, trim($request->confirmation)), 422,
            'Le nom de l’entreprise saisi ne correspond pas. Aucune donnée n’a été modifiée.');

        $cible = $request->string('cible')->toString();
        $action = $request->string('action')->toString();

        if ($cible === 'tout') {
            abort_unless($action === 'purge_total', 422, 'Seule la purge totale est autorisée pour cette catégorie.');
            $effaces = $this->purgerTotalement($entreprise);
            $nombre = array_sum($effaces);
            $this->journaliser('purge_totale_entreprise_test', 'Entreprise', $entreprise->id, null, [
                'tables' => $effaces, 'total_lignes' => $nombre,
            ]);
            return redirect()->route('superadmin.nettoyage.index')->with(
                'succes',
                'Purge totale terminée : ' . number_format($nombre, 0, ',', ' ') .
                ' ligne(s) supprimée(s). Entreprise, paramètres, utilisateurs, clients, fournisseurs, catégories et points de vente conservés.'
            );
        }
        $actionsDocuments = ['archiver', 'restaurer', 'purger'];
        $actionsSites = ['fermer', 'ouvrir', 'supprimer'];
        abort_unless(
            in_array($action, $cible === 'points_de_vente' ? $actionsSites : $actionsDocuments, true),
            422,
            'Cette action ne s’applique pas à la catégorie choisie.'
        );

        $resultat = DB::transaction(function () use ($request, $entreprise, $cible, $action) {
            if ($cible === 'points_de_vente') {
                $sites = PointDeVente::where('entreprise_id', $entreprise->id)
                    ->when($request->etat === 'ouverts', fn ($q) => $q->where('statut', 'Ouvert'))
                    ->when($request->etat === 'fermes', fn ($q) => $q->where('statut', 'Fermé'))
                    ->lockForUpdate()->get();

                if ($action === 'fermer' || $action === 'ouvrir') {
                    $nouveauStatut = $action === 'fermer' ? 'Fermé' : 'Ouvert';
                    $sites->each(fn (PointDeVente $site) => $site->update(['statut' => $nouveauStatut]));
                    return ['traites' => $sites->count(), 'refuses' => 0];
                }

                $traites = 0;
                $refuses = 0;
                foreach ($sites as $site) {
                    if (!$this->pointDeVenteEstVide($site)) {
                        $refuses++;
                        continue;
                    }
                    $site->delete();
                    $traites++;
                }
                return compact('traites', 'refuses');
            }

            // Les produits (30/11/2026, propriétaire) : archivés, restaurés ou
            // vidés avec leur stock, leurs mouvements et leurs taxes. Les lignes
            // de factures qui les citent gardent leur libellé.
            if ($cible === 'produits') {
                $produits = \App\Modules\Admin\Modeles\Produit::withoutGlobalScopes()->where('entreprise_id', $entreprise->id)
                    ->when($request->etat === 'actifs', fn ($q) => $q->where(fn ($p) => $p->whereNull('statut')->orWhere('statut', '!=', 'archive')))
                    ->when($request->etat === 'archives', fn ($q) => $q->where('statut', 'archive'))
                    ->lockForUpdate()->get();
                if ($action === 'archiver' || $action === 'restaurer') {
                    $ids = $produits->pluck('id');
                    \App\Modules\Admin\Modeles\Produit::withoutGlobalScopes()->whereIn('id', $ids)->update(['statut' => $action === 'archiver' ? 'archive' : 'actif']);

                    return ['traites' => $ids->count(), 'refuses' => 0];
                }
                foreach ($produits as $produit) {
                    $this->purgerProduit($produit);
                }

                return ['traites' => $produits->count(), 'refuses' => 0];
            }

            $requete = match ($cible) {
                'ventes', 'avoirs' => Vente::withoutGlobalScopes()
                    ->whereHas('pointDeVente', fn ($q) => $q->where('entreprise_id', $entreprise->id))
                    ->where(function ($q) use ($cible) {
                        $cible === 'avoirs'
                            ? $q->where('type_facture', 'avoir')
                            : $q->where(fn ($v) => $v->whereNull('type_facture')->orWhere('type_facture', '!=', 'avoir'));
                    }),
                'achats' => Achat::withoutGlobalScopes()
                    ->whereHas('pointDeVente', fn ($q) => $q->where('entreprise_id', $entreprise->id)),
            };

            $requete->when($request->etat === 'actifs', fn ($q) => $q->where('archived', false))
                ->when($request->etat === 'archives', fn ($q) => $q->where('archived', true))
                ->lockForUpdate();

            if ($action === 'archiver' || $action === 'restaurer') {
                $nombre = $requete->update(['archived' => $action === 'archiver']);
                return ['traites' => $nombre, 'refuses' => 0];
            }

            $traites = 0;
            $refuses = 0;
            // Vider une pièce emporte tout ce qui en découle (30/11/2026,
            // propriétaire) : écritures, mouvements (le stock est remis en
            // place), trésorerie, avoirs et bons de livraison non certifiés.
            // Seule une pièce certifiée par la DGI est conservée.
            foreach ($requete->get() as $piece) {
                if (!$piece->exists || $piece->fresh() === null) {
                    continue;
                }
                if ($this->estCertifiee($piece)) {
                    $refuses++;
                    continue;
                }
                $traites += $this->purgerPiece($piece, $entreprise->id);
            }

            return compact('traites', 'refuses');
        });

        $this->journaliser('nettoyage_donnees_superadmin', 'Entreprise', $entreprise->id, null, [
            'cible' => $cible,
            'action' => $action,
            'etat' => $request->etat,
            'traites' => $resultat['traites'],
            'refuses' => $resultat['refuses'],
        ]);

        $message = $resultat['traites'] . ' élément(s) traité(s).';
        if ($resultat['refuses'] > 0) {
            $message .= ' ' . $resultat['refuses'] . ' pièce(s) conservée(s) car certifiée(s) par la DGI (une pièce certifiée se corrige par un avoir).';
        }

        return redirect()->route('superadmin.nettoyage.index')->with('succes', $message);
    }


    /**
     * Supprime les données opérationnelles et le catalogue d'une entreprise de test.
     * Les données de configuration et les tiers sont conservés.
     */
    private function purgerTotalement(Entreprise $entreprise): array
    {
        $entrepriseId = $entreprise->id;
        $siteIds = PointDeVente::where('entreprise_id', $entrepriseId)->pluck('id')->all();

        return DB::transaction(function () use ($entrepriseId, $siteIds) {
            return Schema::withoutForeignKeyConstraints(function () use ($entrepriseId, $siteIds) {
                $effaces = [];
                $deleteIds = function (string $table, string $column, array $ids) use (&$effaces): void {
                    if ($ids !== [] && Schema::hasTable($table) && Schema::hasColumn($table, $column)) {
                        $effaces[$table] = ($effaces[$table] ?? 0) + DB::table($table)->whereIn($column, $ids)->delete();
                    }
                };
                $deleteScoped = function (string $table) use ($entrepriseId, $siteIds, &$effaces): void {
                    if (!Schema::hasTable($table)) return;
                    $hasEntreprise = Schema::hasColumn($table, 'entreprise_id');
                    $hasSite = Schema::hasColumn($table, 'point_de_vente_id');
                    if (!$hasEntreprise && !$hasSite) return;
                    $effaces[$table] = DB::table($table)->where(function ($q) use ($entrepriseId, $siteIds, $hasEntreprise, $hasSite) {
                        if ($hasEntreprise) $q->where('entreprise_id', $entrepriseId);
                        if ($hasSite && $siteIds !== []) {
                            $hasEntreprise ? $q->orWhereIn('point_de_vente_id', $siteIds) : $q->whereIn('point_de_vente_id', $siteIds);
                        }
                    })->delete();
                };

                $venteIds = Schema::hasTable('ventes')
                    ? DB::table('ventes')->whereIn('point_de_vente_id', $siteIds)->pluck('id')->all() : [];
                $achatIds = Schema::hasTable('achats')
                    ? DB::table('achats')->whereIn('point_de_vente_id', $siteIds)->pluck('id')->all() : [];
                $blIds = Schema::hasTable('bons_livraison')
                    ? DB::table('bons_livraison')->whereIn('point_de_vente_id', $siteIds)->pluck('id')->all() : [];
                $mouvementIds = Schema::hasTable('mouvements_stock')
                    ? DB::table('mouvements_stock')->whereIn('point_de_vente_id', $siteIds)->pluck('id')->all() : [];
                $ficheIds = Schema::hasTable('fiches_techniques')
                    ? DB::table('fiches_techniques')->where('entreprise_id', $entrepriseId)->pluck('id')->all() : [];
                $ordreIds = Schema::hasTable('ordres_production')
                    ? DB::table('ordres_production')->where('entreprise_id', $entrepriseId)->pluck('id')->all() : [];
                $immoIds = Schema::hasTable('immobilisations')
                    ? DB::table('immobilisations')->where('entreprise_id', $entrepriseId)->pluck('id')->all() : [];
                $produitIds = Schema::hasTable('produits')
                    ? DB::table('produits')->where('entreprise_id', $entrepriseId)->pluck('id')->all() : [];
                $rejetIds = Schema::hasTable('fne_rejets')
                    ? DB::table('fne_rejets')->where('entreprise_id', $entrepriseId)->pluck('id')->all() : [];

                // Lignes et dépendances des documents.
                $venteDetailIds = Schema::hasTable('vente_details')
                    ? DB::table('vente_details')->whereIn('vente_id', $venteIds)->pluck('id')->all() : [];
                $deleteIds('vente_detail_taxes', 'vente_detail_id', $venteDetailIds);
                $deleteIds('vente_taxes', 'vente_id', $venteIds);
                $deleteIds('vente_details', 'vente_id', $venteIds);
                $deleteIds('achat_details', 'achat_id', $achatIds);
                $deleteIds('bon_livraison_details', 'bon_livraison_id', $blIds);
                $deleteIds('mouvement_lots', 'mouvement_stock_id', $mouvementIds);
                $deleteIds('fiche_technique_details', 'fiche_technique_id', $ficheIds);
                $deleteIds('ordre_production_lignes', 'ordre_production_id', $ordreIds);
                $deleteIds('dotations_amortissement', 'immobilisation_id', $immoIds);
                $deleteIds('produit_taxes', 'produit_id', $produitIds);
                $deleteIds('portail_fne_demandes', 'rejet_id', $rejetIds);

                // Paiements liés aux ventes et achats : gérer les deux conventions
                // de nommage rencontrées dans les versions du schéma.
                foreach (['vente_paiements', 'paiements_ventes'] as $table) $deleteScoped($table);
                foreach (['achat_paiements', 'paiements_achats'] as $table) $deleteScoped($table);

                // Données opérationnelles avec rattachement direct à l'entreprise/site.
                foreach ([
                    'bons_livraison', 'ventes', 'achats', 'ecritures_comptables',
                    'operations', 'lettrages', 'tresorerie_journal', 'mouvements_stock',
                    'mouvement_lots', 'lots', 'stocks', 'transferts_stock',
                    'ordres_production', 'fiches_techniques', 'immobilisations',
                    'dotations_amortissement', 'consignations', 'fne_rejets',
                    'portail_fne_factures_recues', 'portail_fne_facture_recues_lignes', 'portail_fne_demandes',
                ] as $table) $deleteScoped($table);

                // Transferts de stock : les deux sites sont portés par des colonnes distinctes.
                if (Schema::hasTable('transferts_stock') && $siteIds !== []) {
                    $effaces['transferts_stock'] = DB::table('transferts_stock')
                        ->whereIn('point_de_vente_source_id', $siteIds)
                        ->orWhereIn('point_de_vente_destination_id', $siteIds)->delete();
                }

                // Discussions B2B où l'entreprise est l'une des deux parties.
                if (Schema::hasTable('b2b_negotiations')) {
                    $effaces['b2b_negotiations'] = DB::table('b2b_negotiations')
                        ->where('entreprise_client_id', $entrepriseId)
                        ->orWhere('entreprise_fournisseur_id', $entrepriseId)->delete();
                }

                // Catalogue produits, sans toucher aux catégories et paramètres.
                if (Schema::hasTable('produits') && Schema::hasColumn('produits', 'entreprise_id')) {
                    $effaces['produits'] = DB::table('produits')->where('entreprise_id', $entrepriseId)->delete();
                }

                return $effaces;
            });
        });
    }

    private function estCertifiee(Vente|Achat $piece): bool
    {
        return (bool) $piece->normalise || filled($piece->numero_fne) || filled($piece->signature_dgi);
    }

    /** Une pièce et tout ce qui en découle ; rend le nombre de pièces effacées. */
    private function purgerPiece(Vente|Achat $piece, int $entrepriseId): int
    {
        $effacees = 0;
        $reference = (string) $piece->numero_facture;

        // Les avoirs non certifiés de la pièce partent avec elle.
        $enfants = $piece instanceof Vente
            ? Vente::withoutGlobalScopes()->where('parent_id', $piece->id)->get()
            : Achat::withoutGlobalScopes()->where('parent_id', $piece->id)->get();
        foreach ($enfants as $enfant) {
            if (!$this->estCertifiee($enfant)) {
                $effacees += $this->purgerPiece($enfant, $entrepriseId);
            }
        }

        // Le stock revient à son niveau d'avant, puis les mouvements disparaissent.
        $morph = $piece->getMorphClass();
        $mouvements = MouvementStock::where(fn ($q) => $q->where(fn ($m) => $m->where('piece_type', $morph)->where('piece_id', $piece->id))
            ->orWhere(fn ($m) => $m->where('reference_document', $reference)->whereIn('point_de_vente_id', PointDeVente::where('entreprise_id', $entrepriseId)->pluck('id'))))
            ->get();
        foreach ($mouvements as $m) {
            if ($m->sous_type !== MouvementStock::CONTREPASSATION && !$m->contrepassePar()->exists()) {
                try {
                    \App\Modules\Admin\Services\StockService::contrePasser($m, ['reference' => $reference]);
                } catch (\Throwable) {
                    // Un article supprimé : rien à remettre.
                }
            }
        }
        MouvementStock::where(fn ($q) => $q->whereIn('id', $mouvements->pluck('id'))->orWhereIn('contrepasse_id', $mouvements->pluck('id')))->delete();

        // Les écritures et la trésorerie de la pièce.
        $operations = Operation::withoutGlobalScopes()->where('entreprise_id', $entrepriseId)->where('reference_document', $reference)->pluck('id');
        \App\Modules\Admin\Modeles\EcritureComptable::withoutGlobalScopes()->whereIn('operation_id', $operations)->delete();
        Operation::withoutGlobalScopes()->whereIn('id', $operations)->delete();
        TresorerieJournal::withoutGlobalScopes()->deLEntreprise($entrepriseId)->where('reference_document', $reference)->delete();

        if ($piece instanceof Vente) {
            foreach (VenteDetail::where('vente_id', $piece->id)->get() as $detail) {
                $detail->taxes()->delete();
            }
            if (Schema::hasTable('bons_livraison')) {
                $bl = DB::table('bons_livraison')->where('vente_id', $piece->id)->pluck('id');
                if (Schema::hasTable('bon_livraison_details')) {
                    DB::table('bon_livraison_details')->whereIn('bon_livraison_id', $bl)->delete();
                }
                DB::table('bons_livraison')->whereIn('id', $bl)->delete();
            }
            if (Schema::hasTable('propositions_stock') && Schema::hasColumn('propositions_stock', 'vente_id')) {
                DB::table('propositions_stock')->where('vente_id', $piece->id)->delete();
            }
            // Les pièces liées ou converties perdent seulement le lien.
            Vente::withoutGlobalScopes()->where('piece_liee_id', $piece->id)->update(['piece_liee_id' => null]);
            Vente::withoutGlobalScopes()->where('converti_en_id', $piece->id)->update(['converti_en_id' => null]);
            $piece->details()->delete();
            $piece->taxesPersonnalisees()->delete();
            $piece->rejets()->delete();
        } else {
            if (Schema::hasColumn('portail_fne_factures_recues', 'achat_id')) {
                DB::table('portail_fne_factures_recues')->where('achat_id', $piece->id)
                    ->update(['achat_id' => null, 'statut_rapprochement' => \App\Modules\Admin\Modeles\PortailFneFactureRecue::A_RAPPROCHER]);
            }
            $piece->details()->delete();
        }

        $piece->delete();

        return $effacees + 1;
    }

    /** Un produit, son stock, ses mouvements et ses taxes ; les lignes de factures gardent son nom. */
    private function purgerProduit(\App\Modules\Admin\Modeles\Produit $produit): void
    {
        foreach (['vente_details', 'achat_details'] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'produit_id')) {
                DB::table($table)->where('produit_id', $produit->id)->whereNull('libelle_virtuel')->update(['libelle_virtuel' => $produit->nom]);
                DB::table($table)->where('produit_id', $produit->id)->update(['produit_id' => null]);
            }
        }
        $mouvements = MouvementStock::where('produit_id', $produit->id)->pluck('id');
        if (Schema::hasTable('mouvement_lots')) {
            DB::table('mouvement_lots')->whereIn('mouvement_stock_id', $mouvements)->delete();
        }
        MouvementStock::whereIn('id', $mouvements)->delete();
        foreach (['stocks', 'lots', 'produit_taxes', 'propositions_stock'] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'produit_id')) {
                DB::table($table)->where('produit_id', $produit->id)->delete();
            }
        }
        $produit->forceDelete();
    }

    private function piecePeutEtrePurgee(Vente|Achat $piece): bool
    {
        if ((bool) $piece->normalise || filled($piece->numero_fne) || filled($piece->signature_dgi)) {
            return false;
        }

        $reference = (string) $piece->numero_facture;
        $morph = $piece->getMorphClass();
        $mouvementExiste = MouvementStock::where(function ($q) use ($reference, $morph, $piece) {
            $q->where('reference_document', $reference)
                ->orWhere(fn ($m) => $m->where('piece_type', $morph)->where('piece_id', $piece->id));
        })->exists();

        if (Operation::where('reference_document', $reference)->exists()
            || TresorerieJournal::where('reference_document', $reference)->exists()
            || $mouvementExiste) {
            return false;
        }

        if ($piece instanceof Vente) {
            return !$piece->avoirs()->exists()
                && !$piece->bonsLivraison()->exists()
                && !$piece->pieceLiee()->exists()
                && !$piece->convertiEn()->exists()
                && !$piece->parent()->exists();
        }

        if ((bool) $piece->declaree_par_fournisseur) {
            return false;
        }

        return !$piece->details()->where('quantite_receptionnee', '>', 0)->exists();
    }

    private function pointDeVenteEstVide(PointDeVente $site): bool
    {
        foreach (['ventes', 'achats', 'mouvements_stock', 'tresorerie_journal', 'utilisateurs', 'stocks', 'lots', 'bons_livraison'] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'point_de_vente_id')
                && DB::table($table)->where('point_de_vente_id', $site->id)->exists()) {
                return false;
            }
        }

        return true;
    }
}
