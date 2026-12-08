<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Situation scolaire et professionnelle : « Éducation non formelle » et « Foyer coranique » retirés (l'enfant est alors
 * « jamais scolarisé », son souhait est demandé). Performances scolaires : « Irrégulières » et « Difficultés scolaires »
 * retirées (ces dossiers passent en « Faibles » ; l'explication déjà saisie devient l'observation sur la performance).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('oevs')->whereIn('situation_scolaire', ['non_formelle', 'foyer_coranique'])->update(['situation_scolaire' => 'non_scolarise']);
        DB::table('oevs')->whereIn('performance_scolaire', ['irregulieres', 'difficultes'])->update(['performance_scolaire' => 'faibles']);
    }

    public function down(): void
    {
        // Données fusionnées : l'ancienne valeur n'est pas connue
    }
};
