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
use App\Modules\Admin\Services\ImportFacturesEmisesService;
use App\Modules\Admin\Services\IntegrationFacturePortailService;
use App\Modules\Admin\Services\IntegrationPortailEnArrierePlan;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * « Tout intégrer » rapide, et le point de vente unique posé d'office
 * (16/12/2026, L'ARTISAN AUTOMOBILE : 2 pièces intégrées en dix minutes,
 * 3 « à compléter à la main » sans raison donnée).
 */
class IntegrationRapideSiteUniqueTest extends TestCase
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

    public function test_avec_un_seul_site_ventes_et_achats_s_integrent_sans_rien_a_la_main(): void
    {
        $vente = $this->piece('issued');
        $achat = $this->piece('received');

        $this->arrierePlan()->demander($this->entreprise, $this->admin->id, false);
        $etat = $this->arrierePlan()->lot($this->entreprise, 50);

        $this->assertSame(2, $etat['faites']);
        $this->assertSame([], $etat['a_la_main']);
        $this->assertSame('termine', $etat['etat']);
        $this->assertSame($this->site->id, Vente::where('numero_fne', $vente->reference)->value('point_de_vente_id'));
        $this->assertSame($this->site->id, Achat::find($achat->fresh()->achat_id)?->point_de_vente_id);
    }

    public function test_un_seul_lot_a_la_fois_pour_une_entreprise(): void
    {
        $this->piece('issued');
        $this->arrierePlan()->demander($this->entreprise, $this->admin->id, false);

        $verrou = Cache::lock('integration-portail-lot:' . $this->entreprise->id, 60);
        $this->assertTrue($verrou->get());
        try {
            $etat = $this->arrierePlan()->lot($this->entreprise, 50);
            $this->assertSame(0, $etat['faites'], 'Un autre lot tourne : celui-ci n’intègre rien en double.');
            $this->assertSame(0, Vente::count());
        } finally {
            $verrou->release();
        }

        $this->assertSame(1, $this->arrierePlan()->lot($this->entreprise, 50)['faites']);
    }

    public function test_une_piece_deja_saisie_est_rapprochee_et_non_laissee_a_la_main(): void
    {
        $recue = $this->piece('received');
        $this->arrierePlan()->demander($this->entreprise, $this->admin->id, false);

        // L'achat est saisi après la demande, sous le numéro du fournisseur.
        $fournisseur = Fournisseur::create(['entreprise_id' => $this->entreprise->id, 'nom' => 'CFAO MOTORS', 'ncc' => '0100432G']);
        $saisi = Achat::create([
            'point_de_vente_id' => $this->site->id, 'fournisseur_id' => $fournisseur->id, 'numero_facture' => 'ACH-TEST-1',
            'numero_facture_fournisseur' => $recue->reference, 'date_achat' => '2026-12-10',
            'montant_ht' => 10000, 'montant_tva' => 1800, 'montant_ttc' => 11800, 'statut' => 'Payé', 'mode_paiement' => 'Espèces',
        ]);

        $etat = $this->arrierePlan()->lot($this->entreprise, 50);

        $this->assertSame([], $etat['a_la_main']);
        $this->assertSame($saisi->id, $recue->fresh()->achat_id);
        $this->assertSame(1, Achat::count(), 'Pas de second achat pour la même pièce.');
    }

    public function test_la_raison_d_une_piece_a_la_main_est_gardee(): void
    {
        // Deux sites : l'achat ne sait pas lequel l'a reçu.
        PointDeVente::create(['entreprise_id' => $this->entreprise->id, 'nom' => 'Atelier Yopougon', 'ville' => 'Abidjan', 'commune' => 'Yopougon']);
        $achat = $this->piece('received');

        $this->arrierePlan()->demander($this->entreprise, $this->admin->id, false);
        $etat = $this->arrierePlan()->lot($this->entreprise, 50);

        $this->assertSame([$achat->id], $etat['a_la_main']);
        $this->assertStringContainsString('Choisissez le point de vente', $etat['motifs'][$achat->id]);
    }

    /** 16/12/2026 : des avoirs de 2025 sur des factures d'avant Selflow restaient « à la main ». */
    public function test_un_avoir_emis_sans_facture_d_origine_s_integre_seul(): void
    {
        $avoir = $this->piece('issued', ['subtype' => 'refund', 'montant_ttc' => -11800, 'montant_ht' => -10000, 'montant_tva' => -1800, 'net_a_payer' => -11800],
            ['parentReference' => '2197588Q25000000047', 'clientNcc' => '0719324J', 'clientCompanyName' => 'GNA ASSURANCE']);

        $this->arrierePlan()->demander($this->entreprise, $this->admin->id, false);
        $etat = $this->arrierePlan()->lot($this->entreprise, 50);

        $this->assertSame([], $etat['a_la_main']);
        $vente = Vente::where('numero_fne', $avoir->reference)->first();
        $this->assertNotNull($vente);
        $this->assertSame('avoir', $vente->type_facture);
        $this->assertNull($vente->parent_id);
        $this->assertSame($this->site->id, $vente->point_de_vente_id);
        $this->assertSame('GNA ASSURANCE', $vente->client?->nom);
        $this->assertStringContainsString('2197588Q25000000047', $vente->raison_avoir);
        $this->assertTrue(\App\Modules\Admin\Modeles\EcritureComptable::where('reference_document', $vente->numero_facture)->exists(), 'L’avoir passe en comptabilité.');
    }

    public function test_un_avoir_recu_sans_facture_d_origine_s_integre_seul(): void
    {
        $avoir = $this->piece('received', ['subtype' => 'refund'], ['parentReference' => '7502352H25000002335']);

        $this->arrierePlan()->demander($this->entreprise, $this->admin->id, false);
        $etat = $this->arrierePlan()->lot($this->entreprise, 50);

        $this->assertSame([], $etat['a_la_main']);
        $achat = Achat::find($avoir->fresh()->achat_id);
        $this->assertNotNull($achat);
        $this->assertSame('avoir', $achat->type_facture);
        $this->assertNull($achat->parent_id);
        $this->assertSame($this->site->id, $achat->point_de_vente_id);
        $this->assertStringContainsString('antérieure à Selflow', (string) $avoir->fresh()->note_rapprochement);
    }

    public function test_un_avoir_dont_la_facture_attend_dans_le_releve_s_y_rattache(): void
    {
        $origine = $this->piece('received');
        // L'avoir passe en premier (date plus ancienne) : sa facture est intégrée d'abord.
        $avoir = $this->piece('received', ['subtype' => 'refund', 'date_facture' => '2026-12-01 10:00:00'], ['parentReference' => $origine->reference]);

        $this->arrierePlan()->demander($this->entreprise, $this->admin->id, false);
        $etat = $this->arrierePlan()->lot($this->entreprise, 50);

        $this->assertSame([], $etat['a_la_main'], json_encode($etat['motifs'] ?? []));
        $this->assertSame(2, Achat::count());
        $this->assertSame($origine->fresh()->achat_id, Achat::find($avoir->fresh()->achat_id)?->parent_id);
    }

    public function test_dix_factures_du_meme_fournisseur_le_meme_jour_ne_vont_pas_au_meme_achat(): void
    {
        $premiere = $this->piece('received', [], [], 11800);
        $seconde = $this->piece('received', [], [], 23600);
        $fournisseur = Fournisseur::create(['entreprise_id' => $this->entreprise->id, 'nom' => 'CFAO MOTORS', 'ncc' => '0100432G']);

        // Un achat saisi à la main, au montant de la seconde.
        $saisi = Achat::create([
            'point_de_vente_id' => $this->site->id, 'fournisseur_id' => $fournisseur->id, 'numero_facture' => 'ACH-TEST-2',
            'date_achat' => '2026-12-10', 'montant_ht' => 20000, 'montant_tva' => 3600, 'montant_ttc' => 23600, 'statut' => 'Payé', 'mode_paiement' => 'Espèces',
        ]);

        $this->assertSame($saisi->id, $seconde->fresh()->achat_id, 'Le montant égal l’emporte.');
        $this->assertNull($premiere->fresh()->achat_id, 'Un achat ne porte qu’une pièce.');

        // Elle reste à intégrer, et s'intègre.
        $service = app(IntegrationFacturePortailService::class);
        $this->assertTrue($service->enAttente($this->entreprise)->pluck('id')->contains($premiere->id));
        $service->integrer($service->completes(collect([$premiere]))->first(), $this->entreprise, $this->admin->id);
        $this->assertNotNull($premiere->fresh()->achat_id);
        $this->assertSame($saisi->id, $seconde->fresh()->achat_id);
    }

    public function test_la_liste_legere_ecarte_toujours_notre_propre_bapa(): void
    {
        $this->piece('issued');
        $this->piece('received', ['emetteur_ncc' => '2197588Q']);

        $this->assertSame(1, app(IntegrationFacturePortailService::class)->enAttente($this->entreprise)->count());
    }
}
