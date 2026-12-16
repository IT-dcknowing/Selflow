<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\LoginController;
use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * CGA Connect, tel que fourni : l'API délivre un lien signé, le lien ouvre la
 * session sans mot de passe et mène à l'espace de l'utilisateur.
 */
class CgaConnectTest extends TestCase
{
    use RefreshDatabase;

    private Utilisateur $membre;

    protected function setUp(): void
    {
        parent::setUp();
        $entreprise = Entreprise::create(['nom' => 'Cabinet CGA', 'modules_actifs' => ['principal']]);
        $this->membre = Utilisateur::create([
            'nom' => 'N', 'prenom' => 'P', 'email' => 'membre-cga@exemple.ci', 'password' => bcrypt('x'),
            'role' => 'admin', 'statut' => 'actif', 'entreprise_id' => $entreprise->id,
        ]);
    }

    public function test_le_lien_ouvre_la_session_et_mene_a_l_espace(): void
    {
        $url = $this->get("/api/cga_connect/link/{$this->membre->id}")->assertOk()->getContent();

        $this->get($url, ['Referer' => 'https://cga.example.ci/tableau'])->assertRedirect(route('accueil'));
        $this->assertAuthenticatedAs($this->membre);
        $this->assertSame('https://cga.example.ci/tableau', session(LoginController::SESSION_RETOUR_CGA));
    }

    public function test_un_lien_non_signe_est_refuse(): void
    {
        $this->get("/cga_connect/{$this->membre->id}")->assertStatus(403);
        $this->assertGuest();
    }

    public function test_compte_desactive_et_inconnu_renvoyes_a_la_connexion(): void
    {
        $this->membre->forceFill(['statut' => 'inactif'])->save();

        $this->get($this->get("/api/cga_connect/link/{$this->membre->id}")->getContent())
            ->assertRedirect(route('connexion'))->assertSessionHas('error');
        $this->get($this->get('/api/cga_connect/link/999999')->getContent())
            ->assertRedirect(route('connexion'))->assertSessionHas('error', 'Utilisateur introuvable.');
        $this->assertGuest();
    }

    public function test_le_bouton_retour_seulement_pour_ceux_venus_de_cga(): void
    {
        $this->actingAs($this->membre);
        $this->assertStringNotContainsString('Retour à CGA Connect', $this->get('/presentation')->getContent());

        $this->withSession([LoginController::SESSION_RETOUR_CGA => 'https://cga.example.ci']);
        $this->assertStringContainsString('Retour à CGA Connect', $this->get('/presentation')->getContent());
    }
}
