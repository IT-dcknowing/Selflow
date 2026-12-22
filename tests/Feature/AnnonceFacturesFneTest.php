<?php

namespace Tests\Feature;

use App\Mail\NouvellesFacturesFne;
use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\FneCredential;
use App\Modules\Admin\Modeles\GroupeEntreprises;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Admin\Modeles\PortailFneFactureRecue;
use App\Modules\Admin\Modeles\PortailFneImport;
use App\Modules\Admin\Modeles\Vente;
use App\Modules\Admin\Services\AnnonceFacturesFneService;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Le courriel des nouvelles factures FNE aux administrateurs (22/12/2026) :
 * groupé par passage, jamais deux fois, jamais pour une ancienne facture, et
 * jamais depuis la copie de test. Aucun envoi réel : Mail::fake().
 */
class AnnonceFacturesFneTest extends TestCase
{
    use RefreshDatabase;

    private Entreprise $entreprise;
    private Utilisateur $admin;
    private string $depot;
    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Carbon::setTestNow('2026-12-22 13:40:00');

        $this->depot = sys_get_temp_dir() . '/annonce-fne-' . uniqid();
        config([
            'app.url' => 'https://selflow.dc-knowing.com',
            'selflow.portail_fne.courriels.actif' => true,
            'selflow.portail_fne.scraper.actif' => true,
            'selflow.portail_fne.scraper.passages' => '01:00,13:00,20:00',
            'selflow.portail_fne.dossier_import' => $this->depot,
        ]);

        $this->entreprise = $this->entreprise('B-HOME TEST', '2155555T');
        $this->admin = $this->utilisateur('admin@bhome.ci', $this->entreprise);
        $this->premierReleve($this->entreprise, '2026-12-01 08:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        \Illuminate\Support\Facades\File::deleteDirectory($this->depot);
        parent::tearDown();
    }

    private function entreprise(string $nom, string $ncc): Entreprise
    {
        $e = Entreprise::create(['nom' => $nom, 'ncc' => $ncc, 'modules_actifs' => ['principal', 'ventes', 'achats']]);
        $e->forceFill(['created_at' => '2026-10-01 08:00:00'])->saveQuietly();
        FneCredential::create(['entreprise_id' => $e->id, 'ncc_associe' => $ncc, 'acces_mot_de_passe' => 'x', 'telechargement_actif' => true]);

        return $e;
    }

    private function utilisateur(string $email, Entreprise $e, array $champs = []): Utilisateur
    {
        return Utilisateur::create($champs + ['nom' => 'Kouassi', 'prenom' => 'Awa', 'email' => $email,
            'password' => bcrypt('secret-de-test'), 'role' => 'admin', 'statut' => 'actif', 'entreprise_id' => $e->id]);
    }

    private function premierReleve(Entreprise $e, string $quand, string $type = 'achats'): PortailFneImport
    {
        $import = PortailFneImport::create(['entreprise_id' => $e->id, 'login' => $e->ncc, 'date_scraping' => substr($quand, 0, 10),
            'type' => $type, 'fichier_nom' => 'releve.json', 'fichier_empreinte' => hash('sha256', uniqid('', true)),
            'statut' => PortailFneImport::STATUT_IMPORTE]);
        $import->forceFill(['created_at' => $quand, 'updated_at' => $quand])->saveQuietly();

        return $import;
    }

    private function piece(array $champs = [], ?Entreprise $e = null): PortailFneFactureRecue
    {
        $e ??= $this->entreprise;
        $this->n++;

        return PortailFneFactureRecue::create($champs + [
            'import_id' => PortailFneImport::where('entreprise_id', $e->id)->value('id'), 'entreprise_id' => $e->id,
            'login' => $e->ncc, 'date_scraping' => '2026-12-22', 'reference' => sprintf('0100432G26%09d', $this->n),
            'type' => 'invoice', 'subtype' => 'normal', 'liste_portail' => 'received', 'date_facture' => '2026-12-22 10:00:00',
            'emetteur_ncc' => '0100432G', 'emetteur_nom' => 'GROSSISTE SA', 'montant_ttc' => 11800,
            'statut_rapprochement' => PortailFneFactureRecue::A_RAPPROCHER,
        ]);
    }

    private function passer(): void
    {
        $this->artisan('portail-fne:annoncer')->assertSuccessful();
    }

    public function test_un_seul_courriel_groupe_par_passage_avec_les_nombres(): void
    {
        $this->piece();
        $this->piece();
        $this->piece(['liste_portail' => 'issued', 'emetteur_ncc' => '2155555T']);
        $this->piece(['subtype' => 'refund']);

        $this->passer();
        $this->passer();

        Mail::assertSentCount(1);
        Mail::assertSent(NouvellesFacturesFne::class, function (NouvellesFacturesFne $m) {
            $html = $m->render();
            $this->assertSame('B-HOME TEST : 4 nouvelles factures FNE', $m->envelope()->subject);
            $this->assertSame(['achats' => 2, 'ventes' => 1, 'avoirs_recus' => 1, 'avoirs_emis' => 0], $m->nombres);
            $this->assertStringContainsString('Relevé du 22/12/2026 à 13 h', $html);
            $this->assertStringContainsString('Bonjour Awa', $html);
            $this->assertStringNotContainsString('GROSSISTE', $html);
            $this->assertStringNotContainsString('Changer d', $html);

            return $m->hasTo('admin@bhome.ci');
        });
        $this->assertDatabaseHas('portail_fne_annonces', ['entreprise_id' => $this->entreprise->id, 'statut' => 'envoye', 'envoyes' => 1]);
    }

