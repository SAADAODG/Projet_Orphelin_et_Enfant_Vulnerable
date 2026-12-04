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

    public function test_la_faq_deplie_les_questions_et_suit_l_age_limite_parametre(): void
    {
        ParametreOev::enregistrer(ParametreOev::AGE_LIMITE, 17);

        $reponse = $this->get(route('public.faq'))->assertOk()
            ->assertSee('Le parcours d')
            ->assertSee('accordion-button', false)
            ->assertSee('Quels documents faut-il fournir ?', false)
            ->assertSee('<strong>17 ans</strong>', false)
            ->assertDontSee('{age_limite}', false);

        // Les commentaires d'édition du fichier ne sont jamais publiés.
        $reponse->assertDontSee('Mise en forme', false);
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

    public function test_la_documentation_interne_est_reservee_aux_utilisateurs_connectes(): void
    {
        $this->get(route('documentation.index'))->assertRedirect(route('login'));
        $this->get(route('documentation.show', 'charte'))->assertRedirect(route('login'));

        $agent = User::factory()->create();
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
        $agent = User::factory()->create();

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
