<?php

namespace Tests\Feature;

use App\Modules\Admin\Modeles\Achat;
use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\Fournisseur;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Admin\Modeles\PortailFneFactureRecue;
use App\Modules\Admin\Modeles\PortailFneFactureRecueLigne;
use App\Modules\Admin\Modeles\PortailFneImport;
use App\Modules\Admin\Modeles\Vente;
use App\Modules\Admin\Modeles\FneCredential;
use App\Modules\Admin\Services\FileDuRobotService;
use App\Modules\Admin\Services\ImportFacturesEmisesService;
use App\Modules\Admin\Services\OriginesDesAvoirsService;
use App\Modules\Admin\Services\IntegrationFacturePortailService;
use App\Modules\Admin\Services\IntegrationPortailEnArrierePlan;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * La facture d'origine d'un avoir, cherchée sur le portail FNE (16/12/2026,
 * propriétaire : « l'avoir vient sur une facture d'origine… on cherche sa
 * facture d'abord… tout vient de la FNE »). L'avoir seul n'est qu'un dernier
 * recours.
 */
class FactureDOrigineDepuisLaFneTest extends TestCase
{
    use RefreshDatabase;

    private Entreprise $entreprise;
    private PointDeVente $site;
    private Utilisateur $admin;
    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->entreprise = Entreprise::create([
            'nom' => 'ATELIER TEST', 'regime_imposition' => 'RNI', 'adresse' => 'Abidjan',
            'rccm' => 'CI-ABJ-2020-B-1', 'ncc' => '2197588Q', 'gerant_fonction' => 'Gérant',
            'secteur_activite' => ['Commerce'], 'modules_actifs' => ['principal', 'ventes', 'stock', 'comptabilite'],
        ]);
        $this->site = PointDeVente::create(['entreprise_id' => $this->entreprise->id, 'nom' => 'Atelier Treichville', 'ville' => 'Abidjan', 'commune' => 'Treichville']);
        $this->admin = Utilisateur::create([
            'nom' => 'Test', 'prenom' => 'Admin', 'email' => 'admin@atelier.ci', 'password' => bcrypt('secret-de-test'),
            'role' => 'admin', 'entreprise_id' => $this->entreprise->id, 'point_de_vente_id' => $this->site->id,
        ]);
        Auth::login($this->admin);

        $this->dossier = storage_path('framework/testing/origines-' . uniqid());
        mkdir($this->dossier . '/origines', 0777, true);
        config(['selflow.portail_fne.dossier_import' => $this->dossier]);
        config(['selflow.portail_fne.scraper.actif' => true]);
        FneCredential::create([
            'entreprise_id' => $this->entreprise->id, 'ncc_associe' => '2197588Q',
            'acces_mot_de_passe' => 'secret-de-test', 'telechargement_actif' => true,
        ]);
        Cache::flush();
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dossier . '/origines/*') ?: [] as $f) {
            unlink($f);
        }
        @rmdir($this->dossier . '/origines');
        @rmdir($this->dossier);
        parent::tearDown();
    }

    private string $dossier;

    private const ORIGINE = '2197588Q25000000047';

    private function avoirEmis(): PortailFneFactureRecue
    {
        return $this->piece('issued', ['subtype' => 'refund', 'montant_ttc' => -11800, 'montant_ht' => -10000, 'montant_tva' => -1800, 'net_a_payer' => -11800],
            ['parentReference' => self::ORIGINE, 'clientNcc' => '0719324J', 'clientCompanyName' => 'GNA ASSURANCE']);
    }

    /** Ce que `origines.js` dépose après être allé au portail. */
    private function reponseDuPortail(array $factures): void
    {
        file_put_contents($this->dossier . '/origines/2197588Q_20261216.json', json_encode([
            'login' => '2197588Q',
            'periode' => ['du' => '2025-01-01', 'au' => '2026-12-16'],
            'references_demandees' => ['issued' => [self::ORIGINE], 'received' => []],
            'factures' => $factures,
        ]));
    }

    private function piece(string $liste, array $champs = [], array $brut = [], float $ttc = 11800): PortailFneFactureRecue
    {
        $this->n++;
        $import = PortailFneImport::create([
            'entreprise_id' => $this->entreprise->id, 'login' => '2197588Q', 'date_scraping' => now()->toDateString(),
            'type' => ImportFacturesEmisesService::TYPE, 'fichier_nom' => 'releve.json',
            'fichier_empreinte' => hash('sha256', uniqid('', true)), 'statut' => PortailFneImport::STATUT_IMPORTE,
        ]);
        $recue = $liste === 'received';
        $ht = round($ttc / 1.18, 2);
        $f = PortailFneFactureRecue::create(array_merge([
            'import_id' => $import->id, 'date_scraping' => now()->toDateString(),
            'entreprise_id' => $this->entreprise->id, 'login' => '2197588Q', 'reference' => sprintf('2197588Q26%09d', $this->n),
            'fne_id' => 'id-' . $this->n, 'token' => 'tok-' . $this->n, 'type' => 'invoice', 'subtype' => 'normal',
            'liste_portail' => $liste, 'date_facture' => '2026-12-10 10:00:00',
            'montant_ht' => $ht, 'montant_tva' => round($ttc - $ht, 2), 'montant_ttc' => $ttc, 'net_a_payer' => $ttc,
            'timbre_fiscal' => 0, 'autres_taxes' => 0, 'moyen_paiement' => 'cash',
            'statut_rapprochement' => PortailFneFactureRecue::A_RAPPROCHER,
            'emetteur_ncc' => $recue ? '0100432G' : '2197588Q', 'emetteur_nom' => $recue ? 'CFAO MOTORS' : 'ATELIER TEST',
            'contenu_brut' => array_merge([
                // Un nom de site du portail qui ne ressemble pas à celui de Selflow.
                'clientPointOfSale' => 'POINT DE VENTE PRINCIPAL',
                'clientCompanyName' => $recue ? 'ATELIER TEST' : 'CLIENT DE PASSAGE', 'clientNcc' => $recue ? '2197588Q' : '',
                'paymentMethod' => 'cash', 'company' => ['sector' => 'Commerce'],
            ], $brut),
        ], $champs));
        PortailFneFactureRecueLigne::create([
            'facture_recue_id' => $f->id, 'designation' => 'MAIN D OEUVRE', 'quantite' => 1, 'unite' => 'u',
            'prix_unitaire' => $ht, 'remise' => 0, 'taxes' => [['shortName' => 'TVA', 'amount' => 18]],
        ]);

        return $f->fresh();
    }

    private function arrierePlan(): IntegrationPortailEnArrierePlan
    {
        return app(IntegrationPortailEnArrierePlan::class);
    }

    public function test_sans_origine_dans_selflow_ni_le_releve_l_avoir_attend_le_portail(): void
    {
        $avoir = $this->avoirEmis();

        $this->arrierePlan()->demander($this->entreprise, $this->admin->id, false);
        $etat = $this->arrierePlan()->lot($this->entreprise, 50);

        $this->assertSame([], $etat['a_la_main'], 'Rien à faire à la main.');
        $this->assertSame([$avoir->id], $etat['attente']);
        $this->assertSame('termine', $etat['etat']);
        $this->assertSame(0, Vente::count(), 'L’avoir ne s’intègre pas seul tant que le portail n’a pas répondu.');
        $this->assertContains('2197588Q|origines', FileDuRobotService::file());
        $this->assertSame([self::ORIGINE], app(OriginesDesAvoirsService::class)->manquantes('2197588Q')['issued']);
    }

    public function test_la_facture_de_2025_rapportee_du_portail_sert_de_reference_seule(): void
    {
        $avoir = $this->avoirEmis();
        $this->reponseDuPortail([[
            'id' => 'fne-2025', 'token' => 'tok-2025', 'reference' => self::ORIGINE, 'type' => 'invoice', 'subtype' => 'normal',
            'listing_source' => 'issued', 'date' => '2025-10-02T09:30:00.000Z', 'paymentMethod' => 'cash',
            'totalBeforeTaxes' => 10000, 'totalTaxes' => 1800, 'fiscalStamp' => 0, 'totalAfterTaxes' => 11800, 'totalDue' => 11800,
            'clientNcc' => '0719324J', 'clientCompanyName' => 'GNA ASSURANCE', 'clientPointOfSale' => 'POINT DE VENTE PRINCIPAL',
            'company' => ['ncc' => '2197588Q', 'name' => 'ATELIER TEST'],
            'items' => [['description' => 'MAIN D OEUVRE', 'quantity' => 1, 'amount' => 10000, 'taxes' => [['shortName' => 'TVA', 'amount' => 18]]]],
        ]]);
        $ecrituresAvant = \App\Modules\Admin\Modeles\EcritureComptable::count();

        $this->arrierePlan()->demander($this->entreprise, $this->admin->id, false);
        $etat = $this->arrierePlan()->lot($this->entreprise, 50);

        $this->assertSame([], $etat['a_la_main'], json_encode($etat['motifs'] ?? []));
        $this->assertSame([], $etat['attente']);

        // La facture de 2025 n'est ni une vente, ni une pièce du relevé : une référence.
        $this->assertNull(Vente::where('numero_fne', self::ORIGINE)->first(), 'Aucune vente de 2025.');
        $this->assertSame(0, PortailFneFactureRecue::where('reference', self::ORIGINE)->count(), 'Rien dans le relevé.');
        $reference = \App\Modules\Admin\Modeles\PortailFneFactureOrigine::where('reference', self::ORIGINE)->first();
        $this->assertNotNull($reference);
        $this->assertSame('2025-10-02', $reference->date_facture->toDateString());
        $this->assertSame(11800.0, $reference->montant_ttc);

        // L'avoir s'intègre en 2026, ses écritures normales, et nomme sa facture d'origine.
        $avoirVente = Vente::where('numero_fne', $avoir->reference)->first();
        $this->assertNotNull($avoirVente);
        $this->assertNull($avoirVente->parent_id);
        $this->assertStringContainsString(self::ORIGINE, $avoirVente->raison_avoir);
        $this->assertStringContainsString('du 02/10/2025', $avoirVente->raison_avoir);
        $this->assertStringContainsString('référence seule', (string) $avoir->fresh()->note_rapprochement);
        $ecritures = \App\Modules\Admin\Modeles\EcritureComptable::where('reference_document', $avoirVente->numero_facture)->get();
        $this->assertNotEmpty($ecritures, 'L’avoir passe en comptabilité.');
        $this->assertSame($ecritures->count(), \App\Modules\Admin\Modeles\EcritureComptable::count() - $ecrituresAvant, 'Seules les écritures de l’avoir.');
        $this->assertSame(1, Vente::count());
        $this->assertSame([], FileDuRobotService::file(), 'Le portail n’est pas interrogé de nouveau.');
    }

    public function test_le_portail_n_est_interroge_que_sur_les_annees_anterieures(): void
    {
        $this->avoirEmis();
        $manquantes = app(OriginesDesAvoirsService::class)->manquantes('2197588Q');

        $this->assertSame('2025-01-01', $manquantes['du']);
        $this->assertSame(now()->subYear()->endOfYear()->toDateString(), $manquantes['au']);
    }

    public function test_ce_que_la_version_precedente_a_mis_au_releve_se_range_en_reference(): void
    {
        $piece = $this->piece('issued', ['reference' => self::ORIGINE, 'date_facture' => '2025-10-02 09:30:00']);
        PortailFneImport::whereKey($piece->import_id)->update(['type' => 'origines']);

        $this->artisan('portail-fne:origines-version-precedente')->assertSuccessful();
        $this->assertSame(1, PortailFneFactureRecue::where('reference', self::ORIGINE)->count(), 'Sans --defaire, rien ne change.');

        $this->artisan('portail-fne:origines-version-precedente', ['--defaire' => true])->assertSuccessful();
        $this->assertSame(0, PortailFneFactureRecue::where('reference', self::ORIGINE)->count());
        $this->assertSame(1, \App\Modules\Admin\Modeles\PortailFneFactureOrigine::where('reference', self::ORIGINE)->count());
    }

    public function test_absente_du_portail_l_avoir_s_integre_seul_en_dernier_recours(): void
    {
        $avoir = $this->avoirEmis();
        $this->reponseDuPortail([]);

        $this->arrierePlan()->demander($this->entreprise, $this->admin->id, false);
        $etat = $this->arrierePlan()->lot($this->entreprise, 50);

        $this->assertSame([], $etat['a_la_main']);
        $this->assertSame([], $etat['attente']);
        $vente = Vente::where('numero_fne', $avoir->reference)->first();
        $this->assertNotNull($vente);
        $this->assertNull($vente->parent_id);
        $this->assertStringContainsString('introuvable sur le portail FNE', (string) $avoir->fresh()->note_rapprochement);
    }

    public function test_robot_eteint_l_avoir_s_integre_seul(): void
    {
        config(['selflow.portail_fne.scraper.actif' => false]);
        $avoir = $this->avoirEmis();

        $this->arrierePlan()->demander($this->entreprise, $this->admin->id, false);
        $etat = $this->arrierePlan()->lot($this->entreprise, 50);

        $this->assertSame([], $etat['attente']);
        $this->assertNotNull(Vente::where('numero_fne', $avoir->reference)->first());
        $this->assertStringContainsString('antérieure à Selflow', (string) $avoir->fresh()->note_rapprochement);
    }

    public function test_trois_recherches_sans_reponse_dans_la_journee_puis_l_avoir_s_integre_seul(): void
    {
        $avoir = $this->avoirEmis();
        $service = app(OriginesDesAvoirsService::class);

        for ($i = 0; $i < 3; $i++) {
            Cache::forget('portail-fne:file');
            $this->assertSame(OriginesDesAvoirsService::DEMANDEE, $service->chercherAuPortail($avoir, self::ORIGINE));
        }
        Cache::forget('portail-fne:file');
        $this->assertSame(OriginesDesAvoirsService::IMPOSSIBLE, $service->chercherAuPortail($avoir, self::ORIGINE));
    }
}
