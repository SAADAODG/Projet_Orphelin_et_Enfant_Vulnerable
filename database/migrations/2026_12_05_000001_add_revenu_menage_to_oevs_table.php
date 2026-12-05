<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Revenu estimatif du ménage (FCFA par an) et nombre de personnes du ménage : le niveau du revenu
 * (faible / moyen / élevé) en est déduit d'après le seuil national de pauvreté monétaire.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('oevs', function (Blueprint $table) {
            $table->unsignedBigInteger('revenu_menage_annuel')->nullable()->after('source_revenu');
            $table->unsignedSmallInteger('taille_menage')->nullable()->after('revenu_menage_annuel');
        });
    }

    public function down(): void
    {
        Schema::table('oevs', function (Blueprint $table) {
            $table->dropColumn(['revenu_menage_annuel', 'taille_menage']);
        });
    }
};
