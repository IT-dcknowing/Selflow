<?php

namespace Tests\Feature;

use App\Modules\Admin\Modeles\Achat;
use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\Fournisseur;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Admin\Modeles\Produit;
use App\Modules\Admin\Modeles\Stock;
use App\Modules\Admin\Modeles\TresorerieJournal;
use App\Modules\Admin\Modeles\Vente;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Le tableau de bord général (`/admin/general`).
 *
 * Le contrôleur calculait `$totalVentesHTPeriode` pour en tirer la marge
 * brute et le taux de marge, mais oubliait de le transmettre à la vue dans
 * le `compact(...)` final : la carte « CA HT » de l'écran levait une
 * variable non définie dès le premier chargement, sur toute entreprise.
 */
class TableauDeBordGeneralTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_tableau_de_bord_general_s_affiche_sans_variable_manquante(): void
    {
        $entreprise = Entreprise::create([
            'nom'               => 'Quincaillerie du Plateau',
            'regime_imposition' => 'RNI',
            'adresse'           => 'Plateau, Abidjan',
            'rccm'              => 'CI-ABJ-2026-B-00099',
            'ncc'               => '2609999A',
            'gerant_fonction'   => 'Gérant',
            'secteur_activite'  => ['Commerce'],
            'modules_actifs'    => ['principal', 'ventes', 'achats', 'stock', 'produits', 'tiers'],
        ]);

        $magasin = PointDeVente::create([
            'entreprise_id' => $entreprise->id,
            'nom' => 'Magasin central', 'ville' => 'Abidjan', 'commune' => 'Plateau',
        ]);

        $admin = Utilisateur::create([
            'nom' => 'Bamba', 'prenom' => 'Salif', 'email' => 'salif-tdb@exemple.ci',
            'password' => bcrypt('secret-de-test'), 'role' => 'admin',
            'entreprise_id' => $entreprise->id,
            'point_de_vente_id' => $magasin->id,
        ]);

        $this->actingAs($admin)
            ->withSession(['point_de_vente_actif_id' => $magasin->id])
            ->get(route('admin.tableau_de_bord_general'))
            ->assertOk()
            ->assertViewHas('totalVentesHTPeriode', 0)
            ->assertSee('CA HT');
    }

    public function test_un_site_choisi_le_tableau_ne_montre_que_ce_site_et_ses_kpi(): void
    {
        $entreprise = Entreprise::create([
            'nom'               => 'Distribution Gloire',
            'regime_imposition' => 'RNI',
            'adresse'           => 'Abengourou',
            'rccm'              => 'CI-ABJ-2026-B-00100',
            'ncc'               => '2609998A',
            'gerant_fonction'   => 'Gérant',
            'secteur_activite'  => ['Commerce'],
            'modules_actifs'    => ['principal', 'ventes', 'achats', 'stock', 'produits', 'tiers'],
        ]);

        $abengourou = PointDeVente::create([
            'entreprise_id' => $entreprise->id,
            'nom' => 'ABENGOUROU', 'ville' => 'Abengourou', 'commune' => 'Abengourou',
        ]);
        $mbatto = PointDeVente::create([
            'entreprise_id' => $entreprise->id,
            'nom' => 'MBATTO', 'ville' => 'Mbatto', 'commune' => 'Mbatto',
        ]);

        $admin = Utilisateur::create([
            'nom' => 'Bamba', 'prenom' => 'Salif', 'email' => 'salif-site@exemple.ci',
            'password' => bcrypt('secret-de-test'), 'role' => 'admin',
            'entreprise_id' => $entreprise->id,
            'point_de_vente_id' => $mbatto->id,
        ]);

        $fournisseur = Fournisseur::create([
            'entreprise_id' => $entreprise->id,
            'nom' => 'Fournisseur Test',
            'ncc' => '1122334B',
        ]);

        // Abengourou a des ventes, des achats, de la trésorerie et une alerte stock ;
        // Mbatto est totalement vide.
        Vente::create([
            'point_de_vente_id' => $abengourou->id,
            'utilisateur_id'    => $admin->id,
            'numero_facture'    => 'VTE-ABG-001',
            'date_vente'        => now()->toDateString(),
            'etape'             => 'Facture',
            'montant_ht'        => 100000,
            'montant_tva'       => 18000,
            'montant_ttc'       => 118000,
            'mode_paiement'     => 'Espèces',
            'statut'            => 'Payé',
        ]);

        Achat::create([
            'point_de_vente_id' => $abengourou->id,
            'fournisseur_id'    => $fournisseur->id,
            'numero_facture'    => 'ACH-ABG-001',
            'date_achat'        => now()->toDateString(),
            'etape'             => 'Facture',
            'montant_ht'        => 50000,
            'montant_tva'       => 9000,
            'montant_ttc'       => 59000,
            'mode_paiement'     => 'Espèces',
            'statut'            => 'Payé',
        ]);

        TresorerieJournal::create([
            'point_de_vente_id'  => $abengourou->id,
            'utilisateur_id'     => $admin->id,
            'date_operation'     => now()->toDateString(),
            'type_operation'     => 'Vente',
            'mode_paiement'      => 'Espèces',
            'reference_document' => 'VTE-ABG-001',
            'libelle'            => 'Encaissement Abengourou',
            'montant_entree'     => 118000,
            'montant_sortie'     => 0,
        ]);

        $produit = Produit::create([
            'entreprise_id' => $entreprise->id,
            'reference'     => 'PO-00001',
            'nom'           => 'Echine 10KG',
            'type'          => 'marchandise',
            'unite'         => 'carton',
            'prix_achat'    => 10000,
            'prix_vente'    => 15000,
            'taux_tva'      => 18,
        ]);
        Stock::updateOrCreate(
            ['produit_id' => $produit->id, 'point_de_vente_id' => $abengourou->id],
            ['quantite_disponible' => 1, 'stock_minimum' => 5, 'stock_maximum' => 100, 'reference' => true]
        );
        Stock::updateOrCreate(
            ['produit_id' => $produit->id, 'point_de_vente_id' => $mbatto->id],
            ['quantite_disponible' => 25, 'stock_minimum' => 5, 'stock_maximum' => 100, 'reference' => false]
        );

        $this->actingAs($admin)->withSession(['point_de_vente_actif_id' => $mbatto->id]);

        // Sans filtre : tous les sites et les chiffres globaux d'Abengourou.
        $this->get(route('admin.tableau_de_bord_general'))
            ->assertOk()
            ->assertViewHas('pointsDeVenteAffiches', fn ($sites) => $sites->count() === 2)
            ->assertViewHas('montantVentesJour', 118000.0)
            ->assertViewHas('montantAchatsJour', 59000.0)
            ->assertViewHas('nbProduitsEnAlerte', 1);

        // Filtre sur MBATTO (vide) : tous les KPI passent à 0, même avec session sur Mbatto,
        // et la liste déroulante garde les deux sites.
        $this->get(route('admin.tableau_de_bord_general', ['pdv_id' => $mbatto->id]))
            ->assertOk()
            ->assertViewHas('pointDeVenteId', $mbatto->id)
            ->assertViewHas('pointsDeVenteAffiches', fn ($sites) => $sites->count() === 1 && $sites->first()->id === $mbatto->id)
            ->assertViewHas('pointsDeVente', fn ($sites) => $sites->count() === 2)
            ->assertViewHas('montantVentesJour', 0.0)
            ->assertViewHas('nbVentesJour', 0)
            ->assertViewHas('montantAchatsJour', 0.0)
            ->assertViewHas('totalVentesHTPeriode', 0.0)
            ->assertViewHas('margeBrutePeriode', 0.0)
            ->assertViewHas('totalEncaissements', 0)
            ->assertViewHas('totalDecaissements', 0)
            ->assertViewHas('solde', 0)
            ->assertViewHas('nbProduitsEnAlerte', 0)
            ->assertViewHas('dernieresVentes', fn ($v) => $v->isEmpty())
            ->assertViewHas('topVendeurs', fn ($v) => $v->isEmpty())
            ->assertViewHas('caPdvPeriode', fn ($v) => $v->isEmpty())
            ->assertViewHas('jours7', fn ($jours) => collect($jours)->sum('total') == 0);

        // Filtre sur ABENGOUROU (même avec session sur Mbatto) : l'alerte affiche
        // le stock d'Abengourou (1) et non celui de la session (25).
        $this->get(route('admin.tableau_de_bord_general', ['pdv_id' => $abengourou->id]))
            ->assertOk()
            ->assertViewHas('produitsEnAlerte', fn ($alertes) => $alertes->count() === 1 && (float) $alertes->first()->stock_actuel === 1.0);
    }
}
