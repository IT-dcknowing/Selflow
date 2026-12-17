<?php

namespace Tests\Feature;

use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Authentification\Modeles\Utilisateur;
use App\Modules\Authentification\Regles\Habilitations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * L'API mobile applique les habilitations de l'écran, et son jeton expire
 * (17/12/2026).
 *
 * Le groupe `api/admin` ne vérifiait que le rôle, et `role:admin` laisse
 * passer les accès délégués : un responsable de point de vente pouvait, par
 * l'API, prendre le compte de l'administrateur ou changer le NCC.
 */
class ApiMobileHabilitationsTest extends TestCase
{
    use RefreshDatabase;

    private Entreprise $entreprise;
    private PointDeVente $site;
    private Utilisateur $admin;
    private Utilisateur $responsable;

    protected function setUp(): void
    {
        parent::setUp();

        $this->entreprise = Entreprise::create([
            'nom' => 'Quincaillerie du plateau', 'ncc' => '2601234A',
            'modules_actifs' => ['principal', 'ventes', 'achats', 'stock', 'points_de_vente', 'personnel'],
        ]);
        $this->site = PointDeVente::create([
            'entreprise_id' => $this->entreprise->id, 'nom' => 'Siège', 'ville' => 'Abidjan', 'commune' => 'Cocody',
        ]);

        $this->admin = Utilisateur::create([
            'nom' => 'Admin', 'prenom' => 'A', 'email' => 'admin@exemple.ci',
            'password' => Hash::make('secret-de-test'), 'role' => 'admin', 'statut' => 'actif',
            'entreprise_id' => $this->entreprise->id,
        ]);
        $this->responsable = Utilisateur::create([
            'nom' => 'Resp', 'prenom' => 'R', 'email' => 'resp@exemple.ci',
            'password' => Hash::make('secret-de-test'), 'role' => 'responsable_pdv', 'statut' => 'actif',
            'entreprise_id' => $this->entreprise->id, 'point_de_vente_id' => $this->site->id,
            'habilitations' => ['nouvelle_vente'],
        ]);
    }

    private function entetes(Utilisateur $u): array
    {
        $u->forceFill(['jeton_api' => hash('sha256', 'jeton-' . $u->id)])->save();

        return ['Authorization' => 'Bearer jeton-' . $u->id, 'Accept' => 'application/json'];
    }

    // ═════════════════ Habilitations ═════════════════

    public function test_un_responsable_ne_prend_pas_le_compte_de_l_administrateur(): void
    {
        $this->putJson('/api/admin/personnel/' . $this->admin->getRouteKey(), [
            'nom' => 'Admin', 'prenom' => 'A', 'email' => 'pirate@exemple.ci',
            'password' => 'nouveau-1234', 'role' => 'admin',
        ], $this->entetes($this->responsable))->assertForbidden();

        $this->assertSame('admin@exemple.ci', $this->admin->fresh()->email);
    }

    public function test_un_responsable_ne_change_pas_le_ncc(): void
    {
        $this->postJson('/api/admin/entreprise/parametres', [
            'nom' => 'Quincaillerie du plateau', 'ncc' => '9999999Z',
        ], $this->entetes($this->responsable))->assertForbidden();

        $this->assertSame('2601234A', $this->entreprise->fresh()->ncc);
    }

    public function test_un_responsable_ne_lit_que_ce_qu_on_lui_a_ouvert(): void
    {
        $entetes = $this->entetes($this->responsable);

        $this->getJson('/api/admin/personnel', $entetes)->assertForbidden();
        $this->getJson('/api/admin/ventes/devis', $entetes)->assertForbidden();
        $this->getJson('/api/admin/stock', $entetes)->assertForbidden();

        // Ce qu'on lui a coché s'ouvre.
        $this->responsable->update(['habilitations' => ['nouvelle_vente', 'gestion_personnel', 'factures_vente']]);
        $this->getJson('/api/admin/personnel', $entetes)->assertOk();
        $this->getJson('/api/admin/ventes/devis', $entetes)->assertOk();
    }

    public function test_l_administrateur_garde_tout(): void
    {
        $entetes = $this->entetes($this->admin);

        $this->getJson('/api/admin/personnel', $entetes)->assertOk();
        $this->getJson('/api/admin/stock', $entetes)->assertOk();
        $this->postJson('/api/admin/entreprise/parametres', [
            'nom' => 'Quincaillerie du plateau', 'ncc' => '2601235B',
        ], $entetes)->assertOk();

        $this->assertSame('2601235B', $this->entreprise->fresh()->ncc);
    }

    public function test_chaque_route_de_l_api_mobile_equivaut_a_un_ecran_classe(): void
    {
        $manquantes = [];
        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/admin/')) {
                continue;
            }
            $nom = $route->getName();
            $ecran = $nom ? (Habilitations::API[$nom] ?? null) : null;

            if ($ecran === null || ! Route::has($ecran) || ! Habilitations::estClassee($nom)) {
                $manquantes[] = $route->uri() . ' (' . ($nom ?? 'sans nom') . ')';
            }
            $this->assertContains('habilitation', $route->gatherMiddleware(), $route->uri());
        }

        $this->assertSame([], $manquantes, 'Une route de l\'API mobile n\'a pas d\'écran équivalent.');
    }

    // ═════════════════ Expiration du jeton ═════════════════

    public function test_le_jeton_de_connexion_expire(): void
    {
        $reponse = $this->postJson('/api/connexion', ['email' => 'admin@exemple.ci', 'password' => 'secret-de-test'])
            ->assertOk();
        $jeton = $reponse->json('token');
        $this->assertNotNull($reponse->json('token_expire_le'));

        $echeance = $this->admin->fresh()->jeton_api_expire_le;
        $this->assertTrue($echeance->between(now()->addDays(29), now()->addDays(31)));

        $this->getJson('/api/admin/stock', ['Authorization' => 'Bearer ' . $jeton])->assertOk();

        $this->travel(Utilisateur::DUREE_JETON_API_JOURS + 1)->days();

        $this->getJson('/api/admin/stock', ['Authorization' => 'Bearer ' . $jeton])->assertStatus(401);
        $this->assertNull($this->admin->fresh()->jeton_api);
    }

    public function test_un_jeton_delivre_avant_recoit_une_echeance_sans_deconnecter(): void
    {
        $entetes = $this->entetes($this->admin);
        $this->assertNull($this->admin->fresh()->jeton_api_expire_le);

        $this->getJson('/api/admin/stock', $entetes)->assertOk();
        $this->assertNotNull($this->admin->fresh()->jeton_api_expire_le);

        $this->travel(Utilisateur::DUREE_JETON_API_JOURS + 1)->days();
        $this->getJson('/api/admin/stock', $entetes)->assertStatus(401);
    }
}
