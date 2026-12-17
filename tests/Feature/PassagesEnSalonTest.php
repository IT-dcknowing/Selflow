<?php

namespace Tests\Feature;

use App\Modules\Admin\Modeles\Client;
use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\EspaceSurMesure;
use App\Modules\Admin\Modeles\Intervenant;
use App\Modules\Admin\Modeles\Passage;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Admin\Modeles\Produit;
use App\Modules\Admin\Modeles\Stock;
use App\Modules\Admin\Modeles\Vente;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** FOR MEN (30/11/2026) : servir d'abord, régler ensuite. */
class PassagesEnSalonTest extends TestCase
{
    use RefreshDatabase;

    private Entreprise $salon;
    private PointDeVente $site;
    private Utilisateur $gerant;
    private Produit $coupe;
    private Produit $gel;
    private Intervenant $ali;

    protected function setUp(): void
    {
        parent::setUp();
        $this->salon = Entreprise::create(['nom' => 'FOR MEN', 'modules_actifs' => ['principal', 'ventes', 'tiers', 'produits', 'stock']]);
        $this->site = PointDeVente::create(['entreprise_id' => $this->salon->id, 'nom' => 'Salon Cocody', 'ville' => 'Abidjan', 'commune' => 'Cocody']);
        $this->gerant = Utilisateur::create(['nom' => 'Bamba', 'prenom' => 'Ali', 'email' => 'gerant@formen.ci', 'password' => bcrypt('x-secret'),
            'role' => 'admin', 'statut' => 'actif', 'entreprise_id' => $this->salon->id, 'point_de_vente_id' => $this->site->id]);
        EspaceSurMesure::create(['entreprise_id' => $this->salon->id, 'actif' => true, 'sous_domaine' => 'formen',
            'modules' => ['connexion', 'prestataires', 'passages']]);
        $this->coupe = Produit::create(['entreprise_id' => $this->salon->id, 'nom' => 'Coupe homme', 'type' => 'service', 'prix_achat' => 0, 'prix_vente' => 3000, 'taux_tva' => 0]);
        $this->gel = Produit::create(['entreprise_id' => $this->salon->id, 'nom' => 'Gel coiffant', 'type' => 'marchandise', 'unite' => 'pot', 'prix_achat' => 1000, 'prix_vente' => 2500, 'taux_tva' => 0]);
        Stock::updateOrCreate(['produit_id' => $this->gel->id, 'point_de_vente_id' => $this->site->id], ['quantite_disponible' => 10, 'stock_minimum' => 1]);
        $this->ali = Intervenant::create(['entreprise_id' => $this->salon->id, 'nom' => 'Koffi', 'specialite' => 'Barbier', 'actif' => true]);
    }

    private function moi(): self
    {
        $this->actingAs($this->gerant)->withSession(['point_de_vente_actif_id' => $this->site->id]);

        return $this;
    }

