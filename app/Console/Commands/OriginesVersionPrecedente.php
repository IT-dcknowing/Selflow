<?php

namespace App\Console\Commands;

use App\Modules\Admin\Modeles\Achat;
use App\Modules\Admin\Modeles\PortailFneFactureOrigine;
use App\Modules\Admin\Modeles\PortailFneFactureRecue;
use App\Modules\Admin\Modeles\PortailFneImport;
use App\Modules\Admin\Modeles\Vente;
use App\Modules\Admin\Services\OriginesDesAvoirsService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Ce que la version du 16/12/2026 (commit 350b39e6) a fait entrer dans le
 * relevé comme factures d'origine d'années antérieures, et le moyen de le
 * défaire.
 *
 *   php artisan portail-fne:origines-version-precedente            constate, ne change rien
 *   php artisan portail-fne:origines-version-precedente --defaire  range en référence seule
 *
 * Cette version rangeait les factures d'origine de 2025 dans le relevé :
 * elles pouvaient devenir des ventes ou des achats de 2025, avec leurs
 * écritures. Le propriétaire veut un simple rattachement.
 *
 * --defaire ne touche qu'aux pièces restées dans le relevé, sans vente, sans
 * achat et sans écriture : elles passent dans `portail_fne_factures_origines`
 * (référence seule) et sortent du relevé. Une pièce déjà devenue vente ou
 * achat, ou passée en écriture, est seulement listée : la défaire se décide
 * avec le propriétaire.
 */
class OriginesVersionPrecedente extends Command
{
    protected $signature = 'portail-fne:origines-version-precedente {--defaire : range en référence seule les pièces non intégrées}';

    protected $description = 'Constate (et défait sur demande) les factures d\'origine entrées dans le relevé par la version du 16/12/2026.';

    public function handle(): int
    {
        $imports = PortailFneImport::where('type', 'origines')->pluck('id');
        $pieces = $imports->isEmpty() ? collect() : PortailFneFactureRecue::whereIn('import_id', $imports)->get();

        $this->line($imports->count() . ' relevé(s) de factures d\'origine, ' . $pieces->count() . ' pièce(s) entrée(s) dans le relevé.');
        if ($pieces->isEmpty()) {
            $this->info('Rien n\'est entré par la version précédente : rien à défaire.');

            return self::SUCCESS;
        }

        $libres = collect();
        foreach ($pieces as $piece) {
            $vente = $piece->liste_portail === 'issued'
                ? Vente::where('numero_fne', $piece->reference)->first(['id', 'numero_facture', 'date_vente'])
                : null;
            $achat = $piece->achat_id ? Achat::find($piece->achat_id, ['id', 'numero_facture_fournisseur']) : null;
            $etat = match (true) {
                $vente !== null => "devenue la vente {$vente->numero_facture} (avec ses écritures)",
                $achat !== null => "devenue l'achat #{$achat->id} (avec ses écritures)",
                $piece->operation_id !== null => 'passée en écriture comme facture reçue',
                default => 'dans le relevé, sans vente, sans achat, sans écriture',
            };
            $this->line(sprintf('  %s  %s  %s  %s', $piece->reference, $piece->date_facture?->format('d/m/Y') ?? '?', $piece->liste_portail, $etat));
            if (! $vente && ! $achat && $piece->operation_id === null) {
                $libres->push($piece);
            }
        }

        if (! $this->option('defaire')) {
            $this->line('Rien n\'a été changé. Relancez avec --defaire pour ranger en référence seule les ' . $libres->count() . ' pièce(s) non intégrée(s).');

            return self::SUCCESS;
        }
        if (! OriginesDesAvoirsService::tableEnPlace()) {
            $this->error('La table portail_fne_factures_origines manque : lancez d\'abord php artisan migrate.');

            return self::FAILURE;
        }

        foreach ($libres as $piece) {
            DB::transaction(function () use ($piece) {
                PortailFneFactureOrigine::updateOrCreate(
                    ['login' => $piece->login, 'reference' => $piece->reference],
                    [
                        'entreprise_id' => $piece->entreprise_id, 'liste_portail' => $piece->liste_portail,
                        'date_facture' => $piece->date_facture, 'montant_ht' => (float) $piece->montant_ht,
                        'montant_tva' => (float) $piece->montant_tva, 'montant_ttc' => (float) $piece->montant_ttc,
                        'tiers_nom' => $piece->emetteur_nom, 'tiers_ncc' => $piece->emetteur_ncc,
                        'contenu_brut' => $piece->contenu_brut,
                    ]
                );
                $piece->lignes()->delete();
                $piece->delete();
            });
        }
        $this->info($libres->count() . ' pièce(s) rangée(s) en référence seule et sorties du relevé.');

        return self::SUCCESS;
    }
}
