<?php

namespace Tests\Feature;

use App\Http\Controllers\AuthController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecuriteConnexionTest extends TestCase
{
    use RefreshDatabase;

    private function essayer(string $email, string $motDePasse)
    {
        return $this->from('/login')->post('/login', ['email' => $email, 'password' => $motDePasse]);
    }

    public function test_le_compte_est_bloque_apres_cinq_echecs_meme_avec_le_bon_mot_de_passe(): void
    {
        $user = User::factory()->create(['email' => 'agent@oev.gov.bf', 'password' => bcrypt('bon-mot-de-passe')]);

        for ($i = 0; $i < AuthController::ESSAIS_PAR_COMPTE; $i++) {
            $this->essayer($user->email, 'mauvais')->assertSessionHasErrors('email');
        }

        $this->essayer($user->email, 'bon-mot-de-passe')
            ->assertRedirect('/login')
            ->assertSessionHasErrors('email');
        $this->assertStringStartsWith('Trop de tentatives de connexion.', session('errors')->first('email'));
        $this->assertGuest();
    }

    public function test_les_echecs_d_un_compte_ne_bloquent_pas_un_autre_agent(): void
    {
        $autre = User::factory()->create(['email' => 'autre@oev.gov.bf', 'password' => bcrypt('son-mot-de-passe')]);

        for ($i = 0; $i < AuthController::ESSAIS_PAR_COMPTE; $i++) {
            $this->essayer('cible@oev.gov.bf', 'mauvais');
        }

        $this->essayer($autre->email, 'son-mot-de-passe')->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($autre);
    }

    public function test_une_ip_est_plafonnee_tous_comptes_confondus(): void
    {
        $user = User::factory()->create(['email' => 'agent@oev.gov.bf', 'password' => bcrypt('bon-mot-de-passe')]);

        for ($i = 0; $i < AuthController::ESSAIS_PAR_IP; $i++) {
            $this->essayer("inconnu{$i}@oev.gov.bf", 'mauvais');
        }

        $this->essayer($user->email, 'bon-mot-de-passe')->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_une_connexion_reussie_remet_le_compteur_a_zero(): void
    {
        $user = User::factory()->create(['email' => 'agent@oev.gov.bf', 'password' => bcrypt('bon-mot-de-passe')]);

        for ($i = 0; $i < AuthController::ESSAIS_PAR_COMPTE - 1; $i++) {
            $this->essayer($user->email, 'mauvais');
        }
        $this->essayer($user->email, 'bon-mot-de-passe')->assertRedirect(route('dashboard'));
        $this->post('/logout');

        $this->essayer($user->email, 'mauvais');
        $this->essayer($user->email, 'bon-mot-de-passe')->assertRedirect(route('dashboard'));
    }

    public function test_un_compte_desactive_pendant_sa_session_est_deconnecte_a_la_requete_suivante(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('dashboard'))->assertOk();

        $user->update(['active' => false]);

        $this->get(route('dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('error', 'Votre compte a été désactivé. Contactez l’administrateur de la plateforme.');
        $this->assertGuest();
    }
}
