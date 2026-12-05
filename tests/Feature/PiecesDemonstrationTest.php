<?php

namespace Tests\Feature;

use App\Models\Commune;
use App\Models\Oev;
use Database\Seeders\CommuneSeeder;
use Database\Seeders\LocaliteSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Données de démonstration : les dossiers transmis (soumis, validés, intégrés) ont toutes leurs pièces exigées. */
class PiecesDemonstrationTest extends TestCase
{
    use RefreshDatabase;

    private function dossier(string $etat): Oev
    {
        $commune = Commune::where('nom', 'Ouagadougou')->firstOrFail();

        return Oev::create([
            'nom' => 'DEMO', 'prenom' => $etat, 'sexe' => 'F', 'date_naissance' => '2015-03-01', 'statut' => 'vulnerable', 'handicap' => false,
            'situation_scolaire' => 'scolarise', 'a_acte_naissance' => true, 'tuteur_a_cnib' => true,
            'nom_tuteur' => 'TUTEUR', 'prenom_tuteur' => 'Issa', 'contact_tuteur' => '+226 70 00 00 00',
            'region_id' => $commune->province->region_id, 'province_id' => $commune->province_id, 'commune_id' => $commune->id,
            'numero_dossier' => Oev::genererNumeroDossier(), 'statut_dossier' => $etat,
        ]);
    }

    public function test_la_commande_joint_des_pieces_fictives_aux_dossiers_transmis_incomplets(): void
    {
        Storage::fake('local');
        $this->seed([LocaliteSeeder::class, CommuneSeeder::class]);
        $soumis = $this->dossier(Oev::ETAT_SOUMIS);
        $integre = $this->dossier(Oev::ETAT_INTEGRE);
        $brouillon = $this->dossier(Oev::ETAT_BROUILLON);
        $this->assertFalse($soumis->estComplet());

        // Simulation : rien n'est ajouté
        $this->artisan('oev:demo-completer-pieces', ['--simuler' => true])
            ->expectsOutputToContain('2 dossier(s) transmis incomplet(s)')->assertSuccessful();
        $this->assertSame(0, $soumis->documents()->count());

        $this->artisan('oev:demo-completer-pieces', ['--force' => true])->assertSuccessful();
        $this->assertTrue($soumis->refresh()->estComplet());
        $this->assertTrue($integre->refresh()->estComplet());
        // Le dossier en constitution reste à compléter par le DP ; la photo et la demande (facultatives) ne sont pas ajoutées
        $this->assertSame(0, $brouillon->documents()->count());
        $this->assertNotContains('photo', $soumis->documents()->pluck('type')->all());
        $document = $soumis->documents()->first();
        $this->assertStringStartsWith('%PDF-1.4', Storage::disk('local')->get($document->chemin));

        // Jamais en production
        $this->app['env'] = 'production';
        $this->artisan('oev:demo-completer-pieces', ['--force' => true])->assertFailed();
    }
}
