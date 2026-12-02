<?php

namespace Tests\Feature;

use App\Modules\Admin\Modeles\Client;
use App\Modules\Admin\Modeles\CodeJournal;
use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Admin\Modeles\Vente;
use App\Modules\Admin\Modeles\VenteDetail;
use App\Modules\Admin\Services\FneService;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * 02/12/2026 (propriétaire) : une vente « Banque : SGBCI » en chèque partait
 * à la DGI en `cash` — certifiée « Espèces », avec un timbre. Le moyen choisi
 * après la banque est celui que la DGI doit recevoir.
 */
class FneModeBancaireTest extends TestCase
{
    use RefreshDatabase;

    private Entreprise $e;
    private PointDeVente $site;
    private Utilisateur $admin;
    private CodeJournal $banque;

    protected function setUp(): void
    {
        parent::setUp();
        config(['selflow.fne_api_url_sandbox' => 'https://fne-sandbox.test', 'selflow.fne_api_url_production' => 'https://fne.test']);
        $this->e = Entreprise::create(['nom' => 'DC TEST CGA', 'ncc' => '9606123E', 'regime_imposition' => 'RNI', 'timbre_quittance' => true,
            'modules_actifs' => ['principal', 'ventes', 'tiers', 'produits']]);
        $this->site = PointDeVente::create(['entreprise_id' => $this->e->id, 'nom' => 'Siège', 'ville' => 'Abidjan', 'commune' => 'Cocody', 'statut' => 'Ouvert']);
        $this->admin = Utilisateur::create(['nom' => 'A', 'prenom' => 'B', 'email' => 'banque@exemple.ci', 'password' => bcrypt('x-secret'),
            'role' => 'admin', 'statut' => 'actif', 'entreprise_id' => $this->e->id, 'point_de_vente_id' => $this->site->id]);
        $this->banque = CodeJournal::create(['entreprise_id' => $this->e->id, 'code' => 'BQ', 'intitule' => 'SGBCI', 'type' => 'Banque', 'compte' => '521100']);
        Http::fake(['*' => Http::response(['ncc' => '9606123E', 'reference' => '9606123E26000000001', 'token' => 'https://fne.test/v/1',
            'warning' => false, 'balance_sticker' => 100, 'invoice' => ['id' => 'x', 'items' => []]], 200)]);
    }

    private function paymentMethodPour(array $attributs): string
    {
        $vente = Vente::create(array_merge(['point_de_vente_id' => $this->site->id, 'numero_facture' => 'FV-' . uniqid(), 'date_vente' => now()->toDateString(),
            'montant_ht' => 20000, 'montant_tva' => 0, 'montant_ttc' => 20000, 'etape' => 'Facture'], $attributs));
        VenteDetail::create(['vente_id' => $vente->id, 'libelle_virtuel' => 'Honoraires', 'quantite' => 1, 'unite' => 'Unité', 'prix_unitaire' => 20000,
            'montant_tva' => 0, 'montant_ttc' => 20000]);
        $this->e->fneCredential()->firstOrCreate([], ['cle_reelle' => 'cle-de-test', 'statut' => 'validee']);
        FneService::normaliserFacture($vente->fresh());

        return json_decode(collect(Http::recorded())->last()[0]->body(), true)['paymentMethod'];
    }

    public function test_la_banque_choisie_transmet_le_moyen_et_jamais_des_especes(): void
    {
        $this->assertSame('check', $this->paymentMethodPour(['mode_paiement' => 'Banque : SGBCI', 'moyen_bancaire' => 'cheque']));
        $this->assertSame('transfer', $this->paymentMethodPour(['mode_paiement' => 'Banque : SGBCI', 'moyen_bancaire' => 'virement']));
        $this->assertSame('card', $this->paymentMethodPour(['mode_paiement' => 'Banque : SGBCI', 'moyen_bancaire' => 'carte']));
        $this->assertSame('transfer', $this->paymentMethodPour(['mode_paiement' => 'Banque : SGBCI']));
        $this->assertSame('check', $this->paymentMethodPour(['mode_paiement' => 'Banque', 'moyen_bancaire' => 'cheque']));
        $this->assertSame('mobile-money', $this->paymentMethodPour(['mode_paiement' => 'Mobile Money : Wave']));
        $this->assertSame('cash', $this->paymentMethodPour(['mode_paiement' => 'Caisse']));
    }

    public function test_la_correction_fait_l_avoir_puis_la_facture_a_terme(): void
    {
        $client = Client::create(['entreprise_id' => $this->e->id, 'nom' => 'ORANGE CI']);
        $garde = Client::create(['entreprise_id' => $this->e->id, 'nom' => 'B-HOME SARL']);
        $this->e->fneCredential()->firstOrCreate([], ['cle_reelle' => 'cle-de-test', 'statut' => 'validee']);
        foreach ([[$client, 'F-A'], [$garde, 'F-B']] as [$c, $num]) {
            $v = Vente::create(['point_de_vente_id' => $this->site->id, 'client_id' => $c->id, 'numero_facture' => $num, 'date_vente' => '2026-11-30',
                'mode_paiement' => 'Banque : SGBCI', 'moyen_bancaire' => 'virement', 'montant_ht' => 250000, 'montant_tva' => 45000, 'montant_ttc' => 295000, 'etape' => 'Facture', 'statut' => 'Payé',
                'normalise' => true, 'fne_invoice_id' => 'uuid-' . $num, 'numero_fne' => '9606123E2600000000' . $num[2], 'autres_mentions' => 'Facture du mois de novembre 2026', 'fne_timbre_fiscal' => 500]);
            VenteDetail::create(['vente_id' => $v->id, 'libelle_virtuel' => "Honoraire d'assistance du mois de novembre 2026", 'quantite' => 1, 'unite' => 'Unité',
                'prix_unitaire' => 250000, 'montant_tva' => 45000, 'montant_ttc' => 295000, 'fne_invoice_item_id' => 'item-' . $num]);
        }

        $this->artisan('selflow:corriger-paiement-duplicatas', ['--entreprise' => 'DC TEST CGA', '--depuis' => now()->subDay()->toDateString(), '--appliquer' => true])
            ->assertSuccessful();

        $avoir = Vente::where('type_facture', 'avoir')->firstOrFail();
        $this->assertSame(Vente::where('numero_facture', 'F-A')->value('id'), $avoir->parent_id);
        $this->assertTrue((bool) $avoir->normalise);
        $this->assertSame(0, Vente::where('type_facture', 'avoir')->where('parent_id', Vente::where('numero_facture', 'F-B')->value('id'))->count());

        $nouvelle = Vente::where('client_id', $client->id)->where('id', '>', $avoir->id)->where(fn ($q) => $q->whereNull('type_facture')->orWhere('type_facture', '!=', 'avoir'))->firstOrFail();
        // « À terme » par défaut (propriétaire, 02/12/2026).
        $this->assertSame('Crédit', $nouvelle->mode_paiement);
        $this->assertSame('Crédit', $nouvelle->statut);
        $this->assertEquals(0, (float) $nouvelle->timbre_quittance);
        $this->assertSame('2026-11-30', $nouvelle->date_vente->toDateString());
        $this->assertSame('Facture du mois de novembre 2026', $nouvelle->autres_mentions);
        $this->assertEquals(295000, (float) $nouvelle->montant_ttc);
        $this->assertTrue((bool) $nouvelle->normalise);
        $this->assertSame('deferred', json_decode(collect(Http::recorded())->last()[0]->body(), true)['paymentMethod']);
    }
}
