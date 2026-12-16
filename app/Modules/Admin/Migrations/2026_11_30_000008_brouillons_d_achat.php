<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Les brouillons d'achat (30/11/2026, propriétaire), comme ceux des ventes :
 * un achat préparé, ni stock, ni écriture, ni FNE.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('brouillons_achat')) {
            Schema::create('brouillons_achat', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('entreprise_id')->index();
                $table->unsignedBigInteger('point_de_vente_id')->nullable()->index();
                $table->unsignedBigInteger('utilisateur_id')->nullable();
                $table->string('libelle')->nullable();
                $table->decimal('total', 15, 2)->default(0);
                $table->unsignedInteger('lignes')->default(0);
                $table->json('donnees');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('brouillons_achat');
    }
};
