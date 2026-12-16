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
        config(['selflow.portail_fne.normalisation_robot.actif' => true, 'selflow.portail_fne.normalisation_robot.mode' => 'sauvegarder',
            'selflow.portail_fne.normalisation_robot.portail' => 'production']);
        $this->e = Entreprise::create(['nom' => 'Robot SARL', 'modules_actifs' => ['principal', 'ventes', 'tiers', 'produits']]);
        $this->site = PointDeVente::create(['entreprise_id' => $this->e->id, 'nom' => 'Siège', 'ville' => 'Abidjan', 'commune' => 'Cocody']);
        $this->admin = Utilisateur::create(['nom' => 'A', 'prenom' => 'B', 'email' => 'robot@exemple.ci', 'password' => bcrypt('x-secret'),
            'role' => 'admin', 'statut' => 'actif', 'entreprise_id' => $this->e->id, 'point_de_vente_id' => $this->site->id]);
        FneCredential::create(['entreprise_id' => $this->e->id, 'ncc_associe' => '1864699A', 'telechargement_actif' => true, 'acces_mot_de_passe' => 'secret-portail',
            'route_normalisation' => 'robot', 'portail_normalisation_robot' => 'production', 'mode_normalisation_robot' => 'sauvegarder']);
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
        // Route robot : un seul « Normaliser », celui du robot (02/12/2026).
        $this->actingAs($this->admin)->get(route('admin.ventes.factures'))->assertOk()
            ->assertSee('/normaliser-robot', false)->assertDontSee('/ventes/' . $vente->id . '/normaliser"', false);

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
        $this->actingAs($this->admin)->get(route('admin.ventes.factures'))->assertOk()->assertSee('Relancer')->assertSee('Le portail affiche un total TTC');
        @unlink(NormalisationParRobotService::dossier('demandes/1864699A') . '/' . $demande->id . '.json');
    }

    /** 01/12/2026 : deux routes, une seule active ; l'API par défaut. */
    public function test_la_route_api_par_defaut_coupe_le_robot_et_inversement(): void
    {
        $acces = FneCredential::where('entreprise_id', $this->e->id)->first();
        $acces->update(['route_normalisation' => 'api']);
        $this->assertNull(NormalisationParRobotService::accesPour($this->e->fresh()), 'Route API : pas de robot.');
        $this->actingAs($this->admin)->get(route('admin.ventes.factures'))->assertOk()->assertDontSee('/normaliser-robot', false);

        // Route robot : la vente qui partirait à l'API part au robot.
        $acces->update(['route_normalisation' => 'robot']);
        $vente = $this->vente();
        \App\Jobs\NormaliserFactureFne::dispatchSync($vente);
        $this->assertSame(1, NormalisationRobot::where('vente_id', $vente->id)->where('statut', 'en_attente')->count(), 'Confiée au robot, l\'API n\'est pas appelée.');
        $this->assertFalse((bool) $vente->fresh()->normalise);
        foreach (NormalisationRobot::all() as $d) { @unlink(NormalisationParRobotService::dossier('demandes/1864699A') . '/' . $d->id . '.json'); }
    }

    public function test_le_superadmin_choisit_la_route_et_le_portail_du_robot(): void
    {
        $sa = Utilisateur::create(['nom' => 'S', 'prenom' => 'A', 'email' => 'sa-robot@exemple.ci', 'password' => bcrypt('x-secret'), 'role' => 'superadmin', 'statut' => 'actif']);
        $sa->forceFill(['habilitations' => ['gestion_fne']])->save();
        $acces = FneCredential::where('entreprise_id', $this->e->id)->first();
        $acces->update(['route_normalisation' => 'api', 'portail_normalisation_robot' => 'test']);

        $this->actingAs($sa)->get(route('superadmin.fne.index'))->assertOk()->assertSee('Normalisation');
        $this->actingAs($sa)->post(route('superadmin.fne.route_normalisation', $this->e), ['route_normalisation' => 'robot'])->assertSessionHas('success');
        $this->assertSame('robot', $acces->fresh()->route_normalisation);
        $this->assertSame('test', $acces->fresh()->portail_normalisation_robot, 'Le test par défaut.');

        $this->actingAs($sa)->post(route('superadmin.fne.route_normalisation', $this->e), ['route_normalisation' => 'robot', 'portail_normalisation_robot' => 'production', 'mot_de_passe' => 'x-secret'])->assertSessionHas('success');
        $this->assertSame('production', $acces->fresh()->portail_normalisation_robot);

        $this->actingAs($sa)->post(route('superadmin.fne.route_normalisation', $this->e), ['route_normalisation' => 'api'])->assertSessionHas('success');
        $this->assertSame('api', $acces->fresh()->route_normalisation);

        // Sans téléchargement, le robot est refusé ; le couper ramène l'API.
        $acces->update(['route_normalisation' => 'robot']);
        $this->actingAs($sa)->post(route('superadmin.fne.telechargement', $this->e), ['telechargement_actif' => '0']);
        $this->assertSame('api', $acces->fresh()->route_normalisation);
        $this->actingAs($sa)->post(route('superadmin.fne.route_normalisation', $this->e), ['route_normalisation' => 'robot'])->assertSessionHas('error');
    }

    /** 01/12/2026 : sur le portail de test, la facture revient dans Selflow comme avec la clé de test de l'API. */
    public function test_sur_le_portail_de_test_la_facture_revient_normalisee(): void
    {
        FneCredential::where('entreprise_id', $this->e->id)->first()->update(['portail_normalisation_robot' => 'test', 'mode_normalisation_robot' => 'generer']);
        $vente = $this->vente();
        $demande = NormalisationParRobotService::demander($vente, $this->admin->id);
        $this->assertSame('test', $demande->portail);
        $this->assertSame('generer', $demande->mode, 'Le geste choisi pour l\'entreprise.');

        NormalisationParRobotService::enregistrerResultat($demande, ['statut' => 'generee', 'reference' => '1864699A26000000999']);
        $this->assertTrue((bool) $vente->fresh()->normalise);
        $this->assertSame('1864699A26000000999', $vente->fresh()->numero_fne);
        @unlink(NormalisationParRobotService::dossier('demandes/1864699A') . '/' . $demande->id . '.json');
    }

    public function test_l_avoir_client_part_au_robot_avec_sa_facture_d_origine(): void
    {
        $facture = $this->vente();
        $facture->forceFill(['normalise' => true, 'numero_fne' => '1864699A26000000123'])->saveQuietly();
        $avoir = Vente::create(['point_de_vente_id' => $this->site->id, 'client_id' => $facture->client_id, 'numero_facture' => 'AV-1', 'date_vente' => now()->toDateString(),
            'mode_paiement' => 'Crédit', 'montant_ht' => 204082, 'montant_tva' => 0, 'montant_ttc' => 204082, 'etape' => 'Facture', 'statut' => 'Payé',
            'type_facture' => 'avoir', 'parent_id' => $facture->id, 'raison_avoir' => 'Erreur de mois']);
        $demande = NormalisationParRobotService::demander($avoir, $this->admin->id);
        $f = json_decode(file_get_contents(NormalisationParRobotService::dossier('demandes/1864699A') . '/' . $demande->id . '.json'), true);
        $this->assertSame('avoir', $f['document']);
        $this->assertSame('1864699A26000000123', $f['facture_origine']);
        $this->assertSame('Erreur de mois', $f['raison']);
        @unlink(NormalisationParRobotService::dossier('demandes/1864699A') . '/' . $demande->id . '.json');
    }

    public function test_le_bordereau_d_achat_part_au_robot_et_revient_certifie(): void
    {
        $f = \App\Modules\Admin\Modeles\Fournisseur::create(['entreprise_id' => $this->e->id, 'nom' => 'Planteur Kouamé']);
        $achat = \App\Modules\Admin\Modeles\Achat::create(['point_de_vente_id' => $this->site->id, 'fournisseur_id' => $f->id, 'numero_facture' => 'BAPA-1',
            'date_achat' => now()->toDateString(), 'mode_paiement' => 'Espèces', 'montant_ht' => 50000, 'montant_tva' => 0, 'montant_ttc' => 50000,
            'etape' => 'Facture', 'statut' => 'Payé', 'type_facture' => 'bapa']);
        $achat->details()->create(['libelle_virtuel' => 'Cacao', 'quantite' => 100, 'unite' => 'kg', 'prix_unitaire' => 500, 'montant_tva' => 0, 'montant_ttc' => 50000]);

        \App\Jobs\NormaliserAchatBapaJob::dispatchSync($achat);
        $demande = NormalisationRobot::where('achat_id', $achat->id)->firstOrFail();
        $this->assertSame('bapa', $demande->document);
        $fichier = NormalisationParRobotService::dossier('demandes/1864699A') . '/' . $demande->id . '.json';
        $this->assertSame('Planteur Kouamé', json_decode(file_get_contents($fichier), true)['client']['nom']);

        NormalisationParRobotService::enregistrerResultat($demande, ['statut' => 'generee', 'reference' => '1864699A26000000555']);
        $this->assertTrue((bool) $achat->fresh()->normalise);
        $this->assertSame('1864699A26000000555', $achat->fresh()->numero_fne);
        @unlink($fichier);
    }

    public function test_passer_le_robot_en_production_demande_le_mot_de_passe_et_purge_le_test(): void
    {
        $sa = Utilisateur::create(['nom' => 'S', 'prenom' => 'A', 'email' => 'sa-prod@exemple.ci', 'password' => bcrypt('mdp-super'), 'role' => 'superadmin', 'statut' => 'actif']);
        $sa->forceFill(['habilitations' => ['gestion_fne']])->save();
        $acces = FneCredential::where('entreprise_id', $this->e->id)->first();
        $acces->update(['portail_normalisation_robot' => 'test']);
        $vente = $this->vente();

        $this->actingAs($sa)->post(route('superadmin.fne.route_normalisation', $this->e), ['route_normalisation' => 'robot', 'portail_normalisation_robot' => 'production'])->assertSessionHas('error');
        $this->assertNotNull(Vente::find($vente->id), 'Sans mot de passe, rien ne change.');

        $this->actingAs($sa)->post(route('superadmin.fne.route_normalisation', $this->e), [
            'route_normalisation' => 'robot', 'portail_normalisation_robot' => 'production', 'mode_normalisation_robot' => 'generer', 'mot_de_passe' => 'mdp-super',
        ])->assertSessionHas('success');
        $this->assertSame('production', $acces->fresh()->portail_normalisation_robot);
        $this->assertSame('generer', $acces->fresh()->mode_normalisation_robot);
        $this->assertNull(Vente::withoutGlobalScopes()->find($vente->id), 'Les factures de test sont purgées.');
    }
}
