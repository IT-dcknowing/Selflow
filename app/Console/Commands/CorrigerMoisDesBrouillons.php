<?php

namespace App\Console\Commands;

use App\Modules\Admin\Modeles\BrouillonAchat;
use App\Modules\Admin\Modeles\BrouillonVente;
use App\Modules\Admin\Services\DuplicationPieceService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Correction ciblée (30/11/2026, propriétaire) : les brouillons créés avant
 * que le mois des libellés n'avance gardent « octobre ». Chaque libellé
 * reprend le mois de la date du brouillon (« Honoraires d'octobre 2026 » sur
 * un brouillon du 30/11/2026 → « Honoraires de novembre 2026 »).
 *
 *     php artisan selflow:corriger-mois-brouillons            (aperçu)
 *     php artisan selflow:corriger-mois-brouillons --appliquer
 *     php artisan selflow:corriger-mois-brouillons --entreprise="DC-KNOWING CGA" --appliquer
 *
 * Seul un mois antérieur avance ; rien ne recule.
 */
class CorrigerMoisDesBrouillons extends Command
{
    protected $signature = 'selflow:corriger-mois-brouillons {--entreprise= : nom de l\'entreprise (ou son numéro)} {--appliquer : écrire les corrections}';

    protected $description = 'Met le mois des libellés des brouillons sur celui de leur date.';


    public function handle(): int
    {
        // L'entreprise par son nom (30/11/2026, propriétaire) : pas besoin
        // d'aller chercher son numéro en base.
        $entrepriseId = null;
        if (filled($this->option('entreprise'))) {
            $saisie = trim((string) $this->option('entreprise'));
            $trouvees = ctype_digit($saisie)
                ? \App\Modules\Admin\Modeles\Entreprise::whereKey((int) $saisie)->get(['id', 'nom'])
                : \App\Modules\Admin\Modeles\Entreprise::whereRaw('LOWER(TRIM(nom)) = ?', [mb_strtolower($saisie)])->get(['id', 'nom']);
            if ($trouvees->isEmpty() && ! ctype_digit($saisie)) {
                $trouvees = \App\Modules\Admin\Modeles\Entreprise::where('nom', 'like', '%' . $saisie . '%')->get(['id', 'nom']);
            }
            if ($trouvees->count() !== 1) {
                $this->error($trouvees->isEmpty() ? "Aucune entreprise ne s'appelle « {$saisie} »." : "Plusieurs entreprises correspondent à « {$saisie} » : précisez le nom.");
                $this->table(['N°', 'Entreprise'], $trouvees->map(fn ($e) => [$e->id, $e->nom])->all());

                return self::FAILURE;
            }
            $entrepriseId = (int) $trouvees->first()->id;
            $this->info('Entreprise : ' . $trouvees->first()->nom);
        }

        $lignes = [];
        $nombre = 0;

        foreach ([[BrouillonVente::class, 'panier', 'nom', 'date_vente'], [BrouillonAchat::class, 'lignes', 'libelle_virtuel', 'date_achat']] as [$classe, $cleLignes, $cleLibelle, $cleDate]) {
            $filtre = $entrepriseId;
            if (! \App\Support\Structure::aTable((new $classe)->getTable())) {
                continue;
            }
            $classe::query()->when($filtre, fn ($q) => $q->where('entreprise_id', $filtre))
                ->orderBy('id')->each(function ($brouillon) use ($cleLignes, $cleLibelle, $cleDate, &$lignes, &$nombre) {
                    $donnees = (array) $brouillon->donnees;
                    $cible = Carbon::parse($donnees[$cleDate] ?? $brouillon->updated_at);
                    $change = false;
                    foreach ((array) ($donnees[$cleLignes] ?? []) as $k => $ligne) {
                        $avant = trim((string) ($ligne[$cleLibelle] ?? ''));
                        if ($avant === '') {
                            continue;
                        }
                        $apres = $this->versLeMois($avant, $cible);
                        if ($apres !== $avant) {
                            $donnees[$cleLignes][$k][$cleLibelle] = $apres;
                            $lignes[] = [$brouillon->id, mb_strimwidth($brouillon->libelle ?? '', 0, 30, '…'), mb_strimwidth($avant, 0, 50, '…'), mb_strimwidth($apres, 0, 50, '…')];
                            $change = true;
                        }
                    }
                    if ($change) {
                        $nombre++;
                        if ($this->option('appliquer')) {
                            $brouillon->forceFill(['donnees' => $donnees])->save();
                        }
                    }
                });
        }

        $this->table(['Brouillon', 'Client / fournisseur', 'Avant', 'Après'], $lignes);
        if (! $this->option('appliquer')) {
            $this->warn($nombre . ' brouillon(s) à corriger. Rien n\'est écrit : relancez avec --appliquer.');

            return self::SUCCESS;
        }
        $this->info($nombre . ' brouillon(s) corrigé(s).');

        return self::SUCCESS;
    }

    private function versLeMois(string $libelle, Carbon $cible): string
    {
        return DuplicationPieceService::versLeMoisDe($libelle, $cible);
    }
}
