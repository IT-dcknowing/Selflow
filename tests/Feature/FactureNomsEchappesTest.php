<?php

namespace Tests\Feature;

use App\Modules\Admin\Modeles\Achat;
use App\Modules\Admin\Modeles\Client;
use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\Fournisseur;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Admin\Modeles\Vente;
use App\Modules\Admin\Modeles\VenteDetail;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Les vues de facture (gelées) : deux changements d'affichage accordés par le
 * propriétaire le 17/12/2026, rien de ce qui part à la DGI ne bouge.
 *
 * - un nom de client, de fournisseur ou d'article ne peut plus injecter de
 *   script : la vue le passait tel quel au JavaScript, qui l'insérait dans la
 *   page comme du HTML ;
 * - les montants gardent leurs centimes (ANO-SF-06).
 */
class FactureNomsEchappesTest extends TestCase
{
    use RefreshDatabase;

    private const SCRIPT = '<script>alert("xss")</script>';
    private const IMAGE = '<img src=x onerror=alert(1)>';

    private Entreprise $entreprise;
    private PointDeVente $site;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();

        $this->entreprise = Entreprise::create([
            'nom' => 'Coopérative du Bandama', 'regime_imposition' => 'RNI', 'adresse' => 'Cocody',
            'rccm' => 'CI-ABJ-2026-B-00001', 'ncc' => '2601234A', 'gerant_fonction' => 'Gérant',
            'secteur_activite' => ['Commerce'],
            'modules_actifs' => ['principal', 'ventes', 'achats', 'stock', 'produits', 'tiers'],
        ]);
        $this->site = PointDeVente::create(['entreprise_id' => $this->entreprise->id, 'nom' => 'Magasin', 'ville' => 'Abidjan', 'commune' => 'Cocody']);
        $admin = Utilisateur::create([
            'nom' => 'Kouadio', 'prenom' => 'Lewis', 'email' => 'lewis-echappe@exemple.ci',
            'password' => bcrypt('secret-de-test'), 'role' => 'admin',
            'entreprise_id' => $this->entreprise->id, 'point_de_vente_id' => $this->site->id,
        ]);

        $this->actingAs($admin)->withSession(['point_de_vente_actif_id' => $this->site->id]);
    }

    private function vente(): Vente
    {
        $client = Client::create(['entreprise_id' => $this->entreprise->id, 'nom' => self::SCRIPT, 'adresse' => self::IMAGE]);
        $vente = Vente::create([
            'point_de_vente_id' => $this->site->id, 'client_id' => $client->id,
            'numero_facture' => 'VTE-2026-0099', 'date_vente' => now()->toDateString(),
            'mode_paiement' => 'Crédit', 'statut' => 'Crédit', 'etape' => 'Facture',
            'montant_ht' => 3999.99, 'montant_tva' => 720, 'montant_ttc' => 4719.99,
        ]);
        VenteDetail::create([
            'vente_id' => $vente->id, 'libelle_virtuel' => self::IMAGE, 'quantite' => 1,
            'prix_unitaire' => 3999.99, 'montant_tva' => 720, 'montant_ttc' => 4719.99,
        ]);

        return $vente;
    }

    public function test_le_nom_du_client_est_echappe_sur_la_facture_de_vente(): void
    {
        $html = $this->get(route('admin.ventes.imprimer', $this->vente()))->assertOk()->getContent();

        // Rien d'exécutable : ni balise ouverte, ni attribut d'événement.
        $this->assertStringNotContainsString('<script>alert', $html);
        $this->assertStringNotContainsString('"<script>alert', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        // Le nom reste lisible, une fois rendu par le navigateur.
        $this->assertStringContainsString('&lt;script&gt;alert(&quot;xss&quot;)', $html);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);
        // Les montants s'affichent au centime.
        $this->assertStringContainsString('function fmtMontant(n)', $html);
        $this->assertStringNotContainsString("return Math.round(n).toLocaleString('fr-FR')", $html);
    }

    public function test_le_ticket_garde_les_centimes_et_echappe_le_nom(): void
    {
        $html = $this->get(route('admin.ventes.ticket', $this->vente()))->assertOk()->getContent();

        $this->assertStringNotContainsString('<script>alert', $html);
        $this->assertStringContainsString('4 719,99', $html);
        $this->assertStringNotContainsString('4 720', $html);
    }

    public function test_le_nom_du_fournisseur_est_echappe_sur_la_facture_d_achat(): void
    {
        $fournisseur = Fournisseur::create(['entreprise_id' => $this->entreprise->id, 'nom' => self::SCRIPT, 'adresse' => self::IMAGE]);
        $achat = Achat::create([
            'point_de_vente_id' => $this->site->id, 'fournisseur_id' => $fournisseur->id,
            'numero_facture' => 'ACH-2026-0099', 'date_achat' => now()->toDateString(),
            'mode_paiement' => 'Espèces', 'statut' => 'Payé', 'etape' => 'Facture',
            'montant_ht' => 3999.99, 'montant_tva' => 720, 'montant_ttc' => 4719.99,
        ]);

        $html = $this->get(route('admin.achats.imprimer', $achat))->assertOk()->getContent();

        $this->assertStringNotContainsString('<script>alert', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(&quot;xss&quot;)', $html);
        $this->assertStringContainsString('function fmtMontant(n)', $html);
    }
}
