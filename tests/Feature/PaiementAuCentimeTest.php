<?php

namespace Tests\Feature;

use App\Modules\Admin\Modeles\Client;
use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Admin\Modeles\Produit;
use App\Modules\Admin\Modeles\TresorerieJournal;
use App\Modules\Admin\Modeles\Vente;
use App\Modules\Authentification\Modeles\Utilisateur;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * ANO-SF-06 — aucun arrondi sur les montants (17/12/2026).
 *
 * La base gardait 4 719,99 F ; l'écran affichait 4 720 (Math.round) et le
 * serveur refusait 4 720 (comparé à 4 719,99 + 0,001), avec un message en
 * francs ronds. Le montant se saisit, se compare et s'affiche au centime,
 * et un paiement partiel se solde exactement.
 */
class PaiementAuCentimeTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;
    private Produit $produit;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();

        $entreprise = Entreprise::create([
            'nom' => 'Coopérative du Bandama', 'regime_imposition' => 'RNI', 'adresse' => 'Cocody',
            'rccm' => 'CI-ABJ-2026-B-00001', 'ncc' => '2601234A', 'gerant_fonction' => 'Gérant',
            'secteur_activite' => ['Commerce'],
            'modules_actifs' => ['principal', 'ventes', 'achats', 'produits', 'tiers', 'comptabilite', 'points_de_vente'],
            'normalisation_auto_factures' => false, 'normalisation_auto_recus' => false,
        ]);
        $site = PointDeVente::create(['entreprise_id' => $entreprise->id, 'nom' => 'Magasin', 'ville' => 'Abidjan', 'commune' => 'Cocody']);
        $admin = Utilisateur::create([
            'nom' => 'Kouadio', 'prenom' => 'Lewis', 'email' => 'lewis-paiement@exemple.ci',
            'password' => bcrypt('secret-de-test'), 'role' => 'admin', 'statut' => 'actif',
            'entreprise_id' => $entreprise->id, 'point_de_vente_id' => $site->id,
        ]);
        // 3 999,99 F HT à 18 % : 4 719,9882 F, soit 4 719,99 F au centime.
        $this->produit = Produit::create([
            'entreprise_id' => $entreprise->id, 'reference' => 'SRV', 'nom' => 'Conseil', 'type' => 'service',
            'unite' => 'u', 'prix_achat' => 0, 'prix_vente' => 3999.99, 'taux_tva' => 18,
        ]);
        $this->client = Client::create(['entreprise_id' => $entreprise->id, 'nom' => 'Chocolaterie Baoulé']);

        $this->actingAs($admin)->withSession(['point_de_vente_actif_id' => $site->id, 'point_de_vente_actif_nom' => $site->nom]);
    }

    private function vendre(?string $paye)
    {
        return $this->post(route('admin.ventes.enregistrer'), array_filter([
            'client_id' => $this->client->id, 'date_vente' => now()->toDateString(),
            'mode_paiement' => 'Caisse', 'etape' => 'Facture', 'montant_paye' => $paye,
            'articles' => [['produit_id' => $this->produit->id, 'quantite' => 1, 'prix_unitaire' => 3999.99, 'unite' => 'u']],
        ], fn ($v) => $v !== null));
    }

    public function test_le_format_des_montants(): void
    {
        $this->assertSame('4 719,99', AppServiceProvider::montant(4719.99));
        $this->assertSame('4 720', AppServiceProvider::montant(4720));
        $this->assertSame('0,50', AppServiceProvider::montant(0.5));
        // L'imprécision du flottant au-delà du centime ne se montre pas.
        $this->assertSame('4 719,99', AppServiceProvider::montant(4719.9899999999));
    }

    public function test_4_719_99_est_accepte_et_solde_la_facture(): void
    {
        $this->vendre('4719.99')->assertSessionHasNoErrors();

        $vente = Vente::latest('id')->firstOrFail();
        $this->assertSame('Payé', $vente->statut);
        $this->assertEqualsWithDelta(4719.99, (float) TresorerieJournal::where('reference_document', $vente->numero_facture)->sum('montant_entree'), 0.001);
    }

    public function test_un_centime_de_trop_est_refuse_avec_un_message_au_centime(): void
    {
        $this->vendre('4720')
            ->assertSessionHasErrors(['montant_paye' => 'Le montant payé ne peut pas dépasser le montant total à payer de 4 719,99 F CFA.']);

        $this->assertSame(0, Vente::count());
    }

    public function test_un_paiement_partiel_se_solde_exactement(): void
    {
        $this->vendre('1000.50')->assertSessionHasNoErrors();
        $vente = Vente::latest('id')->firstOrFail();
        $this->assertSame('Avance', $vente->statut);
        $this->assertEqualsWithDelta(3719.49, $vente->resteAPayer(), 0.001);

        // Le reste se règle à l'écran des créances, au centime près.
        $this->post(route('admin.comptabilite.enregistrer_reglement'), [
            'type' => 'client', 'tier_id' => $this->client->id, 'numero_facture' => $vente->numero_facture,
            'montant' => '3719.49', 'mode_paiement' => 'Caisse', 'date_operation' => now()->toDateString(),
        ])->assertSessionHasNoErrors()->assertRedirect();

        $vente->refresh();
        $this->assertSame('Payé', $vente->statut);
        $this->assertEqualsWithDelta(0.0, $vente->resteAPayer(), 0.001);
        $this->assertEqualsWithDelta(4719.99, (float) TresorerieJournal::where('reference_document', $vente->numero_facture)->sum('montant_entree'), 0.001);
    }

    public function test_trois_decimales_sont_refusees(): void
    {
        $this->vendre('100.555')->assertSessionHasErrors('montant_paye');
    }

    public function test_l_ecran_de_vente_saisit_et_affiche_les_centimes(): void
    {
        $this->get(route('admin.ventes.nouvelle'))->assertOk()
            ->assertSee('id="montantPayeInput" class="form-control" placeholder="Saisir le montant reçu / payé" min="0" step="0.01"', false)
            ->assertSee('3 999,99 F', false)
            ->assertDontSee('format(Math.round(n))', false);
    }
}
