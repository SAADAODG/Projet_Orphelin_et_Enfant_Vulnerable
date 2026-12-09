<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * L'État parrain : quand il remet un appui ponctuel à certains OEV (ex. kits scolaires), il est enregistré comme
 * un parrain, unique, de type « etat », sans protocole ni convention (voir App\Models\Parrain).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! DB::table('parrains')->where('type', 'etat')->exists()) {
            DB::table('parrains')->insert([
                'type' => 'etat',
                'nom' => 'État burkinabè',
                'actif' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Conservé s'il a des appuis (ils en dépendent)
        $etat = DB::table('parrains')->where('type', 'etat')->value('id');
        if ($etat && ! DB::table('appuis_partenaires')->where('parrain_id', $etat)->exists()) {
            DB::table('parrains')->where('id', $etat)->delete();
        }
    }
};
