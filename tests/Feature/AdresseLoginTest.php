<?php

namespace Tests\Feature;

use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ANO-PREP-07 (cahier de tests du 17/12/2026) : /login rendait 404, seule
 * /connexion existait.
 */
class AdresseLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_mene_a_la_page_de_connexion(): void
    {
        $this->get('/login')->assertRedirect(route('connexion'));
        $this->assertSame(url('/login'), route('login'));
        $this->followingRedirects()->get('/login')->assertOk();
    }

    public function test_la_page_protegee_renvoie_toujours_vers_connexion(): void
    {
        $this->get(route('admin.tableau_de_bord'))->assertRedirect(route('connexion'));
    }

    public function test_un_compte_connecte_ne_reste_pas_sur_la_connexion(): void
    {
        $entreprise = Entreprise::create(['nom' => 'LOGIN SA']);
        $admin = Utilisateur::create(['nom' => 'A', 'prenom' => 'B', 'email' => 'login@x.ci', 'password' => bcrypt('x'),
            'role' => 'admin', 'statut' => 'actif', 'entreprise_id' => $entreprise->id]);

        $this->actingAs($admin)->get('/login')->assertRedirect(route('connexion'));
        $this->actingAs($admin)->get(route('connexion'))->assertRedirect();
        $this->assertNotSame(route('connexion'), $this->actingAs($admin)->get(route('connexion'))->headers->get('Location'));
    }
}
