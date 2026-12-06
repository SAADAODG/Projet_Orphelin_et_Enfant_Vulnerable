<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Listes d'OEV remises aux parrains : chaque téléchargement enregistre ses appuis et garde la liste (année, natures,
 * montant, données extraites), pour la retélécharger à l'identique si elle est perdue, sans créer de nouvel appui.
 * Les appuis déjà enregistrés par une liste (observation « Liste d’OEV remise au parrain le … ») y sont regroupés.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listes_parrain', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parrain_id')->constrained('parrains');
            $table->string('annee', 9);
            $table->json('natures');
            $table->unsignedInteger('montant')->nullable();
            // Données extraites (null : données anonymisées par défaut)
            $table->json('donnees')->nullable();
            $table->unsignedInteger('nombre_oev')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('appuis_partenaires', function (Blueprint $table) {
            $table->foreignId('liste_parrain_id')->nullable()->after('parrain_id')->constrained('listes_parrain')->nullOnDelete();
        });

        // Listes déjà remises : appuis créés ensemble (même parrain, année, auteur, observation et instant)
        $groupes = DB::table('appuis_partenaires')
            ->where('observations', 'like', 'Liste d%OEV remise au parrain le %')
            ->orderBy('id')
            ->get(['id', 'oev_id', 'parrain_id', 'annee', 'nature_appui_id', 'montant', 'observations', 'created_by', 'created_at'])
            ->groupBy(fn ($a) => implode('|', [$a->parrain_id, $a->annee, $a->created_by, $a->observations, $a->created_at]));

        foreach ($groupes as $appuis) {
            $premier = $appuis->first();
            $liste = DB::table('listes_parrain')->insertGetId([
                'parrain_id' => $premier->parrain_id,
                'annee' => $premier->annee,
                'natures' => json_encode($appuis->pluck('nature_appui_id')->unique()->values()->all()),
                'montant' => $premier->montant,
                'donnees' => null,
                'nombre_oev' => $appuis->pluck('oev_id')->unique()->count(),
                'created_by' => $premier->created_by,
                'created_at' => $premier->created_at,
                'updated_at' => $premier->created_at,
            ]);
            DB::table('appuis_partenaires')->whereIn('id', $appuis->pluck('id'))->update(['liste_parrain_id' => $liste]);
        }
    }

    public function down(): void
    {
        Schema::table('appuis_partenaires', function (Blueprint $table) {
            $table->dropConstrainedForeignId('liste_parrain_id');
        });
        Schema::dropIfExists('listes_parrain');
    }
};
