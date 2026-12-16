<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Les passages en salon (30/11/2026, FOR MEN, module sur mesure « passages ») :
 * le client est servi, on note au fil de l'eau ce qu'il prend et qui le fait ;
 * la facture s'établit au règlement, par le circuit de vente habituel.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('passages')) {
            Schema::create('passages', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('entreprise_id')->index();
                $table->unsignedBigInteger('point_de_vente_id')->nullable()->index();
                $table->unsignedBigInteger('client_id')->nullable()->index();
                $table->string('statut', 10)->default('ouvert'); // ouvert | regle | annule
                $table->text('notes')->nullable();
                $table->unsignedBigInteger('vente_id')->nullable();
                $table->unsignedBigInteger('utilisateur_id')->nullable();
                $table->timestamp('regle_le')->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('passage_lignes')) {
            Schema::create('passage_lignes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('passage_id')->index();
                $table->unsignedBigInteger('produit_id')->nullable();
                $table->string('libelle');
                $table->decimal('quantite', 12, 3)->default(1);
                $table->decimal('prix_unitaire', 15, 2)->default(0);
                $table->decimal('remise_taux', 5, 2)->default(0);
                $table->unsignedBigInteger('intervenant_id')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('passage_lignes');
        Schema::dropIfExists('passages');
    }
};
