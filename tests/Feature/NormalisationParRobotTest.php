<?php

namespace Tests\Feature;

use App\Modules\Admin\Modeles\Client;
use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\FneCredential;
use App\Modules\Admin\Modeles\NormalisationRobot;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Admin\Modeles\Vente;
use App\Modules\Admin\Services\NormalisationParRobotService;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** 30/11/2026 : la normalisation par le robot du portail FNE, côté Selflow. */
class NormalisationParRobotTest extends TestCase
{
    use RefreshDatabase;

    private Entreprise $e;
    private PointDeVente $site;
    private Utilisateur $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['selflow.portail_fne.normalisation_robot.actif' => true, 'selflow.portail_fne.normalisation_robot.mode' => 'sauvegarder']);
        $this->e = Entreprise::create(['nom' => 'Robot SARL', 'modules_actifs' => ['principal', 'ventes', 'tiers', 'produits']]);
        $this->site = PointDeVente::create(['entreprise_id' => $this->e->id, 'nom' => 'Siège', 'ville' => 'Abidjan', 'commune' => 'Cocody']);
        $this->admin = Utilisateur::create(['nom' => 'A', 'prenom' => 'B', 'email' => 'robot@exemple.ci', 'password' => bcrypt('x-secret'),
            'role' => 'admin', 'statut' => 'actif', 'entreprise_id' => $this->e->id, 'point_de_vente_id' => $this->site->id]);
        FneCredential::create(['entreprise_id' => $this->e->id, 'ncc_associe' => '1864699A', 'telechargement_actif' => true, 'acces_mot_de_passe' => 'secret-portail']);
    }

    private function vente(): Vente
    {
        $client = Client::create(['entreprise_id' => $this->e->id, 'nom' => 'B-HOME SARL', 'ncc' => '2201234K', 'telephone' => '0102030405']);
        $this->actingAs($this->admin)->withSession(['point_de_vente_actif_id' => $this->site->id])->post(route('admin.ventes.enregistrer'), [
            'client_id' => $client->id, 'date_vente' => now()->toDateString(), 'mode_paiement' => 'Crédit', 'etape' => 'Facture',
            'articles' => [['libelle_virtuel' => "Honoraire d'assistance du mois de novembre 2026", 'quantite' => 1, 'prix_unitaire' => 204082, 'ajouter_catalogue' => '0']],
        ]);

        return Vente::latest('id')->firstOrFail();
    }

    public function test_la_facture_part_au_robot_dans_les_termes_du_portail_et_revient_certifiee(): void
    {
        $vente = $this->vente();
        $this->actingAs($this->admin)->get(route('admin.ventes.factures'))->assertOk()->assertSee('Normaliser par le robot');

        $this->actingAs($this->admin)->post(route('admin.ventes.normaliser_robot', $vente))->assertSessionHas('succes');
        $demande = NormalisationRobot::firstOrFail();
        $this->assertSame('en_attente', $demande->statut);
        $this->assertSame('1864699A', $demande->login);

        $fichier = NormalisationParRobotService::dossier('demandes/1864699A') . '/' . $demande->id . '.json';
        $f = json_decode(file_get_contents($fichier), true);
        $this->assertSame('À terme', $f['mode_paiement']);
        $this->assertSame('B2B', $f['type_facturation']);
        $this->assertSame("Honoraire d'assistance du mois de novembre 2026", $f['articles'][0]['designation']);
        $this->assertEquals(204082, $f['articles'][0]['pu_ht']);
        $this->assertEquals((float) $vente->montant_ttc, $f['attendu']['total_ttc']);
        $this->assertSame('sauvegarder', $f['mode']);

        // Pas deux fois.
        $this->actingAs($this->admin)->post(route('admin.ventes.normaliser_robot', $vente))->assertSessionHas('error');

        // Le robot rend la facture certifiée.
        file_put_contents(NormalisationParRobotService::dossier('resultats') . '/' . $demande->id . '.json', json_encode([
            'demande_id' => $demande->id, 'vente_id' => $vente->id, 'statut' => 'generee', 'reference' => '1864699A26000000777', 'message' => 'Certifiée.',
        ]));
        $this->artisan('portail-fne:normaliser-robot --sans-lancer')->assertSuccessful();
        $this->assertSame('generee', $demande->fresh()->statut);
        $vente->refresh();
        $this->assertTrue((bool) $vente->normalise);
        $this->assertSame('1864699A26000000777', $vente->numero_fne);
        @unlink($fichier);
    }

    public function test_un_echec_ne_touche_pas_la_vente_et_le_robot_peut_etre_relance(): void
    {
        $vente = $this->vente();
        $demande = NormalisationParRobotService::demander($vente, $this->admin->id);
        NormalisationParRobotService::enregistrerResultat($demande, ['statut' => 'echec', 'message' => 'Le portail affiche un total TTC de 1 F, Selflow 204082 F : rien n\'est envoyé.']);

        $this->assertFalse((bool) $vente->fresh()->normalise);
        $this->actingAs($this->admin)->get(route('admin.ventes.factures'))->assertOk()->assertSee('Relancer le robot');
        @unlink(NormalisationParRobotService::dossier('demandes/1864699A') . '/' . $demande->id . '.json');
    }

    public function test_une_entreprise_avec_cle_d_api_ne_passe_pas_par_le_robot(): void
    {
        FneCredential::where('entreprise_id', $this->e->id)->first()->update(['cle_test' => 'cle']);
        $this->assertNull(NormalisationParRobotService::accesPour($this->e->fresh()));
    }
}
