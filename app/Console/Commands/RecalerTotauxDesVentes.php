<?php

namespace App\Console\Commands;

use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\TresorerieJournal;
use App\Modules\Admin\Modeles\Vente;
use App\Modules\Admin\Services\ComptabiliteService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Recalage (02/12/2026, propriétaire) : « pour la même facture, la FNE et
 * Selflow n'ont pas les mêmes données ». Les brouillons passés en facture
 * calculaient le total avec 18 % de TVA quand la ligne, elle, suivait le
 * régime de l'entreprise (TEE : 0 %). La FNE, qui lit les lignes, a certifié
 * 150 000 F ; Selflow affichait 177 000 F.
 *
 * Pour chaque vente dont l'en-tête ne correspond pas à ses lignes :
 *   - TVA et TTC refaits depuis les lignes (remise globale appliquée) ;
 *   - l'encaissement qui dépasse le nouveau net à payer est ramené à ce net
 *     (le duplicata encaissait d'office le total erroné) ;
 *   - les écritures de la pièce sont contre-passées puis refaites.
 * Les lignes, le numéro FNE et tout ce que la DGI a certifié restent intacts.
 *
 *     php artisan selflow:recaler-totaux-ventes --entreprise="DC-KNOWING CGA"              (aperçu)
 *     php artisan selflow:recaler-totaux-ventes --entreprise="DC-KNOWING CGA" --appliquer
 */
class RecalerTotauxDesVentes extends Command
{
    protected $signature = 'selflow:recaler-totaux-ventes
        {--entreprise= : nom de l\'entreprise (ou son numéro)}
        {--depuis= : ventes datées à partir de ce jour (AAAA-MM-JJ)}
        {--numeros= : numéros de facture à recaler, séparés par des virgules}
        {--appliquer : écrire les corrections}';

    protected $description = 'Refait TVA et TTC des ventes depuis leurs lignes, comme la FNE les a certifiées.';

    public function handle(): int
    {
        $saisie = trim((string) $this->option('entreprise'));
        $entreprise = $saisie === '' ? null
            : (ctype_digit($saisie) ? Entreprise::find((int) $saisie)
                : (Entreprise::whereRaw('LOWER(TRIM(nom)) = ?', [mb_strtolower($saisie)])->first() ?? Entreprise::where('nom', 'like', '%' . $saisie . '%')->first()));
        if (! $entreprise) {
            $this->error('Précisez --entreprise="NOM" (entreprise introuvable).');

            return self::FAILURE;
        }
        $this->info('Entreprise : ' . $entreprise->nom);

        $numeros = array_values(array_filter(array_map('trim', explode(',', (string) $this->option('numeros')))));
        $ventes = Vente::withoutGlobalScopes()->with(['details', 'client', 'pointDeVente.entreprise'])
            ->whereHas('pointDeVente', fn ($q) => $q->where('entreprise_id', $entreprise->id))
            ->where('etape', 'Facture')
            ->when($this->option('depuis'), fn ($q, $d) => $q->where('date_vente', '>=', $d))
            ->when($numeros, fn ($q) => $q->whereIn('numero_facture', $numeros))
            ->orderBy('id')->get()
            ->map(fn (Vente $v) => [$v, self::totauxDesLignes($v)])
            ->filter(fn ($p) => $p[1] !== null && (abs($p[1]['tva'] - (float) $p[0]->montant_tva) > 1 || abs($p[1]['ttc'] - (float) $p[0]->montant_ttc) > 1))
            ->values();

        if ($ventes->isEmpty()) {
            $this->info('Toutes les ventes ont un total conforme à leurs lignes.');

            return self::SUCCESS;
        }

        $f = fn ($n) => number_format((float) $n, 0, ',', ' ');
        $this->table(['Facture', 'Client', 'HT', 'TVA actuelle', 'TVA juste', 'TTC actuel', 'TTC juste', 'Encaissé', 'Net juste', 'FNE'],
            $ventes->map(function ($p) use ($f) {
                [$v, $t] = $p;
                $net = $t['ttc'] + (float) ($v->montant_autres_taxes ?? 0) + (float) $v->timbre_quittance;

                return [$v->numero_facture, mb_strimwidth($v->client?->nom ?? 'Passage', 0, 26, '…'), $f($v->montant_ht), $f($v->montant_tva), $f($t['tva']),
                    $f($v->montant_ttc), $f($t['ttc']), $f($v->montant_paye), $f($net), $v->numero_fne ?: '—'];
            })->all());
        $this->info($ventes->count() . ' vente(s) à recaler.');

        if (! $this->option('appliquer')) {
            $this->line('Aperçu seulement. Relancez avec --appliquer pour corriger.');

            return self::SUCCESS;
        }

        foreach ($ventes as [$vente, $totaux]) {
            DB::transaction(function () use ($vente, $totaux) {
                $vente->forceFill(['montant_tva' => $totaux['tva'], 'montant_ttc' => $totaux['ttc']])->save();
                $vente->refresh();

                // L'encaissement ne dépasse pas ce qui est dû.
                $net = round((float) $vente->montant_ttc + (float) ($vente->montant_autres_taxes ?? 0) + (float) $vente->timbre_quittance, 2);
                $paye = (float) $vente->montant_paye;
                if ($paye - $net > 1) {
                    $exces = $paye - $net;
                    foreach ($vente->paiements()->orderByDesc('id')->get() as $p) {
                        if ($exces <= 0) {
                            break;
                        }
                        $retrait = min($exces, (float) $p->montant_entree);
                        $p->forceFill(['montant_entree' => (float) $p->montant_entree - $retrait, 'solde_resultat' => (float) $p->solde_resultat - $retrait])->save();
                        $exces -= $retrait;
                    }
                    $paye = (float) $vente->paiements()->sum('montant_entree');
                }
                if ((float) $vente->montant_recu > $net + 1) {
                    $vente->forceFill(['montant_recu' => $net])->save();
                }
                if ($vente->type_facture !== 'avoir') {
                    $vente->forceFill(['statut' => $paye <= 0 ? 'Crédit' : ($paye + 1 >= $net ? 'Payé' : 'Avance')])->save();
                }

                // Les écritures suivent la pièce juste.
                if ($vente->type_facture !== 'avoir') {
                    ComptabiliteService::contrePasserLaVente($vente);
                    $dernier = $vente->paiements()->orderByDesc('id')->first();
                    ComptabiliteService::genererEcrituresVente(
                        $vente,
                        $paye,
                        (string) $vente->mode_paiement,
                        $vente->date_vente?->toDateString(),
                        $dernier?->moyen_bancaire ?? $vente->moyen_bancaire,
                        $dernier?->reference_paiement
                    );
                }
            });
            $this->line('  ' . $vente->numero_facture . ' : TVA ' . number_format($totaux['tva'], 0, ',', ' ') . ' F, TTC ' . number_format($totaux['ttc'], 0, ',', ' ') . ' F.');
        }
        $this->info('Recalage terminé.');

        return self::SUCCESS;
    }

    /**
     * Les totaux tels que la FNE les calcule : TVA des lignes, remise globale
     * appliquée ; TTC = HT net + TVA.
     *
     * @return array{tva: float, ttc: float}|null
     */
    public static function totauxDesLignes(Vente $v): ?array
    {
        if ($v->details->isEmpty()) {
            return null;
        }
        $htBrut = (float) $v->details->sum(fn ($d) => (float) $d->quantite * (float) $d->prix_unitaire * (1 - (float) $d->remise_taux / 100));
        if ($htBrut <= 0) {
            return null;
        }
        $htNet = max(0, $htBrut - (float) ($v->remise ?? 0));
        $ratio = $htNet / $htBrut;
        $tva = round((float) $v->details->sum('montant_tva') * $ratio, 2);

        return ['tva' => $tva, 'ttc' => round($htNet + $tva, 2)];
    }
}
