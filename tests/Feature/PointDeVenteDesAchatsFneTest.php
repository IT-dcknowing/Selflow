<?php

namespace Tests\Feature;

use App\Modules\Admin\Modeles\Achat;
use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Admin\Modeles\PortailFneFactureRecue;
use App\Modules\Admin\Modeles\PortailFneFactureRecueLigne;
use App\Modules\Admin\Modeles\PortailFneImport;
use App\Modules\Admin\Services\ImportFacturesEmisesService;
use App\Modules\Admin\Services\IntegrationFacturePortailService;
use App\Modules\Admin\Services\IntegrationPortailEnArrierePlan;
use App\Modules\Admin\Services\SiteDUneFactureRecueService;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Le point de vente d'une facture d'achat du portail FNE (propriétaire,
 * 22/12/2026) : site unique, sinon point de livraison lu sur la facture,
 * sinon siège.
 */
class PointDeVenteDesAchatsFneTest extends TestCase
{
    use RefreshDatabase;

    private Entreprise $entreprise;
    private PointDeVente $siege;
    private PointDeVente $marcory;
    private Utilisateur $admin;
    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->entreprise = Entreprise::create([
            'nom' => 'NEGOCE TEST', 'regime_imposition' => 'RNI', 'adresse' => 'Abidjan',
            'rccm' => 'CI-ABJ-2021-B-7', 'ncc' => '2155555T', 'gerant_fonction' => 'Gérant',
            'secteur_activite' => ['Commerce'], 'modules_actifs' => ['principal', 'ventes', 'achats', 'stock', 'comptabilite'],
        ]);
        $this->siege = $this->site('FACTURATION SIEGE', 'Cocody');
        $this->marcory = $this->site('PDV-Marcory', 'Marcory');
        $this->site('Dépôt Yopougon', 'Yopougon');
        $this->admin = Utilisateur::create([
            'nom' => 'Test', 'prenom' => 'Admin', 'email' => 'admin@negoce.ci', 'password' => bcrypt('secret-de-test'),
            'role' => 'admin', 'entreprise_id' => $this->entreprise->id, 'point_de_vente_id' => $this->siege->id,
        ]);
        Auth::login($this->admin);
    }

    private function site(string $nom, string $commune): PointDeVente
    {
        return PointDeVente::create(['entreprise_id' => $this->entreprise->id, 'nom' => $nom, 'ville' => 'Abidjan', 'commune' => $commune]);
    }

    private function piece(array $brut = [], array $champs = []): PortailFneFactureRecue
    {
        $this->n++;
        $import = PortailFneImport::create([
            'entreprise_id' => $this->entreprise->id, 'login' => '2155555T', 'date_scraping' => now()->toDateString(),
            'type' => ImportFacturesEmisesService::TYPE, 'fichier_nom' => 'releve.json',
            'fichier_empreinte' => hash('sha256', uniqid('', true)), 'statut' => PortailFneImport::STATUT_IMPORTE,
        ]);
        $f = PortailFneFactureRecue::create(array_merge([
            'import_id' => $import->id, 'date_scraping' => now()->toDateString(),
            'entreprise_id' => $this->entreprise->id, 'login' => '2155555T', 'reference' => sprintf('0100432G26%09d', $this->n),
            'fne_id' => 'id-' . $this->n, 'token' => 'tok-' . $this->n, 'type' => 'invoice', 'subtype' => 'normal',
            'liste_portail' => 'received', 'date_facture' => '2026-12-10 10:00:00',
            'montant_ht' => 10000, 'montant_tva' => 1800, 'montant_ttc' => 11800, 'net_a_payer' => 11800,
            'timbre_fiscal' => 0, 'autres_taxes' => 0, 'moyen_paiement' => 'deferred',
            'statut_rapprochement' => PortailFneFactureRecue::A_RAPPROCHER,
            'emetteur_ncc' => '0100432G', 'emetteur_nom' => 'GROSSISTE SA',
            'contenu_brut' => array_merge([
                // Décrivent l'émetteur : jamais notre point de vente.
                'clientPointOfSale' => 'PDV-Marcory', 'clientEstablishment' => 'Livraison Marcory',
                'clientCompanyName' => 'NEGOCE TEST', 'clientNcc' => '2155555T', 'paymentMethod' => 'deferred',
            ], $brut),
        ], $champs));
        PortailFneFactureRecueLigne::create([
            'facture_recue_id' => $f->id, 'designation' => 'Riz 25 kg', 'quantite' => 1, 'unite' => 'u',
            'prix_unitaire' => 10000, 'remise' => 0, 'taxes' => [['shortName' => 'TVA', 'amount' => 18]],
        ]);

        return $f->fresh('lignes');
    }

    private function integrer(PortailFneFactureRecue $piece, array $choix = []): Achat
    {
        return app(IntegrationFacturePortailService::class)->integrer($piece, $this->entreprise, $this->admin->id, $choix);
    }

    public function test_le_point_de_livraison_de_la_facture_donne_le_point_de_vente(): void
    {
        $piece = $this->piece(['commercialMessage' => 'Lieu de livraison : MARCORY Zone 4 - Tél 0700000000']);
        $achat = $this->integrer($piece);

        $this->assertSame($this->marcory->id, $achat->point_de_vente_id);
        $this->assertSame($this->marcory->id, $piece->fresh()->point_de_vente_id);
        $this->assertStringContainsString('Point de vente PDV-Marcory : livraison « MARCORY Zone 4 » lue sur la facture', $piece->fresh()->note_rapprochement);
    }

    public function test_sans_indication_la_facture_va_au_siege_et_tout_integrer_ne_laisse_rien(): void
    {
        $sans = $this->piece();
        $avec = $this->piece(['footer' => 'Livré à Yopougon']);

        $arrierePlan = app(IntegrationPortailEnArrierePlan::class);
        $arrierePlan->demander($this->entreprise, $this->admin->id, false);
        $etat = $arrierePlan->lot($this->entreprise, 50);

        $this->assertSame(2, $etat['faites']);
        $this->assertSame([], $etat['a_la_main']);
        $this->assertSame($this->siege->id, $sans->fresh()->achat->point_de_vente_id);
        $this->assertStringContainsString('siège, aucun point de livraison sur la facture', $sans->fresh()->note_rapprochement);
        $this->assertSame('Dépôt Yopougon', $avec->fresh()->achat->pointDeVente->nom);
    }

    public function test_un_doute_va_au_siege(): void
    {
        $achat = $this->integrer($this->piece(['commercialMessage' => 'Livraison : Marcory et Yopougon']));

        $this->assertSame($this->siege->id, $achat->point_de_vente_id);
    }

    public function test_le_choix_a_la_main_et_le_site_deja_pose_passent_avant_la_regle(): void
    {
        $change = $this->piece(['commercialMessage' => 'Livraison : Marcory']);
        $this->assertSame($this->siege->id, $this->integrer($change, ['point_de_vente_id' => $this->siege->id])->point_de_vente_id);
        $this->assertStringContainsString('choisi à la main', $change->fresh()->note_rapprochement);

        $pose = $this->piece([], ['point_de_vente_id' => $this->marcory->id]);
        $this->assertSame($this->marcory->id, $this->integrer($pose)->point_de_vente_id);
    }

    public function test_un_avoir_suit_sa_facture_d_origine_et_non_le_siege(): void
    {
        $origine = $this->piece(['commercialMessage' => 'Livraison : Marcory']);
        // L'origine attend encore dans le relevé : elle est intégrée d'abord.
        $avoir = $this->piece(['parentReference' => $origine->reference], ['subtype' => 'refund']);
        // L'écran envoie le point de vente qu'il proposait.
        $propose = app(IntegrationFacturePortailService::class)->proposer($avoir, $this->entreprise)['point_de_vente'];
        $achat = $this->integrer($avoir, ['point_de_vente_id' => $propose->id]);

        $this->assertSame('avoir', $achat->type_facture);
        $this->assertSame($origine->fresh()->achat_id, $achat->parent_id);
        $this->assertSame($this->marcory->id, $achat->point_de_vente_id);
    }

    public function test_sans_siege_la_facture_attend_un_choix_et_dit_pourquoi(): void
    {
        $this->siege->update(['nom' => 'Abengourou']);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('aucun point de vente siège reconnu');
        $this->integrer($this->piece());
    }

    public function test_l_ecran_montre_le_point_de_vente_et_la_raison(): void
    {
        $this->piece(['commercialMessage' => 'Livraison : Marcory']);

        $this->get(route('admin.ventes.portail_fne.index', ['nature' => 'achat']))->assertOk()
            ->assertSee('Affectation automatique')->assertSee('livraison « Marcory » lue sur la facture');
    }

    public function test_le_constat_ne_modifie_rien(): void
    {
        $integree = $this->piece(['commercialMessage' => 'Livraison : Marcory']);
        $this->integrer($integree, ['point_de_vente_id' => $this->siege->id]);
        $this->piece();

        $this->artisan('portail-fne:sites-des-achats', ['entreprise' => $this->entreprise->id])
            ->expectsOutputToContain('Siège reconnu : FACTURATION SIEGE')
            ->expectsOutputToContain('1 au siège')
            ->expectsOutputToContain('Déjà intégrées : 1, dont 1 que la règle mettrait ailleurs')
            ->assertSuccessful();

        $this->assertSame($this->siege->id, $integree->fresh()->achat->point_de_vente_id);
        $this->assertSame(1, Achat::count());
    }

    /** @return array<string, array{string, string}> */
    public static function lieux(): array
    {
        return [
            'faute de frappe'         => ['Livré à Macory', 'PDV-Marcory'],
            'abréviation'             => ['Livraison yop', 'Dépôt Yopougon'],
            'sur la ligne suivante'   => ["Point de livraison\nMarcory", 'PDV-Marcory'],
            'phrase commerciale'      => ['Livraison gratuite dans tout Marcory', 'FACTURATION SIEGE'],
            'adresse du fournisseur'  => ['Siège social : Marcory, rue du Canal', 'FACTURATION SIEGE'],
            'bon de livraison'        => ['Bon de livraison : 123 Marcory', 'FACTURATION SIEGE'],
            'provenance'              => ['Livraison par notre dépôt de Marcory', 'FACTURATION SIEGE'],
            'lieu inconnu'            => ['Livraison : Bouaké', 'FACTURATION SIEGE'],
        ];
    }

    #[DataProvider('lieux')]
    public function test_la_lecture_du_point_de_livraison(string $texte, string $attendu): void
    {
        $sites = PointDeVente::where('entreprise_id', $this->entreprise->id)->get();
        $avis = app(SiteDUneFactureRecueService::class)->decider($sites, ['commercialMessage' => $texte], [], 'NEGOCE TEST');

        $this->assertSame($attendu, $avis['site']->nom);
    }
}
