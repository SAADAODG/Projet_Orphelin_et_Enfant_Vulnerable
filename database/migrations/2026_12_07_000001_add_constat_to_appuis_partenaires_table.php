<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Suivi des appuis des parrains : le DP ou le DR constate que l'enfant a reçu l'appui (reçu, reçu en partie,
 * non reçu), à une date, avec une observation. Vide tant que le constat n'est pas fait.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appuis_partenaires', function (Blueprint $table) {
            $table->string('constat', 20)->nullable()->after('motif_doublon');
            $table->date('constate_le')->nullable()->after('constat');
            $table->foreignId('constate_par')->nullable()->after('constate_le')->constrained('users')->nullOnDelete();
            $table->text('constat_observation')->nullable()->after('constate_par');
        });
    }

    public function down(): void
    {
        Schema::table('appuis_partenaires', function (Blueprint $table) {
            $table->dropConstrainedForeignId('constate_par');
            $table->dropColumn(['constat', 'constate_le', 'constat_observation']);
        });
    }
};
