<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

/**
 * Notifications SweetAlert (partials/alertes, assets/js/alertes.js) et gestion des erreurs sans page brute
 * (App\Exceptions\RetourApresErreur).
 */
class NotificationsEtErreursTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->admin = User::factory()->create()->assignRole('administrateur');

        // Routes de test simulant des erreurs imprévues
        Route::middleware('web')->group(function () {
            Route::get('/test/erreur-page', fn () => throw new RuntimeException('panne'));
            Route::post('/test/erreur-formulaire', fn () => throw new RuntimeException('panne'));
            Route::post('/test/session-expiree', fn () => throw new TokenMismatchException());
            // Action refusée par le code de l'application, avec un message rédigé pour l'utilisateur
            Route::patch('/test/action-impossible', fn () => abort(422, 'Ce dossier a déjà été traité.'));
        });
    }

    public function test_les_pages_chargent_sweetalert_et_transmettent_les_messages(): void
    {
        $this->actingAs($this->admin)->withSession(['success' => 'Enregistré.', 'error' => 'Échec.'])
            ->get(route('dashboard'))->assertOk()
            ->assertSee('assets/vendors/sweetalert2/sweetalert2.min.js', false)
            ->assertSee('assets/js/alertes.js', false)
            // L'erreur est affichée avant le succès
            ->assertSeeInOrder(['"type":"error"', '"type":"success"'], false);
    }

    public function test_aucune_boite_de_confirmation_native_du_navigateur(): void
    {
        $vues = collect(\Illuminate\Support\Facades\File::allFiles(resource_path('views')))
            ->filter(fn ($fichier) => str_contains($fichier->getContents(), 'confirm('))
            ->map->getRelativePathname();

        $this->assertEmpty($vues->all(), 'confirm() natif encore utilisé dans : ' . $vues->implode(', '));
    }

    public function test_un_acces_refuse_ramene_a_la_page_precedente(): void
    {
        $dp = User::factory()->create()->assignRole('DP');

        $this->actingAs($dp)->from(route('dashboard'))->get(route('users.index'))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('warning', 'Vous n’avez pas accès à cette page ou à cette action.');
    }

    public function test_un_acces_direct_refuse_ramene_au_tableau_de_bord(): void
    {
        $dp = User::factory()->create()->assignRole('DP');

        $this->actingAs($dp)->get(route('users.index'))->assertRedirect(route('dashboard'));
    }

    public function test_le_message_d_une_action_impossible_est_transmis(): void
    {
        $this->actingAs($this->admin)->from(route('dashboard'))
            ->patch('/test/action-impossible')
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('warning', 'Ce dossier a déjà été traité.');
    }

    public function test_une_session_expiree_ramene_au_formulaire_avec_la_saisie(): void
    {
        $this->from('/login')->post('/test/session-expiree', ['email' => 'agent@oev.bf', 'password' => 'secret'])
            ->assertRedirect('/login')
            ->assertSessionHas('warning', 'Votre session a expiré. Veuillez recommencer l’opération.')
            ->assertSessionHasInput('email', 'agent@oev.bf')
            ->assertSessionMissing('_old_input.password');
    }

    public function test_une_erreur_serveur_apres_un_formulaire_ramene_au_formulaire_en_production(): void
    {
        config(['app.debug' => false]);

        $this->actingAs($this->admin)->from(route('dashboard'))->post('/test/erreur-formulaire', ['nom' => 'KABORE'])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('error')
            ->assertSessionHasInput('nom', 'KABORE');
    }

    public function test_une_erreur_serveur_sur_une_page_affiche_la_page_d_erreur_sans_boucle(): void
    {
        config(['app.debug' => false]);

        $this->actingAs($this->admin)->get('/test/erreur-page')
            ->assertStatus(500)
            ->assertSee('Un problème est survenu');
    }

    public function test_la_maintenance_affiche_la_page_de_maintenance(): void
    {
        // Mode maintenance gardé en mémoire : le test ne crée pas storage/framework/down
        config(['app.debug' => false, 'app.maintenance.driver' => 'cache', 'app.maintenance.store' => 'array']);
        $this->app->maintenanceMode()->activate([]);

        $this->get(route('public.home'))
            ->assertStatus(503)
            ->assertSee('Plateforme en maintenance')
            ->assertSee('assets/css/style.css', false);
        $this->actingAs($this->admin)->get(route('dashboard'))->assertStatus(503)->assertSee('Plateforme en maintenance');
        $this->assertFileDoesNotExist(storage_path('framework/down'));
    }
}
