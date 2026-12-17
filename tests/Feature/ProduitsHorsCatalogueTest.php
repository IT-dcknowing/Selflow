<?php

namespace Tests\Feature;

use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\MouvementStock;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Admin\Modeles\Produit;
use App\Modules\Admin\Modeles\Stock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Retour du 17/12/2026 : LA GLOIRE DISTRIBUTION 2, des articles présents en
 * inventaire et en entrée à MBATTO et EDEN 1, absents du catalogue.
 */
class ProduitsHorsCatalogueTest extends TestCase
{
    use RefreshDatabase;

    private Entreprise $entreprise;

    private PointDeVente $mbatto;

    private PointDeVente $eden;

    private PointDeVente $siege;

    protected function setUp(): void
    {
        parent::setUp();

        $this->entreprise = Entreprise::create([
            'nom' => 'GLOIRE DISTRIBUSTION SARL 2',
            'modules_actifs' => ['principal', 'ventes', 'achats', 'stock', 'produits', 'tiers', 'points_de_vente'],
        ]);
        $this->siege = $this->site('ABENGOUROU');
        $this->mbatto = $this->site('MBATTO');
        $this->eden = $this->site('EDEN 1');
    }

    private function site(string $nom): PointDeVente
    {
        return PointDeVente::create([
            'entreprise_id' => $this->entreprise->id, 'nom' => $nom, 'ville' => $nom, 'commune' => 'Centre',
        ]);
    }

    private function article(string $nom, string $reference, array $attributs = []): Produit
    {
        return Produit::create(array_merge([
            'entreprise_id' => $this->entreprise->id, 'reference' => $reference, 'nom' => $nom,
            'type' => 'marchandise', 'unite' => 'carton', 'prix_achat' => 1000, 'prix_vente' => 1500, 'taux_tva' => 18,
        ], $attributs));
    }

    private function fiche(Produit $p, PointDeVente $site, float $quantite, bool $reference = true, ?int $numero = null): Stock
    {
        $fiche = Stock::create([
            'produit_id' => $p->id, 'point_de_vente_id' => $site->id,
            'quantite_disponible' => $quantite, 'stock_minimum' => 5, 'stock_maximum' => 100, 'reference' => $reference,
        ]);
        if ($numero !== null || ! $reference) {
            DB::table('stocks')->where('id', $fiche->id)->update(['numero_produit' => $numero]);
        }

        return $fiche->fresh();
    }

    private function auCatalogue(PointDeVente $site): array
    {
        return Produit::where('entreprise_id', $this->entreprise->id)->actifs()->visiblesAuSite($site->id)->pluck('nom')->all();
    }

