<?php

namespace Tests\Feature;

use App\Models\Commune;
use App\Models\JournalActivite;
use App\Models\Oev;
use App\Models\User;
use Database\Seeders\CommuneSeeder;
use Database\Seeders\LocaliteSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class ExtractionTest extends TestCase
{
    use RefreshDatabase;

    private Commune $ouagadougou;
    private Commune $ailleurs;
    private User $central;
    private User $dp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, LocaliteSeeder::class, CommuneSeeder::class]);
        $this->ouagadougou = Commune::where('nom', 'Ouagadougou')->firstOrFail();
        $this->ailleurs = Commune::where('province_id', '!=', $this->ouagadougou->province_id)->firstOrFail();

        $this->central = User::factory()->create()->assignRole('agent DGFE');
        $province = $this->ouagadougou->province;
        $this->dp = User::factory()->create(['region_id' => $province->region_id, 'province_id' => $province->id])->assignRole('DP');
    }

    private function enfant(array $champs = [], ?Commune $commune = null): Oev
    {
        $commune ??= $this->ouagadougou;
        static $n = 0;
        $n++;

        return Oev::create($champs + [
            'numero_dossier' => 'DOS-2026-' . str_pad((string) $n, 4, '0', STR_PAD_LEFT),
            'code' => 'OEV-2026-' . str_pad((string) $n, 4, '0', STR_PAD_LEFT),
            'statut_dossier' => Oev::ETAT_INTEGRE,
            'integre_at' => now(),
            'nom' => 'ENFANT' . $n,
            'prenom' => 'Test',
            'sexe' => 'F',
            'date_naissance' => now()->subYears(10)->toDateString(),
            'statut' => 'orphelin_pere',
            'mere_vivante' => 'oui',
            'pere_vivant' => 'non',
            'handicap' => false,
            'situation_scolaire' => 'scolarise',
            'nom_tuteur' => 'TUTEUR',
            'prenom_tuteur' => 'Issa',
            'contact_tuteur' => '+226 70 00 00 00',
            'region_id' => $commune->province->region_id,
            'province_id' => $commune->province_id,
            'commune_id' => $commune->id,
        ]);
    }

    public function test_la_page_s_affiche_depuis_le_menu(): void
    {
        $this->enfant(['nom' => 'KABORE']);

        $this->actingAs($this->central)->get(route('extraction.index'))->assertOk()
            ->assertSee('Filtrage et extraction')
            ->assertSee('KABORE')
            ->assertSee(route('extraction.index'), false);
    }

    public function test_les_filtres_se_combinent(): void
    {
        $this->enfant(['nom' => 'FILLE_HANDICAP', 'handicap' => true, 'types_handicap' => ['visuel'], 'vulnerabilites' => ['orphelin', 'handicap']]);
        $this->enfant(['nom' => 'GARCON', 'sexe' => 'M']);
        $this->enfant(['nom' => 'PETITE', 'date_naissance' => now()->subYears(4)->toDateString()]);
        $this->enfant(['nom' => 'NON_SCO', 'situation_scolaire' => 'non_scolarise']);
        $this->enfant(['nom' => 'BROUILLON', 'statut_dossier' => Oev::ETAT_BROUILLON, 'code' => null]);
        $this->actingAs($this->central);

        $this->get(route('extraction.index', ['sexe' => 'M']))->assertSee('GARCON')->assertDontSee('FILLE_HANDICAP');
        $this->get(route('extraction.index', ['handicap' => '1', 'type_handicap' => 'visuel']))->assertSee('FILLE_HANDICAP')->assertDontSee('GARCON');
        $this->get(route('extraction.index', ['vulnerabilite' => 'handicap']))->assertSee('FILLE_HANDICAP')->assertDontSee('PETITE');
        $this->get(route('extraction.index', ['age_max' => 5]))->assertSee('PETITE')->assertDontSee('GARCON');
        $this->get(route('extraction.index', ['age_min' => 6, 'sexe' => 'F', 'situation_scolaire' => 'scolarise']))
            ->assertSee('FILLE_HANDICAP')->assertDontSee('PETITE')->assertDontSee('NON_SCO')->assertDontSee('GARCON');
        $this->get(route('extraction.index', ['q' => 'garc']))->assertSee('GARCON')->assertDontSee('PETITE');
        // Le niveau central ne voit pas les dossiers encore en constitution
        $this->get(route('extraction.index'))->assertDontSee('BROUILLON');
        // Une valeur inconnue est ignorée
        $this->get(route('extraction.index', ['sexe' => 'X']))->assertOk()->assertSee('GARCON')->assertSee('PETITE');
    }

    public function test_plusieurs_valeurs_cochees_d_un_filtre_s_additionnent(): void
    {
        $this->enfant(['nom' => 'ORPH_PERE']);
        $this->enfant(['nom' => 'ORPH_MERE', 'statut' => 'orphelin_mere', 'vulnerabilites' => ['precarite']]);
        $this->enfant(['nom' => 'ORPH_DOUBLE', 'statut' => 'orphelin_double', 'vulnerabilites' => ['handicap']]);
        $this->actingAs($this->central);

        // Liste : l'une ou l'autre des valeurs cochées ; valeur inconnue ignorée
        $this->get(route('extraction.index', ['statut' => ['orphelin_pere', 'orphelin_mere', 'inconnu']]))
            ->assertOk()->assertSee('ORPH_PERE')->assertSee('ORPH_MERE')->assertDontSee('ORPH_DOUBLE')->assertSee('2 choisis');
        // Vulnérabilités (liste JSON) : l'une ou l'autre
        $this->get(route('extraction.index', ['vulnerabilite' => ['precarite', 'handicap']]))
            ->assertSee('ORPH_MERE')->assertSee('ORPH_DOUBLE')->assertDontSee('ORPH_PERE');
        // Oui et Non cochés ensemble : pas de filtre
        $this->get(route('extraction.index', ['handicap' => ['0', '1']]))->assertSee('ORPH_PERE')->assertSee('ORPH_DOUBLE');

        // L'export reprend les mêmes filtres
        $contenu = $this->classeur($this->get(route('extraction.export', ['statut' => ['orphelin_mere', 'orphelin_double'], 'format' => 'xlsx', 'colonnes' => ['Nom']])));
        $this->assertStringContainsString('ORPH_MERE', $contenu);
        $this->assertStringContainsString('ORPH_DOUBLE', $contenu);
        $this->assertStringNotContainsString('ORPH_PERE', $contenu);
    }

    public function test_la_liste_des_oev_se_filtre_par_region_et_province(): void
    {
        $this->enfant(['nom' => 'OUAGA']);
        $this->enfant(['nom' => 'AILLEURS'], $this->ailleurs);
        $region = $this->ouagadougou->province->region_id;

        $this->actingAs($this->central)->get(route('oevs.liste'))->assertOk()->assertSee('OUAGA')->assertSee('AILLEURS')->assertSee('Toutes les régions');
        $this->get(route('oevs.liste', ['region_id' => $region]))->assertOk()->assertSee('OUAGA')->assertDontSee('AILLEURS');
        $this->get(route('oevs.liste', ['region_id' => $region, 'province_id' => $this->ouagadougou->province_id]))->assertOk()->assertSee('OUAGA');
        // Province d'une autre région : ignorée
        $this->get(route('oevs.liste', ['region_id' => $region, 'province_id' => $this->ailleurs->province_id]))->assertOk()->assertSee('OUAGA');
        // Le DP, limité à sa province, n'a pas de filtre de région
        $this->actingAs($this->dp)->get(route('oevs.liste', ['region_id' => $this->ailleurs->province->region_id]))
            ->assertOk()->assertSee('OUAGA')->assertDontSee('AILLEURS')->assertDontSee('Toutes les régions');
    }

    public function test_le_dp_ne_voit_que_sa_province(): void
    {
        $this->enfant(['nom' => 'CHEZ_MOI']);
        $this->enfant(['nom' => 'AILLEURS'], $this->ailleurs);

        $this->actingAs($this->dp)->get(route('extraction.index'))->assertOk()->assertSee('CHEZ_MOI')->assertDontSee('AILLEURS');
        $contenu = $this->classeur($this->get(route('extraction.export', ['format' => 'xlsx', 'colonnes' => ['Nom']])));
        $this->assertStringContainsString('CHEZ_MOI', $contenu);
        $this->assertStringNotContainsString('AILLEURS', $contenu);
    }

    /** Contenu de toutes les cellules du classeur Excel téléchargé. */
    private function classeur(TestResponse $reponse): string
    {
        $chemin = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($chemin, $reponse->streamedContent());
        $feuille = IOFactory::load($chemin)->getActiveSheet();
        @unlink($chemin);

        return collect($feuille->toArray())->flatten()->filter()->implode(' | ');
    }

    public function test_l_export_excel_reprend_les_filtres_et_les_colonnes_choisies(): void
    {
        $this->enfant(['nom' => 'GARCON', 'sexe' => 'M', 'revenu_menage_annuel' => 720000, 'taille_menage' => 5]);
        $this->enfant(['nom' => 'FILLE']);

        // « Gestionnaire du cas » n'est plus proposé : colonne ignorée, comme une colonne inconnue
        $reponse = $this->actingAs($this->central)->get(route('extraction.export', [
            'sexe' => 'M', 'format' => 'xlsx', 'colonnes' => ['Nom', 'Sexe', 'Revenu annuel du ménage (FCFA)', 'Personnes du ménage', 'Gestionnaire du cas', 'Colonne inconnue'],
        ]));
        $reponse->assertOk()->assertDownload();
        $contenu = $this->classeur($reponse);

        $this->assertStringContainsString('Nom | Sexe | Revenu annuel du ménage (FCFA) | Personnes du ménage', $contenu);
        $this->assertStringContainsString('GARCON | Masculin | 720,000 | 5', $contenu);
        $this->assertStringNotContainsString('FILLE', $contenu);
        $this->assertStringNotContainsString('Code OEV', $contenu, 'Seules les colonnes cochées sont extraites');
        $this->assertStringNotContainsString('Colonne inconnue', $contenu);
        $this->assertStringNotContainsString('Gestionnaire du cas', $contenu);

        $journal = JournalActivite::where('action', 'extraction.oev')->sole();
        $this->assertSame(1, $journal->details['lignes']);
        $this->assertSame(['Nom', 'Sexe', 'Revenu annuel du ménage (FCFA)', 'Personnes du ménage'], $journal->details['colonnes']);
    }

    public function test_l_export_pdf_et_ses_controles(): void
    {
        $this->enfant(['nom' => 'GARCON', 'sexe' => 'M']);

        $this->actingAs($this->central)->get(route('extraction.export', ['format' => 'pdf', 'colonnes' => ['Nom', 'Âge']]))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
        // Sans donnée cochée, ou format inconnu (plus de CSV) : refusé
        $this->get(route('extraction.export', ['format' => 'xlsx']))->assertSessionHasErrors('colonnes');
        $this->get(route('extraction.export', ['format' => 'csv', 'colonnes' => ['Nom']]))->assertSessionHasErrors('format');
        // La fenêtre propose les données regroupées comme la fiche
        $this->get(route('extraction.index'))->assertOk()->assertSee('extraireModal')->assertSee('Parents et tuteur')->assertSee('Téléphone du tuteur');
    }

    public function test_un_utilisateur_sans_droit_n_y_a_pas_acces(): void
    {
        $this->actingAs(User::factory()->create())->get(route('extraction.index'))->assertAccesRefuse();
        $this->get(route('extraction.export'))->assertAccesRefuse();
    }
}
