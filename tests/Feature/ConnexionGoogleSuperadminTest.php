<?php

namespace Tests\Feature;

use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as UtilisateurGoogle;
use Mockery;
use Tests\TestCase;

/**
 * La connexion Google est refusée aux superadministrateurs (17/12/2026).
 *
 * Le compte qui voit toutes les entreprises s'ouvrait par Google, avec
 * « se souvenir de moi » forcé : il héritait de la sécurité d'un compte Gmail.
 * Aucun appel ne part vers Google : le pilote est simulé.
 */
class ConnexionGoogleSuperadminTest extends TestCase
{
    use RefreshDatabase;

    private function retourDeGoogle(string $email): void
    {
        $compte = (new UtilisateurGoogle())->map(['id' => '123', 'name' => 'Compte Google', 'email' => $email]);

        $pilote = Mockery::mock(\Laravel\Socialite\Two\GoogleProvider::class);
        $pilote->shouldReceive('user')->andReturn($compte);
        Socialite::shouldReceive('driver')->with('google')->andReturn($pilote);
    }

    public function test_un_superadministrateur_ne_se_connecte_pas_par_google(): void
    {
        Utilisateur::create([
            'nom' => 'Plateforme', 'prenom' => 'S', 'email' => 'super@selflow.ci',
            'password' => Hash::make('secret-de-test'), 'role' => 'superadmin', 'statut' => 'actif',
            'habilitations' => ['tableau_de_bord_superadmin'],
        ]);
        $this->retourDeGoogle('super@selflow.ci');

        $this->get(route('auth.google.callback'))
            ->assertRedirect(route('connexion'))
            ->assertSessionHasErrors('connexion_erreur');

        $this->assertGuest();
    }

    public function test_un_administrateur_d_entreprise_se_connecte_toujours(): void
    {
        $entreprise = Entreprise::create(['nom' => 'Axenova']);
        Utilisateur::create([
            'entreprise_id' => $entreprise->id, 'nom' => 'Assem', 'prenom' => 'Eve',
            'email' => 'eve@axenova.ci', 'password' => Hash::make('secret-de-test'),
            'role' => 'admin', 'statut' => 'actif',
        ]);
        $this->retourDeGoogle('eve@axenova.ci');

        $this->get(route('auth.google.callback'));

        $this->assertAuthenticated();
        $this->assertSame('eve@axenova.ci', auth()->user()->email);
    }
}
