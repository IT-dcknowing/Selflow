<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chaque utilisateur accepte les conditions d'utilisation avant d'accéder à
 * Selflow (30/11/2026, propriétaire) : la version acceptée et la date.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('utilisateurs', function (Blueprint $table) {
            if (! Schema::hasColumn('utilisateurs', 'conditions_acceptees_le')) {
                $table->timestamp('conditions_acceptees_le')->nullable();
            }
            if (! Schema::hasColumn('utilisateurs', 'conditions_version')) {
                $table->string('conditions_version', 20)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('utilisateurs', function (Blueprint $table) {
            foreach (['conditions_acceptees_le', 'conditions_version'] as $c) {
                if (Schema::hasColumn('utilisateurs', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
    }
};
