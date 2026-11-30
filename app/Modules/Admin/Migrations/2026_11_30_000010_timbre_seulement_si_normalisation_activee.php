<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Le timbre de quittance actif d'office pour les seules entreprises dont la
 * normalisation FNE est activée, c'est-à-dire qui ont une clé FNE posée par
 * le superadmin (30/11/2026, propriétaire). Les autres reviennent à « non
 * coché », comme le défaut de la colonne.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('entreprises', 'timbre_quittance')) {
            return;
        }
        Schema::table('entreprises', function (Blueprint $table) {
            $table->boolean('timbre_quittance')->default(false)->change();
        });

        $avecCle = Schema::hasTable('fne_credentials')
            ? DB::table('fne_credentials')
                ->where(fn ($q) => $q->where(fn ($c) => $c->whereNotNull('cle_test')->where('cle_test', '!=', ''))
                    ->orWhere(fn ($c) => $c->whereNotNull('cle_reelle')->where('cle_reelle', '!=', '')))
                ->pluck('entreprise_id')->filter()->unique()->all()
            : [];

        DB::table('entreprises')->whereIn('id', $avecCle ?: [0])->update(['timbre_quittance' => true]);
        DB::table('entreprises')->whereNotIn('id', $avecCle ?: [0])->update(['timbre_quittance' => false]);
    }

    public function down(): void
    {
    }
};