    public function test_constat_sans_ecriture_puis_correction_de_mbatto_et_eden(): void
    {
        // Visible partout : jamais touché.
        $normal = $this->article('ECHINE 10KG', 'PO-00001');
        $this->fiche($normal, $this->mbatto, 12, true, 1);

        // Archivé, avec 40 cartons à Mbatto : en inventaire, pas au catalogue.
        $archive = $this->article('MAKERO 10KG', 'PO-00002', ['statut' => 'archive']);
        $this->fiche($archive, $this->mbatto, 40, true, 2);

        // Archivé sans stock nulle part : rangé volontairement, laissé tel quel.
        $range = $this->article('ANCIEN', 'PO-00003', ['statut' => 'archive']);
        $this->fiche($range, $this->mbatto, 0, true, 3);
        MouvementStock::create(['produit_id' => $range->id, 'point_de_vente_id' => $this->mbatto->id, 'type_mouvement' => 'Sortie', 'quantite' => 1, 'stock_avant' => 1, 'stock_apres' => 0]);

        // Eden 1 : fiche avec 7,5 cartons mais non référencée.
        $dereference = $this->article('CUISSE 10KG', 'PO-00004');
        $this->fiche($dereference, $this->siege, 3, true, 1);
        $this->fiche($dereference, $this->eden, 7.5, false);

        // Eden 1 : codes à corriger — référence en double, N° de site en double.
        $double = $this->article('AILE 10KG', 'PO-00001');
        $this->fiche($double, $this->eden, 4, true, 5);
        $autre = $this->article('BOEUF 10KG', 'PO-00005');
        $this->fiche($autre, $this->eden, 2, true, 5);

        $this->assertNotContains('MAKERO 10KG', $this->auCatalogue($this->mbatto));
        $this->assertNotContains('CUISSE 10KG', $this->auCatalogue($this->eden));

        // 1. Simulation : rien n'est écrit, tout est listé.
        $this->artisan('selflow:produits-hors-catalogue', [
            'entreprise' => (string) $this->entreprise->id,
            '--site' => ['MBATO', 'eden 1'],
        ])
            ->assertSuccessful()
            ->expectsOutputToContain('Mode SIMULATION')
            ->expectsOutputToContain('MAKERO 10KG')
            ->expectsOutputToContain('CUISSE 10KG')
            ->expectsOutputToContain('Bilan : 2 article(s) absent(s) du catalogue, 2 code(s) à corriger.');

        $this->assertSame('archive', $archive->fresh()->statut);
        $this->assertFalse((bool) Stock::where('produit_id', $dereference->id)->where('point_de_vente_id', $this->eden->id)->value('reference'));
        $this->assertSame('PO-00001', $double->fresh()->reference);

        // 2. Correction.
        $this->artisan('selflow:produits-hors-catalogue', [
            'entreprise' => (string) $this->entreprise->id,
            '--site' => ['MBATTO', 'EDEN 1'],
            '--appliquer' => true,
        ])->assertSuccessful()->expectsOutputToContain('Mode CORRECTION');

        $this->assertContains('MAKERO 10KG', $this->auCatalogue($this->mbatto));
        $this->assertContains('CUISSE 10KG', $this->auCatalogue($this->eden));
        $this->assertSame('archive', $range->fresh()->statut);

        // Quantités jamais touchées ni arrondies.
        $this->assertSame(40.0, (float) Stock::where('produit_id', $archive->id)->where('point_de_vente_id', $this->mbatto->id)->value('quantite_disponible'));
        $this->assertSame(7.5, (float) Stock::where('produit_id', $dereference->id)->where('point_de_vente_id', $this->eden->id)->value('quantite_disponible'));
        $this->assertSame(3.0, (float) Stock::where('produit_id', $dereference->id)->where('point_de_vente_id', $this->siege->id)->value('quantite_disponible'));

        // Codes : le plus ancien garde sa référence, l'autre en reçoit une neuve ;
        // chaque N° d'Eden 1 est unique.
        $this->assertSame('PO-00001', $normal->fresh()->reference);
        $this->assertNotSame('PO-00001', $double->fresh()->reference);
        $numeros = Stock::where('point_de_vente_id', $this->eden->id)->where('reference', true)->pluck('numero_produit');
        $this->assertCount(3, $numeros);
        $this->assertSame($numeros->count(), $numeros->unique()->count());
        $this->assertNotContains(null, $numeros->all());

        // 3. Relancée, la commande ne trouve plus rien.
        $this->artisan('selflow:produits-hors-catalogue', [
            'entreprise' => (string) $this->entreprise->id,
            '--site' => ['MBATTO', 'EDEN 1'],
        ])->assertSuccessful()->expectsOutputToContain('Bilan : 0 article(s) absent(s) du catalogue, 0 code(s) à corriger.');
    }

