<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Auth\Notifications\ResetPassword;
use Tests\TestCase;

class ProfileAndPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_uses_and_updates_the_authenticated_user(): void
    {
        $user = User::factory()->create(['name' => 'Ancien nom', 'email' => 'ancien@oev.gov.bf']);

        $response = $this->actingAs($user)->put(route('profile.update'), [
            'name' => 'Nouveau nom',
            'email' => 'nouveau@oev.gov.bf',
        ]);

        $response->assertSessionHas('success');
        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => 'Nouveau nom', 'email' => 'nouveau@oev.gov.bf']);
        $this->actingAs($user)->get(route('profile'))->assertSee('Nouveau nom')->assertSee('nouveau@oev.gov.bf');
    }

    public function test_user_can_request_a_password_reset_link(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'admin@oev.gov.bf']);

        $response = $this->post(route('password.email'), ['email' => $user->email]);

        $response->assertSessionHas('success');
        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_registration_route_is_removed(): void
    {
        // Page inexistante : retour à l'accueil avec une alerte, pas de page d'erreur
        $this->get('/register')->assertRedirect(route('public.home'))->assertSessionHas('warning');
    }

    public function test_changer_son_mot_de_passe_deconnecte_et_ramene_a_la_connexion(): void
    {
        // Sessions en base, comme en production (SESSION_DRIVER=database), avant la première utilisation de la session
        config(['session.driver' => 'database']);
        $user = User::factory()->create(['password' => Hash::make('ancien1234')]);
        // Autre session ouverte du même utilisateur (autre navigateur) : fermée aussi
        DB::table('sessions')->insert(['id' => 'autre-navigateur', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        $ancienJeton = $user->remember_token;

        $response = $this->actingAs($user)->put(route('profile.password.update'), [
            'current_password' => 'ancien1234',
            'password' => 'nouveau1234',
            'password_confirmation' => 'nouveau1234',
        ]);

        $response->assertRedirect(route('login'))
            ->assertSessionHas('success', 'Mot de passe modifié. Reconnectez-vous avec votre nouveau mot de passe.');
        $this->assertGuest();
        $this->assertTrue(Hash::check('nouveau1234', $user->fresh()->password));
        $this->assertNotSame($ancienJeton, $user->fresh()->remember_token);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());

        // Reconnexion avec le nouveau mot de passe
        $this->post(route('login'), ['email' => $user->email, 'password' => 'nouveau1234'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_un_mauvais_mot_de_passe_actuel_ne_deconnecte_pas(): void
    {
        $user = User::factory()->create(['password' => Hash::make('ancien1234')]);

        $this->actingAs($user)->from(route('profile'))->put(route('profile.password.update'), [
            'current_password' => 'faux',
            'password' => 'nouveau1234',
            'password_confirmation' => 'nouveau1234',
        ])->assertRedirect(route('profile'))->assertSessionHasErrors('current_password');

        $this->assertAuthenticatedAs($user);
        $this->assertTrue(Hash::check('ancien1234', $user->fresh()->password));
    }

    public function test_les_parametres_du_compte_sont_dans_le_profil(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('profile'))->assertOk()
            ->assertSee('Changer le mot de passe')
            ->assertSee(route('profile.password.update'), false)
            ->assertDontSee('Paramètres du compte');

        // Ancienne adresse : ramène au profil
        $this->actingAs($user)->get(route('settings'))->assertRedirect(route('profile'));
    }

    public function test_login_page_only_exposes_password_recovery(): void
    {
        $response = $this->get(route('login'));

        $response->assertOk();
        $response->assertSee(route('password.request'));
        $response->assertDontSee('Créer un compte');
    }
}