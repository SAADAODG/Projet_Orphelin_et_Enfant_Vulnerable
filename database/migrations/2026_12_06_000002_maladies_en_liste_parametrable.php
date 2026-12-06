<?php

use App\Models\ListeReference;
use App\Models\Oev;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Maladie de l'enfant choisie dans une liste paramétrable (Paramètres > Maladies) au lieu d'être saisie.
 * maladie_nom garde désormais le code de la liste ; « Autre maladie » est précisée dans maladie_precision.
 * Les noms déjà saisis sont rattachés à la liste quand ils y correspondent, sinon classés « Autre » avec leur texte.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('oevs', function (Blueprint $table) {
            $table->string('maladie_precision', 150)->nullable()->after('maladie_nom');
        });

        // Éléments de la liste (déjà présents sur une base créée après l'ajout de la liste)
        $maintenant = now();
        $existants = DB::table('listes_reference')->where('liste', 'maladies')->pluck('code')->all();
        $lignes = collect(ListeReference::valeursInitiales())
            ->where('liste', 'maladies')
            ->reject(fn ($ligne) => in_array($ligne['code'], $existants, true))
            ->map(fn ($ligne) => $ligne + ['created_at' => $maintenant, 'updated_at' => $maintenant])
            ->values()->all();
        DB::table('listes_reference')->insert($lignes);

        // Noms saisis librement : code de la liste s'ils correspondent, sinon « autre » + le texte saisi
        $codes = [];
        foreach (Oev::MALADIES as $code => $libelle) {
            $codes[$this->cle($code)] = $code;
            $codes[$this->cle($libelle)] = $code;
        }
        $codes += ['sida' => 'vih', 'vihsida' => 'vih', 'drepanocytaire' => 'drepanocytose', 'diabetique' => 'diabete', 'epileptique' => 'epilepsie', 'asthmatique' => 'asthme'];

        DB::table('oevs')->whereNotNull('maladie_nom')->where('maladie_nom', '!=', '')->orderBy('id')
            ->select(['id', 'maladie_nom'])
            ->chunkById(500, function ($oevs) use ($codes) {
                foreach ($oevs as $oev) {
                    if (array_key_exists($oev->maladie_nom, Oev::MALADIES)) {
                        continue;
                    }
                    $code = $codes[$this->cle($oev->maladie_nom)] ?? null;
                    DB::table('oevs')->where('id', $oev->id)->update($code
                        ? ['maladie_nom' => $code]
                        : ['maladie_nom' => 'autre', 'maladie_precision' => Str::limit($oev->maladie_nom, 150, '')]);
                }
            });
    }

    public function down(): void
    {
        // Retour au texte libre : libellé de la liste, ou maladie précisée
        $libelles = DB::table('listes_reference')->where('liste', 'maladies')->pluck('libelle', 'code')->all();
        DB::table('oevs')->whereNotNull('maladie_nom')->orderBy('id')->select(['id', 'maladie_nom', 'maladie_precision'])
            ->chunkById(500, function ($oevs) use ($libelles) {
                foreach ($oevs as $oev) {
                    $texte = $oev->maladie_nom === 'autre' && $oev->maladie_precision ? $oev->maladie_precision : ($libelles[$oev->maladie_nom] ?? $oev->maladie_nom);
                    DB::table('oevs')->where('id', $oev->id)->update(['maladie_nom' => $texte]);
                }
            });
        DB::table('listes_reference')->where('liste', 'maladies')->delete();

        Schema::table('oevs', function (Blueprint $table) {
            $table->dropColumn('maladie_precision');
        });
    }

    /** Clé de comparaison : minuscules, sans accents, espaces ni ponctuation (« VIH / Sida » => vihsida). */
    private function cle(string $texte): string
    {
        return preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii($texte)));
    }
};