    public function test_mouvements_sans_fiche_et_article_d_une_autre_entreprise(): void
    {
        $sansFiche = $this->article('POULET 10KG', 'PO-00010');
        $this->fiche($sansFiche, $this->siege, 5, true, 1);
        MouvementStock::create(['produit_id' => $sansFiche->id, 'point_de_vente_id' => $this->mbatto->id, 'type_mouvement' => 'Entrée', 'quantite' => 6.25, 'stock_avant' => 0, 'stock_apres' => 6.25, 'cump_apres' => 1234.5678]);

        $voisine = Entreprise::create(['nom' => 'VOISINE', 'modules_actifs' => ['principal']]);
        $etranger = Produit::create([
            'entreprise_id' => $voisine->id, 'reference' => 'X-1', 'nom' => 'ETRANGER',
            'type' => 'marchandise', 'unite' => 'u', 'prix_achat' => 1, 'prix_vente' => 2, 'taux_tva' => 18,
        ]);
        $this->fiche($etranger, $this->mbatto, 3, true, 9);

        $this->artisan('selflow:produits-hors-catalogue', ['entreprise' => (string) $this->entreprise->id, '--site' => ['MBATTO'], '--appliquer' => true])
            ->assertSuccessful()
            ->expectsOutputToContain('ETRANGER');

        $fiche = Stock::where('produit_id', $sansFiche->id)->where('point_de_vente_id', $this->mbatto->id)->first();
        $this->assertNotNull($fiche);
        $this->assertTrue((bool) $fiche->reference);
        $this->assertSame(6.25, (float) $fiche->quantite_disponible);
        $this->assertContains('POULET 10KG', $this->auCatalogue($this->mbatto));

        // L'article de l'autre entreprise est signalé, jamais déplacé.
        $this->assertSame($voisine->id, $etranger->fresh()->entreprise_id);
    }

    public function test_nom_d_entreprise_approche_liste_les_candidates_sans_rien_faire(): void
    {
        $this->artisan('selflow:produits-hors-catalogue', ['entreprise' => 'LA GLOIRE DISTRIBUTION 2'])
            ->assertFailed()
            ->expectsOutputToContain('GLOIRE DISTRIBUSTION SARL 2');
    }

    public function test_point_de_vente_d_une_autre_entreprise_est_signale_et_les_autres_sont_traites(): void
    {
        $this->eden->delete();
        $soeur = Entreprise::create(['nom' => 'LA GLOIRE DISTRIBUTION 2', 'modules_actifs' => ['principal']]);
        PointDeVente::create(['entreprise_id' => $soeur->id, 'nom' => 'EDEN 1', 'ville' => 'EDEN', 'commune' => 'Centre']);

        $p = $this->article('RIZ 25KG', 'RI-00001', ['statut' => 'archive']);
        $this->fiche($p, $this->mbatto, 4, true, 1);

        $this->artisan('selflow:produits-hors-catalogue', ['entreprise' => (string) $this->entreprise->id, '--site' => ['MBATTO', 'EDEN 1']])
            ->assertSuccessful()
            ->expectsOutputToContain('Introuvable dans cette entreprise : EDEN 1')
            ->expectsOutputToContain('LA GLOIRE DISTRIBUTION 2')
            ->expectsOutputToContain('RIZ 25KG')
            ->expectsOutputToContain('Bilan : 1 article(s) absent(s) du catalogue');

        // Rien n'est écrit en simulation.
        $this->assertSame('archive', $p->fresh()->statut);

        $this->artisan('selflow:produits-hors-catalogue', ['entreprise' => (string) $this->entreprise->id, '--site' => ['EDEN 1']])
            ->assertFailed();
    }

    public function test_le_catalogue_montre_les_archives_du_site_et_cherche_par_numero(): void
    {
        $utilisateur = \App\Modules\Authentification\Modeles\Utilisateur::create([
            'nom' => 'A', 'prenom' => 'B', 'email' => 'hors-catalogue@exemple.ci', 'password' => bcrypt('x'),
            'role' => 'admin', 'entreprise_id' => $this->entreprise->id,
        ]);
        $archive = $this->article('MAKERO 10KG', 'PO-00002', ['statut' => 'archive']);
        $this->fiche($archive, $this->mbatto, 40, true, 2);
        $actif = $this->article('ECHINE 10KG', 'PO-00001');
        $this->fiche($actif, $this->mbatto, 12, true, 17);

        $session = ['point_de_vente_actif_id' => $this->mbatto->id, 'point_de_vente_actif_nom' => 'MBATTO'];

        $this->actingAs($utilisateur)->withSession($session)
            ->get(route('admin.produits.index'))
            ->assertOk()
            ->assertSee('Articles archivés (1)')
            ->assertSee('MAKERO 10KG')
            ->assertSee('Remettre au catalogue');

        $this->actingAs($utilisateur)->withSession($session)
            ->get(route('admin.produits.index', ['q' => '17']))
            ->assertOk()
            ->assertSee('ECHINE 10KG');
    }
}
