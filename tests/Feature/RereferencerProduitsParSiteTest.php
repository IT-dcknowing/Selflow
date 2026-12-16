<?php

namespace Tests\Feature;

use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Admin\Modeles\Produit;
use App\Modules\Admin\Modeles\Stock;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RereferencerProduitsParSiteTest extends TestCase
{
    use RefreshDatabase;

    public function test_constat_et_remise_au_referentiel_d_une_entreprise_et_d_un_site(): void
    {
        $entreprise = Entreprise::create([
            'nom' => 'GLOIRE DISTRIBUSTION SARL 2',
            'modules_actifs' => ['principal', 'ventes', 'achats', 'stock', 'produits', 'tiers', 'points_de_vente'],
        ]);
        $siege = PointDeVente::create([
            'entreprise_id' => $entreprise->id, 'nom' => 'ABENGOUROU', 'ville' => 'Abengourou', 'commune' => 'Centre',
        ]);
        $mbatto = PointDeVente::create([
            'entreprise_id' => $entreprise->id, 'nom' => 'MBATTO', 'ville' => 'Mbatto', 'commune' => 'Centre',
        ]);

        // Produit 1 : déréférencé sur Mbatto (reference = false), référencé sur Abengourou avec quantité 15.
        $echine = Produit::create([
            'entreprise_id' => $entreprise->id, 'reference' => 'PO-00063', 'nom' => 'ECHINE 10KG',
            'type' => 'marchandise', 'unite' => 'carton', 'prix_achat' => 10000, 'prix_vente' => 15000, 'taux_tva' => 18,
        ]);
        Stock::create([
            'produit_id' => $echine->id, 'point_de_vente_id' => $siege->id,
            'quantite_disponible' => 15, 'stock_minimum' => 5, 'stock_maximum' => 100, 'reference' => true,
        ]);
        Stock::create([
            'produit_id' => $echine->id, 'point_de_vente_id' => $mbatto->id,
            'quantite_disponible' => 0, 'stock_minimum' => 5, 'stock_maximum' => 100, 'reference' => false,
        ]);

        // Produit 2 : fiche existante à Abengourou, aucune fiche du tout à Mbatto.
        $makero = Produit::create([
            'entreprise_id' => $entreprise->id, 'reference' => 'PO-00052', 'nom' => 'MAKERO 10KG',
            'type' => 'marchandise', 'unite' => 'carton', 'prix_achat' => 9000, 'prix_vente' => 12000, 'taux_tva' => 18,
        ]);
        Stock::create([
            'produit_id' => $makero->id, 'point_de_vente_id' => $siege->id,
            'quantite_disponible' => 8, 'stock_minimum' => 5, 'stock_maximum' => 100, 'reference' => true,
        ]);

        // Produit archivé et service : jamais touchés par la commande.
        $archive = Produit::create([
            'entreprise_id' => $entreprise->id, 'reference' => 'ARC-00001', 'nom' => 'ARCHIVE',
            'type' => 'marchandise', 'statut' => 'archive', 'unite' => 'u',
            'prix_achat' => 100, 'prix_vente' => 200, 'taux_tva' => 18,
        ]);
        Stock::create([
            'produit_id' => $archive->id, 'point_de_vente_id' => $mbatto->id,
            'quantite_disponible' => 0, 'stock_minimum' => 5, 'stock_maximum' => 100, 'reference' => false,
        ]);

        // 1. Constat seul : rien n'est modifié.
        $this->artisan('selflow:rereferencer-produits', [
            'entreprise' => (string) $entreprise->id,
            '--site'     => (string) $mbatto->id,
        ])
            ->assertSuccessful()
            ->expectsOutputToContain('2 fiche(s) à remettre');

        $this->assertFalse((bool) Stock::where('produit_id', $echine->id)->where('point_de_vente_id', $mbatto->id)->value('reference'));
        $this->assertNull(Stock::where('produit_id', $makero->id)->where('point_de_vente_id', $mbatto->id)->first());

        // 2. Application : ECHINE 10KG et MAKERO 10KG sont référencés à Mbatto sans toucher Abengourou.
        $this->artisan('selflow:rereferencer-produits', [
            'entreprise'  => $entreprise->nom,
            '--site'      => (string) $mbatto->id,
            '--appliquer' => true,
        ])
            ->assertSuccessful()
            ->expectsOutputToContain('2 fiche(s) remise(s) au référentiel');

        $this->assertTrue((bool) Stock::where('produit_id', $echine->id)->where('point_de_vente_id', $mbatto->id)->value('reference'));
        $this->assertTrue((bool) Stock::where('produit_id', $makero->id)->where('point_de_vente_id', $mbatto->id)->value('reference'));
        $this->assertSame(0.0, (float) Stock::where('produit_id', $makero->id)->where('point_de_vente_id', $mbatto->id)->value('quantite_disponible'));
        $this->assertSame(15.0, (float) Stock::where('produit_id', $echine->id)->where('point_de_vente_id', $siege->id)->value('quantite_disponible'));
        $this->assertFalse((bool) Stock::where('produit_id', $archive->id)->where('point_de_vente_id', $mbatto->id)->value('reference'));

        // Les deux articles apparaissent désormais au catalogue et en caisse sur Mbatto.
        $admin = Utilisateur::create([
            'nom' => 'Admin', 'prenom' => 'Test', 'email' => 'admin-gloire@exemple.ci',
            'password' => bcrypt('x'), 'role' => 'admin', 'statut' => 'actif',
            'entreprise_id' => $entreprise->id,
        ]);
        $this->actingAs($admin)
            ->withSession(['point_de_vente_actif_id' => $mbatto->id, 'point_de_vente_actif_nom' => $mbatto->nom])
            ->get(route('admin.produits.index'))
            ->assertOk()
            ->assertSee('ECHINE 10KG')
            ->assertSee('MAKERO 10KG');
    }

    public function test_constat_et_reparation_globale_toutes_entreprises(): void
    {
        $e1 = Entreprise::create(['nom' => 'Entreprise Un']);
        $e2 = Entreprise::create(['nom' => 'Entreprise Deux']);

        $pdv1 = PointDeVente::create(['entreprise_id' => $e1->id, 'nom' => 'Site 1', 'ville' => 'Abidjan', 'commune' => 'Cocody']);
        $pdv2 = PointDeVente::create(['entreprise_id' => $e2->id, 'nom' => 'Site 2', 'ville' => 'Bouaké', 'commune' => 'Centre']);

        $p1 = Produit::create([
            'entreprise_id' => $e1->id, 'reference' => 'P1-00001', 'nom' => 'Article Un',
            'type' => 'marchandise', 'unite' => 'u', 'prix_achat' => 100, 'prix_vente' => 200, 'taux_tva' => 18,
        ]);
        $p2 = Produit::create([
            'entreprise_id' => $e2->id, 'reference' => 'P2-00001', 'nom' => 'Article Deux',
            'type' => 'marchandise', 'unite' => 'u', 'prix_achat' => 100, 'prix_vente' => 200, 'taux_tva' => 18,
        ]);

        Stock::create(['produit_id' => $p1->id, 'point_de_vente_id' => $pdv1->id, 'quantite_disponible' => 0, 'reference' => false]);
        Stock::create(['produit_id' => $p2->id, 'point_de_vente_id' => $pdv2->id, 'quantite_disponible' => 0, 'reference' => false]);

        $this->artisan('selflow:rereferencer-produits')
            ->assertSuccessful()
            ->expectsOutputToContain('2 fiche(s) à remettre');

        $this->artisan('selflow:rereferencer-produits', ['--appliquer' => true])
            ->assertSuccessful()
            ->expectsOutputToContain('2 fiche(s) remise(s) au référentiel');

        $this->assertTrue((bool) Stock::where('produit_id', $p1->id)->where('point_de_vente_id', $pdv1->id)->value('reference'));
        $this->assertTrue((bool) Stock::where('produit_id', $p2->id)->where('point_de_vente_id', $pdv2->id)->value('reference'));
    }

    public function test_un_nouveau_point_de_vente_cree_par_web_ou_api_n_herite_pas_des_articles_des_autres(): void
    {
        // Règle du propriétaire (08/12 puis 14/12/2026) : un nouveau site
        // d'une entreprise à plusieurs sites part sans les articles des
        // autres ; un article y arrive par un mouvement (achat, entrée,
        // transfert). Sa fiche existe, non référencée et sans numéro de site.
        $entreprise = Entreprise::create([
            'nom' => 'Multi Sites',
            'quota_points_de_vente' => 5,
            'modules_actifs' => ['principal', 'ventes', 'achats', 'stock', 'produits', 'points_de_vente'],
        ]);
        $siege = PointDeVente::create(['entreprise_id' => $entreprise->id, 'nom' => 'Siège', 'ville' => 'Abidjan', 'commune' => 'Plateau']);
        $admin = Utilisateur::create([
            'nom' => 'Admin', 'prenom' => 'Site', 'email' => 'admin-new-pdv@exemple.ci',
            'password' => bcrypt('x'), 'role' => 'admin', 'statut' => 'actif',
            'entreprise_id' => $entreprise->id,
        ]);

        $article = Produit::create([
            'entreprise_id' => $entreprise->id, 'reference' => 'ART-00001', 'nom' => 'Poisson frais',
            'type' => 'marchandise', 'unite' => 'kg', 'prix_achat' => 1000, 'prix_vente' => 1500, 'taux_tva' => 18,
        ]);
        Stock::create(['produit_id' => $article->id, 'point_de_vente_id' => $siege->id, 'quantite_disponible' => 10, 'reference' => true]);

        // Création via le contrôleur Web.
        $this->actingAs($admin)
            ->post(route('admin.pdv.creer'), [
                'nom' => 'Annexe Web', 'ville' => 'Yamoussoukro', 'commune' => 'Centre',
            ])
            ->assertSessionHasNoErrors();

        $annexeWeb = PointDeVente::where('nom', 'Annexe Web')->firstOrFail();
        $fiche = Stock::where('produit_id', $article->id)->where('point_de_vente_id', $annexeWeb->id)->first();
        $this->assertNotNull($fiche);
        $this->assertFalse((bool) $fiche->reference);
        $this->assertNull($fiche->numero_produit);

        // Création via le contrôleur API.
        $this->actingAs($admin);
        $controleurApi = new \App\Modules\Admin\Controleurs\Api\PointDeVenteApiControleur();
        $reponse = $controleurApi->creer(\Illuminate\Http\Request::create('/api/admin/points-de-vente', 'POST', [
            'nom' => 'Annexe API', 'ville' => 'San-Pédro', 'commune' => 'Centre',
        ]));
        $this->assertSame(201, $reponse->getStatusCode());

        $annexeApi = PointDeVente::where('nom', 'Annexe API')->firstOrFail();
        $fiche = Stock::where('produit_id', $article->id)->where('point_de_vente_id', $annexeApi->id)->first();
        $this->assertNotNull($fiche);
        $this->assertFalse((bool) $fiche->reference);
        $this->assertNull($fiche->numero_produit);
    }
}
