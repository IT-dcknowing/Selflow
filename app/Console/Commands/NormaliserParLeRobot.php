<?php

namespace App\Console\Commands;

use App\Modules\Admin\Modeles\NormalisationRobot;
use App\Modules\Admin\Services\NormalisationParRobotService;
use App\Modules\Admin\Services\ScraperPortailFneService;
use Illuminate\Console\Command;

/**
 * La normalisation par le robot (30/11/2026) : lit ce que le robot a rendu,
 * puis le relance pour chaque login qui a des factures en attente.
 *
 *     php artisan portail-fne:normaliser-robot
 */
class NormaliserParLeRobot extends Command
{
    protected $signature = 'portail-fne:normaliser-robot {--sans-lancer : seulement lire les résultats}';

    protected $description = 'Normalisation par le robot du portail FNE : résultats, puis lancement des demandes en attente.';

    public function handle(): int
    {
        $lus = NormalisationParRobotService::importerResultats();
        $liens = NormalisationParRobotService::completerLesLiens();
        $this->line("{$lus} résultat(s) lu(s), {$liens} lien(s) de vérification complété(s).");

        if ($this->option('sans-lancer') || ! NormalisationParRobotService::actif()) {
            return self::SUCCESS;
        }

        $logins = NormalisationRobot::where('statut', 'en_attente')->distinct()->pluck('login');
        foreach ($logins as $login) {
            $this->line($login . ' : ' . (ScraperPortailFneService::lancerNormalisation($login) ? 'robot lancé' : 'non lancé (voir le journal)'));
        }

        return self::SUCCESS;
    }
}
