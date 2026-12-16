<?php

namespace App\Console\Commands;

use App\Modules\Admin\Services\OriginesDesAvoirsService;
use Illuminate\Console\Command;

/**
 * Range dans le relevé les factures d'origine des avoirs que le robot a
 * rapportées du portail FNE (16/12/2026).
 *
 *   php artisan portail-fne:importer-origines
 *   php artisan portail-fne:importer-origines --login=2197588Q
 */
class ImporterOrigines extends Command
{
    protected $signature = 'portail-fne:importer-origines {--login= : Un seul login}';

    protected $description = 'Range les factures d\'origine des avoirs rapportées du portail FNE.';

    public function handle(OriginesDesAvoirsService $service): int
    {
        $lus = $service->importer($this->option('login'));
        $this->info("{$lus} fichier(s) de factures d'origine lu(s).");

        return self::SUCCESS;
    }
}
