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
 * sinon l'utilisateur choisit, dans la fenêtre ouverte à l'intégration.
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

    private function toutIntegrer(): array
    {
        $arrierePlan = app(IntegrationPortailEnArrierePlan::class);
        $arrierePlan->demander($this->entreprise, $this->admin->id, false);

        return $arrierePlan->lot($this->entreprise, 50);
    }

    public function test_sans_indication_la_facture_attend_un_choix_et_n_est_pas_mise_au_siege_d_office(): void
    {
        $sans = $this->piece();
        $doute = $this->piece(['commercialMessage' => 'Livraison : Marcory et Yopougon']);
        $avec = $this->piece(['footer' => 'Livré à Yopougon']);

        $etat = $this->toutIntegrer();

        $this->assertSame(1, $etat['faites']);
        $this->assertEqualsCanonicalizing([$sans->id, $doute->id], $etat['a_la_main']);
        $this->assertStringContainsString('aucun point de livraison sur la facture', $etat['motifs'][$sans->id]);
        $this->assertSame('Dépôt Yopougon', $avec->fresh()->achat->pointDeVente->nom);
        $this->assertNull($sans->fresh()->achat_id);
    }

    public function test_la_fenetre_regroupe_les_factures_et_un_choix_par_lot_les_integre(): void
    {
        // Le même lieu, écrit deux fois autrement, chez deux fournisseurs.
        $a = $this->piece(['commercialMessage' => 'Lieu de livraison : SS LA ANGRE 8ème']);
        $b = $this->piece(['commercialMessage' => 'Lieu de livraison : SS LA ANGRE 8EME'], ['emetteur_nom' => 'VIVO']);
        $c = $this->piece();
        $this->piece(['commercialMessage' => 'Livraison : Marcory']);

        $groupes = $this->getJson(route('admin.ventes.portail_fne.sites_a_choisir'))->assertOk()->json('groupes');
        $this->assertCount(2, $groupes, 'Marcory est reconnu : il ne se choisit pas.');
        $this->assertSame([$a->id, $b->id], array_column($groupes[0]['pieces'], 'id'));
        $this->assertTrue($groupes[0]['livraison']);
        $this->assertSame('GROSSISTE SA', $groupes[1]['libelle']);
        $this->assertSame($this->siege->id, $groupes[1]['proposition'], 'Le siège est proposé.');

        $this->postJson(route('admin.ventes.portail_fne.affecter_les_sites'), ['affectations' => [
            ['point_de_vente_id' => $this->marcory->id, 'factures' => [$a->id, $b->id]],
            ['point_de_vente_id' => $this->siege->id, 'factures' => [$c->id]],
        ]])->assertOk()->assertJson(['affectees' => 3]);
        $this->assertSame(0, Achat::count(), 'Affecter n’intègre pas.');

        $etat = $this->toutIntegrer();
        $this->assertSame([], $etat['a_la_main']);
        $this->assertSame(4, $etat['faites']);
        $this->assertSame($this->marcory->id, $b->fresh()->achat->point_de_vente_id);
        $this->assertSame($this->siege->id, $c->fresh()->achat->point_de_vente_id);
        $this->assertSame([], $this->getJson(route('admin.ventes.portail_fne.sites_a_choisir'))->json('groupes'));
    }

    /** 22/12/2026 : « quand je fais la section avoirs, intégrer uniquement les avoirs ». */
    public function test_chaque_section_s_integre_seule(): void
    {
        $achat = $this->piece(['commercialMessage' => 'Livraison : Marcory']);
        $avoir = $this->piece(['parentReference' => $achat->reference], ['subtype' => 'refund']);
        $vente = $this->piece(['clientPointOfSale' => 'PDV-Marcory', 'clientNcc' => '', 'clientCompanyName' => 'CLIENT DE PASSAGE', 'paymentMethod' => 'cash'],
            ['liste_portail' => 'issued', 'emetteur_ncc' => '2155555T', 'emetteur_nom' => 'NEGOCE TEST']);
        $arrierePlan = app(IntegrationPortailEnArrierePlan::class);
        $section = function (?string $nature) use ($arrierePlan) {
            $this->assertSame($nature, $arrierePlan->demander($this->entreprise, $this->admin->id, false, $nature)['nature']);

            return $arrierePlan->lot($this->entreprise, 50);
        };

        // Les ventes seules : ni l'achat ni l'avoir ne bougent.
        $this->assertSame(1, $section('vente')['faites']);
        $this->assertSame(1, \App\Modules\Admin\Modeles\Vente::where('numero_fne', $vente->reference)->count());
        $this->assertSame(0, Achat::count());

        // Les avoirs seuls : sa facture attend, l'avoir l'attend et le dit.
        $etat = $section('avoir_achat');
        $this->assertSame(0, $etat['faites']);
        $this->assertStringContainsString('elle attend dans la section « Factures d’achat »', $etat['motifs'][$avoir->id]);
        $this->assertNull($achat->fresh()->achat_id, 'La facture n’est pas intégrée avec les avoirs.');

        $this->assertSame(1, $section('achat')['faites']);
        $this->assertSame(1, $section('avoir_achat')['faites']);
        $this->assertSame($achat->fresh()->achat_id, $avoir->fresh()->achat->parent_id);
    }

    public function test_la_fenetre_d_une_section_ne_demande_que_ses_factures(): void
    {
        $facture = $this->piece();
        $avoir = $this->piece([], ['subtype' => 'refund']);
        $ids = fn (string $nature) => collect($this->getJson(route('admin.ventes.portail_fne.sites_a_choisir', ['nature' => $nature]))->assertOk()->json('groupes'))
            ->flatMap(fn ($g) => array_column($g['pieces'], 'id'))->all();

        $this->assertSame([$facture->id], $ids('achat'));
        $this->assertSame([$avoir->id], $ids('avoir_achat'));
        $this->assertSame([], $ids('vente'));

        $this->get(route('admin.ventes.portail_fne.index'))->assertOk()
            ->assertSee('Intégrer les factures d’achat')->assertSee('Intégrer les avoirs fournisseurs')->assertSee('Tout intégrer')
            ->assertDontSee('Avoirs reçus')->assertDontSee('Avoirs émis');
    }

    public function test_on_n_affecte_ni_au_site_d_une_autre_entreprise_ni_une_facture_deja_integree(): void
    {
        $autre = Entreprise::create([
            'nom' => 'AUTRE SA', 'regime_imposition' => 'RNI', 'adresse' => 'Bouaké', 'rccm' => 'CI-BKE-2021-B-9',
            'ncc' => '2166666U', 'gerant_fonction' => 'Gérant', 'secteur_activite' => ['Commerce'], 'modules_actifs' => ['principal', 'ventes'],
        ]);
        $ailleurs = PointDeVente::create(['entreprise_id' => $autre->id, 'nom' => 'Bouaké', 'ville' => 'Bouaké', 'commune' => 'Bouaké']);
        $piece = $this->piece();
        $integree = $this->piece(['commercialMessage' => 'Livraison : Marcory']);
        $this->integrer($integree);

        $this->postJson(route('admin.ventes.portail_fne.affecter_les_sites'), ['affectations' => [
            ['point_de_vente_id' => $ailleurs->id, 'factures' => [$piece->id]],
        ]])->assertStatus(422);
        $this->postJson(route('admin.ventes.portail_fne.affecter_les_sites'), ['affectations' => [
            ['point_de_vente_id' => $this->siege->id, 'factures' => [$integree->id]],
        ]])->assertOk()->assertJson(['affectees' => 0]);

        $this->assertNull($piece->fresh()->point_de_vente_id);
        $this->assertSame($this->marcory->id, $integree->fresh()->point_de_vente_id);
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

    public function test_les_noms_des_stations_de_neyd(): void
    {
        $sites = collect(['7è TRANCHE 1', '7è TRANCHE 2', 'ANGRE CHU', 'AUTOROUTE DU NORD'])
            ->map(fn ($nom, $i) => (object) ['id' => $i + 1, 'nom' => $nom, 'ville' => 'Abidjan', 'commune' => $nom === 'ANGRE CHU' ? 'Angré' : 'Cocody']);
        $attendus = [
            'SS ANGRE 7EME TRANCHE 2' => '7è TRANCHE 2',
            'SS ANGRE CHU'            => 'ANGRE CHU',
            'SS AUTOROUTE DU NORD'    => 'AUTOROUTE DU NORD',
            // Tranche 1 ou 2 ? Et aucune station « 8ème » : à l'utilisateur.
            'SS LA ANGRE 7 eme'       => null,
            'SS LA ANGRE 8ème'        => null,
        ];
        foreach ($attendus as $lieu => $nom) {
            $avis = app(SiteDUneFactureRecueService::class)->decider($sites, ['commercialMessage' => "Lieu de livraison : {$lieu}"]);
            $this->assertSame($nom, SiteDUneFactureRecueService::aChoisir($avis['code']) ? null : $avis['site']->nom, $lieu);
        }
    }

    public function test_entre_siege_et_facturation_siege_le_nom_exact_l_emporte(): void
    {
        $exact = $this->site('Siège', 'Plateau');

        $this->assertSame($exact->id, app(SiteDUneFactureRecueService::class)
            ->siege(PointDeVente::where('entreprise_id', $this->entreprise->id)->get())?->id);
    }

    public function test_l_ecran_montre_le_point_de_vente_et_la_raison(): void
    {
        $this->piece(['commercialMessage' => 'Livraison : Marcory']);

        $this->piece();

        $this->get(route('admin.ventes.portail_fne.index', ['nature' => 'achat']))->assertOk()
            ->assertSee('Affectation automatique')->assertSee('livraison « Marcory » lue sur la facture')
            ->assertSee('Siège proposé, à confirmer')->assertSee('id="choix-des-sites"', false);
    }

    public function test_le_constat_ne_modifie_rien(): void
    {
        $integree = $this->piece(['commercialMessage' => 'Livraison : Marcory']);
        $this->integrer($integree, ['point_de_vente_id' => $this->siege->id]);
        $this->piece();

        $this->artisan('portail-fne:sites-des-achats', ['entreprise' => $this->entreprise->id])
            ->expectsOutputToContain('Siège reconnu : FACTURATION SIEGE')
            ->expectsOutputToContain('1 à choisir (siège proposé)')
            ->expectsOutputToContain('Déjà intégrées : 1, dont 1 dont le point de livraison désigne un autre point de vente')
            ->assertSuccessful();

        $this->assertSame($this->siege->id, $integree->fresh()->achat->point_de_vente_id);
        $this->assertSame(1, Achat::count());
    }

    /** @return array<string, array{string, string|null}> */
    public static function lieux(): array
    {
        return [
            'faute de frappe'         => ['Livré à Macory', 'PDV-Marcory'],
            'abréviation'             => ['Livraison yop', 'Dépôt Yopougon'],
            'sur la ligne suivante'   => ["Point de livraison\nMarcory", 'PDV-Marcory'],
            'phrase commerciale'      => ['Livraison gratuite dans tout Marcory', null],
            'adresse du fournisseur'  => ['Siège social : Marcory, rue du Canal', null],
            'bon de livraison'        => ['Bon de livraison : 123 Marcory', null],
            'provenance'              => ['Livraison par notre dépôt de Marcory', null],
            'paiement à la livraison' => ['Paiement à la livraison soit en espèces soit par chèque', null],
            'lieu inconnu'            => ['Livraison : Bouaké', null],
        ];
    }

    #[DataProvider('lieux')]
    public function test_la_lecture_du_point_de_livraison(string $texte, ?string $attendu): void
    {
        $sites = PointDeVente::where('entreprise_id', $this->entreprise->id)->get();
        $avis = app(SiteDUneFactureRecueService::class)->decider($sites, ['commercialMessage' => $texte], [], 'NEGOCE TEST');

        $this->assertSame($attendu, SiteDUneFactureRecueService::aChoisir($avis['code']) ? null : $avis['site']->nom);
    }
}
