<?php

namespace Tests\Feature;

use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Admin\Modeles\Vente;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * 15/12/2026 : la crontab du serveur ne lance pas le planificateur de
 * Selflow. L'intégration et la veille du robot tournent en processus à part ;
 * le bandeau de configuration se tait chez une entreprise qui travaille déjà.
 */
class SansPlanificateurTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_bandeau_de_configuration_se_tait_chez_une_entreprise_qui_travaille(): void
    {
        $e = Entreprise::create(['nom' => 'B-HOME SARL', 'modules_actifs' => ['principal', 'ventes', 'tiers', 'produits']]);
        $site = PointDeVente::create(['entreprise_id' => $e->id, 'nom' => 'Siège', 'ville' => 'Abidjan', 'commune' => 'Cocody']);
        $admin = Utilisateur::create(['nom' => 'P', 'prenom' => 'C', 'email' => 'cfg@exemple.ci', 'password' => bcrypt('x'), 'role' => 'admin',
            'statut' => 'actif', 'entreprise_id' => $e->id, 'point_de_vente_id' => $site->id]);

        $this->actingAs($admin)->withSession(['point_de_vente_actif_id' => $site->id])->get(route('admin.tableau_de_bord'))
            ->assertOk()->assertSee('Configurez votre métier');

        Vente::create(['point_de_vente_id' => $site->id, 'numero_facture' => 'VTE-1', 'date_vente' => now()->toDateString(), 'mode_paiement' => 'Banque',
            'montant_ht' => 1000, 'montant_tva' => 0, 'montant_ttc' => 1000, 'etape' => 'Facture', 'statut' => 'Payé']);
        Cache::forget('entreprise:en-activite:' . $e->id);

        $this->actingAs($admin)->withSession(['point_de_vente_actif_id' => $site->id])->get(route('admin.tableau_de_bord'))
            ->assertOk()->assertDontSee('Configurez votre métier');
    }

    public function test_la_commande_d_integration_libere_son_verrou_et_se_termine(): void
    {
        Cache::put('arriere-plan:integration-portail', 'x', now()->addMinutes(20));
        Cache::forever('integration_portail_demandes', [999999]);

        $this->artisan('portail-fne:integrer-demandes', ['--secondes' => 5])->assertSuccessful();

        $this->assertFalse(Cache::has('arriere-plan:integration-portail'));
        $this->assertSame([], array_values((array) Cache::get('integration_portail_demandes', [])), 'Une demande sans entreprise sort de la liste.');
    }
}
