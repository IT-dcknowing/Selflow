<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * La duplication en lot (30/11/2026, propriétaire) : « duplique toutes les
 * factures du mois de novembre en brouillon », tout de suite ou à une date
 * programmée.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('duplications_lot')) {
            Schema::create('duplications_lot', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('entreprise_id')->index();
                $table->string('nature', 6); // vente | achat
                $table->date('du');
                $table->date('au');
                $table->unsignedBigInteger('tiers_id')->nullable();
                $table->date('executer_le');
                $table->date('date_brouillons')->nullable();
                $table->string('libelle')->nullable();
                $table->string('statut', 10)->default('programmee'); // programmee | faite
                $table->unsignedInteger('crees')->default(0);
                $table->timestamp('faite_le')->nullable();
                $table->unsignedBigInteger('utilisateur_id')->nullable();
                $table->timestamps();
                $table->index(['statut', 'executer_le']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('duplications_lot');
    }
};
