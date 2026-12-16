<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sur quel portail le robot a normalisé (01/12/2026, propriétaire) : le test
 * d'abord ; une pièce certifiée sur le test ne normalise pas la vente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('normalisations_robot') && ! Schema::hasColumn('normalisations_robot', 'portail')) {
            Schema::table('normalisations_robot', function (Blueprint $table) {
                $table->string('portail', 12)->default('test');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('normalisations_robot') && Schema::hasColumn('normalisations_robot', 'portail')) {
            Schema::table('normalisations_robot', function (Blueprint $table) {
                $table->dropColumn('portail');
            });
        }
    }
};
