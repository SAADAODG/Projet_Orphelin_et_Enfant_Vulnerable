<?php

namespace Tests\Feature;

use App\Models\BeneficiaireSession;
use App\Models\Commune;
use App\Models\Ecole;
use App\Models\Oev;
use App\Models\PaiementEtablissement;
use App\Models\SessionParrainage;
use App\Models\User;
use App\Services\Parrainage\PaiementsParrainage;
use App\Support\Perimetre;
use Database\Seeders\CommuneSeeder;
use Database\Seeders\LocaliteSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Listes validées : le DR complète l'établissement des OEV retenus et le RIB (ou le chèque trésor) avant le paiement. */
class ListesValideesTest extends TestCase
{
    use RefreshDatabase;

    private User $dr;
    private User $dp;
    private User $central;
    private Commune $ouaga;
    private SessionParrainage $session;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, LocaliteSeeder::class, CommuneSeeder::class]);
        $this->ouaga = Commune::where('nom', 'Ouagadougou')->firstOrFail();
        $province = $this->ouaga->province;
        $this->dr = User::factory()->create(['region_id' => $province->region_id])->assignRole('DR');
        $this->dp = User::factory()->create(['region_id' => $province->region_id, 'province_id' => $province->id])->assignRole('DP');
        $this->central = User::factory()->create()->assignRole('agent DGFE');
        $this->session = SessionParrainage::create([
            'description' => 'Session', 'annee' => '2026-2027', 'numero' => 1, 'type_appui' => SessionParrainage::TYPE_SCOLAIRE,
            'date_ouverture' => '2026-10-01', 'etat' => SessionParrainage::ETAT_VALIDEE,
        ]);
    }

    private function retenu(string $nom, ?Ecole $ecole = null, ?Commune $commune = null): BeneficiaireSession
    {
        $commune ??= $this->ouaga;
        $oev = Oev::create([
            'nom' => $nom, 'prenom' => 'Awa', 'sexe' => 'F', 'date_naissance' => now()->subYears(10)->toDateString(),
            'statut' => 'vulnerable', 'handicap' => false, 'situation_scolaire' => 'scolarise', 'classe' => 'CM1', 'ecole_id' => $ecole?->id,
            'nom_tuteur' => 'TUTEUR', 'prenom_tuteur' => 'Issa', 'contact_tuteur' => '+226 70 00 00 00',
            'region_id' => $commune->province->region_id, 'province_id' => $commune->province_id, 'commune_id' => $commune->id,
            'numero_dossier' => Oev::genererNumeroDossier(), 'code' => Oev::genererCode(), 'statut_dossier' => Oev::ETAT_INTEGRE, 'integre_at' => now(),
        ]);

        return $this->session->beneficiaires()->create([
            'oev_id' => $oev->id, 'type_appui' => SessionParrainage::TYPE_SCOLAIRE, 'statut' => BeneficiaireSession::RETENU,
            'region_id' => $oev->region_id, 'etablissement_id' => $ecole?->id, 'montant_retenu' => 30_000,
        ]);
    }

    public function test_le_dr_voit_la_liste_validee_de_sa_region_et_ce_qui_manque(): void
    {
        $sansRib = Ecole::create(['commune_id' => $this->ouaga->id, 'nom' => 'École sans RIB', 'statut' => 'public']);
        $this->retenu('SANS_ETAB');
        $this->retenu('AVEC_ECOLE', $sansRib);
        $this->retenu('AILLEURS', null, Commune::where('nom', 'Bobo-Dioulasso')->firstOrFail());

        // Entrée du menu avec la pastille : 1 OEV sans établissement + 1 établissement sans RIB
        $this->actingAs($this->dr)->get(route('dashboard'))->assertOk()
            ->assertSee(route('parrainage.listes-validees'), false)
            ->assertSee('2 établissement(s) ou RIB à compléter');

        $this->get(route('parrainage.listes-validees'))->assertOk()
            ->assertSee('SANS_ETAB')->assertSee('AVEC_ECOLE')->assertDontSee('AILLEURS')
            ->assertSee('Sans établissement')->assertSee('RIB manquant')
            ->assertSee('Choisir l’établissement', false)->assertSee('Chèque trésor', false);
        $this->get(route('parrainage.listes-validees', ['probleme' => 'etablissement']))->assertOk()->assertSee('SANS_ETAB')->assertDontSee('AVEC_ECOLE');

        // Le DP consulte sa province sans pouvoir compléter
        $this->actingAs($this->dp)->get(route('parrainage.listes-validees'))->assertOk()->assertSee('SANS_ETAB')->assertDontSee('Choisir l’établissement', false);
    }

    public function test_le_rib_ou_le_cheque_tresor_se_renseigne_en_choisissant_l_etablissement(): void
    {
        $sansRib = Ecole::create(['commune_id' => $this->ouaga->id, 'nom' => 'École sans RIB', 'statut' => 'public']);
        $avecRib = Ecole::create(['commune_id' => $this->ouaga->id, 'nom' => 'École avec RIB', 'statut' => 'public', 'rib' => 'BF-EXISTANT']);
        [$a, $b, $c] = [$this->retenu('A'), $this->retenu('B'), $this->retenu('C')];

        // Établissement choisi sans RIB : son RIB est enregistré en même temps
        $this->actingAs($this->dr)->post(route('parrainage.listes-validees.etablissement', $a), ['ecole_id' => $sansRib->id, 'banque' => 'Coris', 'rib' => 'BF-NOUVEAU'])
            ->assertSessionHasNoErrors();
        $this->assertSame(['Coris', 'BF-NOUVEAU', Ecole::PAIEMENT_VIREMENT], [$sansRib->refresh()->banque, $sansRib->rib, $sansRib->mode_paiement]);
        // Un RIB existant ne se modifie pas ici
        $this->post(route('parrainage.listes-validees.etablissement', $b), ['ecole_id' => $avecRib->id, 'rib' => 'BF-AUTRE'])->assertSessionHasNoErrors();
        $this->assertSame('BF-EXISTANT', $avecRib->refresh()->rib);
        // Ajouté sans compte bancaire : chèque trésor
        $this->post(route('parrainage.listes-validees.etablissement', $c), ['nom' => 'École de brousse', 'statut' => 'public', 'cheque_tresor' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertTrue(Ecole::where('nom', 'École de brousse')->sole()->paieParChequeTresor());
        $this->get(route('parrainage.listes-validees'))->assertOk()->assertSee('Paiement de l’établissement', false)->assertSee('name="cheque_tresor"', false);
    }

    public function test_le_dr_choisit_ou_ajoute_l_etablissement_et_la_fiche_suit(): void
    {
        $ecole = Ecole::create(['commune_id' => $this->ouaga->id, 'nom' => 'École Koulouba', 'statut' => 'public', 'rib' => 'BF01']);
        $ligne = $this->retenu('SANS_ETAB');
        $autre = $this->retenu('AUTRE');

        $this->actingAs($this->dr)->post(route('parrainage.listes-validees.etablissement', $ligne), [])->assertSessionHasErrors('ecole_id');
        $this->post(route('parrainage.listes-validees.etablissement', $ligne), ['ecole_id' => $ecole->id])->assertSessionHasNoErrors();
        $this->assertSame($ecole->id, $ligne->refresh()->etablissement_id);
        $this->assertSame([$ecole->id, 'École Koulouba'], [$ligne->oev->refresh()->ecole_id, $ligne->oev->etablissement_actuel]);

        // Absent de la liste : ajouté avec son RIB, dans la commune de l'OEV
        $this->post(route('parrainage.listes-validees.etablissement', $autre), ['nom' => 'École Nouvelle', 'statut' => 'prive', 'banque' => 'BOA', 'rib' => 'BF02'])
            ->assertSessionHasNoErrors();
        $nouvelle = Ecole::where('nom', 'École Nouvelle')->firstOrFail();
        $this->assertSame([$this->ouaga->id, 'BF02', $nouvelle->id], [$nouvelle->commune_id, $nouvelle->rib, $autre->refresh()->etablissement_id]);

        // Établissement déjà payé : plus modifiable ; DR d'une autre région : refusé
        PaiementEtablissement::create(['session_parrainage_id' => $this->session->id, 'etablissement_id' => $ecole->id, 'recu_le' => now(), 'montant' => 30_000, 'nombre_oev' => 1]);
        $this->post(route('parrainage.listes-validees.etablissement', $ligne), ['ecole_id' => $nouvelle->id])->assertRedirect();
        $this->assertSame($ecole->id, $ligne->refresh()->etablissement_id);
        $drAilleurs = User::factory()->create(['region_id' => Commune::where('nom', 'Bobo-Dioulasso')->firstOrFail()->province->region_id])->assignRole('DR');
        $this->actingAs($drAilleurs)->post(route('parrainage.listes-validees.etablissement', $autre), ['ecole_id' => $ecole->id])->assertRedirect();
        $this->assertSame($nouvelle->id, $autre->refresh()->etablissement_id);
    }

    public function test_rib_ou_cheque_tresor_pour_un_etablissement_sans_rib(): void
    {
        $a = Ecole::create(['commune_id' => $this->ouaga->id, 'nom' => 'École A', 'statut' => 'public']);
        $b = Ecole::create(['commune_id' => $this->ouaga->id, 'nom' => 'École B', 'statut' => 'public']);
        $this->retenu('ELEVE_A', $a);
        $this->retenu('ELEVE_B', $b);
        $zone = Perimetre::pour($this->central);
        $this->assertSame(2, (int) app(PaiementsParrainage::class)->totaux($this->session, $zone)->rib_manquants);

        $this->actingAs($this->dr)->post(route('parrainage.listes-validees.rib', $a), ['rib' => ''])->assertSessionHasErrors('rib');
        $this->post(route('parrainage.listes-validees.rib', $a), ['banque' => 'Coris', 'rib' => 'BF03'])->assertSessionHasNoErrors();
        $this->post(route('parrainage.listes-validees.cheque', $b))->assertSessionHasNoErrors();

        $this->assertSame(['Coris', 'BF03'], [$a->fresh()->banque, $a->fresh()->rib]);
        $this->assertTrue($b->fresh()->paieParChequeTresor());
        $totaux = app(PaiementsParrainage::class)->totaux($this->session, $zone);
        $this->assertSame([0, 1], [(int) $totaux->rib_manquants, (int) $totaux->cheques_tresor]);

        // Plus rien à compléter ; la page Paiement affiche le chèque trésor
        $this->get(route('dashboard'))->assertOk()->assertDontSee('RIB à compléter');
        $this->actingAs($this->central)->get(route('parrainage.sessions.paiements', $this->session))->assertOk()->assertSee('Chèque trésor', false);

        // Un RIB existant ne se remplace pas depuis cet écran
        $this->actingAs($this->dr)->post(route('parrainage.listes-validees.rib', $a), ['rib' => 'AUTRE'])->assertRedirect();
        $this->assertSame('BF03', $a->fresh()->rib);
    }
}
