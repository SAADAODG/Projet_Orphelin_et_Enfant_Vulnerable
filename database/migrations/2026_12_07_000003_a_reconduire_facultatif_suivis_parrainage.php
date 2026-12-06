<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Suivi des parrainés : « Recommandé pour un nouveau parrainage » n'est plus demandé (information sans effet sur la
 * sélection, déjà déduite du résultat et de l'orientation). La colonne devient facultative ; les réponses passées restent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suivis_parrainage', function (Blueprint $table) {
            $table->boolean('a_reconduire')->nullable()->comment('Ancienne recommandation pour un nouveau parrainage (plus demandée)')->change();
        });
    }

    public function down(): void
    {
        Schema::table('suivis_parrainage', function (Blueprint $table) {
            $table->boolean('a_reconduire')->default(false)->comment('Recommandé pour un nouveau parrainage')->change();
        });
    }
};
