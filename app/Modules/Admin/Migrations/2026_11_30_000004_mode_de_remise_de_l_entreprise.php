<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * La remise se saisit en pourcentage ou en montant fixe (30/11/2026,
 * propriétaire) : un réglage par entreprise, pour les ventes et les achats.
 * Un montant est converti en taux à la saisie : la base garde `remise_taux`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('entreprises', 'mode_remise')) {
            Schema::table('entreprises', function (Blueprint $table) {
                $table->string('mode_remise', 12)->default('pourcentage');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('entreprises', 'mode_remise')) {
            Schema::table('entreprises', function (Blueprint $table) {
                $table->dropColumn('mode_remise');
            });
        }
    }
};