    public function test_rien_de_nouveau_pas_de_courriel_et_ce_qui_arrive_ensuite_attend_le_passage_suivant(): void
    {
        $this->passer();
        Mail::assertNothingSent();

        // « Actualiser » à 15 h : on attend 20 h.
        $this->piece();
        Carbon::setTestNow('2026-12-22 15:30:00');
        $this->passer();
        Mail::assertNothingSent();

        Carbon::setTestNow('2026-12-22 20:30:00');
        $this->passer();
        Mail::assertSentCount(1);

        Carbon::setTestNow('2026-12-23 01:30:00');
        $this->passer();
        Mail::assertSentCount(1);
    }

    public function test_une_facture_anterieure_au_branchement_de_la_fne_ne_s_annonce_jamais(): void
    {
        $this->piece(['date_facture' => '2026-11-30 10:00:00']);
        $this->passer();
        Mail::assertNothingSent();
        $this->assertSame(0, PortailFneFactureRecue::whereNull('courriel_annonce_le')->count());

        // L'entreprise branchée aujourd'hui : son premier relevé rapporte toute l'année.
        $neuve = $this->entreprise('NEUVE', '2166666U');
        $this->utilisateur('chef@neuve.ci', $neuve);
        $this->premierReleve($neuve, '2026-12-22 15:00:00', 'ventes');
        foreach (['2026-02-01', '2026-12-21', '2026-12-22'] as $jour) {
            $this->piece(['date_facture' => $jour . ' 09:00:00'], $neuve);
        }
        Carbon::setTestNow('2026-12-22 20:30:00');
        $this->passer();
        Mail::assertNothingSent();

        $this->piece(['date_facture' => '2026-12-22 22:00:00'], $neuve);
        Carbon::setTestNow('2026-12-23 01:30:00');
        $this->passer();
        Mail::assertSentCount(1);
        Mail::assertSent(NouvellesFacturesFne::class, fn ($m) => $m->hasTo('chef@neuve.ci') && array_sum($m->nombres) === 1);
    }

    public function test_la_migration_marque_le_retard_deja_en_base(): void
    {
        $this->piece();
        $this->piece();
        $migration = require base_path('app/Modules/Admin/Migrations/2026_12_22_000001_annonces_des_factures_fne_par_courriel.php');
        $migration->down();

        // Avant la migration, le planificateur passe sans rien casser.
        $this->passer();

        $migration->up();
        $this->assertSame(0, PortailFneFactureRecue::whereNull('courriel_annonce_le')->count());
        $this->passer();
        Mail::assertNothingSent();

        $this->piece();
        Carbon::setTestNow('2026-12-22 20:30:00');
        $this->passer();
        Mail::assertSent(NouvellesFacturesFne::class, fn ($m) => array_sum($m->nombres) === 1);
    }

    public function test_rien_ne_part_de_la_copie_de_test_ni_sans_le_reglage(): void
    {
        $this->piece();
        config(['app.url' => 'https://selflow-dev.dc-knowing.com']);
        $this->passer();
        Mail::assertNothingSent();

        $this->piece();
        config(['app.url' => 'https://selflow.dc-knowing.com', 'selflow.portail_fne.courriels.actif' => false]);
        Carbon::setTestNow('2026-12-22 20:30:00');
        $this->passer();
        Mail::assertNothingSent();

        // Allumé après coup : le retard ne part pas.
        config(['selflow.portail_fne.courriels.actif' => true]);
        $this->passer();
        Carbon::setTestNow('2026-12-23 01:30:00');
        $this->passer();
        Mail::assertNothingSent();
    }

    public function test_les_ventes_de_selflow_et_les_pieces_ecartees_ne_comptent_pas(): void
    {
        $site = PointDeVente::create(['entreprise_id' => $this->entreprise->id, 'nom' => 'Siège', 'ville' => 'Abidjan', 'commune' => 'Cocody']);
        Vente::create(['point_de_vente_id' => $site->id, 'numero_facture' => 'VTE-1', 'date_vente' => '2026-12-22', 'mode_paiement' => 'Banque',
            'montant_ht' => 1000, 'montant_tva' => 0, 'montant_ttc' => 1000, 'etape' => 'Facture', 'statut' => 'Payé'])
            ->forceFill(['numero_fne' => 'CONNUE-1'])->saveQuietly();

        $this->piece(['liste_portail' => 'issued', 'reference' => 'CONNUE-1']);
        $this->piece(['emetteur_ncc' => '2155555 T']);
        $this->piece(['statut_rapprochement' => PortailFneFactureRecue::ECARTEE]);
        $this->passer();

        Mail::assertNothingSent();
        $this->assertDatabaseHas('portail_fne_annonces', ['statut' => 'rien']);
    }

