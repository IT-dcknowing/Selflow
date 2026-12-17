<?php

namespace Tests\Feature;

use App\Modules\Admin\Modeles\Client;
use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Admin\Modeles\Vente;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * ANO-SF-05 — la colonne HT de la liste des factures est nette de la remise
 * globale, comme la TVA et le TTC qui la suivent (17/12/2026). La base garde
 * le HT brut et la remise : rien n'y change.
 */
class ListeFacturesHtNetTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_colonne_ht_deduit_la_remise(): void
    {
        Queue::fake();
        $entreprise = Entreprise::create([
            'nom' => 'Coopérative du Bandama', 'regime_imposition' => 'RNI', 'adresse' => 'Cocody',
            'rccm' => 'CI-ABJ-2026-B-00001', 'ncc' => '2601234A', 'gerant_fonction' => 'Gérant',
            'secteur_activite' => ['Commerce'],
            'modules_actifs' => ['principal', 'ventes', 'produits', 'tiers'],
        ]);
        $site = PointDeVente::create(['entreprise_id' => $entreprise->id, 'nom' => 'Magasin', 'ville' => 'Abidjan', 'commune' => 'Cocody']);
        $admin = Utilisateur::create([
            'nom' => 'Kouadio', 'prenom' => 'Lewis', 'email' => 'lewis-ht@exemple.ci',
            'password' => bcrypt('secret-de-test'), 'role' => 'admin',
            'entreprise_id' => $entreprise->id, 'point_de_vente_id' => $site->id,
        ]);
        $client = Client::create(['entreprise_id' => $entreprise->id, 'nom' => 'Chocolaterie Baoulé']);

        // 12 345,67 F HT brut, remise de 1 000,50 F : 11 345,17 F HT net.
        $vente = Vente::create([
            'point_de_vente_id' => $site->id, 'client_id' => $client->id,
            'numero_facture' => 'VTE-2026-0042', 'date_vente' => now()->toDateString(),
            'mode_paiement' => 'Crédit', 'statut' => 'Crédit', 'etape' => 'Facture',
            'montant_ht' => 12345.67, 'remise' => 1000.50, 'montant_tva' => 2042.13, 'montant_ttc' => 13387.30,
        ]);

        $this->actingAs($admin)->withSession(['point_de_vente_actif_id' => $site->id])
            ->get(route('admin.ventes.factures'))
            ->assertOk()
            ->assertSee('11 345,17 F', false)
            ->assertDontSee('12 346 F', false);

        $this->assertEqualsWithDelta(12345.67, (float) $vente->fresh()->montant_ht, 0.001);
    }
}
