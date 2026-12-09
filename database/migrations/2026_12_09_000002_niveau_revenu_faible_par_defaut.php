<?php

use App\Services\Parrainage\ScoreBesoin;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Le revenu du ménage est facultatif : non renseigné, le niveau du revenu est « faible » par défaut (voir
 * Oev::NIVEAU_REVENU_PAR_DEFAUT). Les dossiers sans niveau le reçoivent, et le score de besoin est recalculé.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('oevs')->whereNull('niveau_revenu')->update(['niveau_revenu' => 'faible']) > 0) {
            ScoreBesoin::recalculerTout();
        }
    }

    public function down(): void
    {
        // Données complétées : les dossiers qui n'avaient pas de niveau ne sont plus connus
    }
};
