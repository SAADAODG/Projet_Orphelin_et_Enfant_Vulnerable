<?php

namespace Tests\Feature;

use App\Models\AppuiPartenaire;
use App\Models\Commune;
use App\Models\JournalActivite;
use App\Models\NatureAppui;
use App\Models\Oev;
use App\Models\Parrain;
use App\Models\SessionParrainage;
use App\Models\User;
use App\Services\Parrainage\SourceSelection;
use Database\Seeders\CommuneSeeder;
use Database\Seeders\LocaliteSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DesactivationOevTest extends TestCase
{
    use RefreshDatabase;

    private User $dp;
    private User $dr;
    private User $central;
    private Oev $oev;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, LocaliteSeeder::class, CommuneSeeder::class]);

        $commune = Commune::where('nom', 'Ouagadougou')->firstOrFail();
        $province = $commune->province;
        $this->dp = User::factory()->create(['region_id' => $province->region_id, 'province_id' => $province->id])->assignRole('DP');
        $this->dr = User::factory()->create(['region_id' => $province->region_id])->assignRole('DR');
        $this->central = User::factory()->create()->assignRole('agent DGFE');

        $this->oev = Oev::create([
            'nom' => 'OUEDRAOGO', 'prenom' => 'Awa', 'sexe' => 'F', 'date_naissance' => '2015-03-01',
            'statut' => 'orphelin_pere', 'handicap' => false, 'systeme_educatif' => 'classique',
            'nom_tuteur' => 'TUTEUR', 'prenom_tuteur' => 'Issa', 'contact_tuteur' => '+226 70 00 00 00',
            'etablissement_actuel' => 'École A', 'type_etablissement' => 'public', 'classe' => 'CM1', 'frais_scolarite' => 0,
            'region_id' => $province->region_id, 'province_id' => $province->id, 'commune_id' => $commune->id,
            'numero_dossier' => Oev::genererNumeroDossier(), 'code' => Oev::genererCode(),
            'statut_dossier' => Oev::ETAT_INTEGRE, 'integre_at' => now(),
        ]);
    }

    public function test_le_dr_demande_et_le_central_valide_la_desactivation(): void
    {
        $this->actingAs($this->dr)->get(route('oevs.show', $this->oev))->assertOk()->assertSee('Demander la désactivation');
        $this->actingAs($this->dr)->post(route('oevs.desactiver', $this->oev), ['desactivation_motif' => 'deces', 'desactivation_commentaire' => 'Décédé le 02/10/2026'])
            ->assertSessionHasNoErrors();
        $this->assertSame(Oev::DESACTIVATION_DEMANDEE, $this->oev->refresh()->desactivation_etat);
        // La précision n'accompagne que le motif « Autre »
        $this->assertNull($this->oev->desactivation_commentaire);
        $this->assertSame($this->dr->id, $this->oev->desactivation_demandee_par);
        // Tant que la demande n'est pas validée, l'OEV reste bénéficiaire
        $this->assertSame(1, Oev::beneficiaires()->count());

        // Notification du niveau central : pastille sur « Liste des OEV », qui mène aux demandes
        $this->actingAs($this->central)->get(route('dashboard'))->assertOk()
            ->assertSee('1 demande(s) de désactivation à traiter')
            ->assertSee(route('oevs.sortants', ['vue' => 'demandes']), false);
        $this->actingAs($this->dr)->get(route('dashboard'))->assertOk()->assertDontSee('demande(s) de désactivation à traiter');

        // Le DR ne décide pas lui-même
        $this->actingAs($this->dr)->post(route('oevs.desactivation.decider', $this->oev), ['decision' => 'valider'])->assertRedirect();
        $this->assertSame(Oev::DESACTIVATION_DEMANDEE, $this->oev->refresh()->desactivation_etat);

        $this->actingAs($this->central)->post(route('oevs.desactivation.decider', $this->oev), ['decision' => 'valider'])
            ->assertSessionHasNoErrors();
        $this->oev->refresh();
        $this->assertTrue($this->oev->estDesactive());
        $this->assertSame($this->central->id, $this->oev->desactive_par);
        $this->assertSame(0, Oev::beneficiaires()->count());

        $this->assertSame(
            ['oev.desactivation_demandee', 'oev.desactivation'],
            JournalActivite::de($this->oev)->get()->reverse()->pluck('action')->values()->all(),
        );
        $this->actingAs($this->central)->get(route('oevs.show', $this->oev))->assertOk()->assertSee('OEV désactivé')->assertSee('Décès');
    }

    public function test_l_ecran_des_oev_sortants_liste_les_desactives_et_les_demandes(): void
    {
        $this->actingAs($this->dr)->post(route('oevs.desactiver', $this->oev), ['desactivation_motif' => 'majorite']);

        $this->actingAs($this->central)->get(route('oevs.sortants', ['vue' => 'demandes']))
            ->assertOk()->assertSee('OUEDRAOGO Awa')->assertSee('Devenu majeur')->assertSee('Valider');
        $this->get(route('oevs.sortants'))->assertOk()->assertDontSee('OUEDRAOGO Awa')->assertSee('Aucun OEV désactivé');

        // Onglet « OEV sortants » de la Liste des OEV : la demande en attente est signalée
        $this->get(route('oevs.liste'))->assertOk()->assertSee('OEV sortants')->assertSee('1 à traiter')->assertSee('OUEDRAOGO');

        $this->post(route('oevs.desactivation.decider', $this->oev), ['decision' => 'valider']);
        $this->get(route('oevs.sortants'))->assertOk()->assertSee('OUEDRAOGO Awa')->assertSee('Réactiver');
        // Désactivé : il quitte l'onglet « OEV actifs »
        $this->get(route('oevs.liste'))->assertOk()->assertDontSee('OUEDRAOGO')->assertDontSee('à traiter');
        $this->get(route('oevs.sortants', ['q' => 'awa']))->assertOk()->assertSee('OUEDRAOGO Awa');
        $this->get(route('oevs.sortants', ['motif' => 'deces']))->assertOk()->assertDontSee('OUEDRAOGO Awa');

        // Le DP consulte sans pouvoir réactiver
        $this->actingAs($this->dp)->get(route('oevs.sortants'))->assertOk()->assertSee('OUEDRAOGO Awa')->assertDontSee('Réactiver');
    }

    public function test_le_central_refuse_une_demande_avec_un_motif(): void
    {
        $this->actingAs($this->dr)->post(route('oevs.desactiver', $this->oev), ['desactivation_motif' => 'majorite']);

        $this->actingAs($this->central)->post(route('oevs.desactivation.decider', $this->oev), ['decision' => 'refuser'])
            ->assertSessionHasErrors('motif_refus');
        $this->actingAs($this->central)->post(route('oevs.desactivation.decider', $this->oev), ['decision' => 'refuser', 'motif_refus' => 'L’enfant a 16 ans'])
            ->assertSessionHasNoErrors();

        $this->assertNull($this->oev->refresh()->desactivation_etat);
        $this->assertSame('L’enfant a 16 ans', JournalActivite::de($this->oev)->first()->details['motif']);
    }

    public function test_le_motif_autre_exige_une_precision_et_le_dp_ne_demande_plus(): void
    {
        // Champ de précision masqué tant que « Autre » n'est pas choisi ; aucune pièce jointe demandée
        $fiche = $this->actingAs($this->dr)->get(route('oevs.show', $this->oev))->assertOk()->assertDontSee('pièce justificative');
        $this->assertMatchesRegularExpression('/data-precision-desactivation\s+hidden\s*>/', $fiche->getContent());
        $this->actingAs($this->dr)->post(route('oevs.desactiver', $this->oev), ['desactivation_motif' => 'autre'])
            ->assertSessionHasErrors('desactivation_commentaire');
        // Après l'erreur, « Autre » reste choisi : le champ est réaffiché
        $this->assertDoesNotMatchRegularExpression('/data-precision-desactivation\s+hidden/', $this->get(route('oevs.show', $this->oev))->getContent());
        // Le DP ne demande plus la désactivation : c'est le DR
        $this->actingAs($this->dp)->get(route('oevs.show', $this->oev))->assertOk()->assertDontSee('Demander la désactivation');
        $this->actingAs($this->dp)->post(route('oevs.desactiver', $this->oev), ['desactivation_motif' => 'deces'])->assertRedirect();

        $this->assertNull($this->oev->refresh()->desactivation_etat);
    }

    public function test_les_oev_ayant_atteint_l_age_de_sortie_sont_listes_pour_le_dr(): void
    {
        // Âge de sortie par défaut dépassé (né il y a 25 ans) : exclu des aides, à désactiver
        $this->oev->update(['date_naissance' => now()->subYears(25)->toDateString()]);
        $this->assertSame(0, Oev::beneficiaires()->count());

        $this->actingAs($this->dr)->get(route('oevs.liste'))->assertOk()->assertSee('1 âge atteint');
        $this->actingAs($this->dr)->get(route('oevs.sortants', ['vue' => 'age']))->assertOk()
            ->assertSee('OUEDRAOGO Awa')->assertSee('Âge de sortie atteint')->assertSee('À faire');
        // Sur la fiche, le motif « Devenu majeur » est proposé d'office
        $this->actingAs($this->dr)->get(route('oevs.show', $this->oev))->assertOk()
            ->assertSee('Il a atteint l’âge de sortie', false)
            ->assertSee('<option value="majorite" selected', false);

        $this->actingAs($this->dr)->post(route('oevs.desactiver', $this->oev), ['desactivation_motif' => 'majorite'])->assertSessionHasNoErrors();
        $this->get(route('oevs.sortants', ['vue' => 'age']))->assertOk()->assertSee('Demandée');

        $this->actingAs($this->central)->post(route('oevs.desactivation.decider', $this->oev), ['decision' => 'valider']);
        $this->actingAs($this->dr)->get(route('oevs.sortants', ['vue' => 'age']))->assertOk()
            ->assertDontSee('OUEDRAOGO Awa')->assertSee('Aucun OEV actif n’a atteint l’âge de sortie', false);
    }

    public function test_le_menu_d_une_fiche_suit_l_etape_du_dossier(): void
    {
        $actif = fn (string $route) => '<a class="nav-link active" href="' . route($route) . '"';

        // OEV intégré : « Liste des OEV » (et non « Constituer dossier enfant ») pour le DP, le DR et le central
        foreach ([$this->dp, $this->dr, $this->central] as $utilisateur) {
            $this->actingAs($utilisateur)->get(route('oevs.show', $this->oev))->assertOk()
                ->assertSee($actif('oevs.liste'), false)
                ->assertDontSee('<a class="nav-link active" href="' . route('oevs.index') . '"', false);
        }

        // Dossier soumis : « Validation des dossiers » pour le DR, « Constituer dossier enfant » pour le DP
        $this->oev->update(['statut_dossier' => Oev::ETAT_SOUMIS, 'code' => null]);
        $this->actingAs($this->dr)->get(route('oevs.show', $this->oev))->assertOk()->assertSee($actif('oevs.validation'), false);
        $this->actingAs($this->dp)->get(route('oevs.show', $this->oev))->assertOk()->assertSee($actif('oevs.index'), false);

        // Dossier validé par le DR : « Intégration des OEV » pour le niveau central
        $this->oev->update(['statut_dossier' => Oev::ETAT_VALIDE]);
        $this->actingAs($this->central)->get(route('oevs.show', $this->oev))->assertOk()->assertSee($actif('oevs.integration'), false);
    }

    public function test_les_dossiers_se_traitent_dans_l_ordre_d_arrivee_et_le_retard_est_signale(): void
    {
        $dossier = fn (string $nom, string $etat, array $dates) => tap($this->oev->replicate(['code']), function (Oev $o) use ($nom, $etat, $dates) {
            $o->fill(['nom' => $nom, 'numero_dossier' => Oev::genererNumeroDossier(), 'statut_dossier' => $etat, 'integre_at' => null] + $dates)->save();
        });
        $recent = $dossier('RECENT', Oev::ETAT_SOUMIS, ['soumis_at' => now()->subDays(2)]);
        $ancien = $dossier('ANCIEN', Oev::ETAT_SOUMIS, ['soumis_at' => now()->subDays(12)]);
        $dossier('A_INTEGRER', Oev::ETAT_VALIDE, ['soumis_at' => now()->subDays(20), 'verifie_at' => now()->subDays(3)]);

        // DR : premier arrivé, premier traité ; plus de 10 jours d'attente : « En retard », sans blocage
        $page = $this->actingAs($this->dr)->get(route('oevs.validation'))->assertOk()->assertSee('En retard · 12 j')->getContent();
        $this->assertLessThan(strpos($page, 'RECENT'), strpos($page, 'ANCIEN'));
        $this->get(route('oevs.show', $ancien))->assertOk()->assertSee('En retard : en attente depuis 12 jours');
        $this->get(route('oevs.show', $recent))->assertOk()->assertDontSee('En retard');

        // Niveau central : nouveau dossier à intégrer signalé (pastille et notification)
        $this->actingAs($this->central)->get(route('dashboard'))->assertOk()
            ->assertSee('1 dossier(s) à intégrer')->assertSee('1 dossier(s) validé(s) à intégrer');
    }

    public function test_la_fiche_ramene_a_la_page_d_origine(): void
    {
        $extraction = route('extraction.index', ['q' => 'OUEDRAOGO']);
        $fiche = route('oevs.show', $this->oev);

        // Sans page d'origine : la liste de l'étape du dossier
        $this->actingAs($this->central)->get($fiche)->assertOk()->assertSee('href="' . route('oevs.liste') . '"', false)->assertSee('Liste des OEV');

        // Ouverte depuis « Filtrage et extraction » : retour à la liste filtrée
        $this->withHeader('Referer', $extraction)->get($fiche)->assertOk()
            ->assertSee('href="' . e($extraction) . '"', false)->assertSee('Filtrage et extraction');
        // Après une action sur la fiche (ou sa modification), l'origine reste la même
        $this->withHeader('Referer', $fiche)->get($fiche)->assertSee('href="' . e($extraction) . '"', false);
        $this->withHeader('Referer', route('oevs.edit', $this->oev))->get($fiche)->assertSee('href="' . e($extraction) . '"', false);
        // Un site extérieur n'est jamais retenu
        $this->withHeader('Referer', 'https://exemple.org/page')->get(route('parrainage.parrains.index'))->assertOk()->assertDontSee('exemple.org');
    }

    public function test_un_oev_desactive_ne_beneficie_plus_d_aucune_aide_puis_est_reactive(): void
    {
        $this->actingAs($this->central)->post(route('oevs.desactiver', $this->oev), ['desactivation_motif' => 'deces'])->assertSessionHasNoErrors();
        $this->assertTrue($this->oev->refresh()->estDesactive());

        // Plus d'appui possible, plus compté parmi les éligibles
        $parrain = Parrain::create(['type' => 'ong', 'nom' => 'ONG Espoir']);
        $appui = [
            'oev_id' => $this->oev->id, 'parrain_id' => $parrain->id, 'annee' => '2026-2027',
            'nature_appui_id' => NatureAppui::where('code', 'sante')->value('id'),
        ];
        // Un appui existant ne peut plus être corrigé pour cet OEV
        $existant = AppuiPartenaire::create($appui + ['nature_appui_id' => NatureAppui::where('code', 'alimentaire')->value('id')]);
        $this->actingAs($this->central)->put(route('parrainage.appuis.update', $existant), $appui)->assertSessionHasErrors('oev_id');
        $session = new SessionParrainage(['enveloppe' => 1000]);
        $this->assertSame([], $this->app->make(SourceSelection::class)->eligiblesParRegion($session));

        // Réactivation : niveau central, motif obligatoire
        $this->actingAs($this->dp)->post(route('oevs.reactiver', $this->oev), ['motif_reactivation' => 'Erreur'])->assertRedirect();
        $this->assertTrue($this->oev->refresh()->estDesactive());
        $this->actingAs($this->central)->post(route('oevs.reactiver', $this->oev), [])->assertSessionHasErrors('motif_reactivation');
        $this->actingAs($this->central)->post(route('oevs.reactiver', $this->oev), ['motif_reactivation' => 'Homonyme : décès d’un autre enfant'])
            ->assertSessionHasNoErrors();

        $this->assertNull($this->oev->refresh()->desactivation_etat);
        $this->actingAs($this->central)->put(route('parrainage.appuis.update', $existant), $appui)->assertSessionHasNoErrors();
        $this->assertSame($appui['nature_appui_id'], $existant->refresh()->nature_appui_id);
    }
}
