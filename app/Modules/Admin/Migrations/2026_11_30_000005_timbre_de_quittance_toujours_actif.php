<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Le timbre de quittance est actif pour toutes les entreprises (30/11/2026,
 * demande explicite du propriétaire : exception n° 3 de la règle FNE). Une
 * facture FNE porte toujours le timbre ; les utilisateurs l'autorisent en
 * acceptant les conditions générales. Le barème lui-même ne change pas
 * (`TimbreQuittanceService`, gelé).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('entreprises', 'timbre_quittance')) {
            return;
        }
        Schema::table('entreprises', function (Blueprint $table) {
            $table->boolean('timbre_quittance')->default(true)->change();
        });
        DB::table('entreprises')->where(fn ($q) => $q->where('timbre_quittance', false)->orWhereNull('timbre_quittance'))
            ->update(['timbre_quittance' => true]);
    }

    public function down(): void
    {
        // Rien à défaire : les valeurs d'avant ne sont pas conservées.
    }
};
