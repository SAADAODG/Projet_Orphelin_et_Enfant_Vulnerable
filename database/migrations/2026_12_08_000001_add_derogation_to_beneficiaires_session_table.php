<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sélection d'une session : un OEV non éligible parce qu'il n'est pas concerné par l'appui (âge, scolarité) peut être
 * retenu par dérogation, avec un motif (l'âge déclaré ne correspond souvent pas à l'enfant). Vide : OEV éligible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('beneficiaires_session', function (Blueprint $table) {
            $table->text('derogation')->nullable()->after('montant_retenu');
        });
    }

    public function down(): void
    {
        Schema::table('beneficiaires_session', function (Blueprint $table) {
            $table->dropColumn('derogation');
        });
    }
};
