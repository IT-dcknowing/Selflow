<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * La normalisation par le robot (30/11/2026, propriétaire, exception n° 3) :
 * pour une entreprise sans clé d'API, le robot saisit la facture sur le
 * portail FNE. Le suivi vit ici ; la vente n'est touchée qu'à la réussite.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('normalisations_robot')) {
            Schema::create('normalisations_robot', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('entreprise_id')->index();
                $table->unsignedBigInteger('vente_id')->index();
                $table->string('login', 40);
                $table->string('mode', 12)->default('sauvegarder'); // sauvegarder | generer
                $table->string('statut', 12)->default('en_attente'); // en_attente | sauvegardee | generee | echec
                $table->text('message')->nullable();
                $table->string('reference', 60)->nullable();
                $table->string('capture')->nullable();
                $table->json('ecarts')->nullable();
                $table->unsignedBigInteger('utilisateur_id')->nullable();
                $table->timestamp('traitee_le')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('normalisations_robot');
    }
};
