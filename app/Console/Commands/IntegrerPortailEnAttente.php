<?php

namespace App\Console\Commands;

use App\Modules\Admin\Services\IntegrationPortailEnArrierePlan;
use Illuminate\Console\Command;

/** Les « Tout intégrer » demandés depuis l'écran, exécutés par le planificateur (23/11/2026). */
class IntegrerPortailEnAttente extends Command
{
    protected $signature = 'portail-fne:integrer-demandes {--secondes=25}';

    protected $description = 'Intègre, par lots, les factures du portail FNE dont l\'intégration a été demandée depuis l\'écran.';

    public function handle(IntegrationPortailEnArrierePlan $arrierePlan): int
    {
        // Tant qu'il reste des demandes et du temps (15/12/2026) : une demande
        // arrivée pendant le passage est prise dans la foulée.
        $fin = microtime(true) + max(5, (int) $this->option('secondes'));
        do {
            $arrierePlan->traiterLesDemandes((int) max(5, $fin - microtime(true)));
        } while (microtime(true) < $fin && (array) \Illuminate\Support\Facades\Cache::get('integration_portail_demandes', []) !== []);

        // Le travail est fini : un nouveau « Tout intégrer » relancera un processus.
        \Illuminate\Support\Facades\Cache::forget('arriere-plan:integration-portail');

        return self::SUCCESS;
    }
}
