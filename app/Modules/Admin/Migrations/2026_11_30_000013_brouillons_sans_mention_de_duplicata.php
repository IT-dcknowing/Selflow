<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Un duplicata est une nouvelle facture (30/11/2026, propriétaire) : plus de
 * « (duplicata de VTE-…) » dans le libellé des brouillons déjà créés.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['brouillons_vente', 'brouillons_achat'] as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            DB::table($table)->where('libelle', 'like', '% (duplicata de %)')->orderBy('id')->get(['id', 'libelle'])
                ->each(fn ($b) => DB::table($table)->where('id', $b->id)
                    ->update(['libelle' => preg_replace('/\s*\(duplicata de [^)]*\)\s*$/u', '', (string) $b->libelle)]));
        }
    }

    public function down(): void
    {
    }
};
