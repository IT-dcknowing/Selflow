<?php

namespace Tests\Feature;

use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 15/12/2026 : avec un mot de passe provisoire, on doit pouvoir renoncer au
 * changement et revenir à la page de connexion, au lieu d'être renvoyé sans
 * fin sur la saisie du nouveau mot de passe.
 */
class MotDePasseProvisoireTest extends TestCase
{
    use RefreshDatabase;

    private function compte(bool $provisoire): Utilisateur
    {
        $e = Entreprise::create(['nom' => 'Client Test', 'modules_actifs' => ['principal', 'ventes']]);

        return Utilisateur::create(['nom' => 'C', 'prenom' => 'L', 'email' => 'client' . uniqid() . '@exemple.ci', 'password' => bcrypt('provisoire-1'),
            'role' => 'admin', 'statut' => 'actif', 'entreprise_id' => $e->id, 'doit_changer_password' => $provisoire]);
    }

    public function test_la_page_propose_de_revenir_a_la_connexion_et_cela_deconnecte(): void
    {
        $u = $this->compte(true);

        $this->actingAs($u)->get(route('password.changer.afficher'))->assertOk()
            ->assertSee('Revenir à la page de connexion')->assertDontSee('<a href="#">Se déconnecter</a>', false);

        $this->actingAs($u)->post(route('deconnexion'))->assertRedirect(route('connexion'));
        $this->assertGuest();
    }

    public function test_aller_sur_la_connexion_pendant_le_changement_impose_deconnecte(): void
    {
        $u = $this->compte(true);

        $this->actingAs($u)->get(route('connexion'))->assertRedirect(route('connexion'));
        $this->assertGuest();
        $this->get(route('connexion'))->assertOk();
    }

    public function test_un_compte_ordinaire_connecte_n_est_pas_deconnecte(): void
    {
        $u = $this->compte(false);

        $this->actingAs($u)->get(route('connexion'))->assertRedirect('/');
        $this->assertAuthenticatedAs($u);
    }
}
