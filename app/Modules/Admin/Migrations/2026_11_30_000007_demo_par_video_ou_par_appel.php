<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * La démo se choisit : voir la vidéo tout de suite, ou un appel en visio
 * (30/11/2026, propriétaire). L'appel est fixé à J+7 pour tous.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('demandes_demo')) {
            return;
        }
        Schema::table('demandes_demo', function (Blueprint $table) {
            if (! Schema::hasColumn('demandes_demo', 'mode')) {
                $table->string('mode', 8)->nullable(); // video | appel
            }
            if (! Schema::hasColumn('demandes_demo', 'appel_le')) {
                $table->timestamp('appel_le')->nullable();
            }
            if (! Schema::hasColumn('demandes_demo', 'courriel_envoye_le')) {
                $table->timestamp('courriel_envoye_le')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('demandes_demo')) {
            return;
        }
        Schema::table('demandes_demo', function (Blueprint $table) {
            foreach (['mode', 'appel_le', 'courriel_envoye_le'] as $c) {
                if (Schema::hasColumn('demandes_demo', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
    }
};
