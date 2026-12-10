<?php

use App\Modules\Admin\Modeles\Stock;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Numéro de produit propre à chaque point de vente (retour du 10/12/2026).
 *
 * La référence du catalogue (`produits.reference`, ex. `PO-00063`) reste
 * continue à l'échelle de l'entreprise, mais chaque point de vente dispose
 * désormais de son propre numéro d'ordre démarrant à 1 (`1, 2, 3…`) pour les
 * articles qui y sont référencés.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('stocks', 'numero_produit')) {
            Schema::table('stocks', function (Blueprint $table) {
                $table->unsignedInteger('numero_produit')->nullable()->after('reference');
                $table->index(['point_de_vente_id', 'numero_produit'], 'stocks_pdv_numero_produit_index');
            });
        }

        Stock::oublierColonneNumeroProduit();

        // Reprise de l'existant : chaque point de vente numérote ses articles
        // référencés à partir de 1 (ou à la suite du plus grand déjà posé).
        $sites = DB::table('stocks')
            ->where('reference', true)
            ->whereNull('numero_produit')
            ->distinct()
            ->pluck('point_de_vente_id');

        foreach ($sites as $siteId) {
            $prochain = ((int) DB::table('stocks')
                ->where('point_de_vente_id', $siteId)
                ->max('numero_produit')) + 1;

            $ids = DB::table('stocks')
                ->where('point_de_vente_id', $siteId)
                ->where('reference', true)
                ->whereNull('numero_produit')
                ->orderBy('created_at')
                ->orderBy('id')
                ->pluck('id');

            foreach ($ids as $stockId) {
                DB::table('stocks')
                    ->where('id', $stockId)
                    ->update(['numero_produit' => $prochain++]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('stocks', 'numero_produit')) {
            try {
                Schema::table('stocks', function (Blueprint $table) {
                    $table->dropIndex('stocks_pdv_numero_produit_index');
                });
            } catch (\Throwable) {
            }

            Schema::table('stocks', function (Blueprint $table) {
                $table->dropColumn('numero_produit');
            });
        }

        Stock::oublierColonneNumeroProduit();
    }
};
