<?php

namespace Tests\Feature;

use App\Modules\Admin\Modeles\Client;
use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Admin\Modeles\Vente;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 15/12/2026 : les clients sans NCC sont rangés sous « Client divers », leur
 * nom restant sur la facture. On voit ces noms, et on en choisit un sur une
 * nouvelle vente.
 */
class NomsDesClientsDiversTest extends TestCase
{
    use RefreshDatabase;

    private Entreprise $e;
    private PointDeVente $site;
    private Utilisateur $admin;
    private Client $divers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->e = Entreprise::create(['nom' => 'B-HOME SARL', 'modules_actifs' => ['principal', 'ventes', 'tiers', 'produits']]);
        $this->site = PointDeVente::create(['entreprise_id' => $this->e->id, 'nom' => 'B-HOME CITE DES CADRES', 'ville' => 'Abidjan', 'commune' => 'Cocody']);
        $this->admin = Utilisateur::create(['nom' => 'P', 'prenom' => 'C', 'email' => 'bhome@exemple.ci', 'password' => bcrypt('x'), 'role' => 'admin',
            'statut' => 'actif', 'entreprise_id' => $this->e->id, 'point_de_vente_id' => $this->site->id]);
        $this->divers = Client::divers($this->e);
        Vente::create(['point_de_vente_id' => $this->site->id, 'client_id' => $this->divers->id, 'numero_facture' => 'VTE-1', 'date_vente' => '2026-04-08',
            'mode_paiement' => 'Banque', 'montant_ht' => 2500000, 'montant_tva' => 0, 'montant_ttc' => 2500000, 'etape' => 'Facture', 'statut' => 'Payé'])
            ->forceFill(['nom_client_origine' => 'Boulay Beach ressort'])->save();
    }

    private function moi(): self
    {
        $this->actingAs($this->admin)->withSession(['point_de_vente_actif_id' => $this->site->id]);

        return $this;
    }

    public function test_les_noms_factures_sous_client_divers_se_voient(): void
    {
        $this->assertSame(['Boulay Beach ressort'], Client::nomsDivers($this->e->id)->pluck('nom')->all());
        $this->moi()->get(route('admin.clients.index'))->assertOk()->assertSee('Voir les noms');
        $this->moi()->get(route('admin.clients.noms_divers', ['q' => 'boulay']))->assertOk()->assertSee('Boulay Beach ressort');
    }

    public function test_une_vente_a_un_client_divers_garde_le_nom_choisi_et_l_imprime(): void
    {
        $this->moi()->get(route('admin.ventes.nouvelle'))->assertOk()->assertSee('Choisir un nom')->assertSee('Boulay Beach ressort');

        $this->moi()->post(route('admin.ventes.enregistrer'), [
            'client_id' => $this->divers->id, 'nom_client_origine' => 'Boulay Beach ressort', 'date_vente' => now()->toDateString(),
            'mode_paiement' => 'Crédit', 'etape' => 'Facture',
            'articles' => [['libelle_virtuel' => 'Maintenance du module', 'quantite' => 1, 'prix_unitaire' => 100000, 'ajouter_catalogue' => '0']],
        ])->assertSessionHasNoErrors();

        $vente = Vente::latest('id')->firstOrFail();
        $this->assertSame('Boulay Beach ressort', $vente->nom_client_origine);
        $this->assertSame('Boulay Beach ressort', $vente->nomDuClient());
        $this->moi()->get(route('admin.ventes.imprimer', $vente))->assertOk()->assertSee('Boulay Beach ressort', false);
    }
}
