<?php

namespace App\Console\Commands;

use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\PointDeVente;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Chaque point de vente voit ses articles, et seulement les siens
 * (08/12/2026, HEIBN : le dépôt de Mbatto, créé le jour même, affichait les
 * 71 articles d'Abengourou).
 *
 * La création d'un site posait une fiche de stock RÉFÉRENCÉE pour chaque
 * article de l'entreprise. Cette commande retire du site les articles qui n'y
 * ont jamais servi — aucune quantité, aucun mouvement — et qui servent
 * ailleurs. Rien n'est supprimé : la fiche reste, non référencée, et
 * l'article réapparaît au premier mouvement sur le site.
 *
 *     php artisan selflow:isoler-points-de-vente --entreprise="HEIBN"               (aperçu)
 *     php artisan selflow:isoler-points-de-vente --entreprise="HEIBN" --appliquer
 */
class IsolerLesPointsDeVente extends Command
{
    protected $signature = 'selflow:isoler-points-de-vente {--entreprise= : nom ou numéro de l\'entreprise} {--appliquer : retirer les articles des sites où ils n\'ont jamais servi}';

    protected $description = 'Retire de chaque point de vente les articles qui n\'y ont jamais servi et qui appartiennent à un autre site.';

    public function handle(): int
    {
        $saisie = trim((string) $this->option('entreprise'));
        $entreprise = $saisie === '' ? null : (ctype_digit($saisie) ? Entreprise::find((int) $saisie)
            : (Entreprise::whereRaw('LOWER(TRIM(nom)) = ?', [mb_strtolower($saisie)])->first() ?? Entreprise::where('nom', 'like', '%' . $saisie . '%')->first()));
        if (! $entreprise) {
            $this->error('Précisez --entreprise="NOM" (entreprise introuvable).');

            return self::FAILURE;
        }
        $sites = PointDeVente::where('entreprise_id', $entreprise->id)->orderBy('id')->get();
        $this->info("Entreprise #{$entreprise->id} {$entreprise->nom} — {$sites->count()} point(s) de vente");
        if ($sites->count() < 2) {
            $this->line('Un seul point de vente : tout le catalogue lui appartient, rien à faire.');

            return self::SUCCESS;
        }

        $lignes = [];
        $total = 0;
        foreach ($sites as $site) {
            $requete = $this->aRetirer($site);
            $nombre = (clone $requete)->count();
            $exemples = (clone $requete)->join('produits', 'produits.id', '=', 'stocks.produit_id')->limit(3)->pluck('produits.nom')->implode(', ');
            $gardes = DB::table('stocks')->where('point_de_vente_id', $site->id)->where('reference', true)->count() - $nombre;
            $lignes[] = [$site->id, $site->nom, $gardes, $nombre, $exemples ?: '—'];
            $total += $nombre;
            if ($this->option('appliquer') && $nombre > 0) {
                DB::table('stocks')->whereIn('id', (clone $requete)->pluck('stocks.id'))->update(['reference' => false, 'updated_at' => now()]);
            }
        }
        $this->table(['#', 'Point de vente', 'Articles gardés', 'À retirer', 'Exemples'], $lignes);
        $this->info($this->option('appliquer') ? "{$total} article(s) retiré(s) des sites où ils n'avaient jamais servi." : "{$total} article(s) à retirer. Aperçu seulement : relancez avec --appliquer.");

        return self::SUCCESS;
    }

    /** Les fiches référencées du site, vides, sans mouvement sur le site, d'un article qui sert ailleurs. */
    private function aRetirer(PointDeVente $site)
    {
        return DB::table('stocks')
            ->where('stocks.point_de_vente_id', $site->id)
            ->where('stocks.reference', true)
            ->where('stocks.quantite_disponible', 0)
            ->whereNotExists(fn ($q) => $q->from('mouvements_stock')->whereColumn('mouvements_stock.produit_id', 'stocks.produit_id')
                ->where('mouvements_stock.point_de_vente_id', $site->id))
            ->whereExists(fn ($q) => $q->from('stocks as ailleurs')->whereColumn('ailleurs.produit_id', 'stocks.produit_id')
                ->where('ailleurs.point_de_vente_id', '!=', $site->id)
                ->where(fn ($w) => $w->where('ailleurs.quantite_disponible', '!=', 0)
                    ->orWhereExists(fn ($m) => $m->from('mouvements_stock')->whereColumn('mouvements_stock.produit_id', 'ailleurs.produit_id')
                        ->whereColumn('mouvements_stock.point_de_vente_id', 'ailleurs.point_de_vente_id'))));
    }
}
