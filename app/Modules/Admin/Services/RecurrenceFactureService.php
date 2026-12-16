<?php

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Modeles\Achat;
use App\Modules\Admin\Modeles\RecurrenceFacture;
use App\Modules\Admin\Modeles\Vente;
use App\Support\Structure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Les récurrences (30/11/2026, propriétaire) : à la date prévue, la facture
 * est dupliquée en brouillon (rien n'est facturé ni envoyé à la DGI sans
 * validation), puis la date suivante est calculée.
 */
class RecurrenceFactureService
{
    /** Génère les brouillons dus ; rend le nombre créé. */
    public static function executer(?\Illuminate\Support\Carbon $aujourdhui = null): int
    {
        if (! Structure::aTable('recurrences_factures')) {
            return 0;
        }
        $jour = ($aujourdhui ?? now())->copy()->startOfDay();
        $crees = 0;

        RecurrenceFacture::where('active', true)->whereDate('prochaine_le', '<=', $jour)->orderBy('id')->each(function (RecurrenceFacture $r) use ($jour, &$crees) {
            // Plusieurs échéances manquées (serveur arrêté) : une par date due.
            $garde = 0;
            while ($r->active && $r->prochaine_le->lte($jour) && $garde++ < 24) {
                try {
                    $piece = $r->piece();
                    if (! $piece) {
                        $r->update(['active' => false]);
                        break;
                    }
                    $date = $r->prochaine_le->toDateString();
                    $piece instanceof Achat
                        ? DuplicationPieceService::brouillonDAchat($piece, $r->utilisateur_id, $date)
                        : DuplicationPieceService::brouillonDeVente($piece, $r->utilisateur_id, $date);
                    $crees++;

                    $suivante = $r->dateSuivante($r->prochaine_le);
                    $fin = $suivante === null || ($r->fin_le && $suivante->gt($r->fin_le));
                    $r->update([
                        'derniere_le'  => $date,
                        'generations'  => $r->generations + 1,
                        'prochaine_le' => $suivante ?? $r->prochaine_le,
                        'active'       => ! $fin,
                    ]);
                } catch (\Throwable $e) {
                    Log::warning('[récurrences] #' . $r->id . ' : ' . $e->getMessage());
                    break;
                }
            }
        });

        return $crees;
    }

    /** Les factures d'une période (et d'un tiers) que la duplication en lot reprend. */
    public static function piecesDuLot(\App\Modules\Admin\Modeles\DuplicationLot $lot): Collection
    {
        if ($lot->nature === 'achat') {
            return Achat::whereHas('pointDeVente', fn ($q) => $q->where('entreprise_id', $lot->entreprise_id))
                ->where('etape', 'Facture')->where(fn ($q) => $q->whereNull('type_facture')->orWhere('type_facture', '!=', 'avoir'))
                ->whereDate('date_achat', '>=', $lot->du)->whereDate('date_achat', '<=', $lot->au)
                ->when($lot->tiers_id, fn ($q) => $q->where('fournisseur_id', $lot->tiers_id))
                ->orderBy('date_achat')->orderBy('id')->get();
        }

        return Vente::whereHas('pointDeVente', fn ($q) => $q->where('entreprise_id', $lot->entreprise_id))
            ->where('etape', 'Facture')->where(fn ($q) => $q->whereNull('type_facture')->orWhere('type_facture', '!=', 'avoir'))
            ->where(fn ($q) => $q->whereNull('statut')->orWhere('statut', '!=', Vente::STATUT_ANNULEE))
            ->whereDate('date_vente', '>=', $lot->du)->whereDate('date_vente', '<=', $lot->au)
            ->when($lot->tiers_id, fn ($q) => $q->where('client_id', $lot->tiers_id))
            ->orderBy('date_vente')->orderBy('id')->get();
    }

