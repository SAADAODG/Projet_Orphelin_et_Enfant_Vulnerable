<?php

namespace Tests\Feature;

use App\Models\AppuiPartenaire;
use App\Models\Commune;
use App\Models\JournalActivite;
use App\Models\NatureAppui;
use App\Models\Oev;
use App\Models\Parrain;
use App\Models\User;
use App\Services\Parrainage\ParrainageService;
use Database\Seeders\CommuneSeeder;
use Database\Seeders\LocaliteSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ParrainTest extends TestCase
{
    use RefreshDatabase;

    private User $central;
    private User $dp;
    private User $dr;

    private Commune $ouagadougou;
    private Commune $ailleurs;

    private Parrain $parrain;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, LocaliteSeeder::class, CommuneSeeder::class]);

        $this->ouagadougou = Commune::where('nom', 'Ouagadougou')->firstOrFail();
        // Une commune d'une autre région, hors de la zone du DP et du DR
        $this->ailleurs = Commune::whereHas('province', fn ($q) => $q->where('region_id', '!=', $this->ouagadougou->province->region_id))->firstOrFail();

        $province = $this->ouagadougou->province;
        $this->central = User::factory()->create()->assignRole('agent DGFE');
        $this->dp = User::factory()->create(['region_id' => $province->region_id, 'province_id' => $province->id])->assignRole('DP');
        $this->dr = User::factory()->create(['region_id' => $province->region_id])->assignRole('DR');
        $this->parrain = Parrain::create(['type' => 'ong', 'nom' => 'ONG Espoir', 'actif' => true]);
    }

    private function oev(Commune $commune, string $etat = Oev::ETAT_INTEGRE): Oev
    {
        $integre = $etat === Oev::ETAT_INTEGRE;

        return Oev::create([
            'nom' => 'ENFANT', 'prenom' => Str::random(6), 'sexe' => 'F', 'date_naissance' => '2015-03-01',
            'statut' => 'orphelin_pere', 'handicap' => false, 'systeme_educatif' => 'classique',
            'nom_tuteur' => 'TUTEUR', 'prenom_tuteur' => 'Issa', 'contact_tuteur' => '+226 70 00 00 00',
            'etablissement_actuel' => 'École A', 'type_etablissement' => 'public', 'classe' => 'CM1', 'frais_scolarite' => 0,
            'region_id' => $commune->province->region_id, 'province_id' => $commune->province_id, 'commune_id' => $commune->id,
            'numero_dossier' => Oev::genererNumeroDossier(),
            'statut_dossier' => $etat,
            'code' => $integre ? Oev::genererCode() : null,
            'integre_at' => $integre ? now() : null,
        ]);
    }

    private function nature(string $code): NatureAppui
    {
        return NatureAppui::where('code', $code)->firstOrFail();
    }

    private function donneesAppui(Oev $oev, array $surcharge = []): array
    {
        return $surcharge + [
            'oev_id' => $oev->id,
            'parrain_id' => $this->parrain->id,
            'annee' => '2026-2027',
            'nature_appui_id' => $this->nature('scolaire')->id,
            'montant' => '45 000',
            'date_debut' => '2026-10-01',
            'date_fin' => '2027-06-30',
        ];
    }

    private function appui(Oev $oev, string $nature, string $annee = '2026-2027', ?Parrain $parrain = null): AppuiPartenaire
    {
        return AppuiPartenaire::create([
            'oev_id' => $oev->id, 'parrain_id' => ($parrain ?? $this->parrain)->id, 'annee' => $annee, 'nature_appui_id' => $this->nature($nature)->id,
        ]);
    }

    public function test_le_niveau_central_enregistre_un_parrain_sans_zone_d_intervention(): void
    {
        $this->actingAs($this->central)->post(route('parrainage.parrains.store'), [
            'type' => 'entreprise', 'nom' => 'Société Solidaire', 'contact_nom' => 'M. Kaboré', 'telephone' => '+226 70 11 22 33',
            'email' => 'contact@solidaire.bf', 'actif' => '1',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $parrain = Parrain::where('nom', 'Société Solidaire')->sole();
        $this->assertTrue($parrain->actif);
        $this->assertTrue(JournalActivite::de($parrain)->where('action', 'parrain.creation')->exists());

        $this->actingAs($this->central)->get(route('parrainage.parrains.show', $parrain))->assertOk()->assertSee('M. Kaboré')->assertDontSee('Zone d’intervention');
        $this->actingAs($this->central)->get(route('parrainage.parrains.index'))->assertOk()->assertSee('Société Solidaire');
        $this->actingAs($this->central)->get(route('parrainage.parrains.edit', $parrain))->assertOk()->assertDontSee('Ajouter une zone');
    }

    public function test_seul_le_niveau_central_gere_le_repertoire(): void
    {
        $this->actingAs($this->dp)->get(route('parrainage.parrains.index'))->assertOk()->assertSee('ONG Espoir')->assertDontSee('Nouveau parrain');
        $this->actingAs($this->dp)->post(route('parrainage.parrains.store'), ['type' => 'ong', 'nom' => 'Interdit'])->assertRedirect();
        $this->actingAs($this->dr)->put(route('parrainage.parrains.update', $this->parrain), ['type' => 'ong', 'nom' => 'Renommé'])->assertRedirect();

        $this->assertDatabaseMissing('parrains', ['nom' => 'Interdit']);
        $this->assertSame('ONG Espoir', $this->parrain->refresh()->nom);
    }

    public function test_un_parrain_avec_des_appuis_se_desactive_sans_se_supprimer(): void
    {
        $this->appui($this->oev($this->ouagadougou), 'sante');

        $this->actingAs($this->central)->delete(route('parrainage.parrains.destroy', $this->parrain))->assertSessionHas('error');
        $this->assertModelExists($this->parrain);

        $this->actingAs($this->central)->put(route('parrainage.parrains.update', $this->parrain), ['type' => 'ong', 'nom' => 'ONG Espoir', 'actif' => '0'])
            ->assertSessionHasNoErrors();
        $this->assertFalse($this->parrain->refresh()->actif);
        $this->assertTrue(JournalActivite::de($this->parrain)->where('description', 'like', 'Désactivation%')->exists());

        // Un parrain désactivé ne reçoit plus d'appui : un appui d'un autre parrain ne peut pas lui être réattribué
        $autre = Parrain::create(['type' => 'ong', 'nom' => 'Autre ONG']);
        $oev = $this->oev($this->ouagadougou);
        $appuiAutre = $this->appui($oev, 'scolaire', '2026-2027', $autre);
        $this->actingAs($this->central)->put(route('parrainage.appuis.update', $appuiAutre), $this->donneesAppui($oev))
            ->assertSessionHasErrors('parrain_id');
        $this->assertSame($autre->id, $appuiAutre->refresh()->parrain_id);

        // Sans appui ni contribution, la suppression est possible
        $vierge = Parrain::create(['type' => 'particulier', 'nom' => 'Particulier']);
        $this->actingAs($this->central)->delete(route('parrainage.parrains.destroy', $vierge))->assertSessionHasNoErrors();
        $this->assertModelMissing($vierge);
    }

    public function test_un_protocole_d_entente_s_enregistre_avec_son_document(): void
    {
        Storage::fake('local');
        $route = route('parrainage.parrains.engagements.store', $this->parrain);

        // Le document signé est obligatoire
        $this->actingAs($this->central)->post($route, ['date_engagement' => '2026-09-15', 'duree_mois' => 24])
            ->assertSessionHasErrorsIn('engagement', 'convention');
        // Année de plus de 4 chiffres : refusée
        $this->post($route, ['date_engagement' => '20260-09-15', 'convention' => UploadedFile::fake()->create('p.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrorsIn('engagement', 'date_engagement');

        // Nombre d'OEV, montant et natures ne se saisissent plus ici (ils se choisissent à chaque appui) : ignorés
        $this->post($route, [
            'date_engagement' => '2026-09-15', 'duree_mois' => 24, 'nombre_oev_prevu' => 50, 'montant_prevu' => '5 000 000',
            'natures_appui' => [$this->nature('scolaire')->id],
            'convention' => UploadedFile::fake()->create('protocole.pdf', 200, 'application/pdf'),
        ])->assertSessionHasNoErrors();

        $protocole = $this->parrain->engagements()->sole();
        $this->assertSame(24, (int) $protocole->duree_mois);
        $this->assertNull($protocole->montant_prevu);
        $this->assertNull($protocole->nombre_oev_prevu);
        Storage::disk('local')->assertExists($protocole->convention_chemin);

        $this->get(route('parrainage.parrains.show', $this->parrain))->assertOk()
            ->assertSee('Protocoles d’entente', false)->assertSee('protocole.pdf')->assertSee('15/09/2028')
            ->assertDontSee('Nombre d’OEV prévu', false);
        $this->actingAs($this->dp)->get(route('parrainage.parrains.engagements.convention', [$this->parrain, $protocole]))->assertOk();
    }

    public function test_l_accord_signe_depend_du_type_de_parrain(): void
    {
        // Organisation : protocole d'entente ou convention de partenariat
        $this->actingAs($this->central)->get(route('parrainage.parrains.show', $this->parrain))->assertOk()
            ->assertSee('Protocoles d’entente et conventions de partenariat', false)->assertSee('Charger un protocole ou une convention', false);

        // Particulier : engagement
        $particulier = Parrain::create(['type' => 'particulier', 'nom' => 'M. Ouédraogo', 'actif' => true]);
        $this->get(route('parrainage.parrains.show', $particulier))->assertOk()
            ->assertSee('Engagements')->assertSee('Charger un engagement')->assertDontSee('Protocole d’entente', false);
    }

    public function test_l_etat_est_un_parrain_unique_sans_protocole(): void
    {
        Storage::fake('local');
        $etat = Parrain::where('type', Parrain::TYPE_ETAT)->sole();
        $this->assertSame(Parrain::NOM_ETAT, $etat->nom);
        $this->assertFalse($etat->estSupprimable());

        // Dans le répertoire ; ni protocole ni convention ; ses listes d'OEV se préparent comme pour un autre parrain
        $this->actingAs($this->central)->get(route('parrainage.parrains.index'))->assertOk()->assertSee(Parrain::NOM_ETAT);
        $this->get(route('parrainage.parrains.show', $etat))->assertOk()
            ->assertDontSee('id="modaleProtocole"', false)->assertDontSee('Charger un', false)
            ->assertSee('sans protocole ni convention', false)->assertSee('Liste d’OEV pour ce parrain', false);
        $this->post(route('parrainage.parrains.engagements.store', $etat), [
            'date_engagement' => '2026-09-15', 'convention' => UploadedFile::fake()->create('p.pdf', 10, 'application/pdf'),
        ])->assertRedirect();
        $this->assertSame(0, $etat->engagements()->count());

        // Ne se supprime pas, garde son type ; l'État n'est pas proposé à la création
        $this->delete(route('parrainage.parrains.destroy', $etat))->assertSessionHas('error');
        $this->assertModelExists($etat);
        $this->put(route('parrainage.parrains.update', $etat), ['type' => 'ong', 'nom' => 'État burkinabè', 'contact_nom' => 'DGFE', 'actif' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertSame(Parrain::TYPE_ETAT, $etat->refresh()->type);
        $this->post(route('parrainage.parrains.store'), ['type' => 'etat', 'nom' => 'Autre État', 'actif' => '1'])->assertSessionHasErrors('type');
        $this->assertSame(1, Parrain::where('type', Parrain::TYPE_ETAT)->count());
    }

    public function test_la_dgfe_corrige_un_appui_d_un_oev_integre(): void
    {
        $oev = $this->oev($this->ouagadougou);
        $appui = $this->appui($oev, 'sante');

        $this->actingAs($this->central)->put(route('parrainage.appuis.update', $appui), $this->donneesAppui($oev))
            ->assertRedirect(route('parrainage.appuis.index'))
            ->assertSessionHasNoErrors();

        $appui->refresh();
        $this->assertSame(45_000, $appui->montant);
        $this->assertSame($this->nature('scolaire')->id, $appui->nature_appui_id);
        $this->assertSame($this->central->id, $appui->updated_by);
        $this->assertTrue(JournalActivite::de($appui)->where('action', 'appui_partenaire.modification')->exists());

        // Rattacher l'appui à un OEV dont le dossier n'est pas intégré : refusé
        $this->actingAs($this->central)->put(route('parrainage.appuis.update', $appui), $this->donneesAppui($this->oev($this->ouagadougou, Oev::ETAT_VALIDE)))
            ->assertSessionHasErrors('oev_id');
        $this->assertSame($oev->id, $appui->refresh()->oev_id);
    }

    public function test_le_dp_et_le_dr_constatent_la_remise_d_un_appui_de_leur_zone(): void
    {
        $oev = $this->oev($this->ouagadougou);
        $appui = $this->appui($oev, 'scolaire');
        $lointain = $this->appui($this->oev($this->ailleurs), 'scolaire');
        $route = route('parrainage.appuis.constat', $appui);

        // À vérifier tant que rien n'est constaté ; bouton « Constater » et entrée de menu propre
        $this->actingAs($this->dp)->get(route('parrainage.appuis.index'))->assertOk()
            ->assertSee('Suivi des appuis des parrains')->assertSee('Constater')->assertSee('modaleConstat')
            ->assertViewHas('compteurs', fn ($c) => $c['a_verifier'] === 1 && $c['total'] === 1);

        // Non reçu ou reçu en partie : observation obligatoire ; pas de date future
        $this->post($route, ['constat' => AppuiPartenaire::NON_RECU, 'constate_le' => now()->toDateString()])
            ->assertSessionHasErrors('constat_observation');
        $this->post($route, ['constat' => AppuiPartenaire::RECU, 'constate_le' => now()->addDay()->toDateString()])
            ->assertSessionHasErrors('constate_le');
        $this->assertNull($appui->refresh()->constat);

        $this->post($route, ['constat' => AppuiPartenaire::RECU_EN_PARTIE, 'constate_le' => now()->toDateString(), 'constat_observation' => 'Fournitures remises, frais non payés'])
            ->assertSessionHasNoErrors();
        $appui->refresh();
        $this->assertSame(AppuiPartenaire::RECU_EN_PARTIE, $appui->constat);
        $this->assertSame($this->dp->id, $appui->constate_par);
        $this->assertTrue(JournalActivite::de($appui)->where('action', 'appui_partenaire.constat')->exists());

        // Le DR corrige le constat ; filtre « Reçu »
        $this->actingAs($this->dr)->post($route, ['constat' => AppuiPartenaire::RECU, 'constate_le' => now()->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame(AppuiPartenaire::RECU, $appui->refresh()->constat);
        $this->assertNull($appui->constat_observation);
        $this->get(route('parrainage.appuis.index', ['constat' => AppuiPartenaire::RECU]))->assertOk()
            ->assertSee($oev->prenom)->assertViewHas('compteurs', fn ($c) => $c[AppuiPartenaire::RECU] === 1 && $c['a_verifier'] === 0);

        // Hors de sa zone, ou au niveau central (qui enregistre les appuis) : refusé
        $this->actingAs($this->dp)->post(route('parrainage.appuis.constat', $lointain), ['constat' => AppuiPartenaire::RECU, 'constate_le' => now()->toDateString()])
            ->assertAccesRefuse();
        $this->actingAs($this->central)->post($route, ['constat' => AppuiPartenaire::NON_RECU, 'constate_le' => now()->toDateString(), 'constat_observation' => 'x'])
            ->assertAccesRefuse();
        $this->assertNull($lointain->refresh()->constat);
        $this->assertSame(AppuiPartenaire::RECU, $appui->refresh()->constat);
        $this->actingAs($this->central)->get(route('parrainage.appuis.index'))->assertOk()->assertDontSee('modaleConstat');

        // L'administrateur peut tout faire : menu « Suivi des appuis » et constat partout
        $admin = User::factory()->create()->assignRole('administrateur');
        $this->actingAs($admin)->get(route('parrainage.appuis.index'))->assertOk()
            ->assertSee('Suivi des appuis des parrains')->assertSee('modaleConstat')->assertSee('modaleCorrection')->assertSee(route('parrainage.appuis.update', $lointain), false);
        $this->post(route('parrainage.appuis.constat', $lointain), ['constat' => AppuiPartenaire::NON_RECU, 'constate_le' => now()->toDateString(), 'constat_observation' => 'Rien reçu'])
            ->assertSessionHasNoErrors();
        $this->assertSame(AppuiPartenaire::NON_RECU, $lointain->refresh()->constat);
    }

    public function test_un_appui_non_recu_libere_l_enfant_et_la_dgfe_relance_le_parrain(): void
    {
        $service = $this->app->make(ParrainageService::class);
        $oev = $this->oev($this->ouagadougou);
        $appui = $this->appui($oev, 'scolaire');
        $this->assertTrue($service->estDejaAppuye($oev->id, '2026-2027', 'scolaire'));

        // Le DP constate « Non reçu » : l'enfant n'est plus compté comme appuyé (autre parrain, État), pas de doublon
        $this->actingAs($this->dp)->post(route('parrainage.appuis.constat', $appui), [
            'constat' => AppuiPartenaire::NON_RECU, 'constate_le' => now()->toDateString(), 'constat_observation' => 'Kit jamais livré',
        ])->assertSessionHasNoErrors();
        $this->assertFalse($service->estDejaAppuye($oev->id, '2026-2027', 'scolaire'));
        $this->assertSame([], $service->getOevAppuyesParPartenaire('2026-2027', 'scolaire'));
        $this->assertSame([], $service->doublonsAppui($oev->id, '2026-2027', $this->nature('scolaire')));

        // Pastille rouge de la DGFE sur « Parrains », qui mène aux appuis à relancer ; le DP ne relance pas
        $this->actingAs($this->dp)->post(route('parrainage.appuis.relance', $appui))->assertAccesRefuse();
        $this->actingAs($this->central)->get(route('dashboard'))->assertOk()
            ->assertSee('1 appui(s) non reçu(s) à relancer')
            ->assertSee(route('parrainage.appuis.index', ['constat' => 'a_relancer']), false);
        $this->get(route('parrainage.appuis.index', ['constat' => 'a_relancer']))->assertOk()
            ->assertSee('Non reçus à relancer')->assertSee('Parrain à relancer')->assertSee('Parrain relancé');

        $this->post(route('parrainage.appuis.relance', $appui))->assertSessionHasNoErrors();
        $this->assertSame($this->central->id, $appui->refresh()->relance_par);
        $this->assertTrue(JournalActivite::de($appui)->where('action', 'appui_partenaire.relance')->exists());
        $this->get(route('dashboard'))->assertDontSee('non reçu(s) à relancer');

        // Nouveau constat : la relance est remise à zéro ; « Reçu » : l'enfant compte de nouveau comme appuyé
        $this->actingAs($this->dp)->post(route('parrainage.appuis.constat', $appui), ['constat' => AppuiPartenaire::RECU, 'constate_le' => now()->toDateString()]);
        $this->assertNull($appui->refresh()->relance_le);
        $this->assertTrue($service->estDejaAppuye($oev->id, '2026-2027', 'scolaire'));
        $this->actingAs($this->central)->post(route('parrainage.appuis.relance', $appui))->assertRedirect();
        $this->assertNull($appui->refresh()->relance_le);
    }

    public function test_rg01_un_deuxieme_appui_de_meme_nature_exige_une_confirmation_avec_motif(): void
    {
        $oev = $this->oev($this->ouagadougou);
        $this->appui($oev, 'scolaire');
        $second = $this->appui($oev, 'sante');
        $route = route('parrainage.appuis.update', $second);

        // Corrigé en même nature, même année : avertissement, rien n'est modifié
        $this->actingAs($this->central)->put($route, $this->donneesAppui($oev))
            ->assertRedirect()
            ->assertSessionHas('doublons');
        $this->assertSame($this->nature('sante')->id, $second->refresh()->nature_appui_id);

        // Confirmation sans motif : refusée
        $this->actingAs($this->central)->put($route, $this->donneesAppui($oev, ['confirmer_doublon' => '1']))
            ->assertSessionHasErrors('motif_doublon');
        $this->assertSame($this->nature('sante')->id, $second->refresh()->nature_appui_id);

        // Confirmation avec motif : enregistré et tracé
        $this->actingAs($this->central)->put($route, $this->donneesAppui($oev, ['confirmer_doublon' => '1', 'motif_doublon' => 'Complément des frais d’internat']))
            ->assertSessionHasNoErrors();
        $this->assertSame('Complément des frais d’internat', $second->refresh()->motif_doublon);

        // Autre nature, ou autre année : aucun avertissement (et plus de motif)
        $this->actingAs($this->central)->put($route, $this->donneesAppui($oev, ['nature_appui_id' => $this->nature('alimentaire')->id]))
            ->assertSessionMissing('doublons')->assertSessionHasNoErrors();
        $this->assertNull($second->refresh()->motif_doublon);
        $this->actingAs($this->central)->put($route, $this->donneesAppui($oev, ['annee' => '2027-2028']))
            ->assertSessionMissing('doublons')->assertSessionHasNoErrors();
        $this->assertSame(2, AppuiPartenaire::count());
    }

    public function test_est_deja_appuye_ne_compte_que_la_meme_nature_la_meme_annee(): void
    {
        $service = $this->app->make(ParrainageService::class);
        $oev = $this->oev($this->ouagadougou);
        $autre = $this->oev($this->ailleurs);
        $this->appui($oev, 'sante');
        $this->appui($autre, 'scolaire');

        $this->assertTrue($service->estDejaAppuye($oev->id, '2026-2027', 'sante'));
        $this->assertTrue($service->estDejaAppuye($oev->id, '2026-2027', $this->nature('sante')->id));
        $this->assertFalse($service->estDejaAppuye($oev->id, '2026-2027', 'scolaire'));
        $this->assertFalse($service->estDejaAppuye($oev->id, '2027-2028', 'sante'));
        $this->assertFalse($service->estDejaAppuye($oev->id, '2026-2027', 'nature_inconnue'));

        $this->assertSame([$autre->id], $service->getOevAppuyesParPartenaire('2026-2027', 'scolaire'));
        $this->assertSame([$oev->id], $service->getOevAppuyesParPartenaire('2026-2027', 'sante'));
        $this->assertSame([], $service->getOevAppuyesParPartenaire('2027-2028', 'scolaire'));
    }

    public function test_chacun_ne_voit_que_les_appuis_de_sa_zone(): void
    {
        $proche = $this->oev($this->ouagadougou);
        $lointain = $this->oev($this->ailleurs);
        $appuiProche = $this->appui($proche, 'sante');
        $appuiLointain = $this->appui($lointain, 'sante');

        foreach ([$this->dp, $this->dr] as $agent) {
            $this->actingAs($agent)->get(route('parrainage.appuis.index'))
                ->assertOk()->assertSee($proche->prenom)->assertDontSee($lointain->prenom);
        }
        $this->actingAs($this->central)->get(route('parrainage.appuis.index'))
            ->assertOk()->assertSee($proche->prenom)->assertSee($lointain->prenom);

        // Le DP et le DR ne corrigent pas d'appui (la DGFE seule), même dans leur zone
        $this->actingAs($this->dp)->get(route('parrainage.appuis.edit', $appuiProche))->assertAccesRefuse();
        $this->actingAs($this->dp)->get(route('parrainage.appuis.edit', $appuiLointain))->assertRedirect();
        $this->actingAs($this->dp)->put(route('parrainage.appuis.update', $appuiLointain), $this->donneesAppui($lointain))->assertRedirect();
        $this->actingAs($this->dr)->put(route('parrainage.appuis.update', $appuiProche), $this->donneesAppui($proche, ['nature_appui_id' => $this->nature('alimentaire')->id]))->assertRedirect();
        $this->assertSame($this->nature('sante')->id, $appuiProche->refresh()->nature_appui_id);
        $this->assertSame($this->nature('sante')->id, $appuiLointain->refresh()->nature_appui_id);
    }

    public function test_les_ecrans_des_appuis(): void
    {
        $oev = $this->oev($this->ouagadougou);
        $appui = $this->appui($oev, 'scolaire');

        // Ni saisie d'appui un par un ni import : les appuis viennent de la liste remise au parrain
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('parrainage.appuis.create'));
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('parrainage.appuis.import'));
        $this->actingAs($this->dp)->get(route('parrainage.appuis.index'))
            ->assertOk()->assertDontSee('nouvelAppuiModal')->assertDontSee('Importer (Excel)')->assertSee('ONG Espoir')->assertSee($oev->code);
        $this->actingAs($this->central)->get(route('parrainage.parrains.index'))->assertOk()->assertSee('nouveauParrainModal');
        $this->actingAs($this->central)->get(route('parrainage.appuis.edit', $appui))->assertOk()->assertSee($oev->code);
        // Correction dans une fenêtre de la liste (plus de page à part) ; rouverte avec la saisie en cas de doublon à confirmer
        $this->get(route('parrainage.appuis.index'))->assertOk()->assertSee('modaleCorrection')
            ->assertSee('data-action="' . route('parrainage.appuis.update', $appui) . '"', false)
            ->assertDontSee('href="' . route('parrainage.appuis.edit', $appui) . '"', false);
        $this->appui($oev, 'sante');
        $this->from(route('parrainage.appuis.index'))->put(route('parrainage.appuis.update', $appui), [
            'action_correction' => route('parrainage.appuis.update', $appui), 'oev_id' => $oev->id, 'parrain_id' => $this->parrain->id,
            'annee' => '2026-2027', 'nature_appui_id' => $this->nature('sante')->id,
        ])->assertRedirect(route('parrainage.appuis.index'))->assertSessionHas('doublons');
        $this->get(route('parrainage.appuis.index'))->assertOk()->assertSee('Je confirme l’enregistrement de ce deuxième appui', false)
            ->assertSee('action="' . route('parrainage.appuis.update', $appui) . '"', false);
        $this->actingAs($this->dp)->get(route('parrainage.parrains.show', $this->parrain))->assertOk()->assertSee('2026-2027');
    }
}
