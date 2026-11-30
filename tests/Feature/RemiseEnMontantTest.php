<?php

namespace Tests\Feature;

use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** 30/11/2026 : la remise se saisit en pourcentage ou en montant fixe. */
class RemiseEnMontantTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_reglage_bascule_la_saisie_des_ventes_et_des_achats(): void
    {
        $e = Entreprise::create(['nom' => 'Remises SARL', 'ncc' => '1864699A', 'secteur_activite' => ['Commerce'],
            'modules_actifs' => ['principal', 'ventes', 'achats', 'stock', 'produits', 'tiers']]);
        $site = PointDeVente::create(['entreprise_id' => $e->id, 'nom' => 'S', 'ville' => 'Abidjan', 'commune' => 'P']);
        $admin = Utilisateur::create(['nom' => 'A', 'prenom' => 'B', 'email' => 'remise@exemple.ci', 'password' => bcrypt('x-secret'),
            'role' => 'admin', 'statut' => 'actif', 'entreprise_id' => $e->id, 'point_de_vente_id' => $site->id]);
        $this->actingAs($admin)->withSession(['point_de_vente_actif_id' => $site->id]);

        $this->get(route('admin.ventes.nouvelle'))->assertOk()->assertSee('Remise (%)')->assertDontSee('Remise (F CFA)');

        $this->put(route('admin.entreprise.parametres.enregistrer'), [
            'nom' => $e->nom, 'ncc' => $e->ncc, 'mode_remise' => 'montant',
            'comptabilite_stock_active' => '0', 'comptabilite_stock_quotidienne' => '0', 'comptabilite_stock_periode_mois' => 3,
            'comptaflow_mode_deversement' => 'manuel',
        ])->assertSessionHasNoErrors();
        $this->assertSame('montant', $e->fresh()->mode_remise);

        $admin->refresh();
        $this->actingAs($admin);
        $this->get(route('admin.ventes.nouvelle'))->assertOk()->assertSee('Remise (F CFA)');
        $this->get(route('admin.achats.nouveau'))->assertOk()->assertSee('Remise (F CFA)')->assertSee('REMISE_EN_MONTANT = true', false);
    }
}