    public function test_le_client_est_servi_puis_regle_et_la_facture_porte_tout(): void
    {
        $this->moi()->get(route('admin.passages.index'))->assertOk()->assertSee('Nouveau passage');

        $this->moi()->post(route('admin.passages.creer'), ['client_nom' => 'Yao Serge', 'telephone' => '0707070707'])->assertRedirect();
        $p = Passage::firstOrFail();
        $this->assertSame('Yao Serge', $p->client->nom);

        $this->moi()->post(route('admin.passages.lignes.ajouter', $p), ['produit_id' => $this->coupe->id, 'quantite' => 1, 'intervenant_id' => $this->ali->id])->assertSessionHas('succes');
        $this->moi()->post(route('admin.passages.lignes.ajouter', $p), ['produit_id' => $this->gel->id, 'quantite' => 2])->assertSessionHas('succes');
        $this->moi()->post(route('admin.passages.lignes.ajouter', $p), ['libelle' => 'Massage crânien', 'quantite' => 1, 'prix_unitaire' => 1500])->assertSessionHas('succes');

        // On modifie à tout moment : la coupe devient « Coupe + barbe ».
        $ligne = $p->lignes()->where('produit_id', $this->coupe->id)->first();
        $this->moi()->put(route('admin.passages.lignes.modifier', [$p, $ligne]), [
            'libelle' => 'Coupe + barbe', 'quantite' => 1, 'prix_unitaire' => 4000, 'intervenant_id' => $this->ali->id,
        ])->assertSessionHas('succes');
        $this->assertEquals(4000 + 5000 + 1500, $p->fresh('lignes')->total());

        $this->moi()->get(route('admin.passages.voir', $p))->assertOk()->assertSee('Coupe + barbe')->assertSee('Koffi');
        $this->moi()->get(route('admin.passages.regler', ['client_id' => $p->client_id]))->assertOk()->assertSee($p->numero());

        $this->moi()->post(route('admin.passages.encaisser'), [
            'client_id' => $p->client_id, 'passages' => [$p->id], 'mode_paiement' => 'Caisse',
        ])->assertRedirect();

        $p->refresh();
        $this->assertSame(Passage::REGLE, $p->statut);
        $vente = Vente::findOrFail($p->vente_id);
        $this->assertSame('Facture', $vente->etape);
        $this->assertEquals(10500, (float) $vente->montant_ht, 'Le HT reprend les lignes ; la TVA suit le régime de l\'entreprise.');
        $this->assertSame(3, $vente->details()->count());
        $this->assertTrue($vente->details()->where('libelle_virtuel', 'Coupe + barbe')->where('intervenant_id', $this->ali->id)->exists());
        $this->assertEquals(8, (float) Stock::where('produit_id', $this->gel->id)->value('quantite_disponible'), 'Le stock sort au règlement.');
    }

    /**
     * La liste avec au moins un passage (17/12/2026) : la boucle de la vue
     * écrasait `$p`, le préfixe des routes, et l'écran tombait en erreur 500
     * dès le premier passage ouvert.
     */
    public function test_la_liste_s_ouvre_avec_des_passages_en_cours(): void
    {
        $this->moi()->post(route('admin.passages.creer'), ['client_nom' => 'Yao Serge', 'telephone' => '0707070707'])->assertRedirect();
        $p = Passage::firstOrFail();

        $this->moi()->get(route('admin.passages.index'))->assertOk()
            ->assertSee('Yao Serge')->assertSee($p->numero())
            ->assertSee(route('admin.passages.voir', $p), false);
    }

    public function test_sans_le_module_les_passages_n_existent_pas(): void
    {
        EspaceSurMesure::where('entreprise_id', $this->salon->id)->update(['modules' => json_encode(['connexion'])]);
        EspaceSurMesure::oublierLesAdresses();
        $this->moi()->get(route('admin.passages.index'))->assertNotFound();
    }

    /** 01/12/2026 : le caissier du salon sert et règle aussi. */
    public function test_le_caissier_du_salon_sert_et_regle(): void
    {
        $caissier = Utilisateur::create(['nom' => 'K', 'prenom' => 'Awa', 'email' => 'caisse@formen.ci', 'password' => bcrypt('x-secret'), 'role' => 'caissier',
            'statut' => 'actif', 'entreprise_id' => $this->salon->id, 'point_de_vente_id' => $this->site->id, 'habilitations' => ['nouvelle_vente']]);
        $this->actingAs($caissier)->withSession(['point_de_vente_actif_id' => $this->site->id]);

        $this->get(route('caissier.passages.index'))->assertOk()->assertSee('Nouveau passage')->assertSee(route('caissier.passages.regler'));
        $this->post(route('caissier.passages.creer'), ['client_nom' => 'Traoré Ibrahim'])->assertRedirect();
        $p = Passage::latest('id')->firstOrFail();
        $this->post(route('caissier.passages.lignes.ajouter', $p), ['produit_id' => $this->coupe->id, 'quantite' => 1, 'intervenant_id' => $this->ali->id])->assertSessionHas('succes');
        $this->get(route('caissier.passages.regler', ['client_id' => $p->client_id]))->assertOk()->assertSee($p->numero());

        $this->post(route('caissier.passages.encaisser'), ['client_id' => $p->client_id, 'passages' => [$p->id], 'mode_paiement' => 'Caisse'])
            ->assertRedirect();
        $this->assertSame(Passage::REGLE, $p->fresh()->statut);
        $this->assertNotNull($p->fresh()->vente_id);
    }
}
