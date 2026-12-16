<?php

namespace App\Console\Commands;

use App\Modules\Admin\Services\FileDuRobotService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

/**
 * La veille du robot du portail, sans planificateur (15/12/2026).
 *
 * La crontab du serveur ne lance pas le planificateur de Selflow : la file
 * des relevés n'avançait pas (seule la fiche partait), et les fichiers
 * déposés n'étaient jamais importés — d'où « Achats 0 ». Cette commande,
 * lancée en arrière-plan dès qu'un relevé entre en file, fait chaque minute
 * ce que le planificateur aurait fait : avancer la file, importer ce que le
 * robot a déposé. Elle s'arrête quand tout est fini.
 */
class VeillerLeRobot extends Command
{
    protected $signature = 'portail-fne:veiller {--minutes=120 : durée maximale}';

    protected $description = 'Fait avancer la file du robot et importe les relevés déposés, sans attendre le planificateur.';

    public function handle(): int
    {
        $fin = time() + 60 * max(1, (int) $this->option('minutes'));
        $calme = 0;

        while (time() < $fin) {
            FileDuRobotService::avancer();
            foreach (['portail-fne:importer', 'portail-fne:importer-ventes', 'portail-fne:importer-achats', 'portail-fne:importer-avoirs', 'portail-fne:importer-origines'] as $import) {
                try {
                    Artisan::call($import);
                } catch (\Throwable $e) {
                    $this->warn($import . ' : ' . $e->getMessage());
                }
            }

            // Plus rien en file ni au navigateur pendant 5 minutes : fini.
            $calme = (FileDuRobotService::file() === [] && ! FileDuRobotService::navigateurOccupe()) ? $calme + 1 : 0;
            if ($calme >= 5) {
                break;
            }
            sleep(60);
        }

        Cache::forget('arriere-plan:veille-robot');

        return self::SUCCESS;
    }
}
