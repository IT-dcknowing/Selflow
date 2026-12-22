<?php

namespace Tests\Feature;

use App\Modules\Admin\Modeles\Client;
use App\Modules\Admin\Modeles\EcritureComptable;
use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\Fournisseur;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Admin\Modeles\PortailFneFactureRecue;
use App\Modules\Admin\Modeles\PortailFneImport;
use App\Modules\Admin\Services\ImportFacturesEmisesService;
use App\Modules\Admin\Services\IntegrationFacturePortailService;
use App\Modules\Authentification\Modeles\Utilisateur;
use App\Modules\Authentification\Regles\Habilitations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Retours du 15/12/2026 :
 * 1. corriger un numéro de tiers ou son compte reprend les écritures passées ;
 * 2. les filtres de « Factures FNE à intégrer » comptent des factures ;
 * 3. le décompte rouge au menu et le bandeau « Intégrer » ;
 * 4. plus d'« Accès non autorisé » quand le compte a changé dans un autre onglet.
 */
class CorrectionsDu15DecembreTest extends TestCase
{
    use RefreshDatabase;

    private Entreprise $entreprise;
    private PointDeVente $site;
    private Utilisateur $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->entreprise = Entreprise::create([
            'nom' => 'FABRIQUE TEST', 'ncc' => '1864699A', 'regime_imposition' => 'RNI',
            'modules_actifs' => ['principal', 'ventes', 'stock', 'comptabilite'],
        ]);
        $this->site = PointDeVente::create(['entreprise_id' => $this->entreprise->id, 'nom' => 'Siège', 'ville' => 'Abidjan', 'commune' => 'Cocody']);
        $this->admin = Utilisateur::create([
            'nom' => 'Kone', 'prenom' => 'Awa', 'email' => 'awa@fabrique.ci', 'password' => bcrypt('x'), 'role' => 'admin',
            'statut' => 'actif', 'entreprise_id' => $this->entreprise->id, 'point_de_vente_id' => $this->site->id,
        ]);
    }

    private function ecriture(string $tiers, ?string $debit, ?string $credit, float $montant, string $statut = 'pending'): EcritureComptable
    {
        return EcritureComptable::create([
            'entreprise_id' => $this->entreprise->id, 'point_de_vente_id' => $this->site->id,
            'date_ecriture' => '2026-12-01', 'libelle' => 'Test', 'reference_document' => 'FAC-1', 'code_journal' => 'VTE',
            'compte_debit' => $debit, 'compte_credit' => $credit, 'compte_tiers' => $tiers,
            'debit' => $debit ? $montant : 0, 'credit' => $credit ? $montant : 0, 'comptaflow_sync_status' => $statut,
        ]);
    }

    // ── 1. Numéros de compte ────────────────────────────────────────────

    public function test_corriger_le_numero_d_un_client_reprend_ses_ecritures(): void
    {
        $client = Client::create(['entreprise_id' => $this->entreprise->id, 'nom' => 'KONAN SARL', 'numero_tiers' => '41KON1', 'compte_comptable' => '411000']);
        $autre = Client::create(['entreprise_id' => $this->entreprise->id, 'nom' => 'AUTRE', 'numero_tiers' => '41AUT1', 'compte_comptable' => '411000']);
        $vente = $this->ecriture('41KON1', '411000', null, 1180);
        $produit = EcritureComptable::create([
            'entreprise_id' => $this->entreprise->id, 'date_ecriture' => '2026-12-01', 'libelle' => 'Test', 'code_journal' => 'VTE',
            'reference_document' => 'FAC-1', 'compte_debit' => null, 'compte_credit' => '701100', 'compte_tiers' => null, 'debit' => 0, 'credit' => 1000,
        ]);
        $reglement = $this->ecriture('41KON1', null, '411000', 1180, 'synced');
        $etranger = $this->ecriture('41AUT1', '411000', null, 500);

        $this->actingAs($this->admin)->put(route('admin.clients.modifier', $client), [
            'nom' => 'KONAN SARL', 'type_facturation' => 'B2C', 'compte_comptable' => '411000', 'numero_tiers' => ' 410123 ',
        ])->assertSessionHasNoErrors()->assertSessionHas('succes', fn ($m) => str_contains($m, '2 écriture(s)') && str_contains($m, 'Comptaflow'));

        $this->assertSame('410123', $client->fresh()->numero_tiers);
        $this->assertSame('410123', $vente->fresh()->compte_tiers);
        $this->assertSame('410123', $reglement->fresh()->compte_tiers);
        $this->assertSame('41AUT1', $etranger->fresh()->compte_tiers);
        $this->assertSame('701100', $produit->fresh()->compte_credit);
        $this->assertSame('41AUT1', $autre->fresh()->numero_tiers);
    }

    public function test_changer_le_compte_general_d_un_client_ne_touche_que_ses_lignes(): void
    {
        $this->entreprise->forceFill(['comptabilite_activee' => true])->save();
        \App\Modules\Admin\Modeles\PlanComptable::create(['entreprise_id' => $this->entreprise->id, 'numero' => '411100', 'libelle' => 'Clients grands comptes']);
        $client = Client::create(['entreprise_id' => $this->entreprise->id, 'nom' => 'KONAN SARL', 'numero_tiers' => '410001', 'compte_comptable' => '411000']);
        $vente = $this->ecriture('410001', '411000', null, 1180);
        $reglement = $this->ecriture('410001', '521000', '411000', 1180);
        $autre = $this->ecriture('410002', '411000', null, 300);

        $this->actingAs($this->admin)->put(route('admin.clients.modifier', $client), [
            'nom' => 'KONAN SARL', 'type_facturation' => 'B2C', 'compte_comptable' => '411100', 'numero_tiers' => '410001',
        ])->assertSessionHasNoErrors();

        $this->assertSame('411100', $vente->fresh()->compte_debit);
        $this->assertSame('411100', $reglement->fresh()->compte_credit);
        $this->assertSame('521000', $reglement->fresh()->compte_debit);
        $this->assertSame('411000', $autre->fresh()->compte_debit);
    }

    public function test_un_numero_deja_pris_est_refuse_et_rien_ne_bouge(): void
    {
        $client = Client::create(['entreprise_id' => $this->entreprise->id, 'nom' => 'A', 'numero_tiers' => '410001', 'compte_comptable' => '411000']);
        Client::create(['entreprise_id' => $this->entreprise->id, 'nom' => 'B', 'numero_tiers' => '410002', 'compte_comptable' => '411000']);
        $vente = $this->ecriture('410001', '411000', null, 100);

        $this->actingAs($this->admin)->put(route('admin.clients.modifier', $client), [
            'nom' => 'A', 'type_facturation' => 'B2C', 'compte_comptable' => '411000', 'numero_tiers' => '410002',
        ])->assertSessionHasErrors('numero_tiers');

        $this->assertSame('410001', $client->fresh()->numero_tiers);
        $this->assertSame('410001', $vente->fresh()->compte_tiers);
    }

    public function test_le_numero_du_client_divers_ne_change_pas(): void
    {
        $divers = Client::divers($this->entreprise);

        $this->actingAs($this->admin)->put(route('admin.clients.modifier', $divers), [
            'nom' => 'Client divers', 'type_facturation' => 'B2C', 'compte_comptable' => '411000', 'numero_tiers' => '419999',
        ])->assertSessionHasErrors('numero_tiers');

        $this->assertSame(Client::NUMERO_DIVERS, $divers->fresh()->numero_tiers);
    }

    public function test_corriger_le_numero_d_un_fournisseur_reprend_ses_ecritures(): void
    {
        $fournisseur = Fournisseur::create(['entreprise_id' => $this->entreprise->id, 'nom' => 'SOCOCE', 'numero_tiers' => '40SOC1', 'compte_comptable' => '401000']);
        $achat = $this->ecriture('40SOC1', null, '401000', 5000);

        $this->actingAs($this->admin)->put(route('admin.fournisseurs.modifier', $fournisseur), [
            'nom' => 'SOCOCE', 'type_facturation' => 'B2C', 'compte_comptable' => '401000', 'numero_tiers' => '400045',
        ])->assertSessionHasNoErrors();

        $this->assertSame('400045', $fournisseur->fresh()->numero_tiers);
        $this->assertSame('400045', $achat->fresh()->compte_tiers);
    }

    // ── 2 et 3. Factures FNE à intégrer ────────────────────────────────

    private function factureDuPortail(string $reference, string $login = '1864699A', string $liste = 'issued', array $champs = []): PortailFneFactureRecue
    {
        $import = PortailFneImport::create([
            'entreprise_id' => $this->entreprise->id, 'login' => $login, 'date_scraping' => now()->toDateString(),
            'type' => ImportFacturesEmisesService::TYPE, 'fichier_nom' => 'ventes.json',
            'fichier_empreinte' => hash('sha256', uniqid('', true)), 'statut' => PortailFneImport::STATUT_IMPORTE,
        ]);

        return PortailFneFactureRecue::create(array_merge([
            'import_id' => $import->id, 'date_scraping' => now()->toDateString(),
            'entreprise_id' => $this->entreprise->id, 'login' => $login, 'reference' => $reference,
            'fne_id' => 'id-' . $reference . $login, 'token' => 'tok-' . $reference . $login, 'type' => 'invoice', 'subtype' => 'normal',
            'liste_portail' => $liste, 'date_facture' => '2026-12-10 10:00:00',
            'montant_ht' => 1000, 'montant_tva' => 180, 'montant_ttc' => 1180, 'net_a_payer' => 1180,
            'timbre_fiscal' => 0, 'autres_taxes' => 0, 'moyen_paiement' => 'cash',
            'statut_rapprochement' => PortailFneFactureRecue::A_RAPPROCHER,
            'contenu_brut' => ['clientCompanyName' => 'Client de passage', 'paymentMethod' => 'cash', 'company' => ['sector' => 'Commerce']],
        ], $champs));
    }

    public function test_le_decompte_compte_une_facture_par_numero(): void
    {
        $this->factureDuPortail('2026FAC001');
        $this->factureDuPortail('2026FAC001', 'AUTRELOGIN');
        $this->factureDuPortail('2026FAC002');
        $this->factureDuPortail('2026FAC003', '1864699A', 'issued', ['statut_rapprochement' => PortailFneFactureRecue::ECARTEE]);
        // Notre propre BAPA revenu par le relevé des achats : pas à intégrer.
        $this->factureDuPortail('2026BAPA01', '1864699A', 'received', ['emetteur_ncc' => '1864699 A']);

        Cache::flush();
        $this->assertSame(2, IntegrationFacturePortailService::nombreEnAttente($this->entreprise));
    }

    public function test_les_filtres_affichent_le_nombre_de_factures(): void
    {
        $this->factureDuPortail('2026FAC001');
        $this->factureDuPortail('2026FAC001', 'AUTRELOGIN');
        $this->factureDuPortail('2026FAC002');

        $this->actingAs($this->admin)->get(route('admin.ventes.portail_fne.index'))->assertOk()
            ->assertSee('· 2 factures', false)
            ->assertSee('2 facture(s) en attente', false);
    }

    /** 16/12/2026 : le titre d'un groupe compte toutes les pages, pas les 25 de la page. */
    public function test_le_titre_du_groupe_compte_toutes_les_pages(): void
    {
        for ($i = 1; $i <= 30; $i++) {
            $this->factureDuPortail(sprintf('2026ACH%03d', $i), '1864699A', 'received', ['emetteur_ncc' => '9999999Z', 'emetteur_nom' => 'FOURNISSEUR TEST']);
        }

        $this->actingAs($this->admin)->get(route('admin.ventes.portail_fne.index', ['nature' => 'achat']))->assertOk()
            ->assertSee('Factures d’achat', false)
            ->assertSee('(30 · 25 sur cette page)', false);

        $this->actingAs($this->admin)->get(route('admin.ventes.portail_fne.index', ['nature' => 'achat', 'page' => 2]))->assertOk()
            ->assertSee('(30 · 5 sur cette page)', false);

        // L'onglet des avoirs fournisseurs, vide, n'affiche aucun achat.
        $this->actingAs($this->admin)->get(route('admin.ventes.portail_fne.index', ['nature' => 'avoir_achat']))->assertOk()
            ->assertDontSee('Intégrer comme achat', false)
            ->assertSee('Aucune facture du portail en attente', false);
    }

    /** 16/12/2026 : l'onglet noir suit l'onglet cliqué (il restait sur « Avoirs fournisseurs »). */
    public function test_l_onglet_noir_suit_le_filtre_choisi(): void
    {
        $this->factureDuPortail('2026FAC001');
        $this->factureDuPortail('2026ACH001', '1864699A', 'received', ['emetteur_ncc' => '9999999Z']);
        $actif = 'background:#0D1B3E; color:#fff;">';

        foreach (['' => 'Toutes', 'vente' => 'Factures de vente', 'avoir_vente' => 'Avoirs clients', 'achat' => 'Factures d’achat', 'avoir_achat' => 'Avoirs fournisseurs'] as $cle => $libelle) {
            $html = $this->actingAs($this->admin)->get(route('admin.ventes.portail_fne.index', $cle === '' ? [] : ['nature' => $cle]))->assertOk()->getContent();
            $this->assertSame(1, substr_count($html, $actif), "Un seul onglet actif sur « {$libelle} »");
            $this->assertMatchesRegularExpression('/' . preg_quote($actif, '/') . '\\s*' . preg_quote($libelle, '/') . ' /u', $html, "« {$libelle} » doit être l'onglet actif");
        }
    }

    public function test_pastille_rouge_au_menu_et_bandeau_sur_les_autres_pages(): void
    {
        $this->factureDuPortail('2026FAC001');
        Cache::flush();

        $page = $this->actingAs($this->admin)->get(route('admin.tableau_de_bord'));
        $page->assertOk()
            ->assertSee('id="bandeau-fne-a-integrer"', false)
            ->assertSee('title="1 facture(s) reçue(s) à intégrer"', false)
            ->assertSee(route('admin.ventes.portail_fne.index'), false)
            ->assertSee('Intégrer');

        // Pas de bandeau sur la page elle-même.
        $this->get(route('admin.ventes.portail_fne.index'))->assertOk()->assertDontSee('id="bandeau-fne-a-integrer"', false);
    }

    /** 16/12/2026 : la pastille était étirée en barre, le pop-up cachait la pièce. */
    public function test_pastille_ronde_et_pop_up_dans_le_coin(): void
    {
        $this->factureDuPortail('2026FAC001');
        Cache::flush();

        $html = $this->actingAs($this->admin)->get(route('admin.tableau_de_bord'))->assertOk()->getContent();

        $this->assertStringContainsString('.js-nav .nav-section span.nav-badge {', $html, 'La règle des titres de section n’étire plus la pastille.');
        $this->assertMatchesRegularExpression('/\.nav-badge,\s*\.js-nav[^{]*\{[^}]*flex: 0 0 auto[^}]*border-radius: 9px/s', $html);
        $this->assertMatchesRegularExpression('/\.toast-zone \{[^}]*right: 20px/s', $html);
        $this->assertDoesNotMatchRegularExpression('/\.toast-zone \{[^}]*translate\(-50%/s', $html, 'Le pop-up n’est plus au milieu de l’écran.');
    }

    public function test_rien_a_integrer_ni_pastille_ni_bandeau(): void
    {
        Cache::flush();

        $this->actingAs($this->admin)->get(route('admin.tableau_de_bord'))->assertOk()
            ->assertDontSee('id="bandeau-fne-a-integrer"', false)
            ->assertDontSee('reçue(s) à intégrer', false);
    }

    // ── 4. « Accès non autorisé » ──────────────────────────────────────

    private function superadmin(): Utilisateur
    {
        return Utilisateur::create([
            'nom' => 'Support', 'prenom' => 'DC', 'email' => 'support@selflow.ci', 'password' => bcrypt('x'),
            'role' => 'superadmin', 'habilitations' => Habilitations::PLATEFORME,
        ]);
    }

    public function test_page_superadmin_pendant_une_assistance_ouverte_ailleurs(): void
    {
        $superadmin = $this->superadmin();
        $this->actingAs($superadmin)->post(route('superadmin.switch.acceder', $this->entreprise));
        $this->assertAuthenticatedAs($this->admin);

        // L'autre onglet, resté sur « Switch entreprise » : plus de 403.
        $retour = '/superadmin/switch?q=FAB&pdv=&statut=';
        $this->get($retour)->assertRedirect(route('assistance.quitter.lien', ['retour' => $retour]));

        $this->get(route('assistance.quitter.lien', ['retour' => $retour]))
            ->assertRedirect($retour)->assertSessionHas('avertissement');
        $this->assertAuthenticatedAs($superadmin);
        $this->get($retour)->assertOk();
    }

    public function test_le_retour_n_ouvre_jamais_une_autre_adresse(): void
    {
        $superadmin = $this->superadmin();
        $this->actingAs($superadmin)->post(route('superadmin.switch.acceder', $this->entreprise));

        $this->get(route('assistance.quitter.lien', ['retour' => '//exemple.com/superadmin']))
            ->assertRedirect(route('superadmin.switch.index'));
        $this->assertAuthenticatedAs($superadmin);
    }

    public function test_un_compte_client_sur_une_page_superadmin_revient_a_son_espace(): void
    {
        $this->actingAs($this->admin)->get('/superadmin/switch')
            ->assertRedirect(route('accueil'))
            ->assertSessionHas('avertissement', fn ($m) => str_contains($m, 'awa@fabrique.ci'));
        $this->assertAuthenticatedAs($this->admin);
    }

    public function test_un_formulaire_garde_son_refus(): void
    {
        $this->actingAs($this->admin)->post(route('superadmin.switch.acceder', $this->entreprise))->assertForbidden();
    }
}
