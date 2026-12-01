<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Le geste du robot sur le portail, par entreprise (01/12/2026, propriétaire) :
 * « sauvegarder » (enregistrer la facture sur la FNE sans la certifier) ou
 * « generer » (la normaliser directement). Enregistrer par défaut.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('fne_credentials') && ! Schema::hasColumn('fne_credentials', 'mode_normalisation_robot')) {
            Schema::table('fne_credentials', function (Blueprint $table) {
                $table->string('mode_normalisation_robot', 12)->default('sauvegarder');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('fne_credentials') && Schema::hasColumn('fne_credentials', 'mode_normalisation_robot')) {
            Schema::table('fne_credentials', function (Blueprint $table) {
                $table->dropColumn('mode_normalisation_robot');
            });
        }
    }
};