    public function test_seuls_les_administrateurs_actifs_de_l_entreprise_recoivent(): void
    {
        $this->utilisateur('second@bhome.ci', $this->entreprise);
        $this->utilisateur('parti@bhome.ci', $this->entreprise, ['statut' => 'inactif']);
        $this->utilisateur('adresse invalide', $this->entreprise);
        $this->utilisateur('caisse@bhome.ci', $this->entreprise, ['role' => 'caissier']);
        $autre = $this->entreprise('AUTRE', '2177777V');
        $this->premierReleve($autre, '2026-12-01 08:00:00');
        $this->utilisateur('admin@autre.ci', $autre);

        $this->piece();
        $this->passer();

        Mail::assertSentCount(2);
        foreach (['admin@bhome.ci', 'second@bhome.ci'] as $adresse) {
            Mail::assertSent(NouvellesFacturesFne::class, fn ($m) => $m->hasTo($adresse));
        }
    }

    public function test_l_administrateur_d_un_groupe_recoit_un_courriel_par_entreprise(): void
    {
        $filiale = $this->entreprise('FILIALE', '2188888W');
        $this->premierReleve($filiale, '2026-12-01 08:00:00');
        $groupe = GroupeEntreprises::create(['nom' => 'Groupe', 'actif' => true]);
        $groupe->entreprises()->attach([$this->entreprise->id, $filiale->id]);
        $groupe->utilisateurs()->attach($this->admin->id);

        $this->piece();
        $this->piece([], $filiale);
        $this->passer();

        Mail::assertSentCount(2);
        Mail::assertSent(NouvellesFacturesFne::class, fn ($m) => $m->entreprise->is($filiale) && $m->hasTo('admin@bhome.ci')
            && str_contains($m->render(), 'passez sur FILIALE'));
    }

    public function test_on_attend_la_fin_des_releves_de_l_entreprise(): void
    {
        $this->piece();

        Cache::forever('portail-fne:file', ['2155555T|achats']);
        $this->passer();
        Mail::assertNothingSent();

        // Le fichier vient d'être déposé : il n'est peut-être pas encore rangé.
        Cache::forever('portail-fne:file', []);
        mkdir($this->depot . '/achats', 0777, true);
        touch($this->depot . '/achats/2155555T_20261222.json', now()->subMinutes(2)->getTimestamp());
        $this->passer();
        Mail::assertNothingSent();

        touch($this->depot . '/achats/2155555T_20261222.json', now()->subMinutes(12)->getTimestamp());
        clearstatcache();
        $this->passer();
        Mail::assertSentCount(1);
    }

    public function test_un_robot_bloque_n_empeche_pas_l_annonce_au_bout_de_quatre_heures(): void
    {
        $this->piece();
        Cache::forever('portail-fne:file', ['2155555T|achats']);
        Carbon::setTestNow('2026-12-22 17:05:00');
        $this->passer();
        Mail::assertSentCount(1);
    }

    public function test_un_envoi_rate_rend_les_factures_au_passage_suivant(): void
    {
        $this->piece();
        config(['mail.default' => 'log']); // aucun transport réel : EnvoiCourriel rend faux
        $this->passer();
        Mail::assertNothingSent();
        $this->assertDatabaseHas('portail_fne_annonces', ['statut' => 'echec', 'non_partis' => 1]);
        $this->assertSame(1, PortailFneFactureRecue::whereNull('courriel_annonce_le')->count());

        config(['mail.default' => 'array']);
        $this->passer();
        Mail::assertNothingSent();
        Carbon::setTestNow('2026-12-22 20:30:00');
        $this->passer();
        Mail::assertSentCount(1);
    }

    public function test_le_constat_n_envoie_et_ne_marque_rien_et_l_essai_n_ecrit_qu_a_l_adresse_donnee(): void
    {
        $this->piece();
        $this->artisan('portail-fne:annoncer', ['--constat' => true])->expectsOutputToContain('ALLUMÉS')->assertSuccessful();
        Mail::assertNothingSent();
        $this->assertSame(1, PortailFneFactureRecue::whereNull('courriel_annonce_le')->count());
        $this->assertSame(0, DB::table('portail_fne_annonces')->count());

        $this->artisan('portail-fne:annoncer', ['--essai' => 'moi@exemple.ci'])->assertSuccessful();
        Mail::assertSentCount(1);
        Mail::assertSent(NouvellesFacturesFne::class, fn ($m) => $m->hasTo('moi@exemple.ci') && str_starts_with($m->envelope()->subject, '[Essai]'));
    }

    public function test_le_planificateur_porte_l_annonce(): void
    {
        $taches = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->map(fn ($e) => (string) $e->command);
        $this->assertTrue($taches->contains(fn ($c) => str_contains($c, 'portail-fne:annoncer')));
    }
}
