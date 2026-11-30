<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Charge le référentiel enrichi (10 secteurs, 24 familles, 48 articles types)
 * et les mots-clés (30/11/2026). Le chargement est idempotent : relancé, il
 * met à jour sans dupliquer, et ne touche pas aux mots ajoutés par le
 * superadministrateur. Un échec est journalisé sans bloquer la mise à jour.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Les épreuves chargent le référentiel elles-mêmes quand il leur faut.
        if (app()->runningUnitTests() || ! Schema::hasTable('referentiel_profils') || ! Schema::hasTable('referentiel_mots_cles')) {
            return;
        }

        try {
            (new \Database\Seeders\ReferentielSeeder())->run();
        } catch (\Throwable $e) {
            Log::warning('[référentiel] chargement différé : ' . $e->getMessage()
                . ' — relancer : php artisan db:seed --class=ReferentielSeeder --force');
        }
    }

    public function down(): void
    {
        // Rien : le référentiel enrichi reste.
    }
};
