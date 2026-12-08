<?php

namespace Tests\Feature;

use App\Http\Controllers\DocumentationController;
use App\Http\Controllers\PageLegaleController;
use App\Models\ParametreOev;
use App\Models\User;
use App\Support\DocumentMarkdown;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PagesLegalesTest extends TestCase
{
    // Les layouts lisent les paramètres du site en base.
    use RefreshDatabase;

    /** Administrateur : voit toute la documentation (chaque autre profil ne voit que son guide). */
    private function administrateur(): User
    {
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);

        return User::factory()->create()->assignRole('administrateur');
    }

    public function test_chaque_page_publique_affiche_son_fichier_de_docs(): void
    {
        foreach (PageLegaleController::PAGES as $route => $page) {
            $this->assertFileExists(base_path('docs/public/'.$page['fichier']));

            $this->get(route($route))
                ->assertOk()
                ->assertSee($page['titre'])
                // Les liens entre fichiers Markdown sont réécrits vers les pages du site.
                ->assertDontSee('.md"', false);
        }
    }

    public function test_la_faq_est_sur_l_accueil_et_suit_l_age_limite_parametre(): void
    {
        ParametreOev::enregistrer(ParametreOev::AGE_LIMITE, 17);

        $this->get(route('public.home'))->assertOk()
            ->assertSee('id="faq"', false)
            ->assertSee('Qu’est-ce qu’un Orphelin et autre Enfant Vulnérable (OEV) ?', false)->assertSee('– être âgé de 0 à 17 ans', false)
            ->assertSee('accordion-button', false)
            ->assertSee('jusqu’à 17 ans', false)
            ->assertDontSee(':age', false);

        // L'ancienne page « Questions fréquentes » renvoie vers la FAQ de l'accueil
        $this->get('/questions-frequentes')->assertRedirect(route('public.home') . '#faq');
    }

    public function test_les_pages_publiques_ne_decrivent_pas_l_espace_agents(): void
    {
        foreach (array_keys(PageLegaleController::PAGES) as $route) {
            $html = $this->get(route($route))->getContent();
            $contenu = Str::between($html, '<main>', '</main>');

            $this->assertStringNotContainsString('/admin', $contenu, $route);
            $this->assertStringNotContainsString('/login', $contenu, $route);
            $this->assertStringNotContainsString('documentation', $contenu, $route);
        }
    }

    public function test_le_portail_renvoie_vers_la_faq_et_les_pages_legales(): void
    {
        $reponse = $this->get(route('public.home'))->assertOk();

        foreach (array_keys(PageLegaleController::PAGES) as $route) {
            $reponse->assertSee(route($route), false);
        }
    }

    public function test_le_formulaire_de_plainte_porte_la_mention_d_information(): void
    {
        $this->get(route('public.plainte'))
            ->assertOk()
            ->assertSee('mention-donnees', false)
            ->assertSee(route('public.confidentialite'), false);
    }

    public function test_la_plainte_exige_les_coordonnees_et_propose_le_probleme_technique(): void
    {
        $this->get(route('public.plainte'))->assertOk()->assertSee('Problème technique')->assertDontSee('Autre plainte');
        $base = ['objet' => 'technique', 'description' => 'La page de suivi ne s’affiche pas.'];

        // Sans nom ni téléphone : refusée ; « Autre » n'est plus proposé
        $this->post(route('public.plainte.store'), $base)->assertSessionHasErrors(['nom', 'telephone']);
        $this->post(route('public.plainte.store'), ['objet' => 'autre', 'nom' => 'Awa', 'telephone' => '70 00 00 00'] + $base)->assertSessionHasErrors('objet');
        $this->post(route('public.plainte.store'), ['nom' => 'Awa KABORE', 'telephone' => '70 00 00 00'] + $base)->assertRedirect(route('public.plainte.merci'));

        $plainte = \App\Models\Plainte::sole();
        $this->assertSame(['technique', 'Awa KABORE', false], [$plainte->objet, $plainte->nom, (bool) $plainte->anonyme]);
    }

    public function test_la_documentation_interne_est_reservee_aux_utilisateurs_connectes(): void
    {
        $this->get(route('documentation.index'))->assertRedirect(route('login'));
        $this->get(route('documentation.show', 'charte'))->assertRedirect(route('login'));

        $agent = $this->administrateur();
        $this->actingAs($agent)->get(route('documentation.index'))->assertOk();

        foreach (DocumentationController::DOCUMENTS as $cle => $document) {
            $this->assertFileExists(base_path('docs/interne/'.$document['fichier']));
            $this->actingAs($agent)->get(route('documentation.show', $cle))
                ->assertOk()
                ->assertSee($document['titre'])
                ->assertSee('<h2>', false);
        }

        $this->actingAs($agent)->get('/admin/documentation/inconnu')->assertRedirect(route('dashboard')); // URL inconnue de l'espace agents : renvoi au tableau de bord
    }

    public function test_chaque_guide_cite_des_captures_existantes_servies_apres_connexion(): void
    {
        $agent = $this->administrateur();

        foreach (DocumentationController::DOCUMENTS as $cle => $document) {
            preg_match_all('/\]\(captures\/([a-z0-9-]+\.jpg)\)/', file_get_contents(base_path('docs/interne/'.$document['fichier'])), $images);
            foreach ($images[1] as $image) {
                $this->assertFileExists(base_path('docs/interne/guides/captures/'.$image), "$cle cite une capture absente : $image");
            }
            if ($images[1] !== []) {
                $this->actingAs($agent)->get(route('documentation.show', $cle))
                    ->assertOk()
                    ->assertSee(route('documentation.capture', $images[1][0]), false);
            }
        }

        $this->actingAs($agent)->get(route('documentation.capture', 'commun-01-connexion.jpg'))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg');
    }

    public function test_les_captures_ne_sont_pas_accessibles_sans_connexion_ni_hors_du_dossier(): void
    {
        auth()->logout();
        $this->get('/admin/documentation/captures/commun-01-connexion.jpg')->assertRedirect(route('login'));

        $agent = User::factory()->create();
        // Introuvable ou hors du motif autorisé (remontée de dossier, autre extension) : aucun fichier servi,
        // le gestionnaire d'erreurs de l'espace agents renvoie vers la page précédente
        foreach (['..%2F..%2F..%2F.env', 'inexistante.jpg', 'capture.php'] as $nom) {
            $reponse = $this->actingAs($agent)->get('/admin/documentation/captures/'.$nom);
            $reponse->assertStatus(302);
            $this->assertStringNotContainsString('image/', (string) $reponse->headers->get('Content-Type'));
        }
    }

    public function test_le_guide_du_profil_est_mis_en_avant(): void
    {
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $dp = User::factory()->create();
        $dp->assignRole('DP');

        $html = $this->actingAs($dp)->get(route('documentation.index'))->assertOk()->getContent();

        $this->assertStringContainsString('Votre guide', $html);
        $this->assertMatchesRegularExpression('/Votre guide<\/span>\s*<h3[^>]*>.*Guide du directeur provincial/s', $html);
    }

    public function test_chaque_profil_ne_voit_que_sa_documentation(): void
    {
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $dp = User::factory()->create()->assignRole('DP');

        // Son guide et les documents communs ; pas les guides des autres profils
        $this->actingAs($dp)->get(route('documentation.index'))->assertOk()
            ->assertSee('Guide du directeur provincial')->assertSee('Prise en main')->assertSee('Charte d’utilisation', false)
            ->assertDontSee('Guide du directeur régional')->assertDontSee('Guide du niveau central')->assertDontSee('Guide de l’administrateur', false);
        foreach (['guide-dr', 'guide-dgfe', 'guide-administrateur'] as $autre) {
            $this->get(route('documentation.show', $autre))->assertAccesRefuse();
            $this->get(route('documentation.pdf', $autre))->assertAccesRefuse();
        }
        $this->get(route('documentation.capture', 'dr-01-validation-liste.jpg'))->assertAccesRefuse();
        $this->get(route('documentation.capture', 'commun-01-connexion.jpg'))->assertOk();

        // Les renvois vers le guide d'un autre profil restent du texte, sans lien
        $this->get(route('documentation.show', 'guide-dp'))->assertOk()
            ->assertSee('guide du DR')
            ->assertDontSee(route('documentation.show', 'guide-dr'), false)
            ->assertDontSee('02-guide-dr.md', false)
            ->assertSee(route('documentation.show', 'guide-prise-en-main'), false);
    }

    public function test_mon_guide_ouvre_le_guide_du_profil_depuis_le_menu_du_compte(): void
    {
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $attendus = [
            'DP' => 'guide-dp', 'DR' => 'guide-dr', 'agent DGFE' => 'guide-dgfe',
            'responsable DGFE' => 'guide-dgfe', 'administrateur' => 'guide-administrateur', 'superAdmin' => 'guide-administrateur',
        ];

        foreach ($attendus as $role => $guide) {
            $utilisateur = User::factory()->create();
            $utilisateur->assignRole($role);

            $this->actingAs($utilisateur)->get(route('documentation.mon-guide'))
                ->assertRedirect(route('documentation.show', $guide));
        }

        // Sans rôle reconnu : la prise en main
        $this->actingAs(User::factory()->create())->get(route('documentation.mon-guide'))
            ->assertRedirect(route('documentation.show', 'guide-prise-en-main'));

        // Le lien figure dans le menu du compte
        $this->actingAs($utilisateur)->get(route('dashboard'))
            ->assertSee(route('documentation.mon-guide'), false)
            ->assertSee('Mon guide utilisateur');
    }

    public function test_chaque_document_a_un_pdf_a_jour_telechargeable_apres_connexion(): void
    {
        $agent = $this->administrateur();

        foreach (DocumentationController::DOCUMENTS as $cle => $document) {
            $pdf = base_path("docs/interne/guides/pdf/{$cle}.pdf");
            $this->assertFileExists($pdf, "PDF manquant pour {$cle} : lancer node scripts/guides/pdf.js");
            // Un guide modifié après la génération de son PDF : le PDF est périmé
            $source = base_path('docs/interne/'.$document['fichier']);
            $this->assertGreaterThanOrEqual(
                filemtime($source) - 60,
                filemtime($pdf),
                "PDF périmé pour {$cle} : relancer node scripts/guides/pdf.js",
            );

            $this->actingAs($agent)->get(route('documentation.show', $cle))
                ->assertOk()
                ->assertSee(route('documentation.pdf', $cle), false);

            $reponse = $this->actingAs($agent)->get(route('documentation.pdf', $cle));
            $reponse->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF', file_get_contents($reponse->baseResponse->getFile()->getPathname()));
        }
    }

    public function test_le_pdf_n_est_pas_accessible_sans_connexion_et_le_menu_le_propose(): void
    {
        $this->get('/admin/documentation/guide-dp/pdf')->assertRedirect(route('login'));

        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $dr = User::factory()->create();
        $dr->assignRole('DR');

        $this->actingAs($dr)->get(route('documentation.mon-guide', ['format' => 'pdf']))
            ->assertRedirect(route('documentation.pdf', 'guide-dr'));
        $this->actingAs($dr)->get(route('dashboard'))
            ->assertSee('Télécharger mon guide (PDF)');
    }

    public function test_le_contenu_markdown_ne_peut_pas_injecter_de_html(): void
    {
        $fichier = 'interne/_test-injection.md';
        file_put_contents(base_path('docs/'.$fichier), "# Titre\n\n<script>alert(1)</script>\n\n[x](javascript:alert(1))\n");

        try {
            $html = (new DocumentMarkdown($fichier))->html();
        } finally {
            unlink(base_path('docs/'.$fichier));
        }

        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('javascript:', $html);
    }
}
