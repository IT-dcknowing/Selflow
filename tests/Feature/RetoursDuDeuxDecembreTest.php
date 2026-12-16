<?php

namespace Tests\Feature;

use App\Modules\Admin\Controleurs\FneDashboardControleur;
use App\Modules\Admin\Modeles\BrouillonVente;
use App\Modules\Admin\Modeles\Client;
use App\Modules\Admin\Modeles\CodeJournal;
use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\NormalisationRobot;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Admin\Modeles\Vente;
use App\Modules\Admin\Modeles\VenteDetail;
use App\Modules\Admin\Services\NormalisationParRobotService;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** 02/12/2026 : TVA et timbre du registre, n° FNE court, duplicata en banque, robot sans réponse. */
class RetoursDuDeuxDecembreTest extends TestCase
{
    use RefreshDatabase;

    private Entreprise $e;
    private PointDeVente $site;
    private Utilisateur $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->e = Entreprise::create(['nom' => 'Retours SARL', 'modules_actifs' => ['principal', 'ventes', 'achats', 'comptabilite', 'tiers', 'produits']]);
        $this->site = PointDeVente::create(['entreprise_id' => $this->e->id, 'nom' => 'Siège', 'ville' => 'Abidjan', 'commune' => 'Cocody']);
        $this->admin = Utilisateur::create(['nom' => 'A', 'prenom' => 'B', 'email' => 'retours@exemple.ci', 'password' => bcrypt('x-secret'),
            'role' => 'admin', 'statut' => 'actif', 'entreprise_id' => $this->e->id, 'point_de_vente_id' => $this->site->id]);
    }

    public function test_la_tva_du_registre_vient_des_lignes_et_le_timbre_a_sa_colonne(): void
    {
        // En-tête intégré du portail : « taxes » = timbre, aucune TVA.
        $vente = Vente::create(['point_de_vente_id' => $this->site->id, 'numero_facture' => 'F-1', 'date_vente' => now()->toDateString(),
            'mode_paiement' => 'Espèces', 'montant_ht' => 270000, 'montant_tva' => 500, 'montant_ttc' => 270000, 'etape' => 'Facture',
            'statut' => 'Payé', 'normalise' => true, 'numero_fne' => '1864699A26000000012', 'fne_timbre_fiscal' => 500]);
        VenteDetail::create(['vente_id' => $vente->id, 'libelle_virtuel' => 'Honoraires', 'quantite' => 1, 'prix_unitaire' => 270000,
            'montant_tva' => 0, 'montant_ttc' => 270000]);

        $this->assertSame(0.0, FneDashboardControleur::tvaDeLaVente($vente->fresh()));

        $reponse = $this->actingAs($this->admin)->getJson(route('admin.fne.factures.donnees', ['flux' => 'ventes', 'categorie' => 'emis']))->assertOk();
        $ligne = collect($reponse->json('documents'))->firstWhere('id', $vente->id);
        $this->assertEquals(0, $ligne['tva']);
        $this->assertEquals(500, $ligne['timbre']);
        $this->assertSame('26000000012', $ligne['num_fne_court']);
    }

    public function test_le_numero_fne_perd_le_ncc_et_s_affiche_sous_le_numero_de_saisie(): void
    {
        $this->assertSame('26000000012', FneDashboardControleur::numeroFneCourt('1864699A26000000012'));
        $this->assertNull(FneDashboardControleur::numeroFneCourt(null));

        Vente::create(['point_de_vente_id' => $this->site->id, 'numero_facture' => 'FAC-0007', 'date_vente' => now()->toDateString(),
            'mode_paiement' => 'Caisse', 'montant_ht' => 1000, 'montant_tva' => 0, 'montant_ttc' => 1000, 'etape' => 'Facture',
            'statut' => 'Payé', 'normalise' => true, 'numero_fne' => '1864699A26000000099']);
        $this->actingAs($this->admin)->withSession(['point_de_vente_actif_id' => $this->site->id])
            ->get(route('admin.ventes.factures'))->assertOk()->assertSee('FAC-0007')->assertSee('26000000099')->assertSee('Plein écran');
    }

    public function test_un_brouillon_au_mode_enregistre_par_la_vente_reste_en_banque(): void
    {
        CodeJournal::create(['entreprise_id' => $this->e->id, 'code' => 'BQ', 'intitule' => 'SGBCI', 'type' => 'Banque', 'compte' => '521100']);
        $client = Client::create(['entreprise_id' => $this->e->id, 'nom' => 'ORANGE CI']);
        BrouillonVente::create(['entreprise_id' => $this->e->id, 'point_de_vente_id' => $this->site->id, 'utilisateur_id' => $this->admin->id,
            'libelle' => 'ORANGE CI', 'total' => 100000, 'lignes' => 1, 'donnees' => [
                'client_id' => $client->id, 'date_vente' => '2026-11-30', 'mode_paiement' => 'Banque : virement',
                'panier' => ['v_1' => ['nom' => 'Honoraires', 'prix' => 100000, 'qte' => 1, 'unite' => 'Unité', 'tva' => 0, 'remise_taux' => 0, 'isVirtual' => true]],
            ]]);

        $this->actingAs($this->admin)->withSession(['point_de_vente_actif_id' => $this->site->id])
            ->post(route('admin.ventes.brouillons.facturer_lot'), ['tous' => 1])->assertSessionHas('succes');
        $vente = Vente::latest('id')->firstOrFail();
        $this->assertSame('Banque : SGBCI', $vente->mode_paiement);
        $this->assertSame('virement', $vente->moyen_bancaire);
    }

    public function test_une_demande_sans_reponse_passe_en_echec_et_sort_de_la_file(): void
    {
        $vente = Vente::create(['point_de_vente_id' => $this->site->id, 'numero_facture' => 'F-9', 'date_vente' => now()->toDateString(),
            'mode_paiement' => 'Caisse', 'montant_ht' => 1000, 'montant_tva' => 0, 'montant_ttc' => 1000, 'etape' => 'Facture', 'statut' => 'Payé']);
        $vieille = NormalisationRobot::create(['entreprise_id' => $this->e->id, 'vente_id' => $vente->id, 'document' => 'facture', 'login' => '1864699A',
            'mode' => 'generer', 'portail' => 'test', 'statut' => 'en_attente']);
        $vieille->forceFill(['created_at' => now()->subMinutes(25)])->save();
        $recente = NormalisationRobot::create(['entreprise_id' => $this->e->id, 'vente_id' => $vente->id, 'document' => 'facture', 'login' => '1864699A',
            'mode' => 'generer', 'portail' => 'test', 'statut' => 'en_attente']);
        @unlink(NormalisationParRobotService::dossier('demandes/1864699A_TEST/traitees') . '/' . $vieille->id . '.json');
        $fichier = NormalisationParRobotService::dossier('demandes/1864699A_TEST') . '/' . $vieille->id . '.json';
        file_put_contents($fichier, '{}');

        $this->assertSame(1, NormalisationParRobotService::surveiller());
        $this->assertSame('echec', $vieille->fresh()->statut);
        $this->assertStringContainsString("n'a pas répondu", $vieille->fresh()->message);
        $this->assertFileDoesNotExist($fichier);
        $this->assertSame('en_attente', $recente->fresh()->statut);

        @unlink(NormalisationParRobotService::dossier('demandes/1864699A_TEST/traitees') . '/' . $vieille->id . '.json');
    }

    public function test_la_correction_des_duplicatas_retient_les_bonnes_factures_en_apercu(): void
    {
        foreach (['LA FABRIQUE SAS', 'ORANGE CI', 'B-HOME SARL'] as $n => $nom) {
            $client = Client::create(['entreprise_id' => $this->e->id, 'nom' => $nom]);
            Vente::create(['point_de_vente_id' => $this->site->id, 'client_id' => $client->id, 'numero_facture' => 'DUP-' . $n, 'date_vente' => '2026-11-30',
                'mode_paiement' => 'Espèces', 'montant_ht' => 1000, 'montant_tva' => 0, 'montant_ttc' => 1000, 'etape' => 'Facture',
                'statut' => 'Payé', 'normalise' => true, 'numero_fne' => '1864699A2600000000' . $n]);
        }

        $this->artisan('selflow:corriger-paiement-duplicatas', ['--entreprise' => 'Retours SARL', '--depuis' => now()->subDay()->toDateString()])
            ->expectsOutputToContain('1 facture(s)')
            ->expectsOutputToContain('Aperçu seulement')
            ->assertSuccessful();
        $this->assertSame(3, Vente::count());
    }

    public function test_le_controle_signale_une_facture_certifiee_en_especes_contre_selflow(): void
    {
        Vente::create(['point_de_vente_id' => $this->site->id, 'numero_facture' => 'VTE-CTRL-1', 'date_vente' => '2026-11-30',
            'mode_paiement' => 'Banque : SGBCI', 'montant_ht' => 150000, 'montant_tva' => 0, 'montant_ttc' => 150000, 'etape' => 'Facture',
            'statut' => 'Payé', 'normalise' => true, 'fne_montant_ttc' => 150500, 'fne_montant_tva' => 0, 'fne_timbre_fiscal' => 500]);

        $this->artisan('selflow:controler-factures-fne', ['--entreprise' => 'Retours SARL'])
            ->expectsOutputToContain('1 facture(s) avec un écart')
            ->assertSuccessful();
    }

    public function test_un_brouillon_d_une_entreprise_tee_garde_un_total_sans_tva(): void
    {
        $this->e->forceFill(['regime_imposition' => 'TEE'])->save();
        CodeJournal::create(['entreprise_id' => $this->e->id, 'code' => 'BQ', 'intitule' => 'Banque', 'type' => 'Banque', 'compte' => '521100']);
        $client = Client::create(['entreprise_id' => $this->e->id, 'nom' => 'A&I VENTURE']);
        BrouillonVente::create(['entreprise_id' => $this->e->id, 'point_de_vente_id' => $this->site->id, 'utilisateur_id' => $this->admin->id,
            'libelle' => 'A&I VENTURE', 'total' => 150000, 'lignes' => 1, 'donnees' => [
                'client_id' => $client->id, 'date_vente' => '2026-11-30', 'mode_paiement' => 'Banque', 'moyen_bancaire' => 'virement',
                'panier' => ['v_1' => ['nom' => "Honoraire d'assistance du mois de novembre 2026", 'prix' => 150000, 'qte' => 1, 'unite' => 'f CFA',
                    'tva' => 0, 'code_tva' => 'TVAD', 'remise_taux' => 0, 'isVirtual' => true]],
            ]]);

        $this->actingAs($this->admin)->withSession(['point_de_vente_actif_id' => $this->site->id])
            ->post(route('admin.ventes.brouillons.facturer_lot'), ['tous' => 1])->assertSessionHas('succes');
        $vente = Vente::latest('id')->firstOrFail();
        $this->assertEquals(0, (float) $vente->details->sum('montant_tva'));
        $this->assertEquals(0, (float) $vente->montant_tva);
        $this->assertEquals(150000, (float) $vente->montant_ttc);
    }

    public function test_le_recalage_remet_le_total_sur_les_lignes_et_l_encaissement_sur_le_du(): void
    {
        $this->e->forceFill(['regime_imposition' => 'TEE'])->save();
        $vente = Vente::create(['point_de_vente_id' => $this->site->id, 'numero_facture' => 'VTE-301126-098', 'date_vente' => '2026-11-30',
            'mode_paiement' => 'Banque : Banque', 'moyen_bancaire' => 'virement', 'montant_ht' => 150000, 'montant_tva' => 27000, 'montant_ttc' => 177000,
            'montant_recu' => 177000, 'etape' => 'Facture', 'statut' => 'Payé', 'normalise' => true, 'numero_fne' => '1864699A26000000169']);
        VenteDetail::create(['vente_id' => $vente->id, 'libelle_virtuel' => 'Honoraire', 'quantite' => 1, 'unite' => 'f CFA', 'prix_unitaire' => 150000,
            'montant_tva' => 0, 'montant_ttc' => 150000]);
        \App\Modules\Admin\Modeles\TresorerieJournal::create(['point_de_vente_id' => $this->site->id, 'date_operation' => '2026-11-30',
            'type_operation' => 'Encaissement', 'libelle' => 'Vente', 'mode_paiement' => 'Banque : Banque', 'montant_entree' => 177000, 'montant_sortie' => 0,
            'solde_resultat' => 177000, 'reference_document' => 'VTE-301126-098']);

        $this->artisan('selflow:recaler-totaux-ventes', ['--entreprise' => 'Retours SARL'])->expectsOutputToContain('1 vente(s) à recaler')->assertSuccessful();
        $this->assertEquals(27000, (float) $vente->fresh()->montant_tva);

        $this->artisan('selflow:recaler-totaux-ventes', ['--entreprise' => 'Retours SARL', '--appliquer' => true])->assertSuccessful();
        $vente->refresh();
        $this->assertEquals(0, (float) $vente->montant_tva);
        $this->assertEquals(150000, (float) $vente->montant_ttc);
        $this->assertEquals(150000, (float) $vente->montant_paye);
        $this->assertEquals(150000, (float) $vente->montant_recu);
        $this->assertSame('Payé', $vente->statut);
        $this->assertSame('1864699A26000000169', $vente->numero_fne);
    }

    public function test_le_releve_d_un_ncc_partage_va_a_l_entreprise_de_production(): void
    {
        $test = Entreprise::create(['nom' => 'DC-KNOWING Test', 'ncc' => '1864699A', 'modules_actifs' => ['principal']]);
        $prod = Entreprise::create(['nom' => 'DC-KNOWING CGA', 'ncc' => '1864699A', 'modules_actifs' => ['principal']]);
        \App\Modules\Admin\Modeles\FneCredential::create(['entreprise_id' => $prod->id, 'ncc_associe' => '1864699A', 'telechargement_actif' => true,
            'acces_mot_de_passe' => 'prod-secret', 'statut' => 'validee']);
        // L'entreprise de test, modifiée en dernier, ne prend plus le relevé de production.
        \App\Modules\Admin\Modeles\FneCredential::create(['entreprise_id' => $test->id, 'ncc_associe' => '1864699A', 'telechargement_actif' => true,
            'acces_mot_de_passe' => 'test-secret', 'statut' => 'en_attente', 'route_normalisation' => 'robot', 'portail_normalisation_robot' => 'test']);

        $this->assertSame($prod->id, \App\Modules\Admin\Services\EntreprisePortailFne::pour('1864699A')->id);
        $this->assertSame($prod->id, \App\Modules\Admin\Services\AdressePortailFne::pourLogin('1864699A')->entreprise_id);
        $this->assertSame('1864699A_TEST', NormalisationParRobotService::file('1864699A', 'test'));
        $this->assertSame('1864699A', NormalisationParRobotService::file('1864699A', 'production'));
    }
}
