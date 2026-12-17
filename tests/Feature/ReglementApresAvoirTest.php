<?php

namespace Tests\Feature;

use App\Modules\Admin\Modeles\Client;
use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Admin\Modeles\Produit;
use App\Modules\Admin\Modeles\TresorerieJournal;
use App\Modules\Admin\Modeles\Vente;
use App\Modules\Admin\Modeles\VenteDetail;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * ANO-SF-07 — l'avoir réduit la créance (17/12/2026).
 *
 * L'écriture de l'avoir créditait déjà le client ; l'écran des créances et le
 * contrôle du règlement lui réclamaient pourtant la facture entière. Reste à
 * payer = dû − avoirs non annulés − règlements, au centime.
 */
class ReglementApresAvoirTest extends TestCase
{
    use RefreshDatabase;

    private PointDeVente $site;
    private Client $client;
    private Vente $facture;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();

        $entreprise = Entreprise::create([
            'nom' => 'Coopérative du Bandama', 'regime_imposition' => 'RNI', 'adresse' => 'Cocody',
            'rccm' => 'CI-ABJ-2026-B-00001', 'ncc' => '2601234A', 'gerant_fonction' => 'Gérant',
            'secteur_activite' => ['Commerce'],
            'modules_actifs' => ['principal', 'ventes', 'achats', 'stock', 'produits', 'tiers', 'comptabilite'],
        ]);
        $this->site = PointDeVente::create(['entreprise_id' => $entreprise->id, 'nom' => 'Magasin', 'ville' => 'Abidjan', 'commune' => 'Cocody']);
        $admin = Utilisateur::create([
            'nom' => 'Kouadio', 'prenom' => 'Lewis', 'email' => 'lewis-reglement@exemple.ci',
            'password' => bcrypt('secret-de-test'), 'role' => 'admin',
            'entreprise_id' => $entreprise->id, 'point_de_vente_id' => $this->site->id,
        ]);
        $produit = Produit::create([
            'entreprise_id' => $entreprise->id, 'reference' => 'SAC-1', 'nom' => 'Sac de riz',
            'type' => 'service', 'prix_achat' => 800, 'prix_vente' => 1000, 'taux_tva' => 18,
        ]);
        $this->client = Client::create(['entreprise_id' => $entreprise->id, 'nom' => 'Chocolaterie Baoulé']);

        // 10 × 1 000 F HT, 18 % : 11 800 F TTC, à crédit (pas de timbre).
        $this->facture = Vente::create([
            'point_de_vente_id' => $this->site->id, 'client_id' => $this->client->id,
            'numero_facture' => 'VTE-2026-0001', 'date_vente' => now()->toDateString(),
            'mode_paiement' => 'Crédit', 'statut' => 'Crédit', 'etape' => 'Facture',
            'montant_ht' => 10000, 'montant_tva' => 1800, 'montant_ttc' => 11800,
        ]);
        VenteDetail::create([
            'vente_id' => $this->facture->id, 'produit_id' => $produit->id, 'quantite' => 10,
            'prix_unitaire' => 1000, 'montant_tva' => 1800, 'montant_ttc' => 11800,
        ]);

        $this->actingAs($admin)->withSession(['point_de_vente_actif_id' => $this->site->id]);

        // Avoir de deux sacs : 2 360 F TTC.
        $ligne = $this->facture->details()->first();
        $this->post(route('admin.ventes.avoir.creer_nouveau'), [
            'parent_id' => $this->facture->uuid,
            'raison'    => 'Retour de deux sacs',
            'items'     => [$ligne->id => ['quantite' => 2, 'prix_unitaire' => 1000, 'stock_action' => 'none']],
        ])->assertSessionHasNoErrors();
    }

    private function regler(string $montant)
    {
        return $this->post(route('admin.comptabilite.enregistrer_reglement'), [
            'type' => 'client', 'tier_id' => $this->client->id, 'numero_facture' => 'VTE-2026-0001',
            'montant' => $montant, 'mode_paiement' => 'Caisse', 'date_operation' => now()->toDateString(),
        ]);
    }

    public function test_le_reste_a_payer_deduit_l_avoir(): void
    {
        $this->assertEqualsWithDelta(2360.0, $this->facture->fresh()->avoirsImputes(), 0.001);
        $this->assertEqualsWithDelta(9440.0, $this->facture->fresh()->resteAPayer(), 0.001);

        $this->get(route('admin.comptabilite.creances'))->assertOk()->assertSee('Reste: 9 440 F', false);
        $this->get(route('admin.ventes.factures'))->assertOk()->assertSee('reste 9 440 F', false);
    }

    public function test_un_reglement_au_dela_du_reste_net_est_refuse(): void
    {
        // 9 440,01 F : un centime de trop, la facture entière n'est plus due.
        $this->regler('9440.01')->assertStatus(422);
        $this->regler('11800')->assertStatus(422);

        $this->assertEqualsWithDelta(0.0, (float) TresorerieJournal::where('reference_document', 'VTE-2026-0001')->sum('montant_entree'), 0.001);
        $this->assertSame('Crédit', $this->facture->fresh()->statut);
    }

    public function test_le_reste_net_se_solde_exactement(): void
    {
        $this->regler('4000.50')->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('Avance', $this->facture->fresh()->statut);
        $this->assertEqualsWithDelta(5439.50, $this->facture->fresh()->resteAPayer(), 0.001);

        $this->regler('5439.50')->assertSessionHasNoErrors()->assertRedirect();

        $facture = $this->facture->fresh();
        $this->assertSame('Payé', $facture->statut);
        $this->assertEqualsWithDelta(0.0, $facture->resteAPayer(), 0.001);
        // Encaissé au centime, sans arrondi : 4 000,50 + 5 439,50.
        $this->assertEqualsWithDelta(9440.0, (float) TresorerieJournal::where('reference_document', 'VTE-2026-0001')->sum('montant_entree'), 0.001);

        $this->get(route('admin.comptabilite.creances'))->assertOk()->assertDontSee('VTE-2026-0001 (Reste', false);
    }

    public function test_un_montant_a_plus_de_deux_decimales_est_refuse(): void
    {
        $this->regler('100.555')->assertSessionHasErrors('montant');
    }
}
