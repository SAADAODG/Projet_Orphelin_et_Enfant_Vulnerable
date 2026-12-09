<?php

namespace Tests\Feature;

use App\Models\BrouillonOev;
use App\Models\Commune;
use App\Models\JournalActivite;
use App\Models\ListeReference;
use App\Models\Oev;
use App\Models\ParametreOev;
use App\Models\User;
use App\Models\Village;
use Database\Seeders\CommuneSeeder;
use Database\Seeders\LocaliteSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OevTest extends TestCase
{
    use RefreshDatabase;

    /** Circuit : DP (constitue) → DR (vérifie) → niveau central (intègre). */
    private User $dp;
    private User $dr;
    private User $central;

    private Commune $ouagadougou;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, LocaliteSeeder::class, CommuneSeeder::class]);
        Storage::fake('local');
        $this->ouagadougou = Commune::where('nom', 'Ouagadougou')->firstOrFail();

        // Le DP et le DR ne voient que les dossiers de leur province / région : ceux des tests sont à Ouagadougou
        $province = $this->ouagadougou->province;
        $this->dp = User::factory()->create(['region_id' => $province->region_id, 'province_id' => $province->id])->assignRole('DP');
        $this->dr = User::factory()->create(['region_id' => $province->region_id])->assignRole('DR');
        $this->central = User::factory()->create()->assignRole('agent DGFE');
    }

    private function donneesOev(array $surcharge = []): array
    {
        return $surcharge + [
            'nom' => 'OUEDRAOGO',
            'prenom' => 'Awa',
            'sexe' => 'F',
            'date_naissance' => now()->subYears(11)->subMonths(2)->toDateString(),
            // Père décédé, mère vivante → statut « orphelin de père » calculé automatiquement
            'mere_vivante' => 'oui',
            'pere_vivant' => 'non',
            'a_acte_naissance' => '1',
            'numero_acte_naissance' => 'AN-2015-0457',
            'tuteur_lien' => 'oncle_tante',
            'tuteur_sexe' => 'M',
            'tuteur_a_cnib' => '1',
            'tuteur_cnib' => 'B1234567',
            'tuteur_pret_continuer' => '1',
            'handicap' => '0',
            'situation_scolaire' => 'scolarise',
            'niveau_etude' => 'post_primaire_secondaire',
            'systeme_educatif' => 'classique',
            'nom_tuteur' => 'SAWADOGO',
            'prenom_tuteur' => 'Issa',
            'contact_tuteur' => '+226 70 00 00 00',
            'etablissement_precedent' => 'École A de Koulouba',
            // CM2 l'an dernier → moyenne sur 10 ; admise, elle est en 6e
            'classe_precedente' => 'CM2',
            'moyenne_annuelle' => '7.25',
            'appreciation' => 'admis',
            'performance_scolaire' => 'bonnes',
            'etablissement_actuel' => 'Lycée Philippe Zinda Kaboré',
            'type_etablissement' => 'public',
            'classe' => '6e',
            'frais_scolarite' => 25000,
            'region_id' => $this->ouagadougou->province->region_id,
            'province_id' => $this->ouagadougou->province_id,
            'commune_id' => $this->ouagadougou->id,
        ];
    }

    private function pieces(): array
    {
        return [
            'acte_naissance' => UploadedFile::fake()->create('acte.pdf', 100, 'application/pdf'),
            'certificat_scolarite' => UploadedFile::fake()->create('certificat.pdf', 100, 'application/pdf'),
            'photo' => UploadedFile::fake()->image('photo.jpg'),
            'cnib_tuteur' => UploadedFile::fake()->create('cnib.pdf', 100, 'application/pdf'),
            'bulletin' => UploadedFile::fake()->create('bulletin.pdf', 100, 'application/pdf'),
            'fiche_frais' => UploadedFile::fake()->create('frais.pdf', 100, 'application/pdf'),
            'enquete_sociale' => UploadedFile::fake()->create('enquete.pdf', 100, 'application/pdf'),
        ];
    }

    /** Dossier complet constitué par le DP (état « brouillon »). */
    private function dossierComplet(array $surcharge = []): Oev
    {
        $this->actingAs($this->dp)
            ->post(route('oevs.store'), $this->donneesOev($surcharge) + $this->pieces())
            ->assertSessionHasNoErrors();

        return Oev::latest('id')->firstOrFail();
    }

    // ---------- Brouillons du formulaire (DP) ----------

    public function test_le_dp_enregistre_un_brouillon_a_une_etape_et_le_reprend(): void
    {
        // Saisie incomplète (étape 2), avec une pièce : enregistrée sans vérification, la pièce n'est pas gardée
        $this->actingAs($this->dp)->post(route('oevs.brouillons.store'), [
            'nom' => 'COMPAORE', 'prenom' => 'Moussa', 'mere_vivante' => 'oui', 'vulnerabilites' => ['precarite'],
            'etape_brouillon' => '2', 'photo' => UploadedFile::fake()->image('photo.jpg'),
        ])->assertSessionHasNoErrors()->assertSessionHas('success', fn ($m) => str_contains($m, 'étape 2') && str_contains($m, 'pièces jointes'));

        $brouillon = BrouillonOev::sole();
        $this->assertSame('COMPAORE Moussa', $brouillon->libelle);
        $this->assertSame(2, $brouillon->etape);
        $this->assertArrayNotHasKey('photo', $brouillon->donnees);
        $this->assertSame(0, Oev::count());

        // Liste « Brouillons à terminer » et reprise à l'étape enregistrée, saisie remise dans le formulaire
        $this->get(route('oevs.index'))->assertOk()->assertSee('Brouillons à terminer')->assertSee('COMPAORE Moussa')
            ->assertSee(route('oevs.create', ['brouillon' => $brouillon->id]), false);
        $this->get(route('oevs.create', ['brouillon' => $brouillon->id]))->assertOk()
            ->assertSee('data-etape-initiale="2"', false)
            ->assertSee('value="COMPAORE"', false)
            ->assertSee('name="brouillon_id" value="' . $brouillon->id . '"', false)
            // Pas de bouton dédié : c'est « Suivant » qui enregistre
            ->assertSee('data-url-brouillon="' . route('oevs.brouillons.store') . '"', false)
            ->assertDontSee('Enregistrer le brouillon');

        // Nouvel enregistrement du même brouillon : mis à jour, pas dupliqué
        $this->post(route('oevs.brouillons.store'), ['brouillon_id' => $brouillon->id, 'nom' => 'COMPAORE', 'prenom' => 'Moussa Junior', 'etape_brouillon' => '3']);
        $this->assertSame(1, BrouillonOev::count());
        $this->assertSame(3, $brouillon->refresh()->etape);

        // Enregistrement en arrière-plan par « Suivant » (JSON) : même brouillon, étape de reprise rendue au formulaire
        $this->postJson(route('oevs.brouillons.store'), ['brouillon_id' => $brouillon->id, 'nom' => 'COMPAORE', 'prenom' => 'Moussa', 'etape_brouillon' => '4'])
            ->assertOk()->assertExactJson(['id' => $brouillon->id, 'etape' => 4]);
        $this->assertSame(1, BrouillonOev::count());
        $this->assertSame(4, $brouillon->refresh()->etape);

        // Enregistrement final, vérifié en entier : le dossier est créé et le brouillon supprimé
        $this->post(route('oevs.store'), $this->donneesOev(['nom' => 'COMPAORE', 'brouillon_id' => $brouillon->id]))->assertSessionHasNoErrors();
        $this->assertSame(1, Oev::where('nom', 'COMPAORE')->count());
        $this->assertSame(0, BrouillonOev::count());
    }

    public function test_un_brouillon_n_est_visible_que_de_son_auteur(): void
    {
        $brouillon = BrouillonOev::create(['user_id' => $this->dp->id, 'libelle' => 'COMPAORE Moussa', 'etape' => 2, 'donnees' => ['nom' => 'COMPAORE']]);
        $province = $this->ouagadougou->province;
        $autreDp = User::factory()->create(['region_id' => $province->region_id, 'province_id' => $province->id])->assignRole('DP');

        $this->actingAs($autreDp)->get(route('oevs.index'))->assertOk()->assertDontSee('COMPAORE Moussa');
        $this->get(route('oevs.create', ['brouillon' => $brouillon->id]))->assertOk()->assertDontSee('value="COMPAORE"', false);
        $this->delete(route('oevs.brouillons.destroy', $brouillon))->assertRedirect();
        $this->assertModelExists($brouillon);

        // Le DR ne constitue pas de dossier, ni de brouillon
        $this->actingAs($this->dr)->post(route('oevs.brouillons.store'), ['nom' => 'X'])->assertRedirect();
        $this->assertSame(1, BrouillonOev::count());

        $this->actingAs($this->dp)->delete(route('oevs.brouillons.destroy', $brouillon))->assertRedirect(route('oevs.index'));
        $this->assertModelMissing($brouillon);
    }

    // ---------- Revenu du ménage et niveau du revenu ----------

    public function test_le_niveau_du_revenu_est_classe_d_apres_le_seuil_de_pauvrete(): void
    {
        // Seuil : 247 806 FCFA par personne et par an ; moyen jusqu'à deux fois le seuil
        $this->assertSame('faible', Oev::niveauRevenuSelon(247_805, 1));
        $this->assertSame('moyen', Oev::niveauRevenuSelon(247_806, 1));
        $this->assertSame('moyen', Oev::niveauRevenuSelon(495_612, 1));
        $this->assertSame('eleve', Oev::niveauRevenuSelon(495_613, 1));
        $this->assertSame('faible', Oev::niveauRevenuSelon(1_000_000, 5));
        $this->assertNull(Oev::niveauRevenuSelon(null, 3));
        $this->assertNull(Oev::niveauRevenuSelon(500_000, null));

        // Le niveau saisi à la main est ignoré : il est recalculé (600 000 / 2 = 300 000 par personne → moyen)
        $oev = $this->dossierComplet(['revenu_menage_annuel' => '600000', 'taille_menage' => '2', 'niveau_revenu' => 'eleve']);
        $this->assertSame(600_000, $oev->revenu_menage_annuel);
        $this->assertSame(2, $oev->taille_menage);
        $this->assertSame('moyen', $oev->niveau_revenu);
        $this->get(route('oevs.show', $oev))->assertSee('300 000 FCFA / pers. / an');

        // Revenu sans taille du ménage : refusé (le seuil est par personne)
        $this->post(route('oevs.store'), $this->donneesOev(['nom' => 'ZONGO', 'revenu_menage_annuel' => '600000']))
            ->assertSessionHasErrors('taille_menage');

        // Revenu saisi par mois : enregistré par an (50 000 × 12 = 600 000) ; la fiche l'affiche par mois
        $this->post(route('oevs.store'), $this->donneesOev(['nom' => 'MENSUEL', 'revenu_menage_mensuel' => '50000', 'taille_menage' => '2']))->assertSessionHasNoErrors();
        $mensuel = Oev::where('nom', 'MENSUEL')->firstOrFail();
        $this->assertSame([600_000, 'moyen'], [$mensuel->revenu_menage_annuel, $mensuel->niveau_revenu]);
        $this->get(route('oevs.show', $mensuel))->assertSee('Revenu mensuel du ménage')->assertSee('50 000 FCFA (2 pers.)');

        // Revenu facultatif : non renseigné, le niveau du revenu est « faible » par défaut
        $this->post(route('oevs.store'), $this->donneesOev(['nom' => 'SANSREVENU', 'revenu_menage_mensuel' => '', 'niveau_revenu' => null]))->assertSessionHasNoErrors();
        $sansRevenu = Oev::where('nom', 'SANSREVENU')->firstOrFail();
        $this->assertSame([null, 'faible'], [$sansRevenu->revenu_menage_annuel, $sansRevenu->niveau_revenu]);

        // Le formulaire demande le revenu mensuel et la taille du ménage (le classement, lui, n'est pas affiché)
        $this->get(route('oevs.create'))->assertOk()
            ->assertSee('name="revenu_menage_mensuel"', false)->assertSee('FCFA / mois')->assertSee('name="taille_menage"', false)
            ->assertDontSee('Seuil national de pauvreté');
    }

    // ---------- Doublons (homonymes) ----------

    public function test_un_dossier_semblable_demande_une_confirmation_motivee(): void
    {
        $premier = $this->dossierComplet(['mere_nom' => 'KABORE', 'mere_prenoms' => 'Mariam']);
        $this->assertSame(1, Oev::count());

        // Mêmes nom, prénom et date de naissance (casse et espaces ignorés) : bloqué, avec le dossier semblable
        $meme = $this->donneesOev(['nom' => ' ouedraogo ', 'prenom' => 'AWA']);
        $this->actingAs($this->dp)->post(route('oevs.store'), $meme)
            ->assertSessionHasErrors('doublon')
            ->assertSessionHas('doublonsOev', fn ($liste) => count($liste) === 1 && str_contains($liste[0], $premier->numero_dossier));
        $this->assertSame(1, Oev::count());

        // Autre date de naissance mais même nom de mère : semblable aussi ; confirmation sans motif : refusée
        $memeMere = $this->donneesOev(['date_naissance' => now()->subYears(9)->toDateString(), 'mere_nom' => 'Kaboré', 'mere_prenoms' => 'Mariam']);
        $memeMere['mere_nom'] = 'kabore';
        $this->post(route('oevs.store'), $memeMere + ['confirmer_doublon' => '1'])->assertSessionHasErrors('doublon');

        // Confirmé avec un motif : enregistré, et tracé dans le journal
        $this->post(route('oevs.store'), $meme + ['confirmer_doublon' => '1', 'motif_doublon' => 'Homonyme : parents différents'])->assertSessionHasNoErrors();
        $this->assertSame(2, Oev::count());
        $journal = JournalActivite::where('action', 'oev.doublon_confirme')->sole();
        $this->assertSame([$premier->numero_dossier], $journal->details['semblables']);
        $this->assertSame('Homonyme : parents différents', $journal->details['motif']);

        // Le formulaire affiche les dossiers semblables au récapitulatif, avec la confirmation
        $this->from(route('oevs.create'))->post(route('oevs.store'), $meme);
        $this->get(route('oevs.create'))->assertOk()->assertSee('Dossier(s) semblable(s) déjà enregistré(s)', false)->assertSee('name="confirmer_doublon"', false);
    }

    public function test_pas_de_doublon_pour_un_autre_enfant_ou_un_dossier_rejete(): void
    {
        $premier = $this->dossierComplet();

        // Même nom, autre date de naissance et parents inconnus : pas semblable
        $this->actingAs($this->dp)->post(route('oevs.store'), $this->donneesOev(['date_naissance' => now()->subYears(8)->toDateString()]))->assertSessionHasNoErrors();
        // Dossier rejeté : ne compte pas
        Oev::query()->update(['statut_dossier' => Oev::ETAT_REJETE]);
        $this->post(route('oevs.store'), $this->donneesOev())->assertSessionHasNoErrors();

        // Modifier un dossier sans toucher aux noms ni à la date : pas de contrôle
        $dernier = Oev::latest('id')->firstOrFail();
        $premier->update(['statut_dossier' => Oev::ETAT_BROUILLON]);
        $this->put(route('oevs.update', $dernier), $this->donneesOev(['quartier' => 'Secteur 12']))->assertSessionHasNoErrors();
    }

    // ---------- Constitution (DP) ----------

    public function test_le_dp_constitue_un_dossier_qui_n_est_pas_encore_un_oev(): void
    {
        $this->actingAs($this->dp)->get(route('oevs.create'))->assertOk();
        $this->post(route('oevs.store'), $this->donneesOev())->assertSessionHasNoErrors()->assertRedirect();

        $oev = Oev::firstOrFail();
        $this->assertSame('DOS-' . now()->year . '-0001', $oev->numero_dossier);
        $this->assertNull($oev->code, 'Le code OEV n’est attribué qu’à l’intégration');
        $this->assertSame(Oev::ETAT_BROUILLON, $oev->statut_dossier);
        $this->assertSame('OUEDRAOGO', $oev->nom);
        $this->assertSame('Issa', $oev->prenom_tuteur);
        $this->assertSame(11, $oev->age());
        $this->get(route('oevs.show', $oev))->assertOk()->assertSeeInOrder(['OUEDRAOGO', 'Awa', $oev->numero_dossier]);
    }

    public function test_les_pieces_sont_stockees_et_consultables(): void
    {
        $oev = $this->dossierComplet();

        $this->assertTrue($oev->estComplet());
        /** @var \Illuminate\Filesystem\FilesystemAdapter $disque */
        $disque = Storage::disk('local');
        foreach ($oev->documents as $document) {
            $disque->assertExists($document->chemin);
        }
        $this->get(route('oevs.documents.show', [$oev, $oev->documents->first()]))->assertOk();
    }

    public function test_le_dp_peut_completer_le_dossier_plus_tard(): void
    {
        $this->actingAs($this->dp)->post(route('oevs.store'), $this->donneesOev());
        $oev = Oev::firstOrFail();

        $this->get(route('oevs.edit', $oev))->assertOk();
        $this->put(route('oevs.update', $oev), $this->donneesOev(['classe' => '5e']) + $this->pieces())
            ->assertSessionHasNoErrors();

        $oev->refresh();
        $this->assertSame('5e', $oev->classe);
        $this->assertTrue($oev->estComplet());
    }

    // ---------- Validation du formulaire ----------

    public function test_le_rib_de_l_etablissement_est_saisi_dans_la_scolarite(): void
    {
        $this->actingAs($this->dp)->post(route('oevs.store'), $this->donneesOev(['rib_etablissement' => 'BF042 01001 012345678901 23']))->assertSessionHasNoErrors();
        $oev = Oev::firstOrFail();
        $this->assertSame('BF042 01001 012345678901 23', $oev->rib_etablissement);
        $this->get(route('oevs.show', $oev))->assertSee('RIB : BF042 01001 012345678901 23', false);
    }

    public function test_le_bulletin_n_est_demande_qu_avec_une_annee_precedente(): void
    {
        $this->actingAs($this->dp)->post(route('oevs.store'), $this->donneesOev())->assertSessionHasNoErrors();
        $this->assertArrayHasKey('bulletin', Oev::firstOrFail()->piecesRequises());

        $donnees = $this->donneesOev(['nom' => 'KABORE']);
        unset($donnees['etablissement_precedent'], $donnees['classe_precedente'], $donnees['moyenne_annuelle'], $donnees['appreciation']);
        $this->post(route('oevs.store'), $donnees)->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('bulletin', Oev::where('nom', 'KABORE')->firstOrFail()->piecesRequises());
    }

    public function test_le_type_de_handicap_est_exige_si_handicap(): void
    {
        $this->actingAs($this->dp)
            ->post(route('oevs.store'), $this->donneesOev(['handicap' => '1']))
            ->assertSessionHasErrors('types_handicap');

        $this->post(route('oevs.store'), $this->donneesOev(['handicap' => '1', 'types_handicap' => ['moteur', 'visuel'], 'nature_handicap' => 'Utilise un fauteuil']))
            ->assertSessionHasNoErrors();
        $oev = Oev::firstOrFail();
        $this->assertSame(['moteur', 'visuel'], $oev->types_handicap);
        // La précision n'accompagne que le type « Autres »
        $this->assertNull($oev->nature_handicap);

        // « Autres » : la précision est exigée, puis enregistrée
        $this->post(route('oevs.store'), $this->donneesOev(['nom' => 'AUTRE', 'handicap' => '1', 'types_handicap' => ['autre']]))
            ->assertSessionHasErrors('nature_handicap');
        $this->post(route('oevs.store'), $this->donneesOev(['nom' => 'AUTRE', 'handicap' => '1', 'types_handicap' => ['albinisme', 'autre'], 'nature_handicap' => 'Bec-de-lièvre']))
            ->assertSessionHasNoErrors();
        $this->assertSame('Bec-de-lièvre', Oev::where('nom', 'AUTRE')->value('nature_handicap'));

        // Le formulaire n'affiche pas le niveau du revenu calculé (classé par le serveur)
        $this->get(route('oevs.create'))->assertOk()->assertDontSee('classé automatiquement')->assertSee('data-si="types_handicap[]:autre"', false);
    }

    // ---------- Fiche d'identification (champs OEV) ----------

    public function test_le_statut_oev_est_calcule_a_partir_des_parents(): void
    {
        $this->actingAs($this->dp);
        $cas = [
            ['oui', 'non', 'orphelin_pere'],
            ['non', 'oui', 'orphelin_mere'],
            ['non', 'non', 'orphelin_double'],
            ['oui', 'oui', 'vulnerable'],
            ['ne_sait_pas', 'oui', 'vulnerable'],
        ];
        foreach ($cas as $i => [$mere, $pere, $attendu]) {
            // Un « statut » envoyé à la main est ignoré : seul le calcul fait foi
            $this->post(route('oevs.store'), $this->donneesOev(['nom' => "ENFANT{$i}", 'mere_vivante' => $mere, 'pere_vivant' => $pere, 'statut' => 'orphelin_double']))
                ->assertSessionHasNoErrors();
            $this->assertSame($attendu, Oev::where('nom', "ENFANT{$i}")->value('statut'), "mère={$mere}, père={$pere}");
        }
    }

    public function test_la_situation_des_parents_est_obligatoire(): void
    {
        $donnees = $this->donneesOev();
        unset($donnees['mere_vivante'], $donnees['pere_vivant']);

        $this->actingAs($this->dp)->post(route('oevs.store'), $donnees)
            ->assertSessionHasErrors([
                'mere_vivante' => 'Indiquez si la mère de l’enfant est vivante.',
                'pere_vivant' => 'Indiquez si le père de l’enfant est vivant.',
            ]);
    }

    public function test_un_enfant_non_scolarise_n_a_pas_besoin_d_etablissement(): void
    {
        $donnees = $this->donneesOev([
            'situation_scolaire' => 'non_scolarise',
            'raison_non_scolarisation' => 'financieres',
            'niveau_etude' => 'primaire',
            'souhait_avenir' => 'ecole',
        ]);
        unset($donnees['etablissement_actuel'], $donnees['type_etablissement'], $donnees['classe'], $donnees['frais_scolarite'], $donnees['systeme_educatif']);

        $this->actingAs($this->dp)->post(route('oevs.store'), $donnees)->assertSessionHasNoErrors();
        $oev = Oev::firstOrFail();
        $this->assertSame('non_scolarise', $oev->situation_scolaire);
        $this->assertSame('financieres', $oev->raison_non_scolarisation);
        $this->assertNull($oev->etablissement_actuel);
        $this->get(route('oevs.show', $oev))->assertOk()->assertSee('Contraintes financières')->assertSee('Non scolarisé');
    }

    public function test_l_age_de_sortie_est_parametrable_et_plus_long_en_situation_de_handicap(): void
    {
        $admin = User::factory()->create()->assignRole('administrateur');
        $this->actingAs($this->dp)->get(route('parametres.age-oev.edit'))->assertAccesRefuse();
        $this->actingAs($admin)->get(route('parametres.age-oev.edit'))->assertOk()->assertSee('Âge des OEV');
        // L'âge en situation de handicap ne peut pas être inférieur à l'âge général
        $this->put(route('parametres.age-oev.update'), ['age_limite' => 18, 'age_limite_handicap' => 16])->assertSessionHasErrors('age_limite_handicap');
        $this->put(route('parametres.age-oev.update'), ['age_limite' => 16, 'age_limite_handicap' => 21])->assertSessionHasNoErrors();
        $this->assertSame(16, ParametreOev::ageLimite());
        $this->assertSame(21, ParametreOev::ageLimite(true));

        $dixSeptAns = now()->subYears(17)->subMonth()->toDateString();
        $this->actingAs($this->dp)->post(route('oevs.store'), $this->donneesOev(['date_naissance' => $dixSeptAns]))
            ->assertSessionHasErrors(['date_naissance' => 'L’enfant doit avoir moins de 16 ans pour avoir le statut d’OEV (21 ans en situation de handicap).']);
        $this->post(route('oevs.store'), $this->donneesOev(['date_naissance' => $dixSeptAns, 'handicap' => '1', 'types_handicap' => ['moteur']]))
            ->assertSessionHasNoErrors();
        $this->post(route('oevs.store'), $this->donneesOev(['date_naissance' => now()->subYears(21)->toDateString(), 'handicap' => '1', 'types_handicap' => ['moteur']]))
            ->assertSessionHasErrors('date_naissance');
    }

    public function test_un_oev_qui_a_atteint_l_age_de_sortie_n_est_plus_beneficiaire(): void
    {
        $this->actingAs($this->dp)->post(route('oevs.store'), $this->donneesOev(['date_naissance' => now()->subYears(17)->toDateString()]))->assertSessionHasNoErrors();
        $this->post(route('oevs.store'), $this->donneesOev(['nom' => 'HANDICAP', 'date_naissance' => now()->subYears(17)->toDateString(), 'handicap' => '1', 'types_handicap' => ['visuel']]))
            ->assertSessionHasNoErrors();
        Oev::query()->update(['statut_dossier' => Oev::ETAT_INTEGRE]);
        $this->assertSame(2, Oev::beneficiaires()->count());

        // L'âge général passe à 17 ans : seul l'enfant en situation de handicap reste bénéficiaire
        ParametreOev::enregistrer(ParametreOev::AGE_LIMITE, 17);
        $this->assertSame(['HANDICAP'], Oev::beneficiaires()->pluck('nom')->all());
        $this->assertSame(['OUEDRAOGO'], Oev::sortisParAge()->pluck('nom')->all());
        $sorti = Oev::where('nom', 'OUEDRAOGO')->sole();
        $this->assertTrue($sorti->ageLimiteAtteint());
        $this->actingAs($this->central)->get(route('oevs.show', $sorti))->assertOk()->assertSee('Âge de sortie atteint');
    }

    public function test_un_enfant_exclu_ne_peut_plus_pretendre_retourner_a_l_ecole(): void
    {
        $donnees = $this->donneesOev([
            'situation_scolaire' => 'descolarise', 'raison_non_scolarisation' => 'financieres', 'niveau_etude' => 'primaire',
            'classe_precedente' => 'CM1', 'moyenne_annuelle' => '3', 'appreciation' => 'exclu',
        ]);
        unset($donnees['etablissement_actuel'], $donnees['type_etablissement'], $donnees['classe'], $donnees['frais_scolarite'], $donnees['systeme_educatif']);

        $this->actingAs($this->dp)->post(route('oevs.store'), $donnees + ['souhait_avenir' => 'ecole'])
            ->assertSessionHasErrors(['souhait_avenir' => 'L’enfant a été exclu l’année précédente : il ne peut plus prétendre retourner à l’école. Choisissez une formation professionnelle ou une autre réponse.']);
        $this->assertSame(0, Oev::count());

        $this->post(route('oevs.store'), $donnees + ['souhait_avenir' => 'formation'])->assertSessionHasNoErrors();
        $this->assertSame('formation', Oev::sole()->souhait_avenir);
    }

    public function test_un_enfant_scolarise_doit_avoir_son_etablissement(): void
    {
        $this->actingAs($this->dp)
            ->post(route('oevs.store'), $this->donneesOev(['etablissement_actuel' => '', 'classe' => '']))
            ->assertSessionHasErrors(['etablissement_actuel', 'classe']);
    }

    public function test_les_champs_de_la_fiche_sont_enregistres_et_affiches(): void
    {
        $this->actingAs($this->dp)->post(route('oevs.store'), $this->donneesOev([
            'lieu_naissance' => 'Kaya',
            'nationalite' => 'Burkinabè',
            'a_acte_naissance' => '1',
            'groupe_population' => 'pdi',
            'quartier' => 'Secteur 12',
            'lieu_provenance_commune_id' => Commune::where('nom', 'Djibo')->value('id'),
            'gestionnaire_nom' => 'KABORE Issa', 'gestionnaire_fonction' => 'Travailleur social', 'gestionnaire_contact' => '76 11 22 33',
            'pere_nom' => 'OUEDRAOGO', 'pere_prenoms' => 'Salif', 'pere_date_deces' => '2023-04-10', 'pere_deces_confirme' => '1',
            'mere_nom' => 'SAWADOGO', 'mere_prenoms' => 'Mariam',
            'lieu_de_vie' => 'famille_elargie',
            'tuteur_sexe' => 'M', 'tuteur_lien' => 'oncle_tante', 'tuteur_cnib' => 'B1234567', 'tuteur_pret_continuer' => '1',
            'vulnerabilites' => ['orphelin', 'precarite'],
            'maladie_chronique' => '0',
            'source_revenu' => 'aide_famille', 'niveau_revenu' => 'faible', 'logement' => 'site_deplaces',
            'date_identification' => now()->subDays(3)->toDateString(), 'identifie_par' => 'communaute', 'niveau_priorite' => 'eleve',
            'formation_professionnelle' => '1', 'formation_etat' => 'en_cours', 'formation_filiere' => 'Couture', 'formation_type_centre' => 'public',
            'formation_duree_mois' => '24', 'formation_duree_recue_mois' => '6',
        ]))->assertSessionHasNoErrors();

        $oev = Oev::firstOrFail();
        $this->assertFalse($oev->date_naissance_estimee, 'Avec un acte, la date est celle de l’acte');
        $this->assertSame('pdi', $oev->groupe_population);
        $this->assertSame('2023-04-10', $oev->pere_date_deces->toDateString());
        $this->assertSame(['orphelin', 'precarite'], $oev->vulnerabilites);
        $this->assertFalse($oev->formation_professionnelle, 'Enfant scolarisé : la formation professionnelle n’est pas demandée');
        $this->assertNull($oev->formation_filiere);

        $this->assertSame('Djibo', $oev->lieuDeProvenance());
        // « Identification du cas » et « Gestionnaire du cas » ne sont plus saisis : envoyés quand même, ils sont ignorés
        $this->assertNull($oev->gestionnaire_nom);
        $this->assertNull($oev->gestionnaire_contact);
        $this->assertNull($oev->niveau_priorite);
        $this->assertNull($oev->identifie_par);

        $this->get(route('oevs.show', $oev))->assertOk()
            ->assertSee('Djibo')
            ->assertDontSee('KABORE Issa')
            ->assertDontSee('Identification du cas')
            ->assertSee('Personne déplacée interne (PDI)')
            ->assertSee('Famille élargie ou étendue')
            ->assertSee('Précarité du ménage')
            ->assertSee('10/04/2023')
            ->assertSee('Oncle / tante')
            ->assertSee('Kaya')
            ->assertSee('Secteur 12');
    }

    // ---------- Cohérence entre les réponses ----------

    public function test_sans_acte_de_naissance_la_piece_n_est_pas_demandee(): void
    {
        $pieces = $this->pieces();
        unset($pieces['acte_naissance']);

        // Enregistré et soumis sans acte : le dossier est complet quand même
        $this->actingAs($this->dp)->post(route('oevs.store'), $this->donneesOev(['a_acte_naissance' => '0', 'age_estime' => '11'])
            + $pieces + ['soumettre' => '1'])->assertSessionHasNoErrors();

        $oev = Oev::firstOrFail();
        $this->assertArrayNotHasKey('acte_naissance', $oev->piecesRequises());
        $this->assertSame(Oev::ETAT_SOUMIS, $oev->statut_dossier);
        // « Absence d'acte de naissance » est cochée d'office
        $this->assertContains('sans_acte_naissance', $oev->vulnerabilites);
    }

    public function test_une_piece_non_demandee_envoyee_quand_meme_est_ignoree(): void
    {
        $this->actingAs($this->dp)->post(route('oevs.store'), $this->donneesOev(['a_acte_naissance' => '0', 'age_estime' => '11'])
            + $this->pieces())->assertSessionHasNoErrors();

        $this->assertFalse(Oev::firstOrFail()->documents()->where('type', 'acte_naissance')->exists());
    }

    public function test_enfant_non_scolarise_et_tuteur_sans_cnib_moins_de_pieces(): void
    {
        $donnees = $this->donneesOev(['situation_scolaire' => 'non_scolarise', 'raison_non_scolarisation' => 'insecurite', 'souhait_avenir' => 'formation', 'tuteur_a_cnib' => '0']);
        unset($donnees['etablissement_actuel'], $donnees['classe'], $donnees['frais_scolarite'], $donnees['type_etablissement'], $donnees['systeme_educatif']);
        // La photo et la demande manuscrite sont facultatives : soumis sans elles
        $pieces = array_intersect_key($this->pieces(), array_flip(['acte_naissance', 'enquete_sociale']));

        $this->actingAs($this->dp)->post(route('oevs.store'), $donnees + $pieces + ['soumettre' => '1'])->assertSessionHasNoErrors();

        $oev = Oev::firstOrFail();
        $this->assertSame(['acte_naissance', 'enquete_sociale'], array_keys($oev->piecesRequises()));
        $this->assertNull($oev->tuteur_cnib, 'Pas de numéro de CNIB si le tuteur n’en a pas');
        $this->assertSame(Oev::ETAT_SOUMIS, $oev->statut_dossier);
        // Les pièces non demandées ne sont ni affichées ni décrites ; les facultatives sont signalées comme telles
        $this->get(route('oevs.show', $oev))->assertSee('2 pièce(s) sur 2', false)->assertDontSee('Non demandé')->assertDontSee('Certificat de scolarité')
            ->assertSee('Photo d’identité de l’enfant', false)->assertSee('Facultative');
    }

    public function test_un_parent_decede_ne_peut_pas_etre_le_tuteur(): void
    {
        $this->actingAs($this->dp)
            ->post(route('oevs.store'), $this->donneesOev(['pere_vivant' => 'non', 'tuteur_lien' => 'pere']))
            ->assertSessionHasErrors(['tuteur_lien' => 'Le père est déclaré décédé : il ne peut pas être le tuteur de l’enfant.']);

        // Un parent dont on ne sait pas s'il est vivant ne peut pas non plus être choisi
        $this->post(route('oevs.store'), $this->donneesOev(['mere_vivante' => 'ne_sait_pas', 'tuteur_lien' => 'mere', 'mere_nom' => 'SAWADOGO', 'mere_prenoms' => 'Mariam']))
            ->assertSessionHasErrors('tuteur_lien');

        // La mère vivante peut l'être : ses nom et prénoms sont exigés dans « Parents »…
        $this->post(route('oevs.store'), $this->donneesOev(['tuteur_lien' => 'mere', 'nom_tuteur' => '', 'prenom_tuteur' => '', 'tuteur_sexe' => '']))
            ->assertSessionHasErrors(['mere_nom', 'mere_prenoms'])->assertSessionDoesntHaveErrors(['nom_tuteur', 'prenom_tuteur', 'tuteur_sexe']);
        // … puis repris comme identité du tuteur, et son sexe est déduit
        $this->post(route('oevs.store'), $this->donneesOev(['tuteur_lien' => 'mere', 'mere_nom' => 'SAWADOGO', 'mere_prenoms' => 'Mariam', 'nom_tuteur' => '', 'prenom_tuteur' => '', 'tuteur_sexe' => 'M']))
            ->assertSessionHasNoErrors();
        $oev = Oev::firstOrFail();
        $this->assertSame(['F', 'SAWADOGO', 'Mariam'], [$oev->tuteur_sexe, $oev->nom_tuteur, $oev->prenom_tuteur]);
    }

    public function test_les_deux_parents_peuvent_s_occuper_de_l_enfant(): void
    {
        $parents = ['tuteur_lien' => 'parents', 'pere_vivant' => 'oui', 'nom_tuteur' => '', 'prenom_tuteur' => '', 'tuteur_sexe' => '',
            'pere_nom' => 'OUEDRAOGO', 'pere_prenoms' => 'Salif', 'mere_nom' => 'SAWADOGO', 'mere_prenoms' => 'Mariam'];

        // Impossible si l'un des deux parents est décédé
        $this->actingAs($this->dp)->post(route('oevs.store'), $this->donneesOev(['pere_vivant' => 'non'] + $parents))
            ->assertSessionHasErrors(['tuteur_lien' => 'Le père est déclaré décédé : il ne peut pas être le tuteur de l’enfant.']);

        $this->post(route('oevs.store'), $this->donneesOev($parents))->assertSessionHasNoErrors();
        $oev = Oev::firstOrFail();
        $this->assertSame(['OUEDRAOGO / SAWADOGO', 'Salif et Mariam', null], [$oev->nom_tuteur, $oev->prenom_tuteur, $oev->tuteur_sexe]);
        $this->get(route('oevs.show', $oev))->assertSee('Les deux parents (père et mère)');
    }

    public function test_la_raison_est_demandee_si_le_tuteur_ne_peut_pas_continuer(): void
    {
        $this->actingAs($this->dp)->post(route('oevs.store'), $this->donneesOev(['tuteur_pret_continuer' => '']))->assertSessionHasErrors('tuteur_pret_continuer');
        $this->post(route('oevs.store'), $this->donneesOev(['tuteur_pret_continuer' => '0']))->assertSessionHasErrors('tuteur_raison_arret');
        $this->post(route('oevs.store'), $this->donneesOev(['tuteur_pret_continuer' => '0', 'tuteur_raison_arret' => 'Manque de moyens']))->assertSessionHasNoErrors();
        $this->get(route('oevs.show', Oev::firstOrFail()))->assertSee('Non — Manque de moyens');
    }

    public function test_numero_d_acte_et_lieu_de_naissance(): void
    {
        $this->actingAs($this->dp);

        // Numéro d'acte exigé seulement si l'enfant a un acte
        $this->post(route('oevs.store'), $this->donneesOev(['numero_acte_naissance' => '']))->assertSessionHasErrors('numero_acte_naissance');
        $this->post(route('oevs.store'), $this->donneesOev(['nom' => 'SANS', 'a_acte_naissance' => '0', 'age_estime' => '11', 'numero_acte_naissance' => '123']))->assertSessionHasNoErrors();
        $this->assertNull(Oev::where('nom', 'SANS')->value('numero_acte_naissance'), 'Pas de numéro sans acte');

        // Lieu de naissance : saisie libre (facultative)
        $this->post(route('oevs.store'), $this->donneesOev(['nom' => 'ETRANGER', 'lieu_naissance' => 'Abidjan, Côte d’Ivoire']))->assertSessionHasNoErrors();
        $this->post(route('oevs.store'), $this->donneesOev(['nom' => 'LOCAL', 'lieu_naissance' => 'Secteur 15, Ouagadougou']))->assertSessionHasNoErrors();
        $this->post(route('oevs.store'), $this->donneesOev(['nom' => 'INCONNU', 'lieu_naissance' => '']))->assertSessionHasNoErrors();

        $local = Oev::where('nom', 'LOCAL')->firstOrFail();
        $this->assertSame([null, 'Secteur 15, Ouagadougou'], [$local->lieu_naissance_commune_id, $local->lieu_naissance]);
        $this->assertSame('Abidjan, Côte d’Ivoire', Oev::where('nom', 'ETRANGER')->firstOrFail()->lieuDeNaissance());
        $this->get(route('oevs.show', $local))->assertSee('Secteur 15, Ouagadougou');
        $this->get(route('oevs.show', $local))->assertSee('AN-2015-0457');
    }

    public function test_sans_acte_de_naissance_on_saisit_un_age_estimatif(): void
    {
        $this->actingAs($this->dp);

        // D'abord la question sur l'acte : sans réponse, la date n'est pas encore demandée
        $this->post(route('oevs.store'), $this->donneesOev(['a_acte_naissance' => '', 'date_naissance' => '']))
            ->assertSessionHasErrors('a_acte_naissance')->assertSessionDoesntHaveErrors(['date_naissance', 'age_estime']);

        // Avec acte : la date de naissance est exigée
        $this->post(route('oevs.store'), $this->donneesOev(['date_naissance' => '']))
            ->assertSessionHasErrors(['date_naissance' => 'L’enfant a un acte de naissance : saisissez la date de naissance inscrite sur l’acte.']);

        // Sans acte : l'âge estimatif est exigé, la date saisie est ignorée
        $this->post(route('oevs.store'), $this->donneesOev(['a_acte_naissance' => '0', 'age_estime' => '']))
            ->assertSessionHasErrors(['age_estime' => 'L’enfant n’a pas d’acte de naissance : indiquez son âge estimatif.']);
        $this->post(route('oevs.store'), $this->donneesOev(['a_acte_naissance' => '0', 'age_estime' => (string) ParametreOev::ageLimite()]))
            ->assertSessionHasErrors('age_estime');

        $this->post(route('oevs.store'), $this->donneesOev(['nom' => 'ESTIME', 'a_acte_naissance' => '0', 'age_estime' => '9', 'date_naissance' => '2010-06-15']))
            ->assertSessionHasNoErrors();
        $oev = Oev::where('nom', 'ESTIME')->firstOrFail();
        $this->assertSame(now()->subYears(9)->startOfYear()->toDateString(), $oev->date_naissance->toDateString());
        $this->assertTrue($oev->date_naissance_estimee);
        $this->assertSame(9, $oev->date_naissance->age);
    }

    public function test_maladie_nom_et_suivi_clinique(): void
    {
        $this->actingAs($this->dp)->post(route('oevs.store'), $this->donneesOev(['maladie_chronique' => '1']))
            ->assertSessionHasErrors(['maladie_nom', 'suivi_clinique']);
        $this->post(route('oevs.store'), $this->donneesOev(['maladie_chronique' => '1', 'maladie_nom' => 'drepanocytose', 'suivi_clinique' => '1']))->assertSessionHasNoErrors();
        $oev = Oev::firstOrFail();
        $this->assertTrue($oev->suivi_clinique);
        $this->get(route('oevs.show', $oev))->assertSee('Drépanocytose')->assertSee('Suivi clinique');
    }

    public function test_les_dates_de_deces_sont_coherentes_avec_la_naissance(): void
    {
        $naissance = now()->subYears(5)->toDateString();
        $this->actingAs($this->dp);

        // Mère décédée avant la naissance : impossible
        $this->post(route('oevs.store'), $this->donneesOev(['date_naissance' => $naissance, 'mere_vivante' => 'non', 'mere_date_deces' => now()->subYears(6)->toDateString()]))
            ->assertSessionHasErrors('mere_date_deces');
        // Père décédé 2 ans avant la naissance : impossible ; 5 mois avant : possible
        $this->post(route('oevs.store'), $this->donneesOev(['date_naissance' => $naissance, 'pere_date_deces' => now()->subYears(7)->toDateString()]))
            ->assertSessionHasErrors('pere_date_deces');
        $this->post(route('oevs.store'), $this->donneesOev(['date_naissance' => $naissance, 'pere_date_deces' => now()->subYears(5)->subMonths(5)->toDateString()]))
            ->assertSessionHasNoErrors();
        // Plus de 9 mois avant la naissance : impossible
        $this->post(route('oevs.store'), $this->donneesOev(['date_naissance' => $naissance, 'pere_date_deces' => now()->subYears(5)->subMonths(10)->toDateString()]))
            ->assertSessionHasErrors('pere_date_deces');
        // Mère décédée le jour de la naissance (accouchement) : possible
        $this->post(route('oevs.store'), $this->donneesOev(['nom' => 'ACCOUCHEMENT', 'date_naissance' => $naissance, 'mere_vivante' => 'non', 'mere_date_deces' => $naissance]))
            ->assertSessionHasNoErrors();
    }

    public function test_le_lieu_de_provenance_est_une_commune_ou_un_autre_lieu_precise(): void
    {
        $this->actingAs($this->dp);

        $this->post(route('oevs.store'), $this->donneesOev(['groupe_population' => 'refugie', 'lieu_provenance_commune_id' => '999999']))
            ->assertSessionHasErrors('lieu_provenance_commune_id');
        $this->post(route('oevs.store'), $this->donneesOev(['groupe_population' => 'refugie', 'lieu_provenance_commune_id' => 'autre']))
            ->assertSessionHasErrors('lieu_provenance');
        $this->post(route('oevs.store'), $this->donneesOev(['groupe_population' => 'refugie', 'lieu_provenance_commune_id' => 'autre', 'lieu_provenance' => 'Mopti, Mali']))
            ->assertSessionHasNoErrors();
        $this->assertSame('Mopti, Mali', Oev::firstOrFail()->lieuDeProvenance());
    }

    public function test_pas_de_fonds_propres_de_la_famille_si_les_deux_parents_sont_decedes(): void
    {
        $this->actingAs($this->dp);
        $orphelinDouble = ['mere_vivante' => 'non', 'pere_vivant' => 'non', 'tuteur_lien' => 'oncle_tante', 'nom_tuteur' => 'KABORE', 'prenom_tuteur' => 'Issa', 'tuteur_sexe' => 'M'];

        $this->post(route('oevs.store'), $this->donneesOev($orphelinDouble + ['source_revenu' => 'fonds_propres']))
            ->assertSessionHasErrors('source_revenu');
        $this->post(route('oevs.store'), $this->donneesOev($orphelinDouble + ['source_revenu' => 'aide_famille']))
            ->assertSessionHasNoErrors();
    }

    public function test_la_classe_actuelle_ne_peut_pas_etre_inferieure_a_la_classe_precedente(): void
    {
        $this->actingAs($this->dp);

        $this->post(route('oevs.store'), $this->donneesOev(['classe' => '6e', 'classe_precedente' => '5e', 'moyenne_annuelle' => '12', 'appreciation' => 'admis']))
            ->assertSessionHasErrors(['classe' => 'La classe de l’année en cours ne peut pas être inférieure à celle de l’année précédente.']);
        $this->post(route('oevs.store'), $this->donneesOev(['classe' => '5e', 'classe_precedente' => '6e', 'moyenne_annuelle' => '12', 'appreciation' => 'admis']))
            ->assertSessionHasNoErrors();
    }

    public function test_l_adresse_ne_propose_que_la_province_du_dp(): void
    {
        $this->actingAs($this->dp)->get(route('oevs.create'))->assertOk()
            ->assertViewHas('localitesZone', fn (array $zone) => count($zone) === 1
                && $zone[0]['id'] === $this->dp->region_id
                && collect($zone[0]['provinces'])->pluck('id')->all() === [$this->dp->province_id])
            // Le lieu de naissance et la provenance gardent tout le pays
            ->assertViewHas('localites', fn (array $localites) => count($localites) > 1);
    }

    public function test_les_frais_de_scolarite_sont_facultatifs(): void
    {
        $this->actingAs($this->dp)
            ->post(route('oevs.store'), $this->donneesOev(['frais_scolarite' => '']))
            ->assertSessionHasNoErrors();

        $this->assertNull(Oev::firstOrFail()->frais_scolarite);
    }

    public function test_la_classe_doit_correspondre_au_niveau(): void
    {
        $this->actingAs($this->dp)
            ->post(route('oevs.store'), $this->donneesOev(['niveau_etude' => 'primaire', 'classe' => '6e']))
            ->assertSessionHasErrors(['classe' => 'La classe choisie ne correspond pas au niveau d’étude.']);

        $this->post(route('oevs.store'), $this->donneesOev(['niveau_etude' => 'primaire', 'classe' => 'CM2', 'classe_precedente' => 'CM1']))->assertSessionHasNoErrors();
    }

    public function test_la_moyenne_est_sur_10_au_primaire_et_sur_20_ensuite(): void
    {
        $this->actingAs($this->dp);

        // CM2 l'an dernier : 12 est impossible (sur 10), 8,5 est accepté
        $this->post(route('oevs.store'), $this->donneesOev(['classe_precedente' => 'CM2', 'moyenne_annuelle' => '12']))
            ->assertSessionHasErrors(['moyenne_annuelle' => 'La moyenne doit être comprise entre 0 et 10 (notation sur 10 en CM2).']);
        // Maternelle : aussi sur 10
        $this->post(route('oevs.store'), $this->donneesOev(['niveau_etude' => 'primaire', 'classe' => 'CP1', 'classe_precedente' => 'GS', 'moyenne_annuelle' => '10.5']))
            ->assertSessionHasErrors('moyenne_annuelle');
        // 6e l'an dernier : sur 20
        $this->post(route('oevs.store'), $this->donneesOev(['classe' => '5e', 'classe_precedente' => '6e', 'moyenne_annuelle' => '21']))
            ->assertSessionHasErrors('moyenne_annuelle');
        $this->post(route('oevs.store'), $this->donneesOev(['classe' => '5e', 'classe_precedente' => '6e', 'moyenne_annuelle' => '14.5']))
            ->assertSessionHasNoErrors();
        $this->get(route('oevs.show', Oev::firstOrFail()))->assertSee('14,5/20');

        // Une moyenne sans la classe (qui fixe le barème) est refusée
        $this->post(route('oevs.store'), $this->donneesOev(['classe_precedente' => '']))->assertSessionHasErrors('classe_precedente');
    }

    public function test_l_appreciation_est_coherente_avec_la_classe_actuelle(): void
    {
        $this->actingAs($this->dp);

        $this->post(route('oevs.store'), $this->donneesOev(['classe_precedente' => '6e', 'moyenne_annuelle' => '8', 'appreciation' => 'redouble', 'classe' => '5e']))
            ->assertSessionHasErrors(['appreciation' => 'L’enfant a redoublé : sa classe actuelle devrait être la même que l’année précédente.']);
        $this->post(route('oevs.store'), $this->donneesOev(['classe_precedente' => '6e', 'moyenne_annuelle' => '12', 'appreciation' => 'admis', 'classe' => '6e']))
            ->assertSessionHasErrors('appreciation');
        $this->post(route('oevs.store'), $this->donneesOev(['classe_precedente' => '6e', 'moyenne_annuelle' => '8', 'appreciation' => 'redouble', 'classe' => '6e']))
            ->assertSessionHasNoErrors();
    }

    public function test_performances_scolaires(): void
    {
        $this->actingAs($this->dp);

        $this->post(route('oevs.store'), $this->donneesOev(['performance_scolaire' => '']))->assertSessionHasErrors('performance_scolaire');
        // « Irrégulières » et « Difficultés scolaires » ne sont plus des choix ; l'observation est facultative et libre
        $this->post(route('oevs.store'), $this->donneesOev(['performance_scolaire' => 'difficultes']))->assertSessionHasErrors('performance_scolaire');
        $this->post(route('oevs.store'), $this->donneesOev(['performance_scolaire' => 'irregulieres']))->assertSessionHasErrors('performance_scolaire');
        $this->post(route('oevs.store'), $this->donneesOev(['performance_scolaire' => 'faibles', 'performance_difficultes' => 'Lit difficilement']))->assertSessionHasNoErrors();
        $this->get(route('oevs.show', Oev::firstOrFail()))->assertSee('Performances : Faibles')->assertSee('Lit difficilement');
        $this->get(route('oevs.create'))->assertSee('Observation sur la performance scolaire (facultatif)')->assertDontSee('Irrégulières');

        // Non scolarisé : pas de performances demandées ni conservées
        $donnees = $this->donneesOev(['nom' => 'KABORE', 'situation_scolaire' => 'non_scolarise', 'raison_non_scolarisation' => 'insecurite', 'souhait_avenir' => 'ne_sait_pas']);
        $this->post(route('oevs.store'), $donnees)->assertSessionHasNoErrors();
        $this->assertNull(Oev::where('nom', 'KABORE')->value('performance_scolaire'));
    }

    public function test_un_enfant_ni_scolarise_ni_en_formation_indique_son_souhait(): void
    {
        $this->actingAs($this->dp);
        $sansEcole = ['situation_scolaire' => 'non_scolarise', 'raison_non_scolarisation' => 'financieres'];

        // Obligatoire quand il n'est ni à l'école ni en formation
        $this->post(route('oevs.store'), $this->donneesOev($sansEcole))
            ->assertSessionHasErrors(['souhait_avenir' => 'L’enfant n’est ni à l’école ni en formation : indiquez ce qu’il souhaite (école, formation…).']);
        $this->post(route('oevs.store'), $this->donneesOev($sansEcole + ['souhait_avenir' => 'autre_chose']))->assertSessionHasErrors('souhait_avenir');

        $this->post(route('oevs.store'), $this->donneesOev($sansEcole + ['nom' => 'SOUHAIT', 'souhait_avenir' => 'formation', 'souhait_avenir_precision' => 'Couture']))->assertSessionHasNoErrors();
        $oev = Oev::where('nom', 'SOUHAIT')->firstOrFail();
        $this->assertSame(['formation', 'Couture'], [$oev->souhait_avenir, $oev->souhait_avenir_precision]);
        $this->get(route('oevs.show', $oev))->assertSee('Souhait de l’enfant')->assertSee('Suivre une formation professionnelle — Couture');

        // Souhait « école » : la formation souhaitée n'est pas conservée
        $this->post(route('oevs.store'), $this->donneesOev($sansEcole + ['nom' => 'ECOLE', 'souhait_avenir' => 'ecole', 'souhait_avenir_precision' => 'Couture']))->assertSessionHasNoErrors();
        $this->assertNull(Oev::where('nom', 'ECOLE')->value('souhait_avenir_precision'));

        // Scolarisé, ou en formation : rien n'est demandé ni conservé
        $this->post(route('oevs.store'), $this->donneesOev(['nom' => 'SCOLARISE', 'souhait_avenir' => 'formation']))->assertSessionHasNoErrors();
        $this->assertNull(Oev::where('nom', 'SCOLARISE')->value('souhait_avenir'));
        $this->post(route('oevs.store'), $this->donneesOev($sansEcole + ['nom' => 'APPRENTI', 'formation_professionnelle' => '1', 'formation_etat' => 'en_cours', 'formation_filiere' => 'Couture',
            'formation_type_centre' => 'prive', 'formation_duree_mois' => '12', 'formation_duree_recue_mois' => '3']))->assertSessionHasNoErrors();
        $this->assertNull(Oev::where('nom', 'APPRENTI')->value('souhait_avenir'));
    }

    public function test_formation_professionnelle_et_durees(): void
    {
        $this->actingAs($this->dp);
        $formation = ['situation_scolaire' => 'non_scolarise', 'raison_non_scolarisation' => 'financieres', 'souhait_avenir' => 'ne_sait_pas',
            'formation_professionnelle' => '1', 'formation_etat' => 'en_cours', 'formation_filiere' => 'Couture', 'formation_type_centre' => 'prive'];

        $this->post(route('oevs.store'), $this->donneesOev($formation))->assertSessionHasErrors(['formation_duree_mois', 'formation_duree_recue_mois']);
        $this->post(route('oevs.store'), $this->donneesOev($formation + ['formation_duree_mois' => '12', 'formation_duree_recue_mois' => '15']))
            ->assertSessionHasErrors(['formation_duree_recue_mois' => 'La durée déjà reçue ne peut pas dépasser la durée de la formation.']);
        $this->post(route('oevs.store'), $this->donneesOev($formation + ['formation_duree_mois' => '12', 'formation_duree_recue_mois' => '5']))->assertSessionHasNoErrors();
        $this->assertSame(5, Oev::firstOrFail()->formation_duree_recue_mois);

        // Formation achevée : la durée reçue n'est pas demandée, elle vaut la durée totale
        $this->post(route('oevs.store'), $this->donneesOev(['nom' => 'KABORE', 'formation_etat' => 'achevee', 'formation_duree_mois' => '18'] + $formation))->assertSessionHasNoErrors();
        $this->assertSame(18, Oev::where('nom', 'KABORE')->value('formation_duree_recue_mois'));
    }

    public function test_la_formation_professionnelle_n_est_pas_demandee_a_l_ecole_ni_au_prescolaire(): void
    {
        $this->actingAs($this->dp);
        $formation = ['formation_professionnelle' => '1', 'formation_etat' => 'en_cours', 'formation_filiere' => 'Couture', 'formation_type_centre' => 'prive', 'formation_duree_mois' => '12', 'formation_duree_recue_mois' => '3'];
        $descolarise = ['situation_scolaire' => 'descolarise', 'raison_non_scolarisation' => 'financieres', 'souhait_avenir' => 'ecole', 'classe' => '',
            'etablissement_precedent' => '', 'classe_precedente' => '', 'moyenne_annuelle' => '', 'appreciation' => ''];

        // Scolarisé : une formation envoyée par erreur n'est ni exigée ni conservée
        $this->post(route('oevs.store'), $this->donneesOev(['nom' => 'ELEVE', 'formation_professionnelle' => '1']))->assertSessionHasNoErrors();
        $this->assertFalse(Oev::where('nom', 'ELEVE')->firstOrFail()->formation_professionnelle);

        // Déscolarisé dès le préscolaire : pas de formation ; son souhait est demandé
        $this->post(route('oevs.store'), $this->donneesOev(['nom' => 'PETIT', 'niveau_etude' => 'prescolaire'] + $descolarise + $formation))->assertSessionHasNoErrors();
        $petit = Oev::where('nom', 'PETIT')->firstOrFail();
        $this->assertSame([false, null, 'ecole'], [$petit->formation_professionnelle, $petit->formation_filiere, $petit->souhait_avenir]);

        // Éducation non formelle et foyer coranique : ne sont plus des situations
        $this->post(route('oevs.store'), $this->donneesOev(['nom' => 'NONFORMEL', 'situation_scolaire' => 'non_formelle']))->assertSessionHasErrors('situation_scolaire');

        // Déscolarisé du primaire : la formation est demandée
        $this->post(route('oevs.store'), $this->donneesOev(['nom' => 'GRAND', 'niveau_etude' => 'primaire'] + $descolarise + $formation))->assertSessionHasNoErrors();
        $this->assertSame('Couture', Oev::where('nom', 'GRAND')->value('formation_filiere'));

        // Dans le formulaire : une seule question « Situation scolaire et professionnelle » (scolaire, formation, néant) ;
        // hors de l'école, « jamais scolarisé » ou « a quitté l'école » ; le bloc formation suit la réponse
        $this->get(route('oevs.create'))->assertOk()
            ->assertSee('Situation scolaire et professionnelle')->assertSee('name="parcours"', false)->assertSee('name="parcours_ecole"', false)
            ->assertSee('data-si="parcours:professionnel"', false)->assertDontSee('Foyer coranique')->assertDontSee('Éducation non formelle');

        // Réponse par la nouvelle question : formation professionnelle d'un enfant qui a quitté l'école
        $this->post(route('oevs.store'), $this->donneesOev(['nom' => 'APPRENTI', 'parcours' => 'professionnel', 'parcours_ecole' => 'descolarise', 'niveau_etude' => 'primaire',
            'raison_non_scolarisation' => 'financieres', 'classe' => '', 'etablissement_precedent' => '', 'classe_precedente' => '', 'moyenne_annuelle' => '', 'appreciation' => ''] + $formation))
            ->assertSessionHasNoErrors();
        $apprenti = Oev::where('nom', 'APPRENTI')->firstOrFail();
        $this->assertSame(['descolarise', true, 'Couture'], [$apprenti->situation_scolaire, $apprenti->formation_professionnelle, $apprenti->formation_filiere]);
        // Néant sans réponse à « déjà allé à l'école ? » : refusé
        $this->post(route('oevs.store'), $this->donneesOev(['nom' => 'NEANT', 'parcours' => 'neant']))->assertSessionHasErrors('parcours_ecole');
    }

    public function test_la_classe_precedente_n_est_pas_d_un_cycle_superieur_au_niveau(): void
    {
        $this->actingAs($this->dp);

        // Niveau primaire : pas de 6e l'année précédente
        $this->post(route('oevs.store'), $this->donneesOev(['niveau_etude' => 'primaire', 'classe' => 'CM2', 'classe_precedente' => '6e', 'moyenne_annuelle' => '12', 'appreciation' => 'redouble']))
            ->assertSessionHasErrors(['classe_precedente' => 'La classe de l’année précédente ne peut pas être d’un cycle supérieur au niveau d’étude (« Cycle primaire »).']);
        // Cycle inférieur ou égal : accepté (CM2 l'an dernier, 6e cette année)
        $this->post(route('oevs.store'), $this->donneesOev())->assertSessionHasNoErrors();

        // Déscolarisé : comparé à son dernier niveau d'étude
        $this->post(route('oevs.store'), $this->donneesOev(['nom' => 'PARTI', 'situation_scolaire' => 'descolarise', 'niveau_etude' => 'prescolaire',
            'raison_non_scolarisation' => 'financieres', 'souhait_avenir' => 'ecole', 'classe' => '', 'classe_precedente' => 'CP1', 'moyenne_annuelle' => '']))
            ->assertSessionHasErrors('classe_precedente');
    }

    public function test_les_vulnerabilites_automatiques_et_grossesse(): void
    {
        // Garçon : « grossesse » retirée ; orphelin + handicap ajoutés d'office même si non cochés
        $this->actingAs($this->dp)->post(route('oevs.store'), $this->donneesOev([
            'sexe' => 'M', 'handicap' => '1', 'types_handicap' => ['visuel'], 'vulnerabilites' => ['grossesse', 'travail'],
        ]))->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing(['orphelin', 'handicap', 'travail'], Oev::firstOrFail()->vulnerabilites);

        // Parents vivants : « orphelin » ne peut pas être coché à la main
        $this->post(route('oevs.store'), $this->donneesOev(['nom' => 'KABORE', 'pere_vivant' => 'oui', 'vulnerabilites' => ['orphelin', 'negligence']]))->assertSessionHasNoErrors();
        $this->assertSame(['negligence'], Oev::where('nom', 'KABORE')->value('vulnerabilites'));
    }

    public function test_la_maladie_est_choisie_dans_une_liste_parametrable(): void
    {
        $this->actingAs($this->dp);
        $malade = ['maladie_chronique' => '1', 'suivi_clinique' => '1'];

        // Formulaire : liste déroulante des maladies actives
        $this->get(route('oevs.create'))->assertOk()
            ->assertSee('<select class="form-select " id="maladie_nom" name="maladie_nom"', false)
            ->assertSee('VIH / sida')->assertSee('Drépanocytose');

        // Maladie hors liste refusée ; « Autre maladie » demande une précision
        $this->post(route('oevs.store'), $this->donneesOev($malade + ['maladie_nom' => 'Paludisme']))->assertSessionHasErrors(['maladie_nom' => 'Choisissez une maladie de la liste.']);
        $this->post(route('oevs.store'), $this->donneesOev($malade + ['maladie_nom' => 'autre']))->assertSessionHasErrors(['maladie_precision' => 'Précisez la maladie.']);
        $this->post(route('oevs.store'), $this->donneesOev($malade + ['nom' => 'AUTRE', 'maladie_nom' => 'autre', 'maladie_precision' => 'Hémophilie']))->assertSessionHasNoErrors();
        $autre = Oev::where('nom', 'AUTRE')->firstOrFail();
        $this->assertSame('Hémophilie', $autre->maladieLibelle());
        $this->get(route('oevs.show', $autre))->assertSee('Hémophilie');

        // La précision n'est pas gardée pour une maladie de la liste
        $this->post(route('oevs.store'), $this->donneesOev($malade + ['nom' => 'VIH', 'maladie_nom' => 'vih', 'maladie_precision' => 'ne doit pas rester']))->assertSessionHasNoErrors();
        $this->assertSame(['vih', null], [Oev::where('nom', 'VIH')->value('maladie_nom'), Oev::where('nom', 'VIH')->value('maladie_precision')]);

        // Paramétrable : une maladie ajoutée est proposée ; désactivée, elle ne l'est plus
        $admin = User::factory()->create()->assignRole('administrateur');
        $this->actingAs($admin)->post(route('parametres.listes.store', 'maladies'), ['libelle' => 'Hémophilie'])->assertSessionHasNoErrors();
        $this->actingAs($this->dp)->post(route('oevs.store'), $this->donneesOev($malade + ['nom' => 'HEMO', 'maladie_nom' => 'hemophilie']))->assertSessionHasNoErrors();
        $this->assertSame('Hémophilie', Oev::where('nom', 'HEMO')->firstOrFail()->maladieLibelle());
        ListeReference::where('liste', 'maladies')->where('code', 'hemophilie')->update(['actif' => false]);
        app()->forgetInstance('listes-reference');
        $this->post(route('oevs.store'), $this->donneesOev($malade + ['nom' => 'HEMO2', 'maladie_nom' => 'hemophilie']))->assertSessionHasErrors('maladie_nom');
    }

    public function test_la_maladie_coche_d_office_le_probleme_de_sante_grave(): void
    {
        // Maladie déclarée (Santé) : « Problème de santé grave » ajouté d'office, sans le cocher une seconde fois
        $this->actingAs($this->dp)->post(route('oevs.store'), $this->donneesOev([
            'nom' => 'SAWADOGO', 'pere_vivant' => 'oui', 'maladie_chronique' => '1', 'maladie_nom' => 'drepanocytose', 'suivi_clinique' => '1',
            'vulnerabilites' => ['precarite'],
        ]))->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing(['sante_grave', 'precarite'], Oev::where('nom', 'SAWADOGO')->value('vulnerabilites'));

        // Pas de maladie : la case ne peut pas être cochée à la main
        $this->post(route('oevs.store'), $this->donneesOev(['nom' => 'ZONGO', 'pere_vivant' => 'oui', 'maladie_chronique' => '0', 'vulnerabilites' => ['sante_grave', 'precarite']]))
            ->assertSessionHasNoErrors();
        $this->assertSame(['precarite'], Oev::where('nom', 'ZONGO')->value('vulnerabilites'));

        // Dans le formulaire, la case suit la réponse à la question « maladie »
        $this->get(route('oevs.create'))->assertOk()->assertSee('data-auto="maladie_chronique:1"', false);
    }

    public function test_les_precisions_sont_exigees_quand_on_choisit_autre(): void
    {
        $this->actingAs($this->dp)->post(route('oevs.store'), $this->donneesOev([
            'lieu_de_vie' => 'autre', 'vulnerabilites' => ['autre'], 'tuteur_lien' => 'autre_parent', 'maladie_chronique' => '1', 'formation_professionnelle' => '1',
            'situation_scolaire' => 'non_scolarise', 'raison_non_scolarisation' => 'financieres',
        ]))->assertSessionHasErrors(['lieu_de_vie_precision', 'vulnerabilite_precision', 'tuteur_lien_precision', 'maladie_nom', 'formation_etat', 'formation_filiere', 'formation_duree_mois'])
            // L'établissement de formation (type de centre, centre) n'est pas exigé
            ->assertSessionDoesntHaveErrors(['formation_type_centre', 'centre_formation_id']);
    }

    public function test_questions_de_base_obligatoires(): void
    {
        $donnees = $this->donneesOev(['situation_scolaire' => 'descolarise']);
        unset($donnees['a_acte_naissance'], $donnees['tuteur_a_cnib'], $donnees['tuteur_lien'], $donnees['niveau_etude']);

        $this->actingAs($this->dp)->post(route('oevs.store'), $donnees)
            ->assertSessionHasErrors(['a_acte_naissance', 'tuteur_a_cnib', 'tuteur_lien', 'niveau_etude', 'raison_non_scolarisation']);
    }

    public function test_les_informations_masquees_ne_sont_pas_conservees(): void
    {
        // Mère déclarée vivante : une date de décès envoyée par erreur n'est pas enregistrée
        $this->actingAs($this->dp)->post(route('oevs.store'), $this->donneesOev([
            'mere_vivante' => 'oui', 'mere_date_deces' => '2020-01-01',
            'lieu_de_vie' => 'famille_biologique', 'lieu_de_vie_precision' => 'ne doit pas rester',
            'formation_professionnelle' => '0', 'formation_filiere' => 'ne doit pas rester',
        ]))->assertSessionHasNoErrors();

        $oev = Oev::firstOrFail();
        $this->assertNull($oev->mere_date_deces);
        $this->assertNull($oev->lieu_de_vie_precision);
        $this->assertNull($oev->formation_filiere);
    }

    public function test_la_date_de_naissance_doit_etre_plausible(): void
    {
        $this->actingAs($this->dp);
        $this->post(route('oevs.store'), $this->donneesOev(['date_naissance' => now()->addDay()->toDateString()]))->assertSessionHasErrors('date_naissance');
        $this->post(route('oevs.store'), $this->donneesOev(['date_naissance' => '1980-05-12']))->assertSessionHasErrors('date_naissance');
        $this->post(route('oevs.store'), $this->donneesOev(['date_naissance' => 'pas une date']))->assertSessionHasErrors('date_naissance');
    }

    public function test_le_telephone_est_enregistre_avec_l_indicatif_du_burkina(): void
    {
        $this->actingAs($this->dp)->post(route('oevs.store'), $this->donneesOev(['contact_tuteur' => '70 12 34 56']))->assertSessionHasNoErrors();
        $this->post(route('oevs.store'), $this->donneesOev(['nom' => 'KABORE', 'contact_tuteur' => '+22676543210']))->assertSessionHasNoErrors();

        $this->assertSame('+226 70 12 34 56', Oev::where('nom', 'OUEDRAOGO')->value('contact_tuteur'));
        $this->assertSame('+226 76 54 32 10', Oev::where('nom', 'KABORE')->value('contact_tuteur'));
    }

    public function test_un_telephone_incomplet_est_refuse(): void
    {
        $this->actingAs($this->dp)
            ->post(route('oevs.store'), $this->donneesOev(['contact_tuteur' => '70 12 34']))
            ->assertSessionHasErrors('contact_tuteur');
    }

    public function test_les_messages_d_erreur_du_formulaire_sont_en_francais(): void
    {
        $this->actingAs($this->dp)
            ->post(route('oevs.store'), $this->donneesOev(['classe' => '', 'region_id' => '']))
            ->assertSessionHasErrors([
                'classe' => 'Le champ « classe » est obligatoire pour un enfant scolarisé.',
                'region_id' => 'Le champ « région » est obligatoire.',
            ]);
    }

    public function test_la_localite_est_rattachee_aux_tables_et_doit_etre_coherente(): void
    {
        $this->actingAs($this->dp)->post(route('oevs.store'), $this->donneesOev())->assertSessionHasNoErrors();
        $oev = Oev::firstOrFail();
        $this->assertSame('Ouagadougou', $oev->commune->nom);
        $this->assertSame('Kadiogo', $oev->province->nom);
        $this->get(route('oevs.show', $oev))->assertSee('Ouagadougou');
        $this->get(route('oevs.index', ['q' => 'Kadiogo']))->assertOk()->assertSee('OUEDRAOGO');

        // Une commune qui n'appartient pas à la province choisie est refusée.
        $autreCommune = Commune::where('province_id', '!=', $this->ouagadougou->province_id)->firstOrFail();
        $this->post(route('oevs.store'), $this->donneesOev(['nom' => 'KABORE', 'commune_id' => $autreCommune->id]))
            ->assertSessionHasErrors('commune_id');

        // Une commune utilisée par un dossier ne peut pas être supprimée.
        $admin = User::factory()->create();
        $admin->assignRole('administrateur');
        $this->actingAs($admin)->delete(route('localites.communes.destroy', $this->ouagadougou))->assertSessionHas('error');
        $this->assertModelExists($this->ouagadougou);
    }

    public function test_le_dossier_peut_etre_rattache_a_un_village_de_la_commune(): void
    {
        $village = Village::create(['commune_id' => $this->ouagadougou->id, 'nom' => 'Secteur 12']);
        $autreCommune = Commune::where('province_id', $this->ouagadougou->province_id)->whereKeyNot($this->ouagadougou->id)->firstOrFail();
        $villageAilleurs = Village::create(['commune_id' => $autreCommune->id, 'nom' => 'Village-ailleurs']);

        // Le formulaire propose les villages de la commune choisie, chargés à la demande (pas embarqués dans la page)
        $this->actingAs($this->dp)->get(route('oevs.create'))->assertOk()->assertDontSee('Secteur 12')->assertSee('name="village_id"', false)
            ->assertSee(route('localites.villages-commune', '__COMMUNE__'), false);
        $this->getJson(route('localites.villages-commune', $this->ouagadougou))->assertOk()->assertExactJson([['id' => $village->id, 'nom' => 'Secteur 12']]);

        // Un village d'une autre commune est refusé
        $this->post(route('oevs.store'), $this->donneesOev(['village_id' => $villageAilleurs->id]))->assertSessionHasErrors('village_id');

        $this->post(route('oevs.store'), $this->donneesOev(['village_id' => $village->id]))->assertSessionHasNoErrors();
        $oev = Oev::firstOrFail();
        $this->assertSame($village->id, $oev->village_id);
        $this->get(route('oevs.show', $oev))->assertSee('Secteur 12');

        // Changement de commune sans village (liste vide, donc non envoyée) : l'ancien village est retiré
        $this->put(route('oevs.update', $oev), $this->donneesOev(['commune_id' => $autreCommune->id]))->assertSessionHasNoErrors();
        $this->assertNull($oev->refresh()->village_id);
        $this->assertSame($autreCommune->id, $oev->commune_id);

        // Un village utilisé par un dossier ne peut pas être supprimé
        $oev->update(['village_id' => $villageAilleurs->id]);
        $admin = User::factory()->create()->assignRole('administrateur');
        $this->actingAs($admin)->delete(route('localites.villages.destroy', $villageAilleurs))->assertSessionHas('error');
        $this->assertModelExists($villageAilleurs);
    }

    // ---------- Circuit DP → DR → central ----------

    public function test_circuit_complet_jusqu_a_l_integration_comme_oev(): void
    {
        $oev = $this->dossierComplet();

        // DP : soumission au DR
        $this->post(route('oevs.soumettre', $oev))->assertSessionHasNoErrors();
        $this->assertSame(Oev::ETAT_SOUMIS, $oev->refresh()->statut_dossier);
        $this->get(route('oevs.edit', $oev))->assertRedirect(route('oevs.show', $oev)); // plus modifiable

        // DR : le dossier apparaît à vérifier, il le déclare conforme
        $this->actingAs($this->dr)->get(route('oevs.validation'))->assertOk()->assertSee($oev->numero_dossier);
        $this->post(route('oevs.conforme', $oev))->assertRedirect(route('oevs.validation'));
        $this->assertSame(Oev::ETAT_VALIDE, $oev->refresh()->statut_dossier);
        $this->assertSame($this->dr->id, $oev->verifie_par);

        // Niveau central : intégration, l'enfant devient OEV
        $this->actingAs($this->central)->get(route('oevs.integration'))->assertOk()->assertSee($oev->numero_dossier);
        $this->post(route('oevs.integrer', $oev))->assertSessionHasNoErrors();

        $oev->refresh();
        $this->assertSame(Oev::ETAT_INTEGRE, $oev->statut_dossier);
        $this->assertSame('OEV-' . now()->year . '-0001', $oev->code);
        $this->get(route('oevs.integration', ['etat' => 'integre']))->assertSee($oev->code);
        $this->get(route('oevs.show', $oev))->assertSee($oev->code)->assertSee('Intégré');
    }

    public function test_enregistrer_et_soumettre_au_dr_en_une_fois(): void
    {
        $this->actingAs($this->dp)->get(route('oevs.create'))->assertSee('Enregistrer et soumettre au DR');

        // Dossier complet : enregistré puis directement soumis, visible du DR
        $this->post(route('oevs.store'), $this->donneesOev([]) + $this->pieces() + ['soumettre' => '1'])
            ->assertSessionHasNoErrors();
        $complet = Oev::firstOrFail();
        $this->assertSame(Oev::ETAT_SOUMIS, $complet->statut_dossier);
        $this->actingAs($this->dr)->get(route('oevs.validation'))->assertSee($complet->numero_dossier);

        // Dossier incomplet : enregistré mais non soumis, avec un message clair
        $this->actingAs($this->dp)->post(route('oevs.store'), $this->donneesOev(['nom' => 'KABORE']) + ['soumettre' => '1'])
            ->assertSessionHasErrors('circuit');
        $this->assertSame(Oev::ETAT_BROUILLON, Oev::where('nom', 'KABORE')->value('statut_dossier'));
    }

    public function test_le_dr_est_informe_des_dossiers_encore_chez_le_dp(): void
    {
        $this->dossierComplet(); // complet mais non soumis

        $this->actingAs($this->dr)->get(route('oevs.validation'))
            ->assertSee('Aucun dossier n’est en attente de vérification', false)
            ->assertSee('Soumettre au DR');
        $this->actingAs($this->dp)->get(route('oevs.index'))->assertSee('Prêt à soumettre au DR');
    }

    public function test_un_dossier_incomplet_ne_peut_pas_etre_soumis(): void
    {
        $this->actingAs($this->dp)->post(route('oevs.store'), $this->donneesOev());
        $oev = Oev::firstOrFail();

        $this->post(route('oevs.soumettre', $oev))->assertSessionHasErrors('circuit');
        $this->assertSame(Oev::ETAT_BROUILLON, $oev->refresh()->statut_dossier);
    }

    public function test_un_dossier_non_conforme_revient_au_dp_avec_le_motif(): void
    {
        $oev = $this->dossierComplet();
        $this->post(route('oevs.soumettre', $oev));

        // Le motif est obligatoire
        $this->actingAs($this->dr)->post(route('oevs.non-conforme', $oev), ['motif_non_conformite' => ''])->assertSessionHasErrors('motif_non_conformite');

        $this->post(route('oevs.non-conforme', $oev), ['motif_non_conformite' => 'Acte de naissance illisible'])->assertRedirect(route('oevs.validation'));
        $this->assertSame(Oev::ETAT_NON_CONFORME, $oev->refresh()->statut_dossier);

        // Le DP voit le motif, corrige et soumet à nouveau
        $this->actingAs($this->dp)->get(route('oevs.show', $oev))->assertSee('Acte de naissance illisible')->assertSee('Soumettre au DR');
        $this->put(route('oevs.update', $oev), $this->donneesOev([])
            + ['acte_naissance' => UploadedFile::fake()->create('acte-lisible.pdf', 100, 'application/pdf')])->assertSessionHasNoErrors();
        $this->post(route('oevs.soumettre', $oev))->assertSessionHasNoErrors();
        $this->assertSame(Oev::ETAT_SOUMIS, $oev->refresh()->statut_dossier);
    }

    /** Dossier validé par le DR, en attente d'intégration au central. */
    /** Décisions du circuit : un DR ne valide ni ne rejette un dossier hors de sa région (contrôle de visibilité). */
    public function test_les_decisions_du_circuit_sont_refusees_hors_de_la_zone(): void
    {
        $oev = $this->dossierComplet();
        $this->post(route('oevs.soumettre', $oev));
        $ailleurs = Commune::whereHas('province', fn ($q) => $q->where('region_id', '!=', $this->ouagadougou->province->region_id))->firstOrFail();
        $drAilleurs = User::factory()->create(['region_id' => $ailleurs->province->region_id])->assignRole('DR');

        $this->actingAs($drAilleurs)->post(route('oevs.conforme', $oev))->assertRedirect()->assertSessionHas('warning');
        $this->actingAs($drAilleurs)->post(route('oevs.rejeter', $oev), ['motif_rejet' => 'Hors zone'])->assertRedirect()->assertSessionHas('warning');
        $this->assertSame(Oev::ETAT_SOUMIS, $oev->refresh()->statut_dossier);

        // Le DR de la région, lui, peut valider
        $this->actingAs($this->dr)->post(route('oevs.conforme', $oev))->assertRedirect(route('oevs.validation'));
        $this->assertSame(Oev::ETAT_VALIDE, $oev->refresh()->statut_dossier);
    }

    private function dossierValide(): Oev
    {
        $oev = $this->dossierComplet();
        $this->post(route('oevs.soumettre', $oev));
        $this->actingAs($this->dr)->post(route('oevs.conforme', $oev));

        return $oev->refresh();
    }

    public function test_le_central_demande_un_complement_que_le_dr_apporte_lui_meme(): void
    {
        $oev = $this->dossierValide();

        // Central : la demande exige un motif, puis renvoie le dossier au DR
        $this->actingAs($this->central)->get(route('oevs.show', $oev))->assertSee('Demander un complément');
        $this->post(route('oevs.complement', $oev), ['motif_complement' => ''])->assertSessionHasErrors('motif_complement');
        $this->post(route('oevs.complement', $oev), ['motif_complement' => 'Préciser la classe de l’année en cours'])
            ->assertRedirect(route('oevs.integration'));
        $oev->refresh();
        $this->assertSame(Oev::ETAT_COMPLEMENT, $oev->statut_dossier);
        $this->assertSame($this->central->id, $oev->complement_par);
        $this->post(route('oevs.integrer', $oev))->assertSessionHasErrors('circuit'); // plus intégrable tant que non complété

        // DR : voit la demande, complète lui-même le dossier puis le revalide
        $this->actingAs($this->dr)->get(route('oevs.validation'))->assertSee('Voir les compléments demandés');
        $this->get(route('oevs.validation', ['etat' => 'complement']))->assertSee($oev->numero_dossier);
        $this->get(route('oevs.show', $oev))->assertSee('Préciser la classe de l’année en cours')->assertSee('Valider et renvoyer au central');
        $this->get(route('oevs.edit', $oev))->assertOk()->assertSee('Complément demandé par le niveau central');
        $this->put(route('oevs.update', $oev), $this->donneesOev(['niveau_etude' => 'primaire', 'classe' => 'CM2', 'classe_precedente' => 'CM1']))
            ->assertSessionHasNoErrors();
        $this->assertSame('CM2', $oev->refresh()->classe);
        $this->assertSame(Oev::ETAT_COMPLEMENT, $oev->statut_dossier);

        $this->post(route('oevs.conforme', $oev))->assertRedirect(route('oevs.validation'));
        $this->assertSame(Oev::ETAT_VALIDE, $oev->refresh()->statut_dossier);

        // Central : intégration possible
        $this->actingAs($this->central)->post(route('oevs.integrer', $oev))->assertSessionHasNoErrors();
        $this->assertSame(Oev::ETAT_INTEGRE, $oev->refresh()->statut_dossier);
        $this->assertNotNull($oev->code);
    }

    public function test_le_dr_renvoie_au_dp_un_complement_qu_il_ne_peut_pas_apporter(): void
    {
        $oev = $this->dossierValide();
        $this->actingAs($this->central)->post(route('oevs.complement', $oev), ['motif_complement' => 'RIB de la structure expiré']);

        $this->actingAs($this->dr)->post(route('oevs.non-conforme', $oev), ['motif_non_conformite' => 'Le DP doit fournir un RIB à jour'])
            ->assertRedirect(route('oevs.validation'));
        $this->assertSame(Oev::ETAT_NON_CONFORME, $oev->refresh()->statut_dossier);

        // Le DP corrige et resoumet : le circuit normal reprend (DR puis central)
        $this->actingAs($this->dp)->get(route('oevs.show', $oev))->assertSee('Le DP doit fournir un RIB à jour');
        $this->put(route('oevs.update', $oev), $this->donneesOev([])
            + ['enquete_sociale' => UploadedFile::fake()->create('enquete-2026.pdf', 100, 'application/pdf')])->assertSessionHasNoErrors();
        $this->post(route('oevs.soumettre', $oev))->assertSessionHasNoErrors();
        $this->assertSame(Oev::ETAT_SOUMIS, $oev->refresh()->statut_dossier);
    }

    public function test_seul_le_dr_modifie_un_dossier_en_complement(): void
    {
        $oev = $this->dossierValide();
        $this->actingAs($this->central)->post(route('oevs.complement', $oev), ['motif_complement' => 'Photo floue']);

        // Ni le DP ni le central ne peuvent modifier le dossier à cette étape
        $this->actingAs($this->dp)->get(route('oevs.edit', $oev))->assertRedirect(route('oevs.show', $oev));
        $this->put(route('oevs.update', $oev), $this->donneesOev(['classe' => 'X']))->assertRedirect(route('oevs.show', $oev));
        $this->actingAs($this->central)->get(route('oevs.edit', $oev))->assertAccesRefuse();
        $this->assertSame('6e', $oev->refresh()->classe);

        // Et le DR ne peut plus modifier un dossier une fois validé
        $this->actingAs($this->dr)->post(route('oevs.conforme', $oev));
        $this->get(route('oevs.edit', $oev))->assertRedirect(route('oevs.show', $oev));
    }

    // ---------- Rejet définitif ----------

    public function test_le_dr_peut_rejeter_un_dossier_soumis(): void
    {
        $oev = $this->dossierComplet();
        $this->post(route('oevs.soumettre', $oev));

        $this->actingAs($this->dr)->get(route('oevs.show', $oev))->assertSee('Rejeter');
        $this->post(route('oevs.rejeter', $oev), ['motif_rejet' => ''])->assertSessionHasErrors('motif_rejet');
        $this->post(route('oevs.rejeter', $oev), ['motif_rejet' => 'Enfant ne remplissant pas les critères'])
            ->assertRedirect(route('oevs.validation'));

        $oev->refresh();
        $this->assertSame(Oev::ETAT_REJETE, $oev->statut_dossier);
        $this->assertSame('DR', $oev->rejete_niveau);
        $this->assertSame($this->dr->id, $oev->rejete_par);
        $this->get(route('oevs.validation', ['etat' => 'rejete']))->assertSee($oev->numero_dossier);

        // Dossier clos : le DP voit le motif mais ne peut plus rien modifier ni soumettre
        $this->actingAs($this->dp)->get(route('oevs.show', $oev))
            ->assertSee('Enfant ne remplissant pas les critères')->assertSee('Dossier rejeté par le DR')
            ->assertDontSee('Soumettre au DR')->assertDontSee('Modifier / compléter');
        $this->get(route('oevs.edit', $oev))->assertRedirect(route('oevs.show', $oev));
        $this->post(route('oevs.soumettre', $oev))->assertSessionHasErrors('circuit');
    }

    public function test_le_dr_peut_rejeter_un_dossier_revenu_du_central(): void
    {
        $oev = $this->dossierValide();
        $this->actingAs($this->central)->post(route('oevs.complement', $oev), ['motif_complement' => 'Pièces douteuses']);

        $this->actingAs($this->dr)->post(route('oevs.rejeter', $oev), ['motif_rejet' => 'Documents falsifiés'])->assertSessionHasNoErrors();
        $this->assertSame(Oev::ETAT_REJETE, $oev->refresh()->statut_dossier);
        $this->assertSame('DR', $oev->rejete_niveau);
    }

    public function test_le_central_peut_rejeter_un_dossier_valide(): void
    {
        $oev = $this->dossierValide();

        $this->actingAs($this->central)->get(route('oevs.show', $oev))->assertSee('Rejeter');
        $this->post(route('oevs.rejeter', $oev), ['motif_rejet' => 'Doublon avec un OEV existant'])
            ->assertRedirect(route('oevs.integration'));

        $oev->refresh();
        $this->assertSame(Oev::ETAT_REJETE, $oev->statut_dossier);
        $this->assertSame('Central', $oev->rejete_niveau);
        $this->assertNull($oev->code, 'Un dossier rejeté ne reçoit pas de code OEV');
        $this->post(route('oevs.integrer', $oev))->assertSessionHasErrors('circuit');
        $this->get(route('oevs.integration', ['etat' => 'rejete']))->assertSee($oev->numero_dossier);
        $this->get(route('oevs.liste'))->assertDontSee($oev->numero_dossier)->assertDontSee('OUEDRAOGO');
        $this->get(route('oevs.show', $oev))->assertSee('Rejeté par le niveau central');
    }

    public function test_chacun_ne_rejette_qu_a_son_etape(): void
    {
        $oev = $this->dossierComplet();

        // Le DP ne rejette jamais
        $this->post(route('oevs.rejeter', $oev), ['motif_rejet' => 'x'])->assertAccesRefuse();
        // Dossier non soumis : ni le DR ni le central ne peuvent le rejeter (ils ne le voient pas encore)
        $this->actingAs($this->dr)->post(route('oevs.rejeter', $oev), ['motif_rejet' => 'x'])->assertAccesRefuse();

        // Dossier soumis : le central ne peut pas encore le rejeter (c'est au DR) ; il ne le voit même pas
        $this->actingAs($this->dp)->post(route('oevs.soumettre', $oev));
        $this->actingAs($this->central)->post(route('oevs.rejeter', $oev), ['motif_rejet' => 'x'])->assertAccesRefuse();

        // Dossier validé : c'est au central, plus au DR
        $this->actingAs($this->dr)->post(route('oevs.conforme', $oev));
        $this->post(route('oevs.rejeter', $oev), ['motif_rejet' => 'x'])->assertSessionHasErrors('circuit');
        $this->assertSame(Oev::ETAT_VALIDE, $oev->refresh()->statut_dossier);
    }

    public function test_les_etapes_ne_peuvent_pas_etre_sautees(): void
    {
        $oev = $this->dossierComplet();

        // Pas de validation DR ni d'intégration sur un dossier non soumis : il ne leur est même pas visible
        $this->actingAs($this->dr)->post(route('oevs.conforme', $oev))->assertAccesRefuse();
        $this->actingAs($this->central)->post(route('oevs.integrer', $oev))->assertAccesRefuse();
        $this->assertSame(Oev::ETAT_BROUILLON, $oev->refresh()->statut_dossier);
        $this->assertNull($oev->code);

        // Soumis au DR : le central ne peut toujours pas l'intégrer avant la validation
        $this->actingAs($this->dp)->post(route('oevs.soumettre', $oev));
        $this->actingAs($this->central)->post(route('oevs.integrer', $oev))->assertAccesRefuse();
        $this->assertSame(Oev::ETAT_SOUMIS, $oev->refresh()->statut_dossier);
    }

    public function test_chaque_niveau_n_a_acces_qu_a_son_etape(): void
    {
        $oev = $this->dossierComplet();
        $this->post(route('oevs.soumettre', $oev));

        // Le DP ne valide pas et n'intègre pas
        $this->actingAs($this->dp);
        $this->get(route('oevs.validation'))->assertAccesRefuse();
        $this->post(route('oevs.conforme', $oev))->assertAccesRefuse();
        $this->get(route('oevs.integration'))->assertAccesRefuse();

        // Le DR ne constitue pas et n'intègre pas
        $this->actingAs($this->dr);
        $this->get(route('oevs.create'))->assertAccesRefuse();
        $this->post(route('oevs.integrer', $oev))->assertAccesRefuse();

        // Le niveau central ne constitue pas et ne valide pas
        $this->actingAs($this->central);
        $this->post(route('oevs.store'), $this->donneesOev())->assertAccesRefuse();
        $this->post(route('oevs.conforme', $oev))->assertAccesRefuse();
    }

    public function test_le_dr_ne_constitue_pas_et_ne_voit_que_les_dossiers_soumis(): void
    {
        $oev = $this->dossierComplet();

        $this->actingAs($this->dr);
        // Pas d'accès à « Constituer dossier enfant » (ni menu, ni page)
        $this->get(route('oevs.validation'))->assertOk()
            ->assertDontSee('Constituer dossier enfant')
            ->assertSee('Validation des dossiers');
        $this->get(route('oevs.index'))->assertAccesRefuse();
        $this->get(route('oevs.create'))->assertAccesRefuse();
        $this->post(route('oevs.store'), $this->donneesOev())->assertAccesRefuse();
        $this->put(route('oevs.update', $oev), $this->donneesOev())->assertAccesRefuse();

        // Un dossier non soumis ne lui est pas visible…
        $this->get(route('oevs.show', $oev))->assertAccesRefuse();

        // …il le voit une fois soumis, avec ses boutons de décision
        $this->actingAs($this->dp)->post(route('oevs.soumettre', $oev));
        $this->actingAs($this->dr)->get(route('oevs.show', $oev))->assertOk()
            ->assertSee('Conforme — valider')->assertSee('Non conforme')
            ->assertDontSee('Modifier / compléter')
            ->assertSee(route('oevs.validation'));
    }

    public function test_le_central_integre_sans_pouvoir_constituer_ni_valider(): void
    {
        $oev = $this->dossierComplet();
        $this->post(route('oevs.soumettre', $oev));
        $this->actingAs($this->dr)->post(route('oevs.conforme', $oev));

        $this->actingAs($this->central);
        $this->get(route('oevs.integration'))->assertOk()
            ->assertDontSee('Constituer dossier enfant')
            ->assertDontSee('Validation des dossiers')
            ->assertSee('Intégration des OEV');
        $this->get(route('oevs.index'))->assertAccesRefuse();
        $this->get(route('oevs.show', $oev))->assertOk()
            ->assertSee('Intégrer comme OEV')
            ->assertDontSee('Conforme — valider');
    }

    public function test_la_liste_des_oev_ne_contient_que_les_enfants_integres(): void
    {
        $integre = $this->dossierComplet();
        $this->post(route('oevs.soumettre', $integre));
        $this->actingAs($this->dr)->post(route('oevs.conforme', $integre));
        $this->actingAs($this->central)->post(route('oevs.integrer', $integre));
        $integre->refresh();

        $enCours = $this->dossierComplet(['nom' => 'KABORE', 'prenom' => 'Paul', 'sexe' => 'M', 'pere_vivant' => 'oui']);
        $this->post(route('oevs.soumettre', $enCours));

        // Visible de tous les niveaux (DP, DR, central)
        foreach ([$this->dp, $this->dr, $this->central] as $utilisateur) {
            $this->actingAs($utilisateur)->get(route('oevs.liste'))->assertOk()
                ->assertSee('Liste des OEV')
                ->assertSeeInOrder([$integre->code, 'OUEDRAOGO', 'Awa', 'Orphelin de père'])
                ->assertDontSee('KABORE')
                ->assertDontSee($enCours->numero_dossier);
        }

        // Filtres par statut et recherche
        $this->get(route('oevs.liste', ['statut' => 'vulnerable']))->assertDontSee('OUEDRAOGO');
        $this->get(route('oevs.liste', ['q' => $integre->code]))->assertSee('OUEDRAOGO');

        // Depuis la fiche d'un OEV, le retour mène à la liste des OEV
        $this->get(route('oevs.show', $integre))->assertSee(route('oevs.liste'));
    }

    // ---------- Listes ----------

    public function test_constituer_dossier_enfant_regroupe_dossiers_et_nouveau_dossier(): void
    {
        $this->actingAs($this->dp);

        $this->get(route('oevs.index'))->assertOk()
            ->assertSee('Constituer dossier enfant')
            ->assertSee(route('oevs.create'))
            ->assertSeeInOrder(['Dossiers enfants', 'Nouveau dossier']);

        $this->get(route('oevs.create'))->assertOk()->assertSee(route('oevs.index'));
    }

    public function test_la_liste_filtre_par_etat_du_dossier(): void
    {
        $soumis = $this->dossierComplet();
        $this->post(route('oevs.soumettre', $soumis));
        $this->post(route('oevs.store'), $this->donneesOev(['nom' => 'KABORE', 'prenom' => 'Paul', 'sexe' => 'M']));

        $this->get(route('oevs.index'))->assertOk()->assertSee('OUEDRAOGO')->assertSee('KABORE');
        $this->get(route('oevs.index', ['etat' => 'soumis']))->assertSee('OUEDRAOGO')->assertDontSee('KABORE');
        $this->get(route('oevs.index', ['etat' => 'brouillon']))->assertSee('KABORE')->assertDontSee('OUEDRAOGO');
    }

    public function test_la_liste_affiche_l_essentiel_et_la_fiche_le_detail(): void
    {
        $this->actingAs($this->dp)->post(route('oevs.store'), $this->donneesOev());
        $oev = Oev::firstOrFail();

        $this->get(route('oevs.index'))
            ->assertSeeInOrder([$oev->numero_dossier, 'OUEDRAOGO', 'Awa', 'Orphelin de père', 'En constitution'])
            ->assertSee(route('oevs.show', $oev))
            ->assertDontSee('SAWADOGO')
            ->assertDontSee('Lycée Philippe');

        $this->get(route('oevs.show', $oev))
            ->assertSee('SAWADOGO')->assertSee('+226 70 00 00 00')->assertSee('Lycée Philippe Zinda Kaboré')->assertSee('Kadiogo')
            ->assertSee('Parcours du dossier');
    }
}
