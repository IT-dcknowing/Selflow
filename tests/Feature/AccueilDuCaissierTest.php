<?php

namespace Tests\Feature;

use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Authentification\Modeles\Utilisateur;
use App\Modules\Authentification\Regles\Habilitations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 08/12/2026 (Poissonnerie EDEN, point de vente farell) : un caissier sans le
 * droit « Tableau de bord » tombait sur « Accès refusé » dès la connexion, et
 * « Retour à l'accueil » l'y renvoyait. Il arrive désormais sur sa première
 * page ouverte.
 */
class AccueilDuCaissierTest extends TestCase
{
    use RefreshDatabase;

    private function caissier(array $habilitations): Utilisateur
    {
        $e = Entreprise::create(['nom' => 'Poissonnerie Test', 'modules_actifs' => ['principal', 'ventes', 'tiers', 'produits']]);
        $pdv = PointDeVente::create(['entreprise_id' => $e->id, 'nom' => 'farell', 'ville' => 'Abidjan', 'commune' => 'Yopougon']);

        return Utilisateur::create(['nom' => 'F', 'prenom' => 'C', 'email' => 'caisse' . uniqid() . '@exemple.ci', 'password' => bcrypt('secret-de-test'),
            'role' => 'caissier', 'statut' => 'actif', 'entreprise_id' => $e->id, 'point_de_vente_id' => $pdv->id, 'habilitations' => $habilitations]);
    }

    public function test_sans_tableau_de_bord_le_caissier_arrive_sur_la_nouvelle_vente(): void
    {
        $c = $this->caissier(['nouvelle_vente', 'factures_vente']);

        $this->assertSame(route('caissier.ventes.nouvelle'), Habilitations::accueil($c));
        $this->actingAs($c)->get(route('caissier.tableau_de_bord'))->assertRedirect(route('caissier.ventes.nouvelle'));
    }

    public function test_avec_le_tableau_de_bord_rien_ne_change(): void
    {
        $c = $this->caissier(['tableau_de_bord_personnel', 'nouvelle_vente']);

        $this->assertSame(route('caissier.tableau_de_bord'), Habilitations::accueil($c));
    }

    public function test_la_commande_dit_les_pages_ouvertes(): void
    {
        $c = $this->caissier(['nouvelle_vente']);

        $this->artisan('selflow:pages-ouvertes', ['email' => $c->email])
            ->expectsOutputToContain('caissier.ventes.nouvelle')
            ->assertSuccessful();
    }

    public function test_la_commande_liste_les_comptes_d_une_entreprise(): void
    {
        $c = $this->caissier([]);

        $this->artisan('selflow:pages-ouvertes', ['--entreprise' => 'Poissonnerie Test'])
            ->expectsOutputToContain('NON — rien ne lui est ouvert')
            ->assertSuccessful();
    }

    public function test_apres_une_vente_aucun_lien_ne_mene_aux_factures_fermees(): void
    {
        $c = $this->caissier(['nouvelle_vente']);
        $vente = \App\Modules\Admin\Modeles\Vente::create(['point_de_vente_id' => $c->point_de_vente_id, 'numero_facture' => 'VTE-CAISSE-1',
            'date_vente' => now()->toDateString(), 'mode_paiement' => 'Caisse', 'montant_ht' => 1000, 'montant_tva' => 0, 'montant_ttc' => 1000,
            'etape' => 'Facture', 'statut' => 'Payé', 'utilisateur_id' => $c->id]);

        $page = $this->actingAs($c)->withSession(['point_de_vente_actif_id' => $c->point_de_vente_id])
            ->get(route('caissier.ventes.imprimer', $vente));
        $page->assertOk()->assertDontSee(route('caissier.ventes.factures'), false)->assertSee(route('caissier.ventes.nouvelle'), false);
    }
}
