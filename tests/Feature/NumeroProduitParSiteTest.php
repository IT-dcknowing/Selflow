<?php

namespace Tests\Feature;

use App\Modules\Admin\Modeles\Categorie;
use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\MouvementStock;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Admin\Modeles\Produit;
use App\Modules\Admin\Modeles\Stock;
use App\Modules\Admin\Services\StockService;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class NumeroProduitParSiteTest extends TestCase
{
    use RefreshDatabase;

    private Entreprise $entreprise;
    private PointDeVente $abengourou;
    private PointDeVente $mbatto;
    private Categorie $categorie;
    private Utilisateur $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->entreprise = Entreprise::create([
            'nom' => 'GLOIRE DISTRIBUSTION SARL 2',
            'modules_actifs' => ['principal', 'ventes', 'achats', 'stock', 'produits', 'tiers', 'points_de_vente'],
        ]);
        $this->abengourou = PointDeVente::create([
            'entreprise_id' => $this->entreprise->id, 'nom' => 'ABENGOUROU', 'ville' => 'Abengourou', 'commune' => 'Centre',
        ]);
        $this->mbatto = PointDeVente::create([
            'entreprise_id' => $this->entreprise->id, 'nom' => 'MBATTO', 'ville' => 'Mbatto', 'commune' => 'Centre',
        ]);
        $this->categorie = Categorie::create([
            'entreprise_id' => $this->entreprise->id, 'nom' => 'Poissons', 'prefixe' => 'PO',
        ]);
        $this->admin = Utilisateur::create([
            'nom' => 'Admin', 'prenom' => 'Test', 'email' => 'admin-num-site@exemple.ci',
            'password' => bcrypt('x'), 'role' => 'admin', 'statut' => 'actif',
            'entreprise_id' => $this->entreprise->id,
        ]);
    }

    private function sur(PointDeVente $site): self
    {
        return $this->actingAs($this->admin)->withSession([
            'point_de_vente_actif_id'  => $site->id,
            'point_de_vente_actif_nom' => $site->nom,
        ]);
    }

    private function creerProduitSur(PointDeVente $site, string $nom): Produit
    {
        $this->sur($site)->post(route('admin.produits.creer'), [
            'nom'           => $nom,
            'type'          => 'marchandise',
            'categorie_id'  => (string) $this->categorie->id,
            'prix_achat'    => 1000,
            'prix_vente'    => 1500,
            'taux_tva'      => 18,
            'stock_actuel'  => 0,
            'stock_minimum' => 5,
            'unite'         => 'carton',
        ])->assertSessionHasNoErrors();

        return Produit::where('nom', $nom)->firstOrFail();
    }

    public function test_chaque_point_de_vente_demarre_sa_numerotation_a_1_tout_en_gardant_la_suite_entreprise(): void
    {
        $p1 = $this->creerProduitSur($this->abengourou, 'Echine 10kg');
        $p2 = $this->creerProduitSur($this->abengourou, 'Makero 10kg');

        // La création sur Mbatto garde la référence d'entreprise PO-00003, PO-00004
        // mais démarre à 1 et 2 sur le point de vente Mbatto.
        $p3 = $this->creerProduitSur($this->mbatto, 'Mulet 20kg');
        $p4 = $this->creerProduitSur($this->mbatto, 'Lagnan 20kg');

        $this->assertSame('PO-00001', $p1->reference);
        $this->assertSame('PO-00002', $p2->reference);
        $this->assertSame('PO-00003', $p3->reference);
        $this->assertSame('PO-00004', $p4->reference);

        $this->assertSame(1, $p1->numeroAuSite($this->abengourou->id));
        $this->assertSame(2, $p2->numeroAuSite($this->abengourou->id));
        $this->assertNull($p3->numeroAuSite($this->abengourou->id));

        $this->assertSame(1, $p3->numeroAuSite($this->mbatto->id));
        $this->assertSame(2, $p4->numeroAuSite($this->mbatto->id));
        $this->assertNull($p1->numeroAuSite($this->mbatto->id));

        // La prévision d'API calculerReference donne la suite entreprise + le prochain N° du site actif.
        $this->sur($this->mbatto)
            ->getJson(route('admin.produits.calculer_reference', ['categorie_id' => $this->categorie->id]))
            ->assertOk()
            ->assertJson([
                'reference'   => 'PO-00005',
                'numero_site' => 3,
            ]);
    }

    public function test_un_article_propose_ou_entre_plus_tard_sur_un_site_recoit_le_numero_suivant_du_site(): void
    {
        $pAbg = $this->creerProduitSur($this->abengourou, 'Article Abengourou');
        $pMbatto = $this->creerProduitSur($this->mbatto, 'Article Mbatto');

        $this->assertSame(1, $pMbatto->numeroAuSite($this->mbatto->id));
        $this->assertNull($pAbg->numeroAuSite($this->mbatto->id));

        // Référencement explicite sur Mbatto : prend le N° 2 à Mbatto.
        $this->sur($this->mbatto)->post(route('admin.produits.referencer', $pAbg), [
            'point_de_vente_id' => $this->mbatto->id,
            'reference'         => 1,
        ])->assertSessionHas('succes');

        $this->assertSame(2, $pAbg->fresh()->numeroAuSite($this->mbatto->id));

        // Entrée de stock sur Abengourou pour l'article de Mbatto : prend le N° 2 à Abengourou.
        $this->actingAs($this->admin);
        StockService::entree($pMbatto, $this->abengourou->id, 5, MouvementStock::RECEPTION, ['cout_unitaire' => 1000]);
        $this->assertSame(2, $pMbatto->fresh()->numeroAuSite($this->abengourou->id));
    }

    public function test_les_ecrans_catalogue_fiche_et_stock_affichent_le_numero_du_site(): void
    {
        $this->creerProduitSur($this->abengourou, 'Article Abengourou 1');
        $this->creerProduitSur($this->abengourou, 'Article Abengourou 2');
        $pMbatto = $this->creerProduitSur($this->mbatto, 'Article Mbatto 1');

        $this->sur($this->mbatto)
            ->get(route('admin.produits.index'))
            ->assertOk()
            ->assertSee('PO-00003')
            ->assertSee('N° 1');

        $this->sur($this->mbatto)
            ->get(route('admin.produits.fiche', $pMbatto))
            ->assertOk()
            ->assertSee('PO-00003')
            ->assertSee('N° 1');

        $this->sur($this->mbatto)
            ->get(route('admin.stock.index'))
            ->assertOk()
            ->assertSee('N° 1');

        $this->sur($this->mbatto)
            ->get(route('admin.stock.inventaire', ['point_de_vente_id' => $this->mbatto->id]))
            ->assertOk()
            ->assertSee('N° 1');
    }

    public function test_la_migration_reprend_les_fiches_existantes_et_est_rejouable(): void
    {
        $p1 = $this->creerProduitSur($this->abengourou, 'Ancien Abg 1');
        $p2 = $this->creerProduitSur($this->abengourou, 'Ancien Abg 2');
        $p3 = $this->creerProduitSur($this->mbatto, 'Ancien Mbatto 1');

        // Simuler des fiches antérieures à la migration (numero_produit = null).
        DB::table('stocks')->update(['numero_produit' => null]);

        $migration = require app_path('Modules/Admin/Migrations/2026_12_10_000001_numero_produit_par_point_de_vente.php');
        $migration->up();

        $this->assertSame(1, $p1->fresh()->numeroAuSite($this->abengourou->id));
        $this->assertSame(2, $p2->fresh()->numeroAuSite($this->abengourou->id));
        $this->assertSame(1, $p3->fresh()->numeroAuSite($this->mbatto->id));

        // Rejouer up() ne casse rien et ne renumérote pas ce qui est déjà attribué.
        $migration->up();
        $this->assertSame(1, $p1->fresh()->numeroAuSite($this->abengourou->id));
        $this->assertSame(1, $p3->fresh()->numeroAuSite($this->mbatto->id));

        // down() puis up() restent rejouables.
        $migration->down();
        $migration->up();
        $this->assertSame(1, $p1->fresh()->numeroAuSite($this->abengourou->id));
        $this->assertSame(1, $p3->fresh()->numeroAuSite($this->mbatto->id));
    }
}
