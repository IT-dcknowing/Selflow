<?php

namespace App\Console\Commands;

use App\Modules\Admin\Controleurs\FneDashboardControleur;
use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\Vente;
use Illuminate\Console\Command;

/**
 * Contrôle (02/12/2026, propriétaire) : « on transfère les bonnes données à
 * la FNE, mais notre logiciel n'a pas les bonnes ». Compare, facture par
 * facture normalisée, ce que Selflow affiche et ce que la DGI a certifié.
 * Ne modifie rien.
 *
 *     php artisan selflow:controler-factures-fne --entreprise="DC-KNOWING CGA"
 *     php artisan selflow:controler-factures-fne --entreprise="DC-KNOWING CGA" --tout
 */
class ControlerFacturesFne extends Command
{
    protected $signature = 'selflow:controler-factures-fne
        {--entreprise= : nom de l\'entreprise (ou son numéro)}
        {--depuis= : factures datées à partir de ce jour (AAAA-MM-JJ)}
        {--tout : afficher aussi les factures sans écart}';

    protected $description = 'Compare les montants de Selflow et ceux certifiés par la DGI, sans rien modifier.';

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
        $this->info('Entreprise : ' . $entreprise->nom . ' — régime ' . ($entreprise->regime_imposition ?: '?'));

        $f = fn ($n) => $n === null ? '—' : number_format((float) $n, 0, ',', ' ');
        $lignes = [];
        $ecarts = 0;
        Vente::withoutGlobalScopes()->with(['client', 'details', 'pointDeVente.entreprise'])
            ->whereHas('pointDeVente', fn ($q) => $q->where('entreprise_id', $entreprise->id))
            ->where('etape', 'Facture')->where('normalise', true)
            ->when($this->option('depuis'), fn ($q, $d) => $q->where('date_vente', '>=', $d))
            ->orderBy('date_vente')->orderBy('id')
            ->each(function (Vente $v) use (&$lignes, &$ecarts, $f) {
                $tvaLignes = FneDashboardControleur::tvaDeLaVente($v);
                $especesSelflow = (bool) preg_match('/^(esp|caisse)/i', (string) $v->mode_paiement);
                $problemes = [];
                if ($v->fne_montant_ttc !== null && abs((float) $v->fne_montant_ttc - (float) $v->montant_ttc) > 1
                    && abs((float) $v->fne_montant_ttc - (float) $v->montant_ttc - (float) $v->fne_timbre_fiscal) > 1) {
                    $problemes[] = 'TTC';
                }
                if ($v->fne_montant_tva !== null && abs((float) $v->fne_montant_tva - $tvaLignes) > 1) {
                    $problemes[] = 'TVA';
                }
                if (abs((float) $v->montant_tva - $tvaLignes) > 1) {
                    $problemes[] = 'TVA en-tête ≠ lignes';
                }
                if ((float) $v->fne_timbre_fiscal > 0 && ! $especesSelflow) {
                    $problemes[] = 'certifiée en espèces (timbre) alors que Selflow dit « ' . $v->mode_paiement . ' »';
                }
                // Une facture annulée par un avoir certifié n'est plus un écart :
                // la DGI détient aussi l'avoir qui la défait.
                $avoir = $problemes ? Vente::withoutGlobalScopes()->where('parent_id', $v->id)->where('type_facture', 'avoir')
                    ->where('normalise', true)->value('numero_facture') : null;
                if ($avoir) {
                    $problemes = ['annulée par l\'avoir certifié ' . $avoir];
                } elseif ($problemes) {
                    $ecarts++;
                }
                if ($problemes || $this->option('tout')) {
                    $lignes[] = [$v->numero_facture, $v->date_vente?->format('d/m/Y'), mb_strimwidth($v->client?->nom ?? 'Passage', 0, 26, '…'),
                        $f($v->montant_ht), $f($tvaLignes), $f($v->montant_ttc), $f($v->fne_montant_tva), $f($v->fne_montant_ttc), $f($v->fne_timbre_fiscal),
                        mb_strimwidth((string) $v->mode_paiement, 0, 20, '…'), $problemes ? implode(' ; ', $problemes) : 'ok'];
                }
            });

        $this->table(['Facture', 'Date', 'Client', 'HT', 'TVA lignes', 'TTC', 'TVA DGI', 'TTC DGI', 'Timbre DGI', 'Mode Selflow', 'Écart'], $lignes);
        $this->info($ecarts . ' facture(s) avec un écart. Rien n\'a été modifié.');

        return self::SUCCESS;
    }
}
