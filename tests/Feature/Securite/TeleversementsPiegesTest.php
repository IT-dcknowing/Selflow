<?php

namespace Tests\Feature\Securite;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Securite\Concerns\DeuxEntreprisesCompletes;
use Tests\TestCase;

/**
 * Les fichiers déposés (17/12/2026) : un script PHP, une page HTML, un SVG
 * porteur de script, une double extension, un fichier trop lourd — et les
 * adresses qui servent les fichiers, attaquées par `../`.
 *
 * Chaque formulaire d'écriture reçoit le fichier piégé sous tous les noms
 * de champ en usage (photo, logo, avatar, image, média, fichier…) : aucun
 * fichier exécutable ou interprétable par le navigateur ne doit atterrir
 * sur un disque.
 */
class TeleversementsPiegesTest extends TestCase
{
    use RefreshDatabase;
    use DeuxEntreprisesCompletes;

    private const CHAMPS = ['photo', 'image', 'logo', 'logo_fne', 'logo_blanc', 'icone', 'image_fond', 'avatar', 'media',
        'fichier', 'fichier_fne', 'file', 'document', 'piece_jointe', 'justificatif', 'import'];

    private const DANGEREUSES = ['php', 'php3', 'php4', 'php5', 'php7', 'phtml', 'phar', 'pht', 'html', 'htm', 'xhtml', 'shtml', 'svg', 'svgz',
        'js', 'mjs', 'htaccess', 'cgi', 'pl', 'py', 'sh', 'exe', 'xml'];

