<?php

namespace Tests\Feature;

use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Qui touche à quel compte dans l'écran du personnel (17/12/2026).
 *
 * Un délégué qui a la gestion du personnel pouvait se donner le rôle admin,
 * créer un administrateur, ou changer l'adresse et le mot de passe de
 * l'administrateur principal. Seul un administrateur crée ou modifie un
 * administrateur ; personne ne change son propre rôle ; seul l'administrateur
 * principal touche à son compte.
 */
class GestionDuPersonnelTest extends TestCase
{
    use RefreshDatabase;

    private Entreprise $entreprise;
    private PointDeVente $site;
    private Utilisateur $principal;
    private Utilisateur $secondAdmin;
    private Utilisateur $delegue;
    private Utilisateur $caissier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->entreprise = Entreprise::create([
            'nom' => 'Quincaillerie du plateau', 'ncc' => '2601234A',
            'modules_actifs' => ['principal', 'ventes', 'points_de_vente', 'personnel'],
        ]);
        $this->site = PointDeVente::create([
            'entreprise_id' => $this->entreprise->id, 'nom' => 'Siège', 'ville' => 'Abidjan', 'commune' => 'Cocody',
        ]);

        $this->principal   = $this->compte('principal@exemple.ci', 'admin');
        $this->secondAdmin = $this->compte('second@exemple.ci', 'admin');
        $this->delegue     = $this->compte('delegue@exemple.ci', 'admin_secondaire', ['gestion_personnel']);
        $this->caissier    = $this->compte('caissier@exemple.ci', 'caissier');
    }

    private function compte(string $email, string $role, array $habilitations = []): Utilisateur
    {
        return Utilisateur::create([
            'nom' => 'X', 'prenom' => 'Y', 'email' => $email,
            'password' => Hash::make('secret-de-test'), 'role' => $role,
            'entreprise_id' => $this->entreprise->id, 'point_de_vente_id' => $this->site->id,
            'habilitations' => $habilitations, 'statut' => 'actif',
        ]);
    }

    private function fiche(Utilisateur $u, array $modifs = []): array
    {
        return array_merge([
            'nom' => $u->nom, 'prenom' => $u->prenom, 'email' => $u->email,
            'role' => $u->role, 'point_de_vente_id' => $u->point_de_vente_id,
            'habilitations' => $u->habilitations ?? [],
        ], $modifs);
    }

    private function jeton(Utilisateur $u): array
    {
        $u->forceFill(['jeton_api' => hash('sha256', 'jeton-' . $u->id)])->save();

        return ['Authorization' => 'Bearer jeton-' . $u->id, 'Accept' => 'application/json'];
    }

    public function test_le_premier_administrateur_est_le_principal(): void
    {
        $this->assertTrue($this->principal->estAdministrateurPrincipal());
        $this->assertFalse($this->secondAdmin->estAdministrateurPrincipal());
        $this->assertFalse($this->delegue->estAdministrateurPrincipal());
    }

    // ═════════════════ Écran web ═════════════════

    public function test_un_delegue_ne_se_donne_pas_le_role_admin(): void
    {
        $this->actingAs($this->delegue)
            ->put(route('admin.personnel.modifier', $this->delegue), $this->fiche($this->delegue, ['role' => 'admin']))
            ->assertSessionHas('erreur');

        $this->assertSame('admin_secondaire', $this->delegue->fresh()->role);
    }

    public function test_un_delegue_ne_cree_pas_d_administrateur(): void
    {
        $this->actingAs($this->delegue)->post(route('admin.personnel.creer'), [
            'nom' => 'Complice', 'prenom' => 'Z', 'email' => 'complice@exemple.ci',
            'password' => 'secret-1234', 'role' => 'admin',
        ])->assertSessionHas('erreur');

        $this->assertNull(Utilisateur::where('email', 'complice@exemple.ci')->first());
    }

    public function test_un_delegue_ne_promeut_pas_un_caissier_administrateur(): void
    {
        $this->actingAs($this->delegue)
            ->put(route('admin.personnel.modifier', $this->caissier), $this->fiche($this->caissier, ['role' => 'admin']))
            ->assertSessionHas('erreur');

        $this->assertSame('caissier', $this->caissier->fresh()->role);
    }

    public function test_un_delegue_ne_prend_pas_le_compte_de_l_administrateur_principal(): void
    {
        $ancien = $this->principal->password;

        $this->actingAs($this->delegue)->put(route('admin.personnel.modifier', $this->principal),
            $this->fiche($this->principal, ['email' => 'pirate@exemple.ci', 'password' => 'nouveau-1234']))
            ->assertSessionHas('erreur');

        $frais = $this->principal->fresh();
        $this->assertSame('principal@exemple.ci', $frais->email);
        $this->assertSame($ancien, $frais->password);
    }

    public function test_un_second_administrateur_ne_modifie_pas_le_principal(): void
    {
        $this->actingAs($this->secondAdmin)->put(route('admin.personnel.modifier', $this->principal),
            $this->fiche($this->principal, ['email' => 'autre@exemple.ci']))
            ->assertSessionHas('erreur');

        $this->assertSame('principal@exemple.ci', $this->principal->fresh()->email);
    }

    public function test_un_delegue_ne_bloque_ni_ne_supprime_un_administrateur(): void
    {
        $this->actingAs($this->delegue)->post(route('admin.personnel.statut', $this->secondAdmin))
            ->assertSessionHasErrors('general');
        $this->actingAs($this->delegue)->delete(route('admin.personnel.supprimer', $this->secondAdmin))
            ->assertSessionHasErrors('general');

        $this->assertSame('actif', $this->secondAdmin->fresh()->statut);
        $this->assertNotNull($this->secondAdmin->fresh());
    }

    public function test_un_second_administrateur_ne_supprime_pas_le_principal(): void
    {
        $this->actingAs($this->secondAdmin)->delete(route('admin.personnel.supprimer', $this->principal))
            ->assertSessionHasErrors('general');

        $this->assertNotNull($this->principal->fresh());
    }

    public function test_l_administrateur_principal_ne_change_pas_son_propre_role(): void
    {
        $this->actingAs($this->principal)
            ->put(route('admin.personnel.modifier', $this->principal), $this->fiche($this->principal, ['role' => 'caissier']))
            ->assertSessionHas('erreur');

        $this->assertSame('admin', $this->principal->fresh()->role);
    }

    public function test_l_usage_normal_reste_ouvert(): void
    {
        // Le délégué gère les caissiers.
        $this->actingAs($this->delegue)->post(route('admin.personnel.creer'), [
            'nom' => 'Koné', 'prenom' => 'Awa', 'email' => 'awa@exemple.ci',
            'password' => 'secret-1234', 'role' => 'caissier', 'point_de_vente_id' => $this->site->id,
        ])->assertSessionHas('succes');
        $this->actingAs($this->delegue)
            ->put(route('admin.personnel.modifier', $this->caissier), $this->fiche($this->caissier, ['fonction' => 'Vendeuse']))
            ->assertSessionHas('succes');
        $this->assertSame('Vendeuse', $this->caissier->fresh()->fonction);

        // Le principal modifie son propre compte, crée et modifie un administrateur.
        $this->actingAs($this->principal)
            ->put(route('admin.personnel.modifier', $this->principal), $this->fiche($this->principal, ['email' => 'patron@exemple.ci']))
            ->assertSessionHas('succes');
        $this->assertSame('patron@exemple.ci', $this->principal->fresh()->email);

        $this->actingAs($this->principal)
            ->put(route('admin.personnel.modifier', $this->secondAdmin), $this->fiche($this->secondAdmin, ['role' => 'admin_secondaire']))
            ->assertSessionHas('succes');
        $this->assertSame('admin_secondaire', $this->secondAdmin->fresh()->role);

        $this->actingAs($this->principal)->post(route('admin.personnel.creer'), [
            'nom' => 'Associé', 'prenom' => 'B', 'email' => 'associe@exemple.ci',
            'password' => 'secret-1234', 'role' => 'admin',
        ])->assertSessionHas('succes');
        $this->assertSame('admin', Utilisateur::where('email', 'associe@exemple.ci')->value('role'));
    }

    // ═════════════════ API mobile ═════════════════

    public function test_l_api_applique_les_memes_regles(): void
    {
        $entetes = $this->jeton($this->delegue);

        $this->putJson('/api/admin/personnel/' . $this->principal->getRouteKey(),
            $this->fiche($this->principal, ['email' => 'pirate@exemple.ci', 'password' => 'nouveau-1234']), $entetes)
            ->assertForbidden();
        $this->assertSame('principal@exemple.ci', $this->principal->fresh()->email);

        $this->putJson('/api/admin/personnel/' . $this->delegue->getRouteKey(),
            $this->fiche($this->delegue, ['role' => 'admin']), $entetes)
            ->assertForbidden();
        $this->assertSame('admin_secondaire', $this->delegue->fresh()->role);

        $this->postJson('/api/admin/personnel', [
            'nom' => 'Complice', 'prenom' => 'Z', 'email' => 'complice@exemple.ci',
            'password' => 'secret-1234', 'role' => 'admin',
        ], $entetes)->assertForbidden();
        $this->assertNull(Utilisateur::where('email', 'complice@exemple.ci')->first());

        $this->putJson('/api/admin/personnel/' . $this->caissier->getRouteKey(),
            $this->fiche($this->caissier, ['role' => 'admin']), $entetes)
            ->assertForbidden();
        $this->assertSame('caissier', $this->caissier->fresh()->role);

        $this->deleteJson('/api/admin/personnel/' . $this->secondAdmin->getRouteKey(), [], $entetes)->assertForbidden();
        $this->assertNotNull($this->secondAdmin->fresh());

        // L'usage normal : un caissier se modifie toujours.
        $this->putJson('/api/admin/personnel/' . $this->caissier->getRouteKey(),
            $this->fiche($this->caissier, ['fonction' => 'Vendeuse']), $entetes)
            ->assertOk();
        $this->assertSame('Vendeuse', $this->caissier->fresh()->fonction);
    }
}
