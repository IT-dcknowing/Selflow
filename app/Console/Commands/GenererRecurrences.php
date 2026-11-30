<?php

namespace App\Console\Commands;

use App\Modules\Admin\Services\RecurrenceFactureService;
use Illuminate\Console\Command;

/** Les factures récurrentes dues, créées en brouillon (30/11/2026). */
class GenererRecurrences extends Command
{
    protected $signature = 'selflow:recurrences';

    protected $description = 'Duplique en brouillon les factures programmées dont la date est arrivée.';

    public function handle(): int
    {
        $n = RecurrenceFactureService::executer() + RecurrenceFactureService::executerLesLots();
        $this->info($n . ' brouillon(s) créé(s).');

        return self::SUCCESS;
    }
}