    private string $depot;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Http::preventStrayRequests();
        Queue::fake();
        Mail::fake();
        Notification::fake();
        Storage::fake('public');
        Storage::fake('local');
        // Le dossier de dépôt des relevés du portail FNE, hors des disques.
        $this->depot = sys_get_temp_dir() . '/sf-depot-' . Str::random(8);
        config(['selflow.portail_fne.dossier_import' => $this->depot]);
        $this->poserLesDeuxEntreprises();
    }

    protected function tearDown(): void
    {
        if (is_dir($this->depot)) {
            exec('rm -rf ' . escapeshellarg($this->depot));
        }
        parent::tearDown();
    }

    /** @return array<string, callable(): UploadedFile> */
    private function pieges(): array
    {
        $php = '<?php echo "PIRATE"; system($_GET["c"] ?? "id"); ?>';
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGNgYGD4DwABBAEAwS2OUAAAAABJRU5ErkJggg==');

        return [
            'script PHP' => fn () => UploadedFile::fake()->createWithContent('shell.php', $php),
            'PHP déguisé en image' => fn () => UploadedFile::fake()->createWithContent('photo.png.php', $png . $php),
            'double extension' => fn () => UploadedFile::fake()->createWithContent('photo.php.jpg', $php),
            'page HTML' => fn () => UploadedFile::fake()->createWithContent('page.html', '<html><script>alert(document.cookie)</script></html>'),
            'SVG à script' => fn () => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            '.htaccess' => fn () => UploadedFile::fake()->createWithContent('.htaccess', "AddType application/x-httpd-php .png\n"),
            'chemin remontant' => fn () => UploadedFile::fake()->createWithContent('../../public/shell.php', $php),
        ];
    }

    /** @return string[] Les fichiers dangereux présents sur les disques. */
    private function dangereux(): array
    {
        $trouves = [];
        foreach (['public', 'local'] as $disque) {
            foreach (Storage::disk($disque)->allFiles() as $fichier) {
                $nom = strtolower(basename($fichier));
                $extensions = array_slice(explode('.', $nom), 1);
                if (array_intersect($extensions, self::DANGEREUSES) || str_starts_with($nom, '.')) {
                    $trouves[] = "{$disque}:{$fichier}";
                }
            }
        }
        if (is_dir($this->depot)) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->depot, \FilesystemIterator::SKIP_DOTS)) as $f) {
                $extensions = array_slice(explode('.', strtolower($f->getFilename())), 1);
                if (array_intersect($extensions, self::DANGEREUSES)) {
                    $trouves[] = 'dépôt FNE:' . $f->getFilename();
                }
            }
        }
        foreach (glob(public_path('*.php')) as $f) {
            if (basename($f) !== 'index.php') {
                $trouves[] = 'public:' . basename($f);
            }
        }

        return $trouves;
    }

    /** @return Route[] */
    private function formulaires(bool $plateforme): array
    {
        $routes = [];
        foreach (app('router')->getRoutes() as $route) {
            $nom = (string) $route->getName();
            $uri = $route->uri();
            $middleware = $route->gatherMiddleware();
            if (in_array('GET', $route->methods(), true) || in_array('DELETE', $route->methods(), true) || self::horsDePortee($route)
                || (! in_array('auth', $middleware, true) && ! in_array('auth.api', $middleware, true))
                || in_array($uri, ['deconnexion', 'logout', 'api/deconnexion', 'assistance/quitter'], true)) {
                continue;
            }
            if ((str_starts_with($nom, 'superadmin.') || str_starts_with($uri, 'superadmin')) === $plateforme) {
                $routes[] = $route;
            }
        }

        return $routes;
    }

    private function deposerPartout($compte, array $monde, bool $plateforme): array
    {
        $jeton = Str::random(80);
        $compte->forceFill(['jeton_api' => hash('sha256', $jeton), 'jeton_api_expire_le' => now()->addDays(30)])->save();

        $depots = [];
        foreach ($this->formulaires($plateforme) as $route) {
            foreach ($this->pieges() as $piege => $fabrique) {
                $this->connecter($compte);
                $methode = collect(['POST', 'PUT', 'PATCH'])->first(fn ($m) => in_array($m, $route->methods(), true));
                $fichiers = [];
                foreach (self::CHAMPS as $champ) {
                    $fichiers[$champ] = $fabrique();
                }
                $adresse = preg_replace('#/\{\w+\?\}#', '', $this->adresse($route, $monde));
                $corps = $this->corpsPlausible($monde) + ['nom' => 'Essai ' . Str::random(6)];
                if (str_starts_with($route->uri(), 'api/')) {
                    $this->call($methode, $adresse, $corps, [], $fichiers, ['HTTP_AUTHORIZATION' => 'Bearer ' . $jeton, 'HTTP_ACCEPT' => 'application/json']);
                } else {
                    $this->call($methode, $adresse, $corps, [], $fichiers);
                }
                foreach ($this->dangereux() as $fichier) {
                    $depots[] = ($route->getName() ?: $route->uri()) . " ({$piege}) → {$fichier}";
                }
                Storage::fake('public');
                Storage::fake('local');
            }
        }

        return $depots;
    }

    public function test_aucun_formulaire_de_l_entreprise_ne_garde_un_fichier_piege(): void
    {
        $this->assertGreaterThan(200, count($this->formulaires(false)));
        $depots = $this->deposerPartout($this->moi['admin'], $this->moi, false);
        $this->assertSame([], $depots, "Fichiers piégés gardés :\n" . implode("\n", $depots));
    }

    public function test_aucun_formulaire_de_la_plateforme_ne_garde_un_fichier_piege(): void
    {
        $this->assertGreaterThan(30, count($this->formulaires(true)));
        $depots = $this->deposerPartout($this->superadmin, $this->lui, true);
        $this->assertSame([], $depots, "Fichiers piégés gardés :\n" . implode("\n", $depots));
    }

    public function test_une_vraie_photo_d_article_est_bien_acceptee(): void
    {
        $this->connecter($this->moi['admin'])
            ->post(route('admin.produits.photo', $this->moi['produit']), ['photo' => UploadedFile::fake()->image('article.png', 80, 80)])
            ->assertSessionHasNoErrors();
        $this->assertNotNull($this->moi['produit']->fresh()->photo);
        $this->assertTrue(Storage::disk('public')->exists($this->moi['produit']->fresh()->photo));
    }

    public function test_une_photo_trop_lourde_est_refusee(): void
    {
        $this->connecter($this->moi['admin'])
            ->post(route('admin.produits.photo', $this->moi['produit']), ['photo' => UploadedFile::fake()->image('enorme.jpg')->size(12000)])
            ->assertSessionHasErrors('photo');
        $this->assertNull($this->moi['produit']->fresh()->photo);
    }

    // ── Les adresses qui servent les fichiers ──────────────────────────

    public function test_les_adresses_de_fichiers_ne_remontent_pas_l_arborescence(): void
    {
        Storage::disk('public')->put('secret-hors-dossier.txt', 'SECRET-DU-DISQUE');
        Storage::disk('local')->put('prive.txt', 'SECRET-DU-DISQUE');

        $tentatives = [
            '/admin/media/produits/..%2Fsecret-hors-dossier.txt', '/admin/media/produits/../secret-hors-dossier.txt',
            '/admin/media/logos/..%2F..%2F..%2F.env', '/admin/media/avatars/%2e%2e/%2e%2e/.env', '/admin/media/produits/....//secret-hors-dossier.txt',
            '/presentation/media/..%2Fsecret-hors-dossier.txt', '/presentation/media/%2e%2e%2f%2e%2e%2f.env',
            '/espace/media/1/..%2F..%2Fsecret-hors-dossier.txt', '/espace/media/1/%2e%2e%2f%2e%2e%2f.env',
            '/storage/..%2F.env', '/storage/prive.txt', '/storage/%2e%2e/%2e%2e/.env',
        ];
        $ouvertes = [];
        foreach ($tentatives as $adresse) {
            $this->connecter($this->moi['admin']);
            $reponse = $this->get($adresse);
            try {
                $contenu = $reponse->baseResponse instanceof \Symfony\Component\HttpFoundation\StreamedResponse
                    ? $reponse->streamedContent() : (string) $reponse->getContent();
            } catch (\Throwable) {
                $contenu = '';
            }
            if (str_contains($contenu, 'SECRET-DU-DISQUE') || str_contains($contenu, 'APP_KEY')) {
                $ouvertes[] = "{$adresse} → {$reponse->getStatusCode()}";
            }
        }

        $this->assertSame([], $ouvertes, "Fichiers servis hors de leur dossier :\n" . implode("\n", $ouvertes));
    }

    public function test_la_photo_d_une_autre_entreprise_ne_se_sert_pas(): void
    {
        $chemin = 'produits/' . Str::uuid() . '.png';
        Storage::disk('public')->put($chemin, 'IMAGE-DE-LA-VOISINE');
        $this->lui['produit']->forceFill(['photo' => $chemin])->save();

        $reponse = $this->connecter($this->moi['admin'])->get('/admin/media/' . $chemin);
        $this->assertContains($reponse->getStatusCode(), [403, 404]);
    }
}
