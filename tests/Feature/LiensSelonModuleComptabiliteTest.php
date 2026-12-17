<?php

namespace Tests\Feature;

use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ANO-SF-02 (cahier de tests du 17/12/2026) : le lien « Voir les pièces
 * refusées » des paramètres s'affichait toujours, alors que la page exige le
 * module Comptabilité (`modules:comptabilite`) : une entreprise sans ce module
 * prenait un 403. Même écart pour « Solde & journal » et « Moyens de
 * paiement » dans la barre latérale.
 *
 * Le lien suit maintenant la règle de la route, et le refus, s'il arrive par
 * une adresse tapée, dit en clair quel module manque.
 */
class LiensSelonModuleComptabiliteTest extends TestCase
{
    use RefreshDatabase;

    private function admin(array $modules): Utilisateur
    {
        $entreprise = Entreprise::create([
            'nom' => 'MODULES ' . count($modules), 'regime_imposition' => 'TEE', 'adresse' => 'Riviera II',
            'rccm' => 'CI-ABJ-2018-B-31734', 'ncc' => '1864699A', 'gerant_fonction' => 'Gérant',
            'secteur_activite' => ['Commerce'], 'modules_actifs' => $modules,
        ]);
        $site = PointDeVente::create(['entreprise_id' => $entreprise->id, 'nom' => 'Site', 'ville' => 'Abidjan', 'commune' => 'Marcory']);
        $admin = Utilisateur::create([
            'nom' => 'Kouadio', 'prenom' => 'Lewis', 'email' => 'lewis' . count($modules) . '@exemple.ci',
            'password' => bcrypt('secret-de-test'), 'role' => 'admin',
            'entreprise_id' => $entreprise->id, 'point_de_vente_id' => $site->id,
        ]);
        $this->actingAs($admin)->withSession(['point_de_vente_actif_id' => $site->id]);

        return $admin;
    }

    public function test_sans_le_module_comptabilite_aucun_lien_ne_mene_a_un_refus(): void
    {
        $this->admin(['principal', 'ventes', 'achats', 'produits', 'tiers', 'points_de_vente', 'rapports']);

        $page = $this->get(route('admin.entreprise.parametres'))->assertOk();
        $page->assertDontSee(route('admin.fne.rejets'), false);
        $page->assertSee('qui n\'est pas activé pour votre entreprise', false);
        $page->assertDontSee(route('admin.tresorerie.journal'), false);
        $page->assertDontSee(route('admin.tresorerie.moyens_paiement'), false);

        // La protection reste côté serveur : l'adresse tapée est refusée, en clair.
        $refus = $this->get(route('admin.fne.rejets'))->assertForbidden();
        $refus->assertSee('fait partie du module « Comptabilité »', false);
        $refus->assertSee('souscription', false);
        $this->get(route('admin.tresorerie.journal'))->assertForbidden();
        $this->get(route('admin.tresorerie.moyens_paiement'))->assertForbidden();
    }

    public function test_avec_le_module_comptabilite_les_liens_restent_et_s_ouvrent(): void
    {
        $this->admin(['principal', 'ventes', 'achats', 'produits', 'tiers', 'points_de_vente', 'rapports', 'comptabilite']);

        $page = $this->get(route('admin.entreprise.parametres'))->assertOk();
        $page->assertSee(route('admin.fne.rejets'), false);
        $page->assertSee(route('admin.tresorerie.journal'), false);

        $this->get(route('admin.fne.rejets'))->assertOk();
        $this->get(route('admin.tresorerie.journal'))->assertOk();
    }

    public function test_un_refus_d_habilitation_garde_son_message(): void
    {
        $this->get('/')->assertOk();
        $vue = view('errors.403', ['exception' => new \Symfony\Component\HttpKernel\Exception\HttpException(403, 'Accès refusé. Vous ne disposez pas de l\'habilitation requise pour cette page.')])->render();
        $this->assertStringContainsString('accorder ce droit', $vue);
        $this->assertStringNotContainsString('souscription', $vue);
    }
}
