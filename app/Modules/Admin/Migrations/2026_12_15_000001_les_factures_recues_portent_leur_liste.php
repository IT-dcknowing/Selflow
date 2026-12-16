<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Les factures d'achat relevées au portail (`achats.js`) portent leur liste
 * (15/12/2026). Leur import n'écrivait pas `liste_portail` : vide, il les
 * tenait hors de « Factures FNE à intégrer » et de l'écran des achats, qui ne
 * retiennent que `received`. Ne touche que les pièces venues d'un relevé
 * d'achats.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('portail_fne_factures_recues') || ! Schema::hasColumn('portail_fne_factures_recues', 'liste_portail')
            || ! Schema::hasTable('portail_fne_imports')) {
            return;
        }

        DB::table('portail_fne_factures_recues')
            ->whereNull('liste_portail')
            ->whereIn('import_id', DB::table('portail_fne_imports')->where('type', 'achats')->select('id'))
            ->update(['liste_portail' => 'received']);
    }

    public function down(): void
    {
        // Rien à défaire : la liste vide n'était pas un état voulu.
    }
};
