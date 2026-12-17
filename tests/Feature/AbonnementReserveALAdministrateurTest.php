<?php

namespace Tests\Feature;

use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Regles\Abonnements;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * L'offre d'abonnement et les modules : l'administrateur seul (17/12/2026).
 *
 * `role:admin` laisse passer les délégués, et ces pages n'étaient gardées par
 * aucune habilitation : un administrateur secondaire ou un responsable de
 * point de vente pouvait changer l'offre de l'entreprise ou ses modules.
 */
class AbonnementReserveALAdministrateurTest extends TestCase
{
    use RefreshDatabase;

    private Entreprise $entreprise;
    private Utilisateur $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->entreprise = Entreprise::create([
            'nom' => 'Quincaillerie du plateau', 'modules_actifs' => ['principal', 'ventes', 'points_de_vente'],
        ]);
        $this->admin = $this->compte('admin@exemple.ci', 'admin');
    }

    private function compte(string $email, string $role, array $habilitations = []): Utilisateur
    {
        return Utilisateur::create([
            'nom' => 'X', 'prenom' => 'Y', 'email' => $email, 'password' => Hash::make('secret-de-test'),
            'role' => $role, 'statut' => 'actif', 'entreprise_id' => $this->entreprise->id,
            'habilitations' => $habilitations,
        ]);
    }

    public static function delegues(): array
    {
        return [
            'administrateur secondaire' => ['admin_secondaire'],
            'responsable de point de vente' => ['responsable_pdv'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('delegues')]
    public function test_un_delegue_ne_change_ni_l_offre_ni_les_modules(string $role): void
    {
        $delegue = $this->compte('delegue@exemple.ci', $role, ['parametres_entreprise', 'gestion_personnel']);
        $plan = $this->entreprise->fresh()->plan_abonnement;

        $this->actingAs($delegue)->get(route('admin.abonnement.choisir'))->assertForbidden();
        $this->actingAs($delegue)->post(route('admin.abonnement.enregistrer'), ['offre' => Abonnements::PASS_CADEAU])
            ->assertForbidden();
        $this->actingAs($delegue)->post(route('admin.abonnement.renouveler'), [])->assertForbidden();
        $this->actingAs($delegue)->get(route('admin.souscription.index'))->assertForbidden();
        $this->actingAs($delegue)->post(route('admin.souscription.enregistrer', ['etape' => 1]), [])->assertForbidden();

        $this->assertSame($plan, $this->entreprise->fresh()->plan_abonnement);
        $this->assertNull($this->entreprise->fresh()->pass_cadeau_utilise_le);
    }

    public function test_l_administrateur_garde_ses_pages(): void
    {
        $this->actingAs($this->admin)->get(route('admin.abonnement.choisir'))->assertOk();
        $this->actingAs($this->admin)->get(route('admin.souscription.index'))->assertOk();
        $this->actingAs($this->admin)->post(route('admin.abonnement.enregistrer'), ['offre' => Abonnements::PASS_CADEAU])
            ->assertSessionHas('succes');
        $this->assertSame(Abonnements::PASS_CADEAU, $this->entreprise->fresh()->plan_abonnement);
    }

    public function test_l_etat_de_l_abonnement_reste_lisible_par_tous(): void
    {
        $delegue = $this->compte('delegue@exemple.ci', 'admin_secondaire');

        $this->actingAs($delegue)->getJson(route('admin.abonnement.etat'))->assertOk();
    }
}
