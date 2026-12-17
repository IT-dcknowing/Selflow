<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Le jeton de l'application mobile expire (17/12/2026).
 *
 * Il n'expirait jamais : un téléphone perdu ou un jeton copié gardait l'accès
 * tant que personne ne se déconnectait. Tant que la colonne n'est pas posée,
 * l'API continue de fonctionner comme avant (`Utilisateur::expirationDuJetonApiEnPlace`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('utilisateurs', function (Blueprint $table) {
            if (! Schema::hasColumn('utilisateurs', 'jeton_api_expire_le')) {
                $table->timestamp('jeton_api_expire_le')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('utilisateurs', function (Blueprint $table) {
            if (Schema::hasColumn('utilisateurs', 'jeton_api_expire_le')) {
                $table->dropColumn('jeton_api_expire_le');
            }
        });
    }
};
