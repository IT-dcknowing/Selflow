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
 * ANO-SF-08 — le prix d'une ligne d'avoir se saisit au centime (17/12/2026).
 *
 * Les champs de prix refusaient les décimales (pas de 1 du navigateur) ;
 * le serveur, lui, n'en vérifiait rien. Deux décimales, pas davantage, et
 * le montant enregistré est celui saisi.
 */
class AvoirPrixAuCentimeTest extends TestCase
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
            'nom' => 'Kouadio', 'prenom' => 'Lewis', 'email' => 'lewis-centime@exemple.ci',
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

    private function avoir($prix)
    {
        $ligne = $this->facture->details()->first();

        return $this->post(route('admin.ventes.avoir.creer_nouveau'), [
            'parent_id' => $this->facture->uuid,
            'raison'    => 'Remise accordée après coup',
            'items'     => [$ligne->id => ['quantite' => 1, 'prix_unitaire' => $prix, 'stock_action' => 'none']],
        ]);
    }

    public function test_un_prix_a_deux_decimales_passe_sans_arrondi(): void
    {
        $this->avoir('999.99')->assertSessionHasNoErrors();

        $avoir = Vente::where('type_facture', 'avoir')->sole();
        $ligne = $avoir->details()->sole();
        $this->assertSame('999.99', (string) $ligne->prix_unitaire);
        // 999,99 × 1,18 = 1 179,9882 : enregistré au centime, sans arrondi au franc.
        $this->assertEqualsWithDelta(1179.99, (float) $avoir->montant_ttc, 0.006);
    }

    public function test_trois_decimales_ou_un_prix_negatif_sont_refuses(): void
    {
        $ligne = $this->facture->details()->first();

        $this->avoir('999.999')->assertSessionHasErrors("items.{$ligne->id}.prix_unitaire");
        $this->avoir('-10')->assertSessionHasErrors("items.{$ligne->id}.prix_unitaire");
        $this->avoir('abc')->assertSessionHasErrors("items.{$ligne->id}.prix_unitaire");

        $this->assertSame(0, Vente::where('type_facture', 'avoir')->count());
    }

    public function test_le_champ_prix_de_la_modale_accepte_les_centimes(): void
    {
        $this->get(route('admin.ventes.factures', ['type' => 'avoir']))
            ->assertOk()
            ->assertSee('[prix_unitaire]" class="form-control" value="${item.prix_unitaire}" min="0" step="0.01"', false);
    }
}
