<?php

namespace Tests\Feature;

use App\Modules\Admin\Modeles\Client;
use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\MouvementStock;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Admin\Modeles\Produit;
use App\Modules\Admin\Modeles\Vente;
use App\Modules\Admin\Modeles\VenteDetail;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Une ligne ajoutée à un avoir ne peut pas viser l'article d'une autre
 * entreprise (17/12/2026).
 *
 * Le produit_id venait du formulaire et se cherchait par son seul numéro :
 * l'avoir faisait entrer la marchandise en stock chez l'autre entreprise, au
 * coût de sa propre sortie.
 */
class AvoirCloisonneTest extends TestCase
{
    use RefreshDatabase;

    private Vente $facture;
    private Produit $produitVoisin;
    private Produit $produitMaison;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();

        $entreprise = Entreprise::create([
            'nom' => 'Coopérative du Bandama', 'regime_imposition' => 'RNI', 'adresse' => 'Cocody',
            'rccm' => 'CI-ABJ-2026-B-00001', 'ncc' => '2601234A', 'gerant_fonction' => 'Gérant',
            'secteur_activite' => ['Commerce'],
            'modules_actifs' => ['principal', 'ventes', 'achats', 'stock', 'produits', 'tiers'],
        ]);
        $site = PointDeVente::create(['entreprise_id' => $entreprise->id, 'nom' => 'Magasin', 'ville' => 'Abidjan', 'commune' => 'Cocody']);
        $admin = Utilisateur::create([
            'nom' => 'Kouadio', 'prenom' => 'Lewis', 'email' => 'lewis-cloison@exemple.ci',
            'password' => bcrypt('secret-de-test'), 'role' => 'admin',
            'entreprise_id' => $entreprise->id, 'point_de_vente_id' => $site->id,
        ]);
        $this->produitMaison = Produit::create([
            'entreprise_id' => $entreprise->id, 'reference' => 'SAC-1', 'nom' => 'Sac de riz',
            'type' => 'marchandise', 'prix_achat' => 800, 'prix_vente' => 1000, 'taux_tva' => 18,
        ]);
        $client = Client::create(['entreprise_id' => $entreprise->id, 'nom' => 'Chocolaterie Baoulé']);

        // L'autre entreprise et son article stockable.
        $voisine = Entreprise::create([
            'nom' => 'Négoce du Zanzan', 'regime_imposition' => 'RNI', 'adresse' => 'Bondoukou',
            'rccm' => 'CI-BDK-2026-B-00002', 'ncc' => '2609999Z', 'gerant_fonction' => 'Gérant',
            'secteur_activite' => ['Commerce'],
            'modules_actifs' => ['principal', 'ventes', 'stock', 'produits'],
        ]);
        $this->produitVoisin = Produit::create([
            'entreprise_id' => $voisine->id, 'reference' => 'CAJOU-1', 'nom' => 'Noix de cajou',
            'type' => 'marchandise', 'prix_achat' => 600, 'prix_vente' => 900, 'taux_tva' => 18,
        ]);

        $this->facture = Vente::create([
            'point_de_vente_id' => $site->id, 'client_id' => $client->id,
            'numero_facture' => 'VTE-2026-0001', 'date_vente' => now()->toDateString(),
            'mode_paiement' => 'Crédit', 'statut' => 'Crédit', 'etape' => 'Facture',
            'montant_ht' => 10000, 'montant_tva' => 1800, 'montant_ttc' => 11800,
        ]);
        VenteDetail::create([
            'vente_id' => $this->facture->id, 'produit_id' => $this->produitMaison->id, 'quantite' => 10,
            'prix_unitaire' => 1000, 'montant_tva' => 1800, 'montant_ttc' => 11800,
        ]);

        $this->actingAs($admin)->withSession(['point_de_vente_actif_id' => $site->id]);
    }

    private function avoirAvecLigneAjoutee(int $produitId)
    {
        return $this->post(route('admin.ventes.avoir.creer_nouveau'), [
            'parent_id' => $this->facture->uuid,
            'raison'    => 'Retour',
            'items'     => ['nouveau-1' => [
                'est_nouveau' => 1, 'produit_id' => $produitId, 'libelle_virtuel' => 'Retour',
                'quantite' => 1, 'prix_unitaire' => 500, 'taux_tva' => 18, 'stock_action' => 'reinject',
            ]],
        ]);
    }

    public function test_l_article_d_une_autre_entreprise_est_refuse(): void
    {
        $this->avoirAvecLigneAjoutee($this->produitVoisin->id)->assertSessionHasErrors('items.nouveau-1.produit_id');

        $this->assertSame(0, Vente::where('type_facture', 'avoir')->count());
        $this->assertSame(0, VenteDetail::where('produit_id', $this->produitVoisin->id)->count());
        $this->assertSame(0, MouvementStock::where('produit_id', $this->produitVoisin->id)->count());
    }

    public function test_l_article_de_l_entreprise_passe(): void
    {
        $this->avoirAvecLigneAjoutee($this->produitMaison->id)->assertSessionHasNoErrors();

        $avoir = Vente::where('type_facture', 'avoir')->sole();
        $this->assertSame(1, $avoir->details()->where('produit_id', $this->produitMaison->id)->count());
        $this->assertSame(1, MouvementStock::where('produit_id', $this->produitMaison->id)
            ->where('type_mouvement', MouvementStock::ENTREE)->count());
    }
}
