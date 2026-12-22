<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Le courriel « nouvelles factures FNE » aux administrateurs (22/12/2026).
     *
     * - `courriel_annonce_le` sur chaque pièce du portail : une pièce ne
     *   s'annonce qu'une fois. Tout ce qui est déjà en base est marqué ici :
     *   la mise en service n'annonce aucune ancienne facture.
     * - `portail_fne_annonces` : une ligne par entreprise et par passage du
     *   robot. C'est elle qui empêche un second courriel pour le même passage.
     */
    public function up(): void
    {
        if (! Schema::hasTable('portail_fne_annonces')) {
            Schema::create('portail_fne_annonces', function (Blueprint $table) {
                $table->id();
                $table->foreignId('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
                $table->dateTime('passage');
                // en_cours, envoye, rien, muet, sans_destinataire, echec
                $table->string('statut', 20);
                $table->unsignedInteger('achats')->default(0);
                $table->unsignedInteger('ventes')->default(0);
                $table->unsignedInteger('avoirs_recus')->default(0);
                $table->unsignedInteger('avoirs_emis')->default(0);
                $table->unsignedSmallInteger('envoyes')->default(0);
                $table->unsignedSmallInteger('non_partis')->default(0);
                $table->timestamps();

                $table->unique(['entreprise_id', 'passage'], 'annonces_entreprise_passage_unique');
            });
        }

        if (Schema::hasTable('portail_fne_factures_recues')
            && ! Schema::hasColumn('portail_fne_factures_recues', 'courriel_annonce_le')) {
            Schema::table('portail_fne_factures_recues', function (Blueprint $table) {
                $table->timestamp('courriel_annonce_le')->nullable();
                $table->index(['entreprise_id', 'courriel_annonce_le'], 'recues_entreprise_annonce_index');
            });

            // Le retard déjà en base ne s'annonce pas.
            DB::table('portail_fne_factures_recues')->update(['courriel_annonce_le' => now()]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('portail_fne_factures_recues', 'courriel_annonce_le')) {
            Schema::table('portail_fne_factures_recues', function (Blueprint $table) {
                $table->dropIndex('recues_entreprise_annonce_index');
                $table->dropColumn('courriel_annonce_le');
            });
        }

        Schema::dropIfExists('portail_fne_annonces');
    }
};
