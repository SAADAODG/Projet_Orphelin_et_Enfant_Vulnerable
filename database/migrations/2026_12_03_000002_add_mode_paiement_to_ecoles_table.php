<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mode de paiement d'un établissement (parrainage) : virement sur son RIB (par défaut, valeur vide), ou chèque
 * trésor pour une école ou un centre sans compte bancaire. Choisi par le DR (ou le niveau central) quand le RIB
 * manque ; les listes et exports de paiement affichent alors « Chèque trésor » au lieu de « RIB manquant ».
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ecoles', function (Blueprint $table): void {
            $table->string('mode_paiement', 20)->nullable()->after('rib')->comment('null ou virement : RIB ; cheque_tresor');
        });
    }

    public function down(): void
    {
        Schema::table('ecoles', function (Blueprint $table): void {
            $table->dropColumn('mode_paiement');
        });
    }
};
