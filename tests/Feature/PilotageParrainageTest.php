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
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PilotageParrainageTest extends TestCase
{
    use RefreshDatabase;

    private User $central;
    private User $dr;
    private User $dp;
    private Commune $ouagadougou;
    private Commune $ailleurs;
    private SessionParrainage $session;
    private Parrain $parrain;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, LocaliteSeeder::class, CommuneSeeder::class]);

        $this->ouagadougou = Commune::where('nom', 'Ouagadougou')->firstOrFail();
        $this->ailleurs = Commune::whereHas('province', fn ($q) => $q->where('region_id', '!=', $this->ouagadougou->province->region_id))->firstOrFail();
        $province = $this->ouagadougou->province;
        $this->central = User::factory()->create()->assignRole('agent DGFE');
        $this->dr = User::factory()->create(['region_id' => $province->region_id])->assignRole('DR');
        $this->dp = User::factory()->create(['region_id' => $province->region_id, 'province_id' => $province->id])->assignRole('DP');

        $this->session = SessionParrainage::create([
            'description' => 'Session principale', 'annee' => '2026-2027', 'numero' => 1, 'type_appui' => SessionParrainage::TYPE_SCOLAIRE,
            'enveloppe' => 1_000_000, 'plafond_beneficiaire' => 50_000,
            'date_ouverture' => '2026-10-01', 'etat' => SessionParrainage::ETAT_VALIDEE,
        ]);
        $this->parrain = Parrain::create(['type' => 'ong', 'nom' => 'ONG Espoir', 'actif' => true]);
    }

    private function oev(Commune $commune, array $attributs = []): Oev
    {
        return Oev::create($attributs + [
            'nom' => 'ENFANT', 'prenom' => Str::random(6), 'sexe' => 'F', 'date_naissance' => now()->subYears(10)->toDateString(),
            'statut' => 'orphelin_pere', 'handicap' => false, 'systeme_educatif' => 'classique', 'niveau_etude' => 'primaire',
            'nom_tuteur' => 'TUTEUR', 'prenom_tuteur' => 'Issa', 'contact_tuteur' => '+226 70 00 00 00',
            'etablissement_actuel' => 'École A', 'type_etablissement' => 'public', 'classe' => 'CM1', 'frais_scolarite' => 30_000,
            'region_id' => $commune->province->region_id, 'province_id' => $commune->province_id, 'commune_id' => $commune->id,
            'numero_dossier' => Oev::genererNumeroDossier(), 'code' => Oev::genererCode(),
            'statut_dossier' => Oev::ETAT_INTEGRE, 'integre_at' => now(),
        ]);
    }

    /** Simule les modules de Nakoulma : liste définitive, établissements (dont un sans RIB), liste d'attente, résultats. */
    private function brancherSelection(array $definitive, array $attente = [], array $resultats = []): void
    {
        $this->app->instance(SourceSelection::class, new class($definitive, $attente, $resultats) implements SourceSelection
        {
            public function __construct(private array $definitive, private array $attente, private array $resultats)
            {
            }

            public function disponible(): bool
            {
                return true;
            }

            public function eligiblesParRegion(SessionParrainage $session): array
            {
                return [];
            }

            public function montantEngage(SessionParrainage $session): ?int
            {
                return (int) collect($this->definitive)->sum('montant_retenu');
            }

            public function listeDefinitive(SessionParrainage $session): Collection
            {
                return collect($this->definitive);
            }


            public function etablissements(): Collection
            {
                return collect([
                    ['id' => 1, 'nom' => 'Lycée Zinda', 'type' => 'Public', 'region_id' => null, 'province_id' => null, 'commune_id' => null,
                        'banque' => 'BICIA-B', 'code_banque' => 'BF023', 'code_guichet' => '01001', 'numero_compte' => '123456789', 'cle_rib' => '45', 'titulaire' => 'Lycée Zinda'],
                    ['id' => 2, 'nom' => 'École Wend Panga', 'type' => 'Privé', 'region_id' => null, 'province_id' => null, 'commune_id' => null,
                        'banque' => null, 'code_banque' => null, 'code_guichet' => null, 'numero_compte' => null, 'cle_rib' => null, 'titulaire' => null],
                ])->keyBy('id');
            }

            public function naturesAppuiEtat(int $oevId, string $annee): array
            {
                return [];
            }

            public function resultatsScolaires(string $annee): Collection
            {
                return collect($this->resultats);
            }
        });
    }

    private function feuilles(TestResponse $reponse): Spreadsheet
    {
        $chemin = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($chemin, $reponse->streamedContent());
        $classeur = IOFactory::load($chemin);
        @unlink($chemin);

        return $classeur;
    }

    private function contenu(Spreadsheet $classeur, string $feuille): string
    {
        return collect($classeur->getSheetByName($feuille)->toArray())->flatten()->filter()->implode(' | ');
    }

    public function test_le_tableau_de_bord_sans_beneficiaire_de_l_etat_compte_les_appuis_des_partenaires(): void
    {
        $appuye = $this->oev($this->ouagadougou, ['sexe' => 'M', 'vulnerabilites' => ['orphelin', 'precarite']]);
        $this->oev($this->ouagadougou);
        $this->oev($this->ailleurs);
        AppuiPartenaire::create(['oev_id' => $appuye->id, 'parrain_id' => $this->parrain->id, 'annee' => '2026-2027',
            'nature_appui_id' => NatureAppui::where('code', 'sante')->value('id'), 'montant' => 20_000]);

        // Module Sélection branché, mais aucun OEV retenu sur la liste de la session : 0 bénéficiaire, 0 FCFA engagé
        $this->actingAs($this->central)->get(route('parrainage.pilotage.index', ['annee' => '2026-2027']))
            ->assertOk()
            ->assertSee('ONG Espoir')
            ->assertSee('Précarité du ménage')
            ->assertViewHas('indicateurs', fn ($i) => $i['couverture']['eligibles'] === 3
                && $i['couverture']['partenaires'] === 1
                && $i['couverture']['etat'] === 0
                && $i['budget']['enveloppe'] === 1_000_000
                && $i['budget']['engage'] === 0
                && $i['profil']['total'] === 1);

        // Le DP ne compte que sa province, sans le budget ni les informations des sessions
        $this->actingAs($this->dp)->get(route('parrainage.pilotage.index', ['annee' => '2026-2027']))
            ->assertOk()
            ->assertViewHas('indicateurs', fn ($i) => $i['couverture']['eligibles'] === 2)
            ->assertDontSee('Taux de consommation')->assertDontSee('Enveloppe');
    }

    public function test_le_pilotage_montre_le_paiement_la_remise_et_une_couverture_coherente(): void
    {
        $ecole = \App\Models\Ecole::create(['commune_id' => $this->ouagadougou->id, 'nom' => 'École payée', 'rib' => 'BF01']);
        $retenu = fn (Oev $oev, string $statut = \App\Models\BeneficiaireSession::RETENU) => $this->session->beneficiaires()->create([
            'oev_id' => $oev->id, 'type_appui' => 'scolaire', 'statut' => $statut, 'region_id' => $oev->region_id,
            'etablissement_id' => $ecole->id, 'montant_retenu' => 30_000,
        ]);
        [$paye, $aPayer, $reverse, $parrainSeul, $lesDeux] = collect(range(1, 5))->map(fn () => $this->oev($this->ouagadougou))->all();
        $retenu($paye);
        $retenu($lesDeux);
        \App\Models\PaiementEtablissement::create(['session_parrainage_id' => $this->session->id, 'etablissement_id' => $ecole->id,
            'montant' => 60_000, 'nombre_oev' => 2, 'recu_le' => now()->toDateString()]);
        $autreEcole = \App\Models\Ecole::create(['commune_id' => $this->ouagadougou->id, 'nom' => 'École à payer', 'rib' => 'BF02']);
        $retenu($aPayer)->update(['etablissement_id' => $autreEcole->id]);
        $retenu($reverse, \App\Models\BeneficiaireSession::REPORTE);
        $scolaire = NatureAppui::where('code', 'scolaire')->value('id');
        AppuiPartenaire::create(['oev_id' => $parrainSeul->id, 'parrain_id' => $this->parrain->id, 'annee' => '2026-2027', 'nature_appui_id' => $scolaire, 'constat' => AppuiPartenaire::RECU]);
        AppuiPartenaire::create(['oev_id' => $lesDeux->id, 'parrain_id' => $this->parrain->id, 'annee' => '2026-2027', 'nature_appui_id' => $scolaire]);
        // Non reçu : compté dans les constats, pas dans la couverture
        AppuiPartenaire::create(['oev_id' => $aPayer->id, 'parrain_id' => $this->parrain->id, 'annee' => '2026-2027', 'nature_appui_id' => $scolaire, 'constat' => AppuiPartenaire::NON_RECU]);

        $this->actingAs($this->central)->get(route('parrainage.pilotage.index', ['annee' => '2026-2027']))->assertOk()
            ->assertViewHas('indicateurs', fn ($i) => $i['budget']['engage'] === 90_000
                && $i['budget']['verse'] === 60_000 && $i['budget']['reste_a_verser'] === 30_000
                && [$i['budget']['oev_payes'], $i['budget']['oev_a_payer'], $i['budget']['oev_reverses']] === [2, 1, 1]
                && $i['couverture']['etat'] === 3 && $i['couverture']['partenaires'] === 2 && $i['couverture']['les_deux'] === 1
                && $i['couverture']['appuyes'] === 4 && $i['couverture']['eligibles'] === 5
                && $i['partenaires']['constats'] === [AppuiPartenaire::RECU => 1, AppuiPartenaire::RECU_EN_PARTIE => 0, AppuiPartenaire::NON_RECU => 1, 'a_verifier' => 1])
            ->assertSee('Parrainage de l’État', false)->assertSee('Versé aux établissements')->assertSee('Remise à l’enfant', false)
            ->assertSee('Résultats des parrainés de l’État', false);

        // Session choisie : les appuis des parrains restent ceux de l'année entière, et l'écran le dit
        $this->get(route('parrainage.pilotage.index', ['annee' => '2026-2027', 'session_id' => $this->session->id]))->assertOk()
            ->assertSee('ce bloc porte sur toute l’année', false);
    }

    public function test_le_tableau_de_bord_avec_les_donnees_de_l_etat(): void
    {
        $proche = $this->oev($this->ouagadougou);
        $lointain = $this->oev($this->ailleurs);
        $this->brancherSelection(
            [
                ['oev_id' => $proche->id, 'type_appui' => 'scolaire', 'etablissement_id' => 1, 'frais_reels' => 60_000, 'montant_retenu' => 50_000],
                ['oev_id' => $lointain->id, 'type_appui' => 'scolaire', 'etablissement_id' => 2, 'frais_reels' => 30_000, 'montant_retenu' => 30_000],
            ],
            [],
            [['oev_id' => $proche->id, 'annee' => '2026-2027', 'resultat' => 'admis'], ['oev_id' => $lointain->id, 'annee' => '2026-2027', 'resultat' => 'redouble']],
        );

        $this->actingAs($this->central)->get(route('parrainage.pilotage.index', ['annee' => '2026-2027', 'session_id' => $this->session->id]))
            ->assertOk()
            ->assertViewHas('indicateurs', fn ($i) => $i['budget']['engage'] === 80_000
                && $i['budget']['taux'] === 8.0
                && $i['couverture']['etat'] === 2
                && $i['couverture']['taux'] === 100.0
                && $i['resultats'][0]['taux'] === 50.0);

        $this->actingAs($this->dr)->get(route('parrainage.pilotage.index', ['annee' => '2026-2027']))
            ->assertOk()
            ->assertViewHas('indicateurs', fn ($i) => $i['budget']['engage'] === 50_000 && $i['couverture']['etat'] === 1);
    }

    public function test_la_liste_pour_paiement_signale_le_rib_manquant_et_totalise(): void
    {
        $a = $this->oev($this->ouagadougou, ['nom' => 'KABORE']);
        $b = $this->oev($this->ouagadougou, ['nom' => 'ZONGO']);
        $c = $this->oev($this->ailleurs, ['nom' => 'SAWADOGO']);
        $this->brancherSelection([
            ['oev_id' => $a->id, 'type_appui' => 'scolaire', 'etablissement_id' => 1, 'frais_reels' => 60_000, 'montant_retenu' => 50_000],
            ['oev_id' => $b->id, 'type_appui' => 'scolaire', 'etablissement_id' => 1, 'frais_reels' => 40_000, 'montant_retenu' => 40_000],
            ['oev_id' => $c->id, 'type_appui' => 'scolaire', 'etablissement_id' => 2, 'frais_reels' => 30_000, 'montant_retenu' => 30_000],
        ]);

        $reponse = $this->actingAs($this->central)->get(route('parrainage.pilotage.paiement', ['session_id' => $this->session->id, 'format' => 'xlsx']));
        $reponse->assertOk();
        $classeur = $this->feuilles($reponse);

        $this->assertSame(['Par établissement', 'Nominatif'], $classeur->getSheetNames());
        $parEtablissement = $this->contenu($classeur, 'Par établissement');
        $this->assertStringContainsString('Session 2026-2027 · n°1', $parEtablissement);
        $this->assertStringContainsString('RIB manquant', $parEtablissement);
        $this->assertStringContainsString('Total général', $parEtablissement);
        $this->assertStringContainsString('120000', str_replace([',', ' '], '', $parEtablissement));
        $this->assertStringContainsString('SAWADOGO', $this->contenu($classeur, 'Nominatif'));

        $journal = JournalActivite::where('action', 'extraction.paiement')->sole();
        $this->assertSame(3, $journal->details['lignes']);
        $this->assertSame($this->central->id, $journal->user_id);

        // Le DR ne reçoit que sa région ; PDF disponible aussi
        $reponseDr = $this->actingAs($this->dr)->get(route('parrainage.pilotage.paiement', ['session_id' => $this->session->id, 'format' => 'xlsx']));
        $this->assertStringNotContainsString('SAWADOGO', $this->contenu($this->feuilles($reponseDr), 'Nominatif'));
        $this->actingAs($this->dr)->get(route('parrainage.pilotage.paiement', ['session_id' => $this->session->id, 'format' => 'pdf']))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_la_liste_pour_paiement_est_reservee_au_central_et_aux_dr_pour_une_session_validee(): void
    {
        $this->actingAs($this->dp)->get(route('parrainage.pilotage.paiement', ['session_id' => $this->session->id, 'format' => 'xlsx']))->assertRedirect();

        $this->session->update(['etat' => SessionParrainage::ETAT_EN_COURS]);
        $this->actingAs($this->central)->get(route('parrainage.pilotage.paiement', ['session_id' => $this->session->id, 'format' => 'xlsx']))
            ->assertSessionHasErrors('session_id');

        $this->assertSame(0, JournalActivite::where('action', 'extraction.paiement')->count());
    }

    public function test_la_liste_pour_un_parrain_est_anonymisee_et_exclut_les_oev_deja_appuyes(): void
    {
        $scolaire = NatureAppui::where('code', 'scolaire')->firstOrFail();
        $this->parrain->engagements()->create(['date_engagement' => '2026-09-01', 'natures_appui' => [$scolaire->id]]);

        $propose = $this->oev($this->ouagadougou, ['nom' => 'KABORE', 'prenom' => 'Alice', 'niveau_priorite' => 'eleve']);
        $dejaAppuye = $this->oev($this->ouagadougou, ['nom' => 'OUEDRAOGO']);
        $this->oev($this->ailleurs, ['nom' => 'HORSZONE']);
        $this->oev($this->ouagadougou, ['nom' => 'DESACTIVE', 'desactivation_etat' => Oev::DESACTIVE]);
        AppuiPartenaire::create(['oev_id' => $dejaAppuye->id, 'parrain_id' => $this->parrain->id, 'annee' => '2026-2027', 'nature_appui_id' => $scolaire->id]);

        // Aperçu : préfiltré sur la nature du parrain, dans la région choisie par la DGFE
        $region = ['regions' => [$this->ouagadougou->province->region_id]];
        $this->actingAs($this->central)->get(route('parrainage.liste-parrain', ['parrain_id' => $this->parrain->id, 'annee' => '2026-2027'] + $region))
            ->assertOk()
            ->assertViewHas('nombreListe', 1)
            ->assertViewHas('apercu', fn ($apercu) => collect($apercu)->pluck('id')->all() === [$propose->id]);

        $reponse = $this->actingAs($this->central)->get(route('parrainage.liste-parrain.export', [
            'parrain_id' => $this->parrain->id, 'format' => 'xlsx', 'filtre' => 1, 'source' => 'eligibles',
            'annee' => '2026-2027', 'nature_id' => $scolaire->id,
        ] + $region));
        $contenu = $this->contenu($this->feuilles($reponse), 'OEV proposés');
        $this->assertStringContainsString('Initiales', $contenu);
        $this->assertStringContainsString('KA', $contenu);
        $this->assertStringNotContainsString('KABORE', $contenu);
        $this->assertStringNotContainsString('Alice', $contenu);
        $this->assertSame(1, JournalActivite::where('action', 'extraction.liste_parrain')->sole()->details['lignes']);
    }

    public function test_la_liste_telechargee_est_enregistree_comme_appuis_du_parrain(): void
    {
        $scolaire = NatureAppui::where('code', 'scolaire')->firstOrFail();
        $a = $this->oev($this->ouagadougou, ['nom' => 'KABORE']);
        $b = $this->oev($this->ouagadougou, ['nom' => 'SAWADOGO']);
        $parametres = ['parrain_id' => $this->parrain->id, 'format' => 'xlsx', 'filtre' => 1, 'source' => 'eligibles', 'annee' => '2026-2027', 'enregistrer_appuis' => 1];

        // Option proposée à la DGFE ; la nature d'appui est obligatoire
        $this->actingAs($this->central)->get(route('parrainage.liste-parrain', ['parrain_id' => $this->parrain->id, 'filtre' => 1, 'annee' => '2026-2027', 'nature_id' => $scolaire->id]))
            ->assertOk()->assertSee('Au téléchargement, ces', false)->assertDontSee('name="enregistrer_appuis"', false);
        $this->get(route('parrainage.liste-parrain.export', $parametres))->assertSessionHasErrors('nature_id');
        $this->assertSame(0, AppuiPartenaire::count());

        $reponse = $this->get(route('parrainage.liste-parrain.export', $parametres + ['nature_id' => $scolaire->id, 'montant_appui' => '15 000']));
        // Le fichier reprend les OEV appuyés (ils ne sont pas exclus de leur propre liste), avec la mention des appuis
        $contenu = $this->contenu($this->feuilles($reponse), 'OEV proposés');
        $this->assertStringContainsString('2 appui(s)', $contenu);
        $this->assertSame(2, substr_count($contenu, 'Ouagadougou'), 'Une ligne par OEV appuyé');

        $appuis = AppuiPartenaire::orderBy('oev_id')->get();
        $this->assertSame([$a->id, $b->id], $appuis->pluck('oev_id')->all());
        $this->assertSame([$this->parrain->id, '2026-2027', $scolaire->id, 15_000], [$appuis[0]->parrain_id, $appuis[0]->annee, $appuis[0]->nature_appui_id, $appuis[0]->montant]);
        $this->assertTrue(JournalActivite::where('action', 'appui_partenaire.liste')->exists());

        // Désormais appuyés pour cette nature et cette année : plus proposés
        $this->get(route('parrainage.liste-parrain', ['parrain_id' => $this->parrain->id, 'filtre' => 1, 'annee' => '2026-2027', 'nature_id' => $scolaire->id]))
            ->assertOk()->assertViewHas('nombreListe', 0);

        // La liste remise est gardée : retéléchargée depuis « Ses appuis », à l'identique, sans nouvel appui
        $remise = \App\Models\ListeParrain::sole();
        $this->assertSame([2, [$scolaire->id], 15_000], [$remise->nombre_oev, $remise->natures, $remise->montant]);
        $this->assertSame(2, $remise->appuis()->count());
        $this->get(route('parrainage.appuis.index', ['parrain' => $this->parrain->id]))->assertOk()
            ->assertSee('Listes remises à ONG Espoir', false)->assertSee(route('parrainage.liste-parrain.copie', [$this->parrain, $remise, 'xlsx']), false);
        $copie = $this->contenu($this->feuilles($this->get(route('parrainage.liste-parrain.copie', [$this->parrain, $remise, 'xlsx']))->assertOk()), 'OEV proposés');
        $this->assertSame(2, substr_count($copie, 'Ouagadougou'));
        $this->assertStringContainsString('Copie de la liste remise le', $copie);
        $this->assertSame(2, AppuiPartenaire::count());
        $this->assertSame($remise->id, JournalActivite::where('action', 'extraction.liste_parrain')->latest('id')->first()->details['copie_de']);
        $this->actingAs($this->dp)->get(route('parrainage.liste-parrain.copie', [$this->parrain, $remise, 'pdf']))->assertAccesRefuse();

        // Le DR et le DP ne préparent pas de liste pour un parrain (la DGFE seule) : ils constatent la remise des appuis
        foreach ([$this->dr, $this->dp] as $local) {
            $this->actingAs($local)->get(route('parrainage.liste-parrain', ['parrain_id' => $this->parrain->id]))->assertAccesRefuse();
            $this->actingAs($local)->get(route('parrainage.liste-parrain.export', $parametres + ['nature_id' => $scolaire->id]))->assertAccesRefuse();
        }
        $this->assertSame(2, AppuiPartenaire::count());
    }

    public function test_plusieurs_natures_excluent_les_oev_deja_appuyes_et_donnent_un_appui_par_nature(): void
    {
        $scolaire = NatureAppui::where('code', 'scolaire')->firstOrFail();
        $sante = NatureAppui::where('code', 'sante')->firstOrFail();
        $this->parrain->engagements()->create(['date_engagement' => '2026-09-01', 'natures_appui' => [$scolaire->id, $sante->id]]);
        $libre = $this->oev($this->ouagadougou, ['nom' => 'LIBRE']);
        $appuyeSante = $this->oev($this->ouagadougou, ['nom' => 'APPUYE_SANTE']);
        AppuiPartenaire::create(['oev_id' => $appuyeSante->id, 'parrain_id' => $this->parrain->id, 'annee' => '2026-2027', 'nature_appui_id' => $sante->id]);

        // Premier affichage : les deux natures du parrain cochées, 10 OEV au plus ; l'OEV appuyé pour l'une d'elles est exclu
        $this->actingAs($this->central)->get(route('parrainage.liste-parrain', ['parrain_id' => $this->parrain->id, 'annee' => '2026-2027']))
            ->assertOk()
            ->assertViewHas('f', fn ($f) => $f['limite'] === 10 && $f['natures']->pluck('id')->sort()->values()->all() === collect([$scolaire->id, $sante->id])->sort()->values()->all())
            ->assertViewHas('apercu', fn ($apercu) => collect($apercu)->pluck('id')->all() === [$libre->id]);

        // Une seule nature (scolaire) : l'OEV appuyé pour la santé redevient proposable
        $this->get(route('parrainage.liste-parrain', ['parrain_id' => $this->parrain->id, 'filtre' => 1, 'annee' => '2026-2027', 'natures' => [$scolaire->id]]))
            ->assertOk()->assertViewHas('nombreListe', 2);

        // Enregistrement avec les deux natures : un appui par OEV et par nature
        $this->get(route('parrainage.liste-parrain.export', ['parrain_id' => $this->parrain->id, 'format' => 'xlsx', 'filtre' => 1, 'annee' => '2026-2027',
            'natures' => [$scolaire->id, $sante->id], 'enregistrer_appuis' => 1]))->assertOk();
        $this->assertEqualsCanonicalizing([$scolaire->id, $sante->id], AppuiPartenaire::where('oev_id', $libre->id)->pluck('nature_appui_id')->all());
        $this->assertSame(0, AppuiPartenaire::where('oev_id', $appuyeSante->id)->where('nature_appui_id', $scolaire->id)->count());
    }

    public function test_le_nombre_d_oev_demande_limite_l_appui_aux_plus_urgents(): void
    {
        $scolaire = NatureAppui::where('code', 'scolaire')->firstOrFail();
        // Score de besoin : orphelin double (20) > orphelin de mère (14) > orphelin de père (12)
        $urgent = $this->oev($this->ouagadougou, ['nom' => 'URGENT', 'statut' => 'orphelin_double']);
        $moyen = $this->oev($this->ouagadougou, ['nom' => 'MOYEN', 'statut' => 'orphelin_mere']);
        $this->oev($this->ouagadougou, ['nom' => 'MOINS']);
        $filtres = ['parrain_id' => $this->parrain->id, 'filtre' => 1, 'annee' => '2026-2027', 'nature_id' => $scolaire->id, 'nombre_oev' => 2];

        $this->actingAs($this->central)->get(route('parrainage.liste-parrain', $filtres))->assertOk()
            ->assertViewHas('nombreListe', 2)->assertViewHas('nombreCorrespondants', 3)
            ->assertSee('name="nombre_oev"', false)->assertSee('OEV retenus</strong> (les plus urgents) sur 3', false);

        // Téléchargement avec enregistrement : seuls les 2 plus urgents deviennent des appuis
        $this->get(route('parrainage.liste-parrain.export', $filtres + ['format' => 'xlsx', 'enregistrer_appuis' => 1]))->assertOk();
        $this->assertEqualsCanonicalizing([$urgent->id, $moyen->id], AppuiPartenaire::pluck('oev_id')->all());
        // Sans nombre : tous ceux qui correspondent (ici le dernier, pas encore appuyé)
        $this->get(route('parrainage.liste-parrain', ['nombre_oev' => ''] + $filtres))->assertOk()->assertViewHas('nombreListe', 1);
    }

    public function test_l_identite_complete_est_reservee_au_niveau_central_avec_confirmation(): void
    {
        $this->oev($this->ouagadougou, ['nom' => 'KABORE', 'prenom' => 'Alice']);
        // Données cochées comportant l'identité de l'enfant (nom, prénom)
        $parametres = ['parrain_id' => $this->parrain->id, 'format' => 'xlsx', 'filtre' => 1, 'source' => 'eligibles', 'annee' => '2026-2027', 'donnees' => ['nom', 'prenom', 'age'],
            'nature_id' => NatureAppui::where('code', 'scolaire')->value('id')];

        $this->actingAs($this->dp)->get(route('parrainage.liste-parrain.export', $parametres + ['confirmation_identite' => 1]))
            ->assertAccesRefuse();
        $this->actingAs($this->central)->get(route('parrainage.liste-parrain.export', $parametres))
            ->assertSessionHasErrors('confirmation_identite');
        $this->assertSame(0, JournalActivite::count());

        $reponse = $this->actingAs($this->central)->get(route('parrainage.liste-parrain.export', $parametres + ['confirmation_identite' => 1]));
        $contenu = $this->contenu($this->feuilles($reponse), 'OEV proposés');
        $this->assertStringContainsString('KABORE', $contenu);
        $this->assertStringContainsString('Alice', $contenu);

        $journal = JournalActivite::where('action', 'extraction.liste_parrain_identite')->sole();
        $this->assertTrue($journal->details['identite_complete']);
        $this->assertSame($this->central->id, $journal->user_id);
    }

    public function test_la_liste_pour_paiement_reprend_les_colonnes_choisies(): void
    {
        $a = $this->oev($this->ouagadougou, ['nom' => 'KABORE', 'nom_tuteur' => 'SAWADOGO']);
        $this->brancherSelection([['oev_id' => $a->id, 'type_appui' => 'scolaire', 'etablissement_id' => 1, 'frais_reels' => 60_000, 'montant_retenu' => 50_000]]);

        $reponse = $this->actingAs($this->central)->get(route('parrainage.pilotage.paiement', [
            'session_id' => $this->session->id, 'format' => 'xlsx',
            'colonnes_etablissement' => ['etablissement', 'banque'],
            'colonnes_nominatif' => ['code', 'nom', 'tuteur'],
        ]));
        $classeur = $this->feuilles($reponse);

        $etablissements = $this->contenu($classeur, 'Par établissement');
        $this->assertStringContainsString('Établissement | Banque | Nombre d’OEV | Montant total (FCFA)', $etablissements);
        $this->assertStringNotContainsString('Code guichet', $etablissements);
        $nominatif = $this->contenu($classeur, 'Nominatif');
        $this->assertStringContainsString('Code OEV | Nom | Parent / tuteur | Montant retenu (FCFA)', $nominatif, 'Le montant retenu est toujours extrait');
        $this->assertStringContainsString('SAWADOGO', $nominatif);
        $this->assertStringNotContainsString('Date de naissance', $nominatif);
    }

    public function test_la_zone_d_intervention_se_choisit_a_l_extraction(): void
    {
        $this->oev($this->ouagadougou, ['nom' => 'DANS_LA_ZONE', 'sexe' => 'F']);
        $this->oev($this->ailleurs, ['nom' => 'AJOUTEE_F', 'sexe' => 'F']);
        $this->oev($this->ailleurs, ['nom' => 'AJOUTEE_M', 'sexe' => 'M']);
        $filtres = ['parrain_id' => $this->parrain->id, 'filtre' => 1, 'annee' => '2026-2027', 'regions' => [$this->ouagadougou->province->region_id]];

        $noms = fn (array $plus) => collect($this->actingAs($this->central)
            ->get(route('parrainage.liste-parrain', $plus + $filtres))->viewData('apercu'))->pluck('nom')->sort()->values()->all();

        $this->assertSame(['DANS_LA_ZONE'], $noms([]));
        // Deux régions cochées, puis toutes les régions (aucune cochée)
        $deux = ['regions' => [$this->ouagadougou->province->region_id, $this->ailleurs->province->region_id]];
        $this->assertSame(['AJOUTEE_F', 'AJOUTEE_M', 'DANS_LA_ZONE'], $noms($deux));
        $this->assertSame(['AJOUTEE_F', 'DANS_LA_ZONE'], $noms($deux + ['sexe' => ['F']]));
        $this->assertSame(['AJOUTEE_F', 'AJOUTEE_M', 'DANS_LA_ZONE'], $noms(['regions' => []]));
        // Une province cochée limite sa région à cette province
        $this->assertSame(['AJOUTEE_F', 'AJOUTEE_M'], $noms(['regions' => [$this->ailleurs->province->region_id], 'provinces' => [$this->ailleurs->province_id]]));

        // Aperçu à l'écran : l'enfant est nommé ; le fichier anonymisé ne contient que les données cochées
        $this->get(route('parrainage.liste-parrain', $filtres))->assertOk()->assertSee('DANS_LA_ZONE')->assertSee('Initiales');
        $contenu = $this->contenu($this->feuilles($this->get(route('parrainage.liste-parrain.export',
            $filtres + ['format' => 'xlsx', 'source' => 'eligibles', 'donnees' => ['initiales', 'sexe', 'region'], 'nature_id' => NatureAppui::where('code', 'scolaire')->value('id')]))), 'OEV proposés');
        $this->assertStringContainsString('Initiales | Sexe | Région', $contenu);
        $this->assertStringNotContainsString('DANS_LA_ZONE', $contenu);
    }

    public function test_les_ecrans_d_extraction_s_affichent_selon_les_droits(): void
    {
        // La liste pour paiement se consulte dans l'onglet « Paiement » de la session : l'écran ne garde que la liste pour un parrain
        // Sans parrain : la liste s'ouvre depuis la fiche d'un parrain
        $this->actingAs($this->central)->get(route('parrainage.liste-parrain', ['vue' => 'paiement']))->assertRedirect(route('parrainage.parrains.index'));
        $this->actingAs($this->central)->get(route('parrainage.liste-parrain', ['parrain_id' => $this->parrain->id]))->assertOk()
            ->assertSee('OEV à proposer à ' . $this->parrain->nom, false)->assertDontSee('Choisir une session validée')
            ->assertDontSee('Choisir un parrain')
            // Marche à suivre : texte rendu, sans directive Blade affichée telle quelle
            ->assertSee('sont enregistrés comme appuis du parrain', false)->assertSee('Appliquer les filtres')
            ->assertDontSee('@if', false)->assertDontSee('@endif', false);
        // Sans nature d'appui : pas de téléchargement (la liste vaut toujours appui)
        $this->actingAs($this->central)->get(route('parrainage.liste-parrain.export', ['parrain_id' => $this->parrain->id, 'format' => 'pdf', 'filtre' => 1]))
            ->assertSessionHasErrors('nature_id');
        $this->actingAs($this->central)->get(route('parrainage.liste-parrain.export', ['parrain_id' => $this->parrain->id, 'format' => 'pdf', 'filtre' => 1, 'nature_id' => NatureAppui::where('code', 'scolaire')->value('id')]))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_la_liste_pour_un_parrain_est_dans_parrains(): void
    {
        // Sous « Parrains » (menu Parrains actif), plus dans « Pilotage » ; plus d'onglet propre
        $this->actingAs($this->central)->get(route('parrainage.liste-parrain', ['parrain_id' => $this->parrain->id]))->assertOk()
            ->assertSee('Liste d’OEV pour ce parrain', false)
            ->assertSee('<a class="nav-link active" href="' . route('parrainage.parrains.index') . '"', false);
        $this->get(route('parrainage.parrains.index'))->assertOk()->assertDontSee(route('parrainage.liste-parrain'), false);
        $this->get(route('parrainage.pilotage.index'))->assertOk()->assertDontSee('Extractions');
        // Ancienne adresse : redirigée, filtres conservés
        $this->get('/admin/parrainage/pilotage/extractions?parrain_id=' . $this->parrain->id)
            ->assertRedirect(route('parrainage.liste-parrain', ['parrain_id' => $this->parrain->id]));

        // La fiche du parrain mène à sa liste et guide les étapes
        $this->get(route('parrainage.parrains.show', $this->parrain))->assertOk()
            ->assertSee('Marche à suivre')
            ->assertSee(route('parrainage.liste-parrain', ['parrain_id' => $this->parrain->id]), false);
        // Le DP ne la voit pas sur la fiche ; son menu mène au suivi des appuis
        $this->actingAs($this->dp)->get(route('parrainage.parrains.show', $this->parrain))->assertOk()
            ->assertSee('Marche à suivre')
            ->assertDontSee(route('parrainage.liste-parrain', ['parrain_id' => $this->parrain->id]), false)
            ->assertSee('Suivi des appuis');
    }
}
