<?php

namespace Tests\Feature;

use App\Modules\Admin\Controleurs\RapportControleur;
use App\Modules\Admin\Modeles\Achat;
use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\Fournisseur;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Admin\Modeles\Vente;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * ANO-SF-09 — le rapport d'activité retranche les avoirs du chiffre
 * d'affaires, comme le tableau de bord, et calcule la marge hors taxes des
 * deux côtés, après la remise globale (17/12/2026).
 */
class RapportCaAvecAvoirTest extends TestCase
{
    use RefreshDatabase;

    public function test_l_avoir_se_retranche_du_ca_et_la_marge_est_hors_taxes(): void
    {
        $e = Entreprise::create(['nom' => 'Coopérative du Bandama', 'ncc' => '2601234A', 'modules_actifs' => ['principal', 'ventes', 'achats', 'stock', 'points_de_vente']]);
        $site = PointDeVente::create(['entreprise_id' => $e->id, 'nom' => 'Magasin', 'ville' => 'Abidjan', 'commune' => 'Cocody']);
        $admin = Utilisateur::create(['nom' => 'Kouadio', 'prenom' => 'Lewis', 'email' => 'lewis-rapport@exemple.ci', 'password' => bcrypt('secret-de-test'),
            'role' => 'admin', 'statut' => 'actif', 'entreprise_id' => $e->id, 'point_de_vente_id' => $site->id]);
        $jour = now()->toDateString();

        // Facture : 10 000 HT, remise 500,50 → 9 499,50 HT net ; 11 800 TTC.
        $facture = Vente::create(['point_de_vente_id' => $site->id, 'utilisateur_id' => $admin->id, 'numero_facture' => 'VTE-1', 'date_vente' => $jour,
            'mode_paiement' => 'Crédit', 'montant_ht' => 10000, 'remise' => 500.50, 'montant_tva' => 1709.91, 'montant_ttc' => 11209.41,
            'etape' => 'Facture', 'statut' => 'Crédit']);
        // Avoir de 2 000 HT, 2 360 TTC.
        Vente::create(['point_de_vente_id' => $site->id, 'utilisateur_id' => $admin->id, 'numero_facture' => 'AV-1', 'date_vente' => $jour,
            'parent_id' => $facture->id, 'type_facture' => 'avoir', 'mode_paiement' => 'Crédit',
            'montant_ht' => 2000, 'montant_tva' => 360, 'montant_ttc' => 2360, 'etape' => 'Facture', 'statut' => Vente::STATUT_AVOIR]);
        // Achat : 5 000 HT, 5 900 TTC.
        $fournisseur = Fournisseur::create(['entreprise_id' => $e->id, 'nom' => 'Grossiste Adjamé']);
        Achat::create(['point_de_vente_id' => $site->id, 'fournisseur_id' => $fournisseur->id, 'utilisateur_id' => $admin->id, 'numero_facture' => 'ACH-1', 'date_achat' => $jour,
            'mode_paiement' => 'Espèces', 'montant_ht' => 5000, 'montant_tva' => 900, 'montant_ttc' => 5900, 'etape' => 'Facture', 'statut' => 'Payé']);

        $this->actingAs($admin);
        $vue = app(RapportControleur::class)->analyseActivite(Request::create('/admin/rapports/analyse-activite'))->getData();

        // CA TTC : 11 209,41 − 2 360 = 8 849,41 (il valait 13 569,41).
        $this->assertEqualsWithDelta(8849.41, (float) $vue['totalVentes'], 0.001);
        // Un avoir n'est pas une vente.
        $this->assertSame(1, $vue['nbVentes']);
        // Marge : (9 499,50 − 2 000) HT − 5 000 HT d'achats = 2 499,50.
        $this->assertEqualsWithDelta(2499.50, (float) $vue['margeBrute'], 0.001);
        // Taux de marque : 2 499,50 ÷ 7 499,50.
        $this->assertEqualsWithDelta(33.3, (float) $vue['tauxMarge'], 0.001);

        // Le site et la courbe suivent la même règle.
        $this->assertEqualsWithDelta(8849.41, (float) $vue['performancesPdv'][0]['ca_ttc'], 0.001);
        $this->assertEqualsWithDelta(2499.50, (float) $vue['performancesPdv'][0]['marge'], 0.001);
        $this->assertEqualsWithDelta(8849.41, (float) $vue['evolutionMensuelle']->sum('ca'), 0.001);

        // L'écran dit « taux de marque » et montre les centimes.
        $html = $this->withSession(['point_de_vente_actif_id' => $site->id])
            ->get(route('admin.rapports.analyse_activite'))->assertOk()->getContent();
        $this->assertStringContainsString('Taux de marque', $html);
        $this->assertStringContainsString('8 849,41 FCFA', $html);
    }
}
