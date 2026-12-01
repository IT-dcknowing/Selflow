<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Le robot normalise aussi les avoirs clients et les bordereaux d'achat
 * (01/12/2026, propriétaire) : la nature de la pièce, et l'achat du bordereau.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('normalisations_robot')) {
            return;
        }
        Schema::table('normalisations_robot', function (Blueprint $table) {
            if (! Schema::hasColumn('normalisations_robot', 'document')) {
                $table->string('document', 8)->default('facture'); // facture | avoir | bapa
            }
            if (! Schema::hasColumn('normalisations_robot', 'achat_id')) {
                $table->unsignedBigInteger('achat_id')->nullable()->index();
            }
        });
        if (Schema::hasColumn('normalisations_robot', 'vente_id')) {
            Schema::table('normalisations_robot', function (Blueprint $table) {
                $table->unsignedBigInteger('vente_id')->nullable()->change();
            });
        }
    }

    public function down(): void
    {
    }
};
