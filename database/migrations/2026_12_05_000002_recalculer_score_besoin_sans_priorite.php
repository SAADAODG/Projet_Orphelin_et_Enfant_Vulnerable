<?php

use App\Services\Parrainage\ScoreBesoin;
use Illuminate\Database\Migrations\Migration;

/**
 * Le « niveau de priorité du cas » n'est plus saisi ni compté dans le score de besoin : les scores
 * enregistrés sont recalculés (les colonnes de l'identification du cas restent en base, sans être utilisées).
 */
return new class extends Migration
{
    public function up(): void
    {
        ScoreBesoin::recalculerTout();
    }

    public function down(): void
    {
        // Rien à défaire : le score se recalcule à partir de la fiche
    }
};
