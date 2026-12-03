<?php

namespace Tests\Feature;

use App\Models\Commune;
use App\Models\Oev;
use App\Models\User;
use Database\Seeders\CommuneSeeder;
use Database\Seeders\LocaliteSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** « Intégration des OEV » : plusieurs dossiers validés cochés, intégrés en une fois par le niveau central. */
class IntegrationLotTest extends TestCase
{
    use RefreshDatabase;

    private User $central;
    private User $dr;
    private Commune $commune;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, LocaliteSeeder::class, CommuneSeeder::class]);

        $this->commune = Commune::where('nom', 'Ouagadougou')->firstOrFail();
        $this->central = User::factory()->create()->assignRole('agent DGFE');
        $this->dr = User::factory()->create(['region_id' => $this->commune->province->region_id])->assignRole('DR');
    }

    private function dossier(string $prenom, string $etat = Oev::ETAT_VALIDE): Oev
    {
        $province = $this->commune->province;

        return Oev::create([
            'nom' => 'KABORE', 'prenom' => $prenom, 'sexe' => 'F', 'date_naissance' => '2015-03-01',
            'statut' => 'orphelin_pere', 'handicap' => false, 'systeme_educatif' => 'classique',
            'nom_tuteur' => 'TUTEUR', 'prenom_tuteur' => 'Issa', 'contact_tuteur' => '+226 70 00 00 00',
            'etablissement_actuel' => 'École A', 'type_etablissement' => 'public', 'classe' => 'CM1', 'frais_scolarite' => 0,
            'region_id' => $province->region_id, 'province_id' => $province->id, 'commune_id' => $this->commune->id,
            'numero_dossier' => Oev::genererNumeroDossier(), 'statut_dossier' => $etat,
        ]);
    }

    public function test_le_central_coche_et_integre_plusieurs_dossiers(): void
    {
        $a = $this->dossier('Awa');
        $b = $this->dossier('Bintou');
        $soumis = $this->dossier('Clarisse', Oev::ETAT_SOUMIS);

        // Cases et « tout cocher » sur l'onglet des dossiers validés
        $this->actingAs($this->central)->get(route('oevs.integration'))->assertOk()
            ->assertSee('Intégrer la sélection')
            ->assertSee('data-tout-cocher', false)
            ->assertSee('value="' . $a->id . '" form="formIntegrationLot"', false);
        // Pas de case sur l'onglet des OEV intégrés
        $this->get(route('oevs.integration', ['etat' => Oev::ETAT_INTEGRE]))->assertOk()->assertDontSee('Intégrer la sélection');

        // Un dossier non validé coché (traité entre-temps) est ignoré
        $this->post(route('oevs.integrer-lot'), ['oevs' => [$a->id, $b->id, $soumis->id]])
            ->assertRedirect(route('oevs.integration'))
            ->assertSessionHas('success', fn ($m) => str_contains($m, '2 dossiers intégrés') && str_contains($m, '1 dossier(s) ignoré(s)'));

        $this->assertTrue($a->refresh()->estIntegre());
        $this->assertTrue($b->refresh()->estIntegre());
        $this->assertNotSame($a->code, $b->code);
        $this->assertSame($this->central->id, $a->integre_par);
        $this->assertSame(Oev::ETAT_SOUMIS, $soumis->refresh()->statut_dossier);
    }

    public function test_aucune_case_cochee_et_acces_reserve_au_niveau_central(): void
    {
        $a = $this->dossier('Awa');

        $this->actingAs($this->central)->post(route('oevs.integrer-lot'), [])->assertSessionHasErrors('oevs');
        $this->actingAs($this->dr)->post(route('oevs.integrer-lot'), ['oevs' => [$a->id]])->assertRedirect();

        $this->assertSame(Oev::ETAT_VALIDE, $a->refresh()->statut_dossier);
    }
}
