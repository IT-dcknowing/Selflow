<?php

namespace App\Console\Commands;

use App\Modules\Admin\Services\FileDuRobotService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * La file des relevés du portail FNE (08/12/2026) : ce qui attend son tour.
 *
 *     php artisan portail-fne:file                 (voir)
 *     php artisan portail-fne:file --ajouter=NCC   (mettre un login en file)
 *     php artisan portail-fne:file --avancer       (lancer le suivant si le navigateur est libre)
 */
class VoirLaFileDuRobot extends Command
{
    protected $signature = 'portail-fne:file {--ajouter= : NCC à mettre en file (tous les relevés)} {--avancer : lancer le suivant}';

    protected $description = 'Affiche la file des relevés du portail FNE, et permet d\'y ajouter un login ou de la faire avancer.';

    public function handle(): int
    {
        if (filled($this->option('ajouter'))) {
            FileDuRobotService::ajouter((string) $this->option('ajouter'));
            $this->info('Ajouté : ' . strtoupper((string) $this->option('ajouter')));
        }
        if ($this->option('avancer')) {
            $this->line('Lancé : ' . (FileDuRobotService::avancer() ?? 'rien (navigateur occupé, file vide ou dernier lancement trop récent)'));
        }

        $file = FileDuRobotService::file();
        $this->line('Navigateur : ' . (FileDuRobotService::navigateurOccupe() ? 'OCCUPÉ' : 'libre'));
        $this->line('Dernier lancement : ' . (Cache::get('portail-fne:file:dernier-lancement') ?? '—'));
        $this->line(count($file) . ' relevé(s) en attente.');
        if ($file) {
            $this->table(['#', 'Login', 'Relevé'], array_map(fn ($i, $e) => [$i + 1, ...explode('|', $e)], array_keys($file), $file));
        }

        return self::SUCCESS;
    }
}
