<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Les factures d'origine des avoirs, d'une année antérieure, rapportées du
     * portail FNE pour la seule référence (16/12/2026, propriétaire : « c'est
     * juste un rattachement qu'on fait »).
     *
     * Une table à part, que rien d'autre ne lit : ces factures ne sont ni des
     * ventes, ni des achats, ni des pièces du relevé. Elles ne portent aucune
     * écriture et n'entrent dans aucun total, chiffre d'affaires, TVA ou
     * tableau de bord.
     */
    public function up(): void
    {
        if (Schema::hasTable('portail_fne_factures_origines')) {
            return;
        }

        Schema::create('portail_fne_factures_origines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('entreprise_id')->nullable()->index();
            $table->string('login', 50);
            $table->string('reference', 100);
            $table->string('liste_portail', 20)->nullable();
            $table->dateTime('date_facture')->nullable();
            $table->decimal('montant_ht', 15, 2)->default(0);
            $table->decimal('montant_tva', 15, 2)->default(0);
            $table->decimal('montant_ttc', 15, 2)->default(0);
            $table->string('tiers_nom')->nullable();
            $table->string('tiers_ncc', 50)->nullable();
            $table->json('contenu_brut')->nullable();
            $table->timestamps();

            $table->unique(['login', 'reference'], 'origines_login_reference_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portail_fne_factures_origines');
    }
};