    /** Exécute une duplication en lot : un brouillon par facture de la période. */
    public static function executerLot(\App\Modules\Admin\Modeles\DuplicationLot $lot): int
    {
        $date = ($lot->date_brouillons ?? $lot->executer_le ?? now())->toDateString();
        // Le même décalage pour tout le lot : du mois de la période à celui
        // des brouillons (« les factures d'octobre » pour novembre : +1).
        $decalage = DuplicationPieceService::decalageEnMois($lot->du, $date);
        $crees = 0;
        foreach (self::piecesDuLot($lot) as $piece) {
            try {
                $piece instanceof Achat
                    ? DuplicationPieceService::brouillonDAchat($piece, $lot->utilisateur_id, $date, $decalage)
                    : DuplicationPieceService::brouillonDeVente($piece, $lot->utilisateur_id, $date, $decalage);
                $crees++;
            } catch (\Throwable $e) {
                Log::warning('[duplication en lot] #' . $lot->id . ' pièce ' . $piece->numero_facture . ' : ' . $e->getMessage());
            }
        }
        $lot->update(['statut' => 'faite', 'crees' => $crees, 'faite_le' => now()]);

        return $crees;
    }

    /** Les duplications en lot dont la date est arrivée. */
    public static function executerLesLots(?\Illuminate\Support\Carbon $aujourdhui = null): int
    {
        if (! Structure::aTable('duplications_lot')) {
            return 0;
        }
        $n = 0;
        foreach (\App\Modules\Admin\Modeles\DuplicationLot::where('statut', 'programmee')->whereDate('executer_le', '<=', ($aujourdhui ?? now())->toDateString())->get() as $lot) {
            $n += self::executerLot($lot);
        }

        return $n;
    }

    /**
     * Les factures qui reviennent le plus : même client (ou fournisseur) et
     * mêmes articles, sur les douze derniers mois.
     */
    public static function lesPlusRecurrentes(int $entrepriseId, string $nature, int $limite = 15): Collection
    {
        $depuis = now()->subYear()->startOfDay();

        if ($nature === 'achat') {
            $pieces = Achat::with(['details:id,achat_id,produit_id,libelle_virtuel', 'fournisseur:id,nom'])
                ->whereHas('pointDeVente', fn ($q) => $q->where('entreprise_id', $entrepriseId))
                ->where('etape', 'Facture')->where('date_achat', '>=', $depuis)
                ->latest('date_achat')->limit(2000)->get();
            $tiers = fn ($p) => $p->fournisseur_id ? 'f' . $p->fournisseur_id : 'x';
            $nomTiers = fn ($p) => $p->fournisseur->nom ?? 'Sans fournisseur';
            $dateDe = fn ($p) => $p->date_achat;
        } else {
            $pieces = Vente::with(['details:id,vente_id,produit_id,libelle_virtuel', 'client:id,nom'])
                ->whereHas('pointDeVente', fn ($q) => $q->where('entreprise_id', $entrepriseId))
                ->where('etape', 'Facture')->where(fn ($q) => $q->whereNull('type_facture')->orWhere('type_facture', '!=', 'avoir'))
                ->where(fn ($q) => $q->whereNull('statut')->orWhere('statut', '!=', Vente::STATUT_ANNULEE))
                ->where('date_vente', '>=', $depuis)
                ->latest('date_vente')->limit(2000)->get();
            $tiers = fn ($p) => $p->client_id ? 'c' . $p->client_id : 'x';
            $nomTiers = fn ($p) => $p->client->nom ?? 'Client de passage';
            $dateDe = fn ($p) => $p->date_vente;
        }

        return $pieces->groupBy(function ($p) use ($tiers) {
            $articles = $p->details->map(fn ($d) => $d->produit_id ? 'p' . $d->produit_id : 'l' . mb_strtolower(trim((string) $d->libelle_virtuel)))
                ->unique()->sort()->implode(',');

            return $tiers($p) . '|' . $articles;
        })->filter(fn ($g) => $g->count() >= 2)
            ->map(fn ($g) => (object) [
                'derniere' => $g->first(),
                'tiers'    => $nomTiers($g->first()),
                'nombre'   => $g->count(),
                'moyenne'  => round($g->avg(fn ($p) => (float) $p->montant_ttc)),
                'premiere_le' => $dateDe($g->last()),
                'derniere_le' => $dateDe($g->first()),
            ])
            ->sortByDesc('nombre')->take($limite)->values();
    }
}
