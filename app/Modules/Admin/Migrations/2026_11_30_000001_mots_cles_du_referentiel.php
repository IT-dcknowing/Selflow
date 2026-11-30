<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Les mots et libellés qui désignent une famille du référentiel (30/11/2026,
 * propriétaire : « si je dis honoraire, je sais que ce sont des services ; si
 * je dis vente de vêtement, c'est le négoce, et c'est stockable »). La
 * famille donne le secteur, le domaine et le type de l'article.
 *
 * Le référentiel (enrichi de 10 secteurs) et ses mots se chargent ensuite :
 *   php artisan db:seed --class=ReferentielSeeder --force   (idempotent)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('referentiel_mots_cles')) {
            return;
        }
        Schema::create('referentiel_mots_cles', function (Blueprint $table) {
            $table->id();
            $table->string('mot', 120)->unique();
            $table->unsignedBigInteger('famille_id')->index();
            $table->string('source', 20)->default('referentiel');
            // 1 : mot générique (conseil, formation, travaux…), consulté seulement
            // si aucun mot plus précis n'est trouvé ; 2 : mot précis.
            $table->unsignedTinyInteger('poids')->default(2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('referentiel_mots_cles');
    }
};
