<?php

namespace App\Console\Commands;

use App\Mail\EnvoiCourriel;
use App\Mail\NouvellesFacturesFne;
use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\FneCredential;
use App\Modules\Admin\Services\AnnonceFacturesFneService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Le courriel des nouvelles factures FNE aux administrateurs (22/12/2026).
 *
 *   php artisan portail-fne:annoncer                    (le planificateur)
 *   php artisan portail-fne:annoncer --constat          (qui recevrait quoi ; n'envoie rien)
 *   php artisan portail-fne:annoncer --essai=moi@x.ci   (un exemple, à cette seule adresse)
 */
class AnnoncerFacturesFne extends Command
{
    protected $signature = 'portail-fne:annoncer
        {--constat : Montrer qui recevrait quoi, sans rien envoyer ni rien marquer}
        {--essai= : Envoyer un exemple à cette seule adresse}';

    protected $description = 'Prévient par courriel les administrateurs des nouvelles factures FNE, une fois par passage du robot';

    public function handle(AnnonceFacturesFneService $service): int
    {
        if ($this->option('essai') !== null) {
            return $this->essai(trim((string) $this->option('essai')));
        }

        if (! AnnonceFacturesFneService::enPlace()) {
            $this->warn('Migration à jouer : php artisan migrate --force');

            return $this->option('constat') ? self::FAILURE : self::SUCCESS;
        }

        if ($this->option('constat')) {
            return $this->constat($service);
        }

        foreach ($service->annoncer() as $r) {
            if ($r['total'] > 0) {
                $this->line(sprintf('%s : %d nouvelle(s) facture(s) FNE, %s (%d courriel(s) parti(s)).',
                    $r['entreprise'], $r['total'], $r['statut'], $r['envoyes']));
            }
        }

        return self::SUCCESS;
    }

    private function essai(string $adresse): int
    {
        if (! filter_var($adresse, FILTER_VALIDATE_EMAIL)) {
            $this->error('Adresse invalide.');

            return self::FAILURE;
        }

        $parti = EnvoiCourriel::envoyer($adresse, new NouvellesFacturesFne(
            new Entreprise(['nom' => 'ENTREPRISE EXEMPLE']), null,
            ['achats' => 8, 'ventes' => 3, 'avoirs_recus' => 1, 'avoirs_emis' => 0],
            AnnonceFacturesFneService::passageCourant() ?? now(), true
        ));
        $parti ? $this->info("Exemple envoyé à {$adresse}.") : $this->error('Non parti : voir storage/logs/laravel.log.');

        return $parti ? self::SUCCESS : self::FAILURE;
    }

    private function constat(AnnonceFacturesFneService $service): int
    {
        $motif = AnnonceFacturesFneService::motifEteint();
        $this->line('Lecture seule : rien n\'est envoyé, rien n\'est marqué.');
        $this->line('Courriels : ' . ($motif === null ? 'ALLUMÉS' : "éteints ({$motif})"));
        $this->line('Robot : ' . (config('selflow.portail_fne.scraper.actif') ? 'allumé' : 'éteint, donc aucun passage'));
        $this->line('Passages : ' . AnnonceFacturesFneService::heures()->implode(', '));
        $dernier = DB::table('portail_fne_annonces')->max('updated_at');
        $this->line('Dernier passage traité par le planificateur : ' . ($dernier ?? 'aucun encore'));

        $entreprises = Entreprise::query()
            ->whereIn('id', FneCredential::query()->where('telechargement_actif', true)->pluck('entreprise_id')->filter())
            ->orderBy('id')->get();

        $this->table(['N°', 'Entreprise', 'Compte depuis', 'À annoncer', 'Administrateurs prévenus'],
            $entreprises->map(fn (Entreprise $e) => [
                $e->id, $e->nom,
                AnnonceFacturesFneService::depuis($e)?->format('d/m/Y H:i') ?? 'aucun relevé',
                $service->nouvelles($e)->count(),
                AnnonceFacturesFneService::destinataires($e)->pluck('email')->implode(', ') ?: 'AUCUN',
            ])->all());

        return self::SUCCESS;
    }
}
