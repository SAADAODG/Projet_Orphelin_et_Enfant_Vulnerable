<?php

namespace Tests\Feature;

use App\Models\Oev;
use App\Models\Parrain;
use App\Support\ChiffresPublics;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ChiffresPublicsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Le seeder de démonstration écrit des pièces fictives : jamais dans le vrai dossier storage
        Storage::fake('local');
        Cache::forget(ChiffresPublics::CLE_CACHE);
    }

    public function test_sans_aucun_chiffre_le_volet_impact_est_masque(): void
    {
        $this->get(route('public.home'))
            ->assertOk()
            ->assertDontSee('Le programme en chiffres')
            // Plus aucun chiffre inventé
            ->assertDontSee('98%')
            ->assertDontSee('1 200+');
    }

    public function test_le_volet_affiche_les_chiffres_reels_de_la_plateforme(): void
    {
        $this->seed(DatabaseSeeder::class);
        Parrain::create(['type' => 'ong', 'nom' => 'Parrain de test', 'actif' => true]);
        Cache::forget(ChiffresPublics::CLE_CACHE);

        $accompagnes = Oev::beneficiaires()->count();
        $this->assertGreaterThan(0, $accompagnes);

        $this->get(route('public.home'))
            ->assertOk()
            ->assertSee('Le programme en chiffres')
            ->assertSee(\App\Support\Montant::nombre($accompagnes))
            ->assertSee('Enfants accompagnés')
            ->assertSee('Parrains et partenaires')
            // Aucune session validée : l'indicateur à zéro n'est pas affiché
            ->assertDontSee('Enfants parrainés');
    }

    public function test_les_chiffres_sont_mis_en_cache(): void
    {
        $this->seed(DatabaseSeeder::class);
        Cache::forget(ChiffresPublics::CLE_CACHE);

        $premier = ChiffresPublics::actuels();
        Parrain::create(['type' => 'ong', 'nom' => 'Nouveau parrain', 'actif' => true]);

        $this->assertSame($premier, ChiffresPublics::actuels());
        $this->assertNotSame($premier, ChiffresPublics::calculer());
    }
}
