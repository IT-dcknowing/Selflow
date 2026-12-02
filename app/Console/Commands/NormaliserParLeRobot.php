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

        // Ce qui attend depuis trop longtemps passe en échec, avec sa raison.
        $expirees = NormalisationParRobotService::surveiller();
        if ($expirees) {
            $this->line("{$expirees} demande(s) sans réponse passée(s) en échec.");
        }

        $logins = NormalisationRobot::where('statut', 'en_attente')->distinct()->pluck('login');
        foreach ($logins as $login) {
            $lance = ScraperPortailFneService::lancerNormalisation($login);
            $this->line($login . ' : ' . ($lance ? 'robot lancé' : 'non lancé — ' . (ScraperPortailFneService::$raisonNonLancement ?? 'voir le journal')));
            // Rien ne changera tant que la cause demeure : la pièce le dit
            // tout de suite au lieu d'attendre.
            if (! $lance && ScraperPortailFneService::$raisonNonLancement) {
                if (ScraperPortailFneService::$nonLancementDefinitif) {
                    NormalisationParRobotService::surveiller(ScraperPortailFneService::$raisonNonLancement, $login, true);
                } else {
                    NormalisationRobot::where('statut', 'en_attente')->where('login', $login)
                        ->update(['message' => 'Robot non lancé : ' . ScraperPortailFneService::$raisonNonLancement . '.']);
                }
            }
        }

        return self::SUCCESS;
    }
}
