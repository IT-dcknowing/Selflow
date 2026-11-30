<?php

namespace Tests\Feature;

use App\Modules\Admin\Modeles\BrouillonAchat;
use App\Modules\Admin\Modeles\BrouillonVente;
use App\Modules\Admin\Modeles\Client;
use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\Fournisseur;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Admin\Modeles\Produit;
use App\Modules\Admin\Modeles\Stock;
use App\Modules\Admin\Modeles\Vente;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** 30/11/2026 : « Dupliquer » une facture, et les brouillons d'achat. */
class DuplicataEtBrouillonsAchatTest extends TestCase
{
    use RefreshDatabase;

    private Entreprise $e;
    private PointDeVente $site;
    private Produit $riz;
    private Utilisateur $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->e = Entreprise::create(['nom' => 'Duplicata SARL', 'modules_actifs' => ['principal', 'ventes', 'achats', 'stock', 'produits', 'tiers']]);
        $this->site = PointDeVente::create(['entreprise_id' => $this->e->id, 'nom' => 'Siège', 'ville' => 'Abidjan', 'commune' => 'Abobo']);
        $this->riz = Produit::create(['entreprise_id' => $this->e->id, 'reference' => 'RIZ-1', 'nom' => 'Riz 25 kg', 'type' => 'marchandise',
            'unite' => 'sac', 'prix_achat' => 8750, 'prix_vente' => 9500, 'taux_tva' => 0]);
        Stock::updateOrCreate(['produit_id' => $this->riz->id, 'point_de_vente_id' => $this->site->id], ['quantite_disponible' => 10, 'stock_minimum' => 1]);
        $this->admin = Utilisateur::create(['nom' => 'Admin', 'prenom' => 'Awa', 'email' => 'dup@exemple.ci', 'password' => bcrypt('x-secret'),
            'role' => 'admin', 'statut' => 'actif', 'entreprise_id' => $this->e->id, 'point_de_vente_id' => $this->site->id]);
    }

    private function moi(): self
    {
        $this->actingAs($this->admin)->withSession(['point_de_vente_actif_id' => $this->site->id]);

        return $this;
    }

    public function test_dupliquer_une_vente_ouvre_la_nouvelle_vente_avec_tout_repris(): void
    {
        $client = Client::create(['entreprise_id' => $this->e->id, 'nom' => 'Kouassi']);
        $this->moi()->post(route('admin.ventes.enregistrer'), [
            'client_id' => $client->id, 'date_vente' => now()->subDays(10)->toDateString(), 'mode_paiement' => 'Espèces', 'etape' => 'Facture',
            'remise_taux' => 5,
            'articles' => [['produit_id' => $this->riz->id, 'quantite' => 3, 'unite' => 'sac', 'prix_unitaire' => 9000, 'remise_taux' => 2]],
        ]);
        $vente = Vente::latest('id')->firstOrFail();

        $r = $this->moi()->post(route('admin.ventes.dupliquer', $vente));
        $b = BrouillonVente::firstOrFail();
        $r->assertRedirect(route('admin.ventes.nouvelle', ['brouillon' => $b->id]));

        $ligne = $b->donnees['panier'][(string) $this->riz->id];
        $this->assertEquals(3, $ligne['qte']);
        $this->assertEquals((float) $vente->details->first()->prix_unitaire, $ligne['prix']);
        $this->assertEquals(2, $ligne['remise_taux']);
        $this->assertSame($client->id, $b->donnees['client_id']);
        $this->assertSame('Caisse', $b->donnees['mode_paiement'], 'Le mode de l\'écran de vente.');
        $this->assertEquals(5, $b->donnees['remise_taux']);
        $this->assertSame(now()->toDateString(), $b->donnees['date_vente'], 'À la date du jour.');
        $this->assertEquals(10 - 3, Stock::where('produit_id', $this->riz->id)->value('quantite_disponible'), 'Le duplicata ne touche pas au stock.');

        $this->moi()->get(route('admin.ventes.nouvelle', ['brouillon' => $b->id]))->assertOk()->assertSee('Brouillon rouvert', false);
        // « Voir » : le brouillon en entier (30/11/2026).
        $this->moi()->get(route('admin.ventes.brouillons'))->assertOk()->assertSee(route('admin.ventes.brouillons.voir', $b));
        $this->moi()->get(route('admin.ventes.brouillons.voir', $b))->assertOk()->assertSee('Riz 25 kg')->assertSee('Kouassi')->assertSee('Passer en facture');
    }

    public function test_un_achat_se_met_en_brouillon_puis_se_duplique(): void
    {
        $f = Fournisseur::create(['entreprise_id' => $this->e->id, 'nom' => 'Grossiste Abobo']);
        $this->moi()->post(route('admin.achats.brouillons.enregistrer'), [
            'fournisseur_id' => $f->id, 'date_achat' => now()->toDateString(), 'mode_paiement' => 'Espèces', 'etape' => 'Facture',
            'articles' => [['produit_id' => $this->riz->id, 'quantite' => 4, 'prix_unitaire' => 8750, 'remise_taux' => 0]],
        ])->assertRedirect(route('admin.achats.brouillons'));

        $b = BrouillonAchat::firstOrFail();
        $this->assertSame('Grossiste Abobo', $b->libelle);
        $this->assertEquals(35000, $b->total);
        $this->moi()->get(route('admin.achats.brouillons'))->assertOk()->assertSee('Grossiste Abobo');
        $this->moi()->get(route('admin.achats.nouveau', ['brouillon' => $b->id]))->assertOk()->assertSee('Brouillon rouvert', false);
        $this->moi()->get(route('admin.achats.brouillons.voir', $b))->assertOk()->assertSee('Riz 25 kg')->assertSee('Grossiste Abobo')->assertSee('35 000 F');

        // L'achat enregistré depuis le brouillon le retire de la liste.
        $this->moi()->post(route('admin.achats.enregistrer'), [
            'fournisseur_id' => $f->id, 'date_achat' => now()->toDateString(), 'mode_paiement' => 'Espèces', 'etape' => 'Facture',
            'brouillon_id' => $b->id,
            'articles' => [['produit_id' => $this->riz->id, 'quantite' => 4, 'prix_unitaire' => 8750]],
        ]);
        $this->assertSame(0, BrouillonAchat::count());

        $achat = \App\Modules\Admin\Modeles\Achat::latest('id')->firstOrFail();
        $this->moi()->post(route('admin.achats.dupliquer', $achat))->assertRedirect();
        $copie = BrouillonAchat::firstOrFail();
        $this->assertEquals(4, $copie->donnees['lignes'][0]['quantite']);
        $this->assertSame($f->id, $copie->donnees['fournisseur_id']);
    }

    /** 30/11/2026 : « Passer en facture » directement, un brouillon, la sélection, ou tous. */
    public function test_les_brouillons_passent_en_facture_directement_un_ou_tous(): void
    {
        $client = Client::create(['entreprise_id' => $this->e->id, 'nom' => 'Kouassi']);
        $creer = function () use ($client) {
            return BrouillonVente::create(['entreprise_id' => $this->e->id, 'point_de_vente_id' => $this->site->id, 'utilisateur_id' => $this->admin->id,
                'libelle' => 'Kouassi', 'total' => 9500, 'lignes' => 1, 'donnees' => [
                    'client_id' => $client->id, 'date_vente' => now()->toDateString(), 'mode_paiement' => 'Caisse',
                    'panier' => [(string) $this->riz->id => ['nom' => 'Riz 25 kg', 'prix' => 9500, 'qte' => 1, 'unite' => 'sac', 'tva' => 0, 'remise_taux' => 0, 'isVirtual' => false],
                        'v_1' => ['nom' => "Livraison de novembre", 'prix' => 1000, 'qte' => 1, 'unite' => 'Unité', 'tva' => 0, 'remise_taux' => 0, 'isVirtual' => true]],
                ]]);
        };
        $un = $creer(); $deux = $creer(); $trois = $creer();

        $this->moi()->post(route('admin.ventes.brouillons.facturer', $un))->assertSessionHas('succes');
        $this->assertNull(BrouillonVente::find($un->id), 'Le brouillon facturé disparaît.');
        $vente = Vente::latest('id')->firstOrFail();
        $this->assertSame('Facture', $vente->etape);
        $this->assertSame(2, $vente->details()->count());
        $this->assertTrue($vente->details()->where('libelle_virtuel', 'Livraison de novembre')->exists());
        $this->assertEquals(9, Stock::where('produit_id', $this->riz->id)->value('quantite_disponible'), 'Le stock sort.');

        $this->moi()->post(route('admin.ventes.brouillons.facturer_lot'), ['brouillons' => [$deux->id]])->assertSessionHas('succes');
        $this->assertNull(BrouillonVente::find($deux->id));
        $this->assertNotNull(BrouillonVente::find($trois->id));

        $this->moi()->post(route('admin.ventes.brouillons.facturer_lot'), ['tous' => 1])->assertSessionHas('succes');
        $this->assertSame(0, BrouillonVente::count());
        $this->assertSame(3, Vente::count());
    }

    /** 30/11/2026 (capture) : brouillon payé « Banque » sans compte → banque BQ, pas de référence ; mention mise au mois. */
    public function test_un_brouillon_banque_sans_compte_passe_avec_la_banque_bq_et_la_mention_du_mois(): void
    {
        \App\Modules\Admin\Modeles\CodeJournal::create(['entreprise_id' => $this->e->id, 'code' => 'BQ', 'intitule' => 'SGBCI', 'type' => 'Banque', 'compte' => '521100']);
        $this->e->forceFill(['facture_autres_mentions' => "Facture du mois d'octobre 2026"])->save();
        $client = Client::create(['entreprise_id' => $this->e->id, 'nom' => 'B-HOME SARL']);
        $b = BrouillonVente::create(['entreprise_id' => $this->e->id, 'point_de_vente_id' => $this->site->id, 'utilisateur_id' => $this->admin->id,
            'libelle' => 'B-HOME SARL', 'total' => 204082, 'lignes' => 1, 'donnees' => [
                'client_id' => $client->id, 'date_vente' => '2026-11-30', 'mode_paiement' => 'Banque',
                'panier' => ['v_1' => ['nom' => "Honoraire d'assistance du mois de novembre 2026", 'prix' => 204082, 'qte' => 1, 'unite' => 'f CFA', 'tva' => 0, 'remise_taux' => 0, 'isVirtual' => true]],
            ]]);

        $this->moi()->post(route('admin.ventes.brouillons.facturer_lot'), ['tous' => 1])->assertSessionHas('succes');
        $vente = Vente::latest('id')->firstOrFail();
        $this->assertSame('Banque : SGBCI', $vente->mode_paiement);
        $this->assertNull($vente->reference_paiement);
        $this->assertSame('Facture du mois de novembre 2026', $vente->autres_mentions);
        $this->assertNull(BrouillonVente::find($b->id));
    }

    public function test_le_duplicata_reprend_la_banque_et_la_mention_de_l_origine(): void
    {
        \App\Modules\Admin\Modeles\CodeJournal::create(['entreprise_id' => $this->e->id, 'code' => 'BQ2', 'intitule' => 'ECOBANK', 'type' => 'Banque', 'compte' => '521200']);
        $client = Client::create(['entreprise_id' => $this->e->id, 'nom' => 'LA FABRIQUE SAS']);
        $vente = Vente::create(['point_de_vente_id' => $this->site->id, 'client_id' => $client->id, 'numero_facture' => 'VTE-X', 'date_vente' => '2026-10-31',
            'mode_paiement' => 'Banque : ECOBANK', 'moyen_bancaire' => 'cheque', 'reference_paiement' => 'CHQ 123', 'autres_mentions' => "Facture du mois d'octobre 2026",
            'montant_ht' => 1000, 'montant_tva' => 0, 'montant_ttc' => 1000, 'etape' => 'Facture', 'statut' => 'Payé']);
        $b = \App\Modules\Admin\Services\DuplicationPieceService::brouillonDeVente($vente, $this->admin->id, '2026-11-30');
        $this->assertSame('Banque', $b->donnees['mode_paiement']);
        $this->assertSame('cheque', $b->donnees['moyen_bancaire']);
        $this->assertNotNull($b->donnees['banque_id']);
        $this->assertArrayNotHasKey('reference_paiement', $b->donnees);
        $this->assertSame('Facture du mois de novembre 2026', $b->donnees['autres_mentions']);
    }
}
