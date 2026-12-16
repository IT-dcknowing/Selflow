<?php

namespace Tests\Feature;

use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\PortailFneFactureRecue;
use App\Modules\Admin\Modeles\PortailFneImport;
use App\Modules\Admin\Services\ImportAvoirsService;
use App\Modules\Admin\Services\ImportFacturesEmisesService;
use App\Modules\Admin\Services\ImportFacturesRecuesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Relevés du portail rangés par paquets (16/12/2026) : le relevé des ventes de
 * 2197588Q (3 680 factures) tombait avec « 2006 MySQL server has gone away »,
 * et la ligne d'erreur empêchait ensuite toute relecture du fichier.
 */
class ReleveFneParPaquetsTest extends TestCase
{
    use RefreshDatabase;

    private const NCC = '2197588Q';

    private string $dossier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dossier = storage_path('framework/testing/releve-paquets-' . uniqid());
        mkdir($this->dossier, 0777, true);

        Entreprise::create([
            'nom'               => "L'ARTISAN AUTOMOBILE TEST",
            'regime_imposition' => 'RNI',
            'adresse'           => 'Abidjan',
            'rccm'              => 'CI-ABJ-2026-B-' . random_int(10000, 99999),
            'ncc'               => self::NCC,
            'gerant_fonction'   => 'Gérant',
            'secteur_activite'  => ['Commerce'],
            'modules_actifs'    => ['principal', 'ventes', 'achats'],
        ]);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dossier . '/*') ?: [] as $fichier) {
            unlink($fichier);
        }
        @rmdir($this->dossier);

        parent::tearDown();
    }

    public function test_un_gros_releve_de_ventes_est_range_par_paquets_sans_recopier_le_fichier(): void
    {
        $chemin = $this->poser(self::NCC . '_20261216.json', 'listing=issued', $this->pieces(7, 'normal', 'issued'));

        $rapport = $this->ventesParDeux()->importerDossier($this->dossier, self::NCC);

        $this->assertSame(1, $rapport['importes']);
        $this->assertSame(0, $rapport['erreurs']);
        $this->assertSame(7, PortailFneFactureRecue::where('login', self::NCC)->count());

        $import = PortailFneImport::where('fichier_empreinte', hash_file('sha256', $chemin))->firstOrFail();
        $this->assertSame(PortailFneImport::STATUT_IMPORTE, $import->statut);
        $this->assertSame(7, (int) $import->lignes_importees);
        $this->assertNull($import->message);
        $this->assertArrayNotHasKey('factures', $import->donnees_brutes);
        $this->assertSame(7, $import->donnees_brutes['nombre_pieces']);
        $this->assertSame(self::NCC, $import->donnees_brutes['login']);
    }

    public function test_un_releve_tombe_avec_la_connexion_est_relu_sur_la_meme_ligne(): void
    {
        $chemin = $this->poser(self::NCC . '_20261216.json', 'listing=issued', $this->pieces(3, 'normal', 'issued'));
        $echec = PortailFneImport::create([
            'login'             => self::NCC,
            'date_scraping'     => '2026-12-16',
            'type'              => ImportFacturesEmisesService::TYPE,
            'fichier_nom'       => basename($chemin),
            'fichier_empreinte' => hash_file('sha256', $chemin),
            'statut'            => PortailFneImport::STATUT_ERREUR,
            'message'           => 'SQLSTATE[HY000]: General error: 2006 MySQL server has gone away',
        ]);

        $rapport = app(ImportFacturesEmisesService::class)->importerDossier($this->dossier, self::NCC);

        $this->assertSame(1, $rapport['importes']);
        $this->assertSame(0, $rapport['ignores']);
        $this->assertSame(3, PortailFneFactureRecue::where('login', self::NCC)->count());
        $this->assertSame(1, PortailFneImport::where('fichier_empreinte', $echec->fichier_empreinte)->count());
        $this->assertSame(PortailFneImport::STATUT_IMPORTE, $echec->fresh()->statut);

        // Puis il est bien « déjà lu ».
        $second = app(ImportFacturesEmisesService::class)->importerDossier($this->dossier, self::NCC);
        $this->assertSame(1, $second['ignores']);
    }

    public function test_une_lecture_interrompue_ou_un_message_traduit_est_aussi_relu(): void
    {
        foreach ([
            'Lecture interrompue : le fichier sera relu au prochain passage.',
            'SQLSTATE[HY000]: Erreur générale : 2006 Le serveur MySQL a été déconnecté',
        ] as $i => $message) {
            $chemin = $this->poser(self::NCC . '_2026121' . $i . '.json', 'listing=issued', $this->pieces(1, 'normal', 'issued', "M{$i}"));
            PortailFneImport::create([
                'login'             => self::NCC,
                'date_scraping'     => '2026-12-1' . $i,
                'type'              => ImportFacturesEmisesService::TYPE,
                'fichier_nom'       => basename($chemin),
                'fichier_empreinte' => hash_file('sha256', $chemin),
                'statut'            => PortailFneImport::STATUT_ERREUR,
                'message'           => $message,
            ]);
        }

        $rapport = app(ImportFacturesEmisesService::class)->importerDossier($this->dossier, self::NCC);

        $this->assertSame(2, $rapport['importes']);
        $this->assertSame(2, PortailFneFactureRecue::where('login', self::NCC)->count());
    }

    public function test_un_fichier_illisible_reste_ecarte_comme_avant(): void
    {
        file_put_contents($this->dossier . '/' . self::NCC . '_20261216.json', '{pas du json');

        $premier = app(ImportFacturesEmisesService::class)->importerDossier($this->dossier, self::NCC);
        $this->assertSame(1, $premier['erreurs']);

        $second = app(ImportFacturesEmisesService::class)->importerDossier($this->dossier, self::NCC);
        $this->assertSame(1, $second['ignores']);
        $this->assertSame(0, $second['erreurs']);
        $this->assertSame(1, PortailFneImport::where('login', self::NCC)->count());
    }

    public function test_les_avoirs_sont_ranges_par_paquets(): void
    {
        $chemin = $this->poser(self::NCC . '_20261216.json', 'subtype=refund', $this->pieces(5, 'refund', 'issued'));

        $service = new class extends ImportAvoirsService {
            protected function tailleDuPaquet(): int
            {
                return 2;
            }
        };
        $rapport = $service->importerDossier($this->dossier, self::NCC);

        $this->assertSame(1, $rapport['importes']);
        $this->assertSame(5, PortailFneFactureRecue::where('login', self::NCC)->where('subtype', 'refund')->count());
        $import = PortailFneImport::where('fichier_empreinte', hash_file('sha256', $chemin))->firstOrFail();
        $this->assertSame(PortailFneImport::STATUT_IMPORTE, $import->statut);
        $this->assertArrayNotHasKey('factures', $import->donnees_brutes);
    }

    public function test_les_achats_sont_ranges_par_paquets(): void
    {
        $chemin = $this->poser(self::NCC . '_20261216.json', 'listing=received', $this->pieces(5, 'normal', 'received'));

        $service = new class extends ImportFacturesRecuesService {
            protected function tailleDuPaquet(): int
            {
                return 2;
            }
        };
        $rapport = $service->importerDossier($this->dossier, self::NCC);

        $this->assertSame(1, $rapport['importes']);
        $this->assertSame(5, PortailFneFactureRecue::where('login', self::NCC)->where('liste_portail', 'received')->count());
        $import = PortailFneImport::where('fichier_empreinte', hash_file('sha256', $chemin))->firstOrFail();
        $this->assertSame(PortailFneImport::STATUT_IMPORTE, $import->statut);
        $this->assertSame(5, (int) $import->lignes_importees);
        $this->assertArrayNotHasKey('factures', $import->donnees_brutes);
    }

    /** 16/12/2026, relevé #4737 : un timbre fiscal à null faisait échouer tout le relevé des avoirs. */
    public function test_un_montant_absent_vaut_zero_au_lieu_de_faire_echouer_le_releve(): void
    {
        $avoirs = array_map(fn ($p) => $p + ['fiscalStamp' => null, 'totalCustomTaxes' => null, 'totalDiscounted' => null], $this->pieces(3, 'refund', 'issued', 'A'));
        $this->poser(self::NCC . '_20261216.json', 'subtype=refund', $avoirs);

        $rapport = (new ImportAvoirsService())->importerDossier($this->dossier, self::NCC);

        $this->assertSame(1, $rapport['importes']);
        $this->assertSame(0, PortailFneImport::where('statut', PortailFneImport::STATUT_ERREUR)->count());
        $piece = PortailFneFactureRecue::where('subtype', 'refund')->firstOrFail();
        $this->assertEquals(0, $piece->timbre_fiscal);
        $this->assertEquals(0, $piece->autres_taxes);
        $this->assertEquals(10000, $piece->montant_ht);

        // Les ventes suivent la même règle.
        foreach (glob($this->dossier . '/*') ?: [] as $f) {
            unlink($f);
        }
        $ventes = array_map(fn ($p) => $p + ['fiscalStamp' => null], $this->pieces(2, 'normal', 'issued', 'V'));
        $this->poser(self::NCC . '_20261216.json', 'subtype=normal', $ventes);
        $this->assertSame(1, (new ImportFacturesEmisesService())->importerDossier($this->dossier, self::NCC)['importes']);
        $this->assertEquals(0, PortailFneFactureRecue::where('subtype', 'normal')->firstOrFail()->timbre_fiscal);
    }

    private function ventesParDeux(): ImportFacturesEmisesService
    {
        return new class extends ImportFacturesEmisesService {
            protected function tailleDuPaquet(): int
            {
                return 2;
            }
        };
    }

    /** @return array<int, array<string, mixed>> */
    private function pieces(int $nombre, string $subtype, string $listing, string $prefixe = 'P'): array
    {
        $pieces = [];
        for ($i = 1; $i <= $nombre; $i++) {
            $pieces[] = [
                'id'               => "piece-{$prefixe}-{$i}",
                'token'            => "jeton-{$prefixe}-{$i}",
                'reference'        => sprintf('FNE-%s-%s-%04d', $subtype, $prefixe, $i),
                'type'             => 'invoice',
                'subtype'          => $subtype,
                'listing_source'   => $listing,
                'date'             => '2026-12-15T10:00:00Z',
                'paymentMethod'    => 'cash',
                'totalBeforeTaxes' => 10000,
                'totalTaxes'       => 1800,
                'totalAfterTaxes'  => 11800,
                'totalDue'         => 11800,
                'clientNcc'        => $listing === 'received' ? self::NCC : '9999999X',
                'clientCompanyName' => $listing === 'received' ? "L'ARTISAN AUTOMOBILE TEST" : 'CLIENT TEST',
                'company'          => $listing === 'received'
                    ? ['ncc' => '0000001X', 'name' => 'FOURNISSEUR SARL']
                    : ['ncc' => self::NCC, 'name' => "L'ARTISAN AUTOMOBILE TEST"],
                'items'            => [[
                    'id'              => "ligne-{$prefixe}-{$i}",
                    'quantity'        => 1,
                    'reference'       => 'ART-1',
                    'description'     => 'Vidange',
                    'amount'          => 10000,
                    'discount'        => 0,
                    'measurementUnit' => 'Unité',
                    'taxes'           => [['name' => 'TVA', 'amount' => 1800]],
                    'customTaxes'     => [],
                ]],
            ];
        }

        return $pieces;
    }

    private function poser(string $nom, string $source, array $pieces): string
    {
        $chemin = $this->dossier . '/' . $nom;
        file_put_contents($chemin, json_encode([
            'login'    => self::NCC,
            'source'   => '/ws/invoices?' . $source,
            'periode'  => ['du' => '2026-01-01', 'au' => '2026-12-16'],
            'factures' => $pieces,
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        return $chemin;
    }
}
