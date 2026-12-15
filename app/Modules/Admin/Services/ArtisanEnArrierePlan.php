<?php

namespace App\Modules\Admin\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Lancer une commande Selflow détachée de la requête (15/12/2026).
 *
 * La crontab du serveur ne lance le planificateur que pour une autre
 * application (`api_cga_backend`) : chez Selflow, « Tout intégrer » ne
 * progressait que page ouverte (cinq pièces toutes les 90 s) et s'arrêtait
 * dès qu'on la quittait ; les relevés déposés par le robot attendaient un
 * import qui ne venait pas. Ce lanceur fait partir la commande en processus
 * autonome (`nohup … &`), qui survit à la page. Un verrou évite d'en lancer
 * deux à la fois.
 */
class ArtisanEnArrierePlan
{
    /**
     * @param  array<int, string>  $commandes  ex. ['portail-fne:integrer-demandes --secondes=900']
     * @return bool vrai si un processus a été lancé
     */
    public static function lancer(string $verrou, array $commandes, int $minutes = 15): bool
    {
        if (app()->runningUnitTests() || \PHP_OS_FAMILY === 'Windows') {
            return false;
        }
        if (! Cache::add('arriere-plan:' . $verrou, now()->toIso8601String(), now()->addMinutes($minutes))) {
            return false; // déjà en cours
        }

        $php = self::php();
        $artisan = base_path('artisan');
        $suite = implode(' ; ', array_map(
            fn (string $c) => escapeshellarg($php) . ' ' . escapeshellarg($artisan) . ' ' . $c,
            $commandes
        ));
        $journal = storage_path('logs/arriere-plan.log');

        try {
            $tube = popen('cd ' . escapeshellarg(base_path()) . ' && nohup sh -c ' . escapeshellarg($suite)
                . ' >> ' . escapeshellarg($journal) . ' 2>&1 & echo $!', 'r');
            if ($tube === false) {
                throw new \RuntimeException('popen a échoué');
            }
            $pid = trim((string) fgets($tube));
            pclose($tube);
            Log::info("[arrière-plan] {$verrou} lancé (pid {$pid}) : " . implode(' ; ', $commandes));

            return true;
        } catch (\Throwable $e) {
            Cache::forget('arriere-plan:' . $verrou);
            Log::warning("[arrière-plan] {$verrou} non lancé : " . $e->getMessage());

            return false;
        }
    }

    /** Le PHP en ligne de commande (pas celui de FPM, qui sert les pages). */
    public static function php(): string
    {
        $configure = trim((string) env('SELFLOW_PHP_CLI', ''));
        if ($configure !== '') {
            return $configure;
        }
        foreach ([PHP_BINDIR . '/php', '/usr/local/bin/php', '/usr/bin/php'] as $candidat) {
            if (is_file($candidat) && is_executable($candidat)) {
                return $candidat;
            }
        }

        return 'php';
    }

    /** Les relevés déposés par le robot, importés tout de suite (fiche, ventes, achats, avoirs). */
    public static function importerLesReleves(): bool
    {
        return self::lancer('imports-portail', [
            'portail-fne:importer',
            'portail-fne:importer-ventes',
            'portail-fne:importer-achats',
            'portail-fne:importer-avoirs',
        ], 10);
    }
}
