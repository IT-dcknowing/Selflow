<?php

namespace Tests\Feature;

use App\Modules\Admin\Modeles\Client;
use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Admin\Modeles\Produit;
use App\Modules\Admin\Modeles\Vente;
use App\Modules\Admin\Modeles\VenteDetail;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Un avoir naît « Confirmé », plus « Payé » (17/12/2026, propriétaire).
 *
 * « Payé » faisait croire à un encaissement. Un ancien avoir resté « Payé »
 * en base se lit « Confirmé » à l'écran, et aucun montant ne bouge.
 */
class AvoirConfirmeTest extends TestCase
{
    use RefreshDatabase;

    private Entreprise $entreprise;
    private PointDeVente $site;
    private Vente $facture;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();

        $this->entreprise = Entreprise::create([
            'nom' => 'Coopérative du Bandama', 'regime_imposition' => 'RNI', 'adresse' => 'Cocody',
            'rccm' => 'CI-ABJ-2026-B-00001', 'ncc' => '2601234A', 'gerant_fonction' => 'Gérant',
            'secteur_activite' => ['Commerce'],
            'modules_actifs' => ['principal', 'ventes', 'achats', 'stock', 'produits', 'tiers'],
        ]);
        $this->site = PointDeVente::create(['entreprise_id' => $this->entreprise->id, 'nom' => 'Magasin', 'ville' => 'Abidjan', 'commune' => 'Cocody']);
        $admin = Utilisateur::create([
            'nom' => 'Kouadio', 'prenom' => 'Lewis', 'email' => 'lewis-confirme@exemple.ci',
            'password' => bcrypt('secret-de-test'), 'role' => 'admin',
            'entreprise_id' => $this->entreprise->id, 'point_de_vente_id' => $this->site->id,
        ]);
        $produit = Produit::create([
            'entreprise_id' => $this->entreprise->id, 'reference' => 'SAC-1', 'nom' => 'Sac de riz',
            'type' => 'service', 'prix_achat' => 800, 'prix_vente' => 1000, 'taux_tva' => 18,
        ]);
        $client = Client::create(['entreprise_id' => $this->entreprise->id, 'nom' => 'Chocolaterie Baoulé']);

        $this->facture = Vente::create([
            'point_de_vente_id' => $this->site->id, 'client_id' => $client->id,
            'numero_facture' => 'VTE-2026-0001', 'date_vente' => now()->toDateString(),
            'mode_paiement' => 'Crédit', 'statut' => 'Crédit', 'etape' => 'Facture',
            'montant_ht' => 10000, 'montant_tva' => 1800, 'montant_ttc' => 11800,
        ]);
        VenteDetail::create([
            'vente_id' => $this->facture->id, 'produit_id' => $produit->id, 'quantite' => 10,
            'prix_unitaire' => 1000, 'montant_tva' => 1800, 'montant_ttc' => 11800,
        ]);

        $this->actingAs($admin)->withSession(['point_de_vente_actif_id' => $this->site->id]);
    }

    public function test_un_avoir_partiel_nait_confirme(): void
    {
        $ligne = $this->facture->details()->first();

        $this->post(route('admin.ventes.avoir.creer_nouveau'), [
            'parent_id' => $this->facture->uuid,
            'raison'    => 'Retour',
            'items'     => [$ligne->id => ['quantite' => 2, 'prix_unitaire' => 1000, 'stock_action' => 'none']],
        ])->assertSessionHasNoErrors();

        $avoir = Vente::where('parent_id', $this->facture->id)->where('type_facture', 'avoir')->sole();
        $this->assertSame('Confirmé', $avoir->statut);
        $this->assertEqualsWithDelta(2360.0, (float) $avoir->montant_ttc, 0.001);
    }

    public function test_un_avoir_total_nait_confirme(): void
    {
        $this->post(route('admin.ventes.avoir', $this->facture), ['raison' => 'Erreur de facturation'])
            ->assertSessionHasNoErrors();

        $avoir = Vente::where('parent_id', $this->facture->id)->where('type_facture', 'avoir')->sole();
        $this->assertSame('Confirmé', $avoir->statut);
        $this->assertEqualsWithDelta(11800.0, (float) $avoir->montant_ttc, 0.001);
    }

    public function test_un_ancien_avoir_paye_se_lit_confirme_sans_changer_en_base(): void
    {
        $ancien = Vente::create([
            'point_de_vente_id' => $this->site->id, 'client_id' => $this->facture->client_id,
            'numero_facture' => 'AV-2026-0001', 'date_vente' => now()->toDateString(),
            'mode_paiement' => 'Crédit', 'statut' => 'Payé', 'etape' => 'Facture',
            'type_facture' => 'avoir', 'parent_id' => $this->facture->id,
            'montant_ht' => 1000, 'montant_tva' => 180, 'montant_ttc' => 1180,
        ]);

        $this->assertSame('Confirmé', $ancien->libelleStatut());
        // Une facture ordinaire payée reste « Payé ».
        $this->assertSame('Crédit', $this->facture->libelleStatut());

        $this->get(route('admin.ventes.factures', ['type' => 'avoir']))
            ->assertOk()
            ->assertSee('AV-2026-0001')
            ->assertSee('Confirmé');

        // Le filtre « Confirmé » retrouve l'ancien avoir.
        $this->get(route('admin.ventes.factures', ['type' => 'avoir', 'statut_filtre' => 'Confirmé']))
            ->assertOk()
            ->assertSee('AV-2026-0001');

        // L'impression montre « Confirmé » sans réenregistrer la pièce.
        $this->get(route('admin.ventes.imprimer', $ancien))->assertOk()->assertSee('"Confirm\u00e9"', false);
        $this->assertSame('Payé', $ancien->fresh()->statut);
        $this->assertEqualsWithDelta(1180.0, (float) $ancien->fresh()->montant_ttc, 0.001);
    }
}
