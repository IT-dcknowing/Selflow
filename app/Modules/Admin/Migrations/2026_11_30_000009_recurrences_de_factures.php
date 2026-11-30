<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Les récurrences de factures (30/11/2026, propriétaire) : une facture de
 * vente ou d'achat dupliquée en brouillon à date fixe ; la date suivante se
 * recalcule après chaque passage. Plusieurs programmations par facture.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('recurrences_factures')) {
            Schema::create('recurrences_factures', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('entreprise_id')->index();
                $table->string('nature', 6); // vente | achat
                $table->unsignedBigInteger('piece_id');
                $table->string('libelle')->nullable();
                $table->string('frequence', 14)->default('mensuelle');
                $table->date('prochaine_le');
                $table->date('fin_le')->nullable();
                $table->date('derniere_le')->nullable();
                $table->unsignedInteger('generations')->default(0);
                $table->boolean('active')->default(true);
                $table->unsignedBigInteger('utilisateur_id')->nullable();
                $table->timestamps();
                $table->index(['nature', 'piece_id']);
                $table->index(['active', 'prochaine_le']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('recurrences_factures');
    }
};
