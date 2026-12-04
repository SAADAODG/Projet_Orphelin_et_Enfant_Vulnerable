<?php

namespace Tests\Feature;

use App\Models\QuickLink;
use App\Models\User;
use Database\Seeders\QuickLinkSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\ServiceSeeder;
use Database\Seeders\SiteSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Module « Signalements » supprimé : plus aucune page, aucun lien ni aucune permission. Les signalements
 * déjà reçus restent en base (table conservée), sans être affichés.
 */
class ModuleSignalementSupprimeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, SiteSettingSeeder::class, QuickLinkSeeder::class, ServiceSeeder::class]);
    }

    public function test_le_site_public_ne_propose_plus_le_signalement(): void
    {
        foreach ([route('public.home'), route('public.plainte'), route('public.about'), route('public.faq')] as $page) {
            $this->get($page)->assertOk()
                ->assertDontSee('Signaler un OEV')
                ->assertDontSee('/signaler', false)
                ->assertDontSee('/suivi', false);
        }
    }

    public function test_le_menu_public_compte_quatre_entrees(): void
    {
        $html = $this->get(route('public.home'))->assertOk()->getContent();
        preg_match('/<ul class="navbar-nav public-nav[^"]*">(.*?)<\/ul>/s', $html, $menu);

        $this->assertNotEmpty($menu, 'Menu public introuvable');
        preg_match_all('/<a class="public-nav-link[^"]*" href="([^"]+)"/', $menu[1], $liens);
        $this->assertSame([route('public.home'), route('public.plainte'), route('public.about'), route('public.faq')], $liens[1]);
    }

    public function test_les_anciennes_adresses_n_existent_plus(): void
    {
        foreach (['/signaler', '/signaler/merci', '/suivi'] as $adresse) {
            $this->get($adresse)->assertRedirect(route('public.home'))
                ->assertSessionHas('warning', 'La page ou l’élément demandé est introuvable : il a peut-être été supprimé ou déplacé.');
        }
        $this->post('/signaler', ['enfant_nom' => 'X'])->assertRedirect();

        $admin = User::factory()->create()->assignRole('administrateur');
        $this->actingAs($admin)->get('/admin/signalements')->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertOk()->assertDontSee('Signalements');
    }

    public function test_les_seeders_retirent_liens_rapides_et_permissions_d_une_base_existante(): void
    {
        // Base remplie avant la suppression du module
        QuickLink::create(['libelle' => 'Signaler un OEV', 'url' => '/signaler', 'ordre' => 0]);
        QuickLink::create(['libelle' => 'Suivi du signalement', 'url' => '/suivi', 'ordre' => 1]);
        Permission::create(['name' => 'voir signalements', 'guard_name' => 'web']);
        Permission::create(['name' => 'traiter signalements', 'guard_name' => 'web']);

        $this->seed([QuickLinkSeeder::class, RolePermissionSeeder::class]);

        $this->assertSame(0, QuickLink::whereIn('url', ['/signaler', '/suivi'])->count());
        $this->assertTrue(QuickLink::where('url', '/plainte')->exists());
        $this->assertSame(0, Permission::where('name', 'like', '%signalements')->count());
    }
}
