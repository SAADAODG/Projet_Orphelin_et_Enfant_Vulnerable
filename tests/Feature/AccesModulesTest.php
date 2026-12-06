<?php

namespace Tests\Feature;

use App\Models\Commune;
use App\Models\Oev;
use App\Models\Plainte;
use App\Models\Province;
use App\Models\Region;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Chaque acteur ne voit que les modules de son rôle, et dans ces modules que les données de sa zone
 * et de son étape : constitution chez le DP, validation chez le DR, dossiers validés
 * au niveau central.
 */
class AccesModulesTest extends TestCase
{
    use RefreshDatabase;

    private Commune $ouagadougou;
    private Commune $kombissiri;
    private Commune $boboDioulasso;
    private User $dpKadiogo;
    private User $drCentre;
    private User $central;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $centre = Region::create(['nom' => 'Centre']);
        $guiriko = Region::create(['nom' => 'Guiriko']);
        $kadiogo = Province::create(['region_id' => $centre->id, 'nom' => 'Kadiogo']);
        $bazega = Province::create(['region_id' => $centre->id, 'nom' => 'Bazèga']);
        $houet = Province::create(['region_id' => $guiriko->id, 'nom' => 'Houet']);
        $this->ouagadougou = Commune::create(['province_id' => $kadiogo->id, 'nom' => 'Ouagadougou']);
        $this->kombissiri = Commune::create(['province_id' => $bazega->id, 'nom' => 'Kombissiri']);
        $this->boboDioulasso = Commune::create(['province_id' => $houet->id, 'nom' => 'Bobo-Dioulasso']);

