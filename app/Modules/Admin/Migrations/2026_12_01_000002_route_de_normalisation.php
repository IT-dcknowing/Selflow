<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Deux routes de normalisation, une seule active par entreprise (01/12/2026,
 * propriétaire) : l'API (par défaut) ou le robot du portail, qui demande le
 * téléchargement activé et se fait d'abord sur le portail de test.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('fne_credentials')) {
            return;
        }
        Schema::table('fne_credentials', function (Blueprint $table) {
            if (! Schema::hasColumn('fne_credentials', 'route_normalisation')) {
                $table->string('route_normalisation', 8)->default('api'); // api | robot
            }
            if (! Schema::hasColumn('fne_credentials', 'portail_normalisation_robot')) {
                $table->string('portail_normalisation_robot', 12)->default('test'); // test | production
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('fne_credentials')) {
            return;
        }
        Schema::table('fne_credentials', function (Blueprint $table) {
            foreach (['route_normalisation', 'portail_normalisation_robot'] as $c) {
                if (Schema::hasColumn('fne_credentials', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
    }
};
