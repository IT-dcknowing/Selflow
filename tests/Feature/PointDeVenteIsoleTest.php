<?php

namespace Tests\Feature;

use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\MouvementStock;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Admin\Modeles\Produit;
use App\Modules\Admin\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 08/12/2026 (HEIBN) : le dépôt de Mbatto, créé le jour même, affichait les
 * 71 articles d'Abengourou. Un nouveau site n'hérite plus du catalogue des
 * autres ; la commande d'isolement répare les sites déjà créés.
 */
class PointDeVenteIsoleTest extends TestCase
{
    use RefreshDatabase;

    private function abengourou(): array
    {
        $e = Entreprise::create(['nom' => 'HEIBN', 'modules_actifs' => ['principal', 'ventes', 'stock', 'produits']]);
        $gloire = PointDeVente::create(['entreprise_id' => $e->id, 'nom' => 'GLOIRE', 'ville' => 'Abengourou', 'commune' => 'Abengourou']);
        $babine = Produit::create(['entreprise_id' => $e->id, 'reference' => 'VO-00016', 'nom' => 'BABINE 10KG', 'type' => 'marchandise',
            'unite' => 'carton', 'prix_achat' => 17000, 'prix_vente' => 19000, 'taux_tva' => 0]);
        DB::transaction(fn () => StockService::entree($babine, $gloire->id, 10, MouvementStock::ENTREE_DIVERSE));

        return [$e, $gloire, $babine];
    }

    public function test_un_nouveau_site_n_herite_pas_des_articles_des_autres(): void
    {
        [$e, , $babine] = $this->abengourou();
        $mbatto = PointDeVente::create(['entreprise_id' => $e->id, 'nom' => 'NgUESSAN', 'ville' => 'Mbatto', 'commune' => 'Mbatto']);
        $mbatto->initialiserLesFichesDeStock();

        $this->assertFalse(Produit::whereKey($babine->id)->visiblesAuSite($mbatto->id)->exists(), 'Mbatto ne voit pas BABINE 10KG.');
        $this->assertSame(1, DB::table('stocks')->where('point_de_vente_id', $mbatto->id)->count(), 'La fiche existe, non référencée.');

        // Le premier mouvement sur le site y référence l'article.
        DB::transaction(fn () => StockService::entree($babine, $mbatto->id, 2, MouvementStock::ENTREE_DIVERSE));
        $this->assertTrue(Produit::whereKey($babine->id)->visiblesAuSite($mbatto->id)->exists());
    }

    public function test_la_commande_retire_d_un_site_existant_les_articles_qui_n_y_ont_jamais_servi(): void
    {
        [$e, $gloire, $babine] = $this->abengourou();
        $mbatto = PointDeVente::create(['entreprise_id' => $e->id, 'nom' => 'NgUESSAN', 'ville' => 'Mbatto', 'commune' => 'Mbatto']);
        DB::table('stocks')->insert(['produit_id' => $babine->id, 'point_de_vente_id' => $mbatto->id, 'quantite_disponible' => 0,
            'stock_minimum' => 5, 'stock_maximum' => 100, 'reference' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertTrue(Produit::whereKey($babine->id)->visiblesAuSite($mbatto->id)->exists(), 'Avant : le défaut.');

        $this->artisan('selflow:isoler-points-de-vente', ['--entreprise' => 'HEIBN'])->expectsOutputToContain('1 article(s) à retirer')->assertSuccessful();
        $this->artisan('selflow:isoler-points-de-vente', ['--entreprise' => 'HEIBN', '--appliquer' => true])->assertSuccessful();

        $this->assertFalse(Produit::whereKey($babine->id)->visiblesAuSite($mbatto->id)->exists());
        $this->assertTrue(Produit::whereKey($babine->id)->visiblesAuSite($gloire->id)->exists(), 'Abengourou garde son article.');
    }

    public function test_un_article_cree_dans_une_categorie_partagee_reste_sur_son_site(): void
    {
        $e = Entreprise::create(['nom' => 'HEIBN', 'modules_actifs' => ['principal', 'ventes', 'stock', 'produits']]);
        $a = PointDeVente::create(['entreprise_id' => $e->id, 'nom' => 'ABENGOUROU', 'ville' => 'A', 'commune' => 'A']);
        $b = PointDeVente::create(['entreprise_id' => $e->id, 'nom' => 'MBATTO', 'ville' => 'B', 'commune' => 'B']);
        $poisson = \App\Modules\Admin\Modeles\Categorie::create(['entreprise_id' => $e->id, 'nom' => 'POISSON', 'prefixe' => 'PO']);
        $poisson->pointsDeVente()->sync([$a->id, $b->id]);
        $admin = \App\Modules\Authentification\Modeles\Utilisateur::create(['nom' => 'A', 'prenom' => 'B', 'email' => 'iso@exemple.ci',
            'password' => bcrypt('x'), 'role' => 'admin', 'statut' => 'actif', 'entreprise_id' => $e->id, 'point_de_vente_id' => $a->id]);

        $this->actingAs($admin)->withSession(['point_de_vente_actif_id' => $a->id])->post(route('admin.produits.creer'), [
            'nom' => 'CARPE ROUGE 10KG', 'type' => 'marchandise', 'unite' => 'carton', 'prix_achat' => 10000, 'prix_vente' => 12000,
            'taux_tva' => 0, 'stock_actuel' => 5, 'stock_minimum' => 2, 'categorie_id' => (string) $poisson->id,
        ]);
        $carpe = Produit::where('nom', 'CARPE ROUGE 10KG')->firstOrFail();

        $this->assertTrue(Produit::whereKey($carpe->id)->visiblesAuSite($a->id)->exists());
        $this->assertFalse(Produit::whereKey($carpe->id)->visiblesAuSite($b->id)->exists(), 'Mbatto ne la voit pas : elle a été créée à Abengourou.');
        foreach (['admin.produits.index', 'admin.stock.index', 'admin.stock.inventaire', 'admin.ventes.nouvelle'] as $page) {
            $this->actingAs($admin)->withSession(['point_de_vente_actif_id' => $b->id])->get(route($page))->assertOk()->assertDontSee('CARPE ROUGE 10KG');
        }
    }
}
