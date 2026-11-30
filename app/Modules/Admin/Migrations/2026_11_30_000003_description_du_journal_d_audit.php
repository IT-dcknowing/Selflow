<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Une phrase brève et précise par action du journal d'audit (30/11/2026). */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('journal_audit') && ! Schema::hasColumn('journal_audit', 'description')) {
            Schema::table('journal_audit', function (Blueprint $table) {
                $table->string('description', 500)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('journal_audit') && Schema::hasColumn('journal_audit', 'description')) {
            Schema::table('journal_audit', fn (Blueprint $t) => $t->dropColumn('description'));
        }
    }
};