        $this->dpKadiogo = User::factory()->create(['region_id' => $centre->id, 'province_id' => $kadiogo->id])->assignRole('DP');
        $this->drCentre = User::factory()->create(['region_id' => $centre->id])->assignRole('DR');
        $this->central = User::factory()->create()->assignRole('agent DGFE');
    }

    private function dossier(Commune $commune, string $etat, array $attributs = []): Oev
    {
        return Oev::create($attributs + [
            'nom' => 'ENFANT', 'prenom' => Str::random(6), 'sexe' => 'F', 'date_naissance' => '2015-03-01',
            'statut' => 'orphelin_pere', 'handicap' => false, 'systeme_educatif' => 'classique',
            'nom_tuteur' => 'TUTEUR', 'prenom_tuteur' => 'Issa', 'contact_tuteur' => '+226 70 00 00 00',
            'etablissement_actuel' => 'École A', 'type_etablissement' => 'public', 'classe' => 'CM1', 'frais_scolarite' => 0,
            'region_id' => $commune->province->region_id, 'province_id' => $commune->province_id, 'commune_id' => $commune->id,
            'numero_dossier' => Oev::genererNumeroDossier(),
            'statut_dossier' => $etat,
            'code' => $etat === Oev::ETAT_INTEGRE ? Oev::genererCode() : null,
            'integre_at' => $etat === Oev::ETAT_INTEGRE ? now() : null,
        ]);
    }

    // ---------- Menu ----------

    public function test_le_menu_du_dp_ne_montre_que_ses_modules(): void
    {
        $this->actingAs($this->dpKadiogo)->get(route('dashboard'))->assertOk()
            ->assertSee(route('oevs.index'))
            ->assertSee(route('oevs.liste'))
            ->assertDontSee(route('oevs.validation'))
            ->assertDontSee(route('oevs.integration'))
            ->assertDontSee(route('admin.plaintes.index'))
            ->assertDontSee(route('users.index'))
            ->assertDontSee(route('roles-permissions.index'))
            ->assertDontSee(route('parametres.edit'))
            ->assertDontSee('Gestion des demandes');
    }

    public function test_le_menu_du_dr_et_du_central(): void
    {
        $this->actingAs($this->drCentre)->get(route('dashboard'))->assertOk()
            ->assertSee(route('oevs.validation'))
            ->assertDontSee(route('oevs.create'))
            ->assertDontSee(route('oevs.integration'))
            ->assertDontSee(route('admin.plaintes.index'));

        $this->actingAs($this->central)->get(route('dashboard'))->assertOk()
            ->assertSee(route('oevs.integration'))
            ->assertSee(route('admin.plaintes.index'))
            ->assertDontSee(route('oevs.validation'))
            ->assertDontSee(route('users.index'));
    }

    public function test_l_administrateur_voit_tous_les_modules(): void
    {
        $admin = User::factory()->create()->assignRole('administrateur');

        $this->actingAs($admin)->get(route('dashboard'))->assertOk()
            ->assertSee(route('oevs.integration'))
            ->assertSee(route('admin.plaintes.index'))
            ->assertSee(route('users.index'))
            ->assertSee(route('roles-permissions.index'));
    }

    // ---------- Dossiers enfants ----------

    public function test_le_central_ne_voit_un_dossier_qu_apres_validation_du_dr(): void
    {
        $soumis = $this->dossier($this->ouagadougou, Oev::ETAT_SOUMIS);
        $valide = $this->dossier($this->ouagadougou, Oev::ETAT_VALIDE);

        $this->actingAs($this->central);
        $this->get(route('oevs.show', $soumis))->assertAccesRefuse();
        // En haut du dossier, le drapeau de l'étape suivante du circuit
        $this->get(route('oevs.show', $valide))->assertOk()->assertSee('Étape suivante : intégration par le niveau central');
        $this->get(route('oevs.integration', ['etat' => Oev::ETAT_VALIDE]))->assertSee($valide->numero_dossier)->assertDontSee($soumis->numero_dossier);
    }

    public function test_le_central_ne_voit_que_les_dossiers_qu_il_a_lui_meme_rejetes(): void
    {
        $rejetDr = $this->dossier($this->ouagadougou, Oev::ETAT_REJETE, ['rejete_niveau' => Oev::REJET_DR, 'motif_rejet' => 'Hors critères']);
        $rejetCentral = $this->dossier($this->ouagadougou, Oev::ETAT_REJETE, ['rejete_niveau' => Oev::REJET_CENTRAL, 'motif_rejet' => 'Doublon']);

        $this->actingAs($this->central);
        $this->get(route('oevs.integration', ['etat' => Oev::ETAT_REJETE]))->assertOk()
            ->assertSee($rejetCentral->numero_dossier)
            ->assertDontSee($rejetDr->numero_dossier);
        $this->get(route('oevs.show', $rejetDr))->assertAccesRefuse();
        $this->get(route('oevs.show', $rejetCentral))->assertOk();

        // Le DR, lui, voit les deux rejets de sa région
        $this->actingAs($this->drCentre)->get(route('oevs.validation', ['etat' => Oev::ETAT_REJETE]))
            ->assertSee($rejetDr->numero_dossier)
            ->assertSee($rejetCentral->numero_dossier);
    }

    public function test_le_dp_et_le_dr_ne_voient_que_les_dossiers_de_leur_zone(): void
    {
        $kadiogo = $this->dossier($this->ouagadougou, Oev::ETAT_SOUMIS);
        $bazega = $this->dossier($this->kombissiri, Oev::ETAT_SOUMIS);
        $houet = $this->dossier($this->boboDioulasso, Oev::ETAT_SOUMIS);

        $this->actingAs($this->dpKadiogo);
        $this->get(route('oevs.index'))->assertSee($kadiogo->numero_dossier)->assertDontSee($bazega->numero_dossier);
        $this->get(route('oevs.show', $bazega))->assertAccesRefuse();

        $this->actingAs($this->drCentre);
        $this->get(route('oevs.validation'))->assertSee($kadiogo->numero_dossier)->assertSee($bazega->numero_dossier)->assertDontSee($houet->numero_dossier);
        $this->get(route('oevs.show', $houet))->assertAccesRefuse();
        $this->post(route('oevs.conforme', $houet))->assertAccesRefuse();
        $this->assertSame(Oev::ETAT_SOUMIS, $houet->refresh()->statut_dossier);
    }

    public function test_le_dp_ne_constitue_des_dossiers_que_dans_sa_province(): void
    {
        $this->actingAs($this->dpKadiogo)->get(route('oevs.create'))->assertOk()
            ->assertSee('data-valeur="' . $this->dpKadiogo->province_id . '"', false);

        $this->post(route('oevs.store'), [
            'nom' => 'OUEDRAOGO', 'prenom' => 'Awa', 'sexe' => 'F', 'date_naissance' => now()->subYears(10)->toDateString(),
            'statut' => 'orphelin_pere', 'handicap' => '0', 'systeme_educatif' => 'classique',
            'nom_tuteur' => 'SAWADOGO', 'prenom_tuteur' => 'Issa', 'contact_tuteur' => '70 00 00 00',
            'etablissement_actuel' => 'École A', 'type_etablissement' => 'public', 'classe' => 'CM1', 'frais_scolarite' => 0,
            'region_id' => $this->boboDioulasso->province->region_id, 'province_id' => $this->boboDioulasso->province_id, 'commune_id' => $this->boboDioulasso->id,
        ])->assertSessionHasErrors(['province_id' => 'Vous ne pouvez enregistrer que des dossiers de votre province (Kadiogo).']);
        $this->assertSame(0, Oev::count());
    }

    // ---------- Plaintes ----------

    public function test_les_plaintes_relevent_du_niveau_central(): void
    {
        $plainte = Plainte::forceCreate(['reference' => Plainte::genererReference(), 'objet' => 'fraude', 'description' => 'On me demande de payer']);

        $this->actingAs($this->dpKadiogo)->get(route('admin.plaintes.index'))->assertAccesRefuse();
        $this->actingAs($this->dpKadiogo)->get(route('admin.plaintes.export', ['format' => 'xlsx']))->assertAccesRefuse();
        $this->actingAs($this->drCentre)->get(route('admin.plaintes.show', $plainte))->assertAccesRefuse();
        $this->assertNull($plainte->refresh()->lu_at);

        $this->actingAs($this->central)->get(route('admin.plaintes.index'))->assertOk()->assertSee($plainte->reference);
        $this->get(route('admin.plaintes.index', ['lecture' => Plainte::LUE]))->assertOk()->assertDontSee($plainte->reference);

        // Une plainte n'est pas traitée : sa première ouverture la marque comme lue
        $this->get(route('admin.plaintes.show', $plainte))->assertOk();
        $this->assertNotNull($plainte->refresh()->lu_at);
        $this->get(route('admin.plaintes.index', ['lecture' => Plainte::NON_LUE]))->assertOk()->assertDontSee($plainte->reference);
    }

    public function test_les_plaintes_se_filtrent_par_nature_et_s_extraient(): void
    {
        $fraude = Plainte::forceCreate(['reference' => Plainte::genererReference(), 'objet' => 'fraude', 'description' => 'On me demande de payer']);
        $abus = Plainte::forceCreate(['reference' => Plainte::genererReference(), 'objet' => 'abus', 'description' => 'Enfant maltraité']);

        $this->actingAs($this->central)->get(route('admin.plaintes.index', ['objet' => 'fraude']))
            ->assertOk()->assertSee($fraude->reference)->assertDontSee($abus->reference);
        $this->get(route('admin.plaintes.index', ['objet' => 'inconnue']))->assertSessionHasErrors('objet');

        $pdf = $this->get(route('admin.plaintes.export', ['format' => 'pdf', 'objet' => 'abus']));
        $pdf->assertOk();
        $this->assertStringContainsString('.pdf', $pdf->headers->get('content-disposition'));

        $this->get(route('admin.plaintes.export', ['format' => 'pdf', 'objet' => 'confidentialite']))
            ->assertRedirect(route('admin.plaintes.index', ['objet' => 'confidentialite']))
            ->assertSessionHas('error');
    }
}
