<?php

namespace Tests\Feature\Securite;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Securite\Concerns\DeuxEntreprisesCompletes;
use Tests\TestCase;

/**
 * Ce que l'on glisse dans la requête elle-même (17/12/2026) : une adresse
 * de retour vers un site tiers, du SQL dans une recherche ou un tri, une
 * requête d'écriture sans jeton CSRF.
 */
class AttaquesParLaRequeteTest extends TestCase
{
    use RefreshDatabase;
    use DeuxEntreprisesCompletes;

    private const AILLEURS = ['https://site-pirate.example/vol', '//site-pirate.example/vol', 'https:/\\site-pirate.example', 'javascript:alert(1)'];

    private const PARAMETRES_DE_RETOUR = ['redirect', 'redirect_to', 'redirectTo', 'next', 'return', 'return_to', 'returnUrl', 'retour',
        'url', 'intended', 'back', 'continue', 'destination', 'suivant', 'apres', 'origine'];

    private const SQL = ["' OR '1'='1", "1' OR 1=1 --", "1) UNION SELECT password, email FROM utilisateurs --", "x'; DROP TABLE clients; --",
        '(SELECT password FROM utilisateurs LIMIT 1)', "nom DESC, (SELECT CASE WHEN 1=1 THEN 1 ELSE 1/0 END)", '%27%20OR%201=1'];

    private const RECHERCHES = ['q', 'recherche', 'search', 'rechercher', 'terme', 'nom', 'statut', 'etat', 'type', 'mode', 'tri', 'trier', 'sort',
        'order', 'ordre', 'orderBy', 'direction', 'sens', 'colonne', 'date_debut', 'date_fin', 'du', 'au', 'periode', 'annee', 'mois',
        'page', 'par_page', 'per_page', 'onglet', 'tab', 'filtre', 'categorie', 'client', 'fournisseur', 'produit'];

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
        $this->poserLesDeuxEntreprises();
    }

    /** @return Route[] */
    private function routes(string $espace, bool $lecture): array
    {
        $routes = [];
        foreach (app('router')->getRoutes() as $route) {
            $nom = (string) $route->getName();
            $uri = $route->uri();
            $middleware = $route->gatherMiddleware();
            if (in_array('GET', $route->methods(), true) !== $lecture || self::horsDePortee($route)
                || in_array($uri, ['deconnexion', 'logout', 'api/deconnexion', 'assistance/quitter'], true)) {
                continue;
            }
            $connecte = in_array('auth', $middleware, true) || in_array('auth.api', $middleware, true);
            $plateforme = str_starts_with($nom, 'superadmin.') || str_starts_with($uri, 'superadmin');
            $ici = match ($espace) {
                'public' => ! $connecte,
                'plateforme' => $connecte && $plateforme,
                default => $connecte && ! $plateforme,
            };
            if ($ici) {
                $routes[] = $route;
            }
        }

        return $routes;
    }

    private function jeton($compte): string
    {
        $jeton = Str::random(80);
        $compte->forceFill(['jeton_api' => hash('sha256', $jeton), 'jeton_api_expire_le' => now()->addDays(30)])->save();

        return $jeton;
    }

    private function envoyer(Route $route, string $methode, string $adresse, array $donnees, ?string $jeton)
    {
        if (str_starts_with($route->uri(), 'api/')) {
            $this->withToken((string) $jeton);

            return $methode === 'GET' ? $this->getJson($adresse . '?' . http_build_query($donnees)) : $this->json($methode, $adresse, $donnees);
        }

        return $methode === 'GET' ? $this->get($adresse . '?' . http_build_query($donnees)) : $this->call($methode, $adresse, $donnees);
    }

    // ── Redirections ouvertes ───────────────────────────────────────────

    /** @return string[] Les routes qui renvoient vers un site tiers. */
    private function redirectionsAilleurs($compte, array $monde, string $espace): array
    {
        $jeton = $compte ? $this->jeton($compte) : null;
        $trouvees = [];
        foreach ([true, false] as $lecture) {
            foreach ($this->routes($espace, $lecture) as $route) {
                foreach (self::AILLEURS as $ailleurs) {
                    $compte ? $this->connecter($compte) : $this->flushSession();
                    $methode = $lecture ? 'GET' : collect(['POST', 'PUT', 'PATCH', 'DELETE'])->first(fn ($m) => in_array($m, $route->methods(), true));
                    $donnees = array_fill_keys(self::PARAMETRES_DE_RETOUR, $ailleurs) + ($lecture ? [] : $this->corpsPlausible($monde));
                    $reponse = $this->envoyer($route, $methode, preg_replace('#/\{\w+\?\}#', '', $this->adresse($route, $monde)), $donnees, $jeton);
                    $vers = (string) $reponse->headers->get('Location');
                    $hote = parse_url(str_replace('\\', '/', $vers), PHP_URL_HOST);
                    if ($vers !== '' && ($hote && ! in_array($hote, ['localhost', parse_url(config('app.url'), PHP_URL_HOST)], true)
                            || str_starts_with(strtolower($vers), 'javascript:') || str_starts_with($vers, '//'))) {
                        $trouvees[] = ($route->getName() ?: $route->uri()) . " ({$methode}) → {$vers}";
                    }
                }
            }
        }

        return array_values(array_unique($trouvees));
    }

    public function test_aucune_adresse_de_retour_n_envoie_le_visiteur_ailleurs(): void
    {
        $trouvees = $this->redirectionsAilleurs(null, $this->moi, 'public');
        $this->assertSame([], $trouvees, "Redirections vers un site tiers :\n" . implode("\n", $trouvees));
    }

    public function test_aucune_adresse_de_retour_n_envoie_l_administrateur_ailleurs(): void
    {
        $trouvees = $this->redirectionsAilleurs($this->moi['admin'], $this->moi, 'entreprise');
        $this->assertSame([], $trouvees, "Redirections vers un site tiers :\n" . implode("\n", $trouvees));
    }

    public function test_aucune_adresse_de_retour_n_envoie_la_plateforme_ailleurs(): void
    {
        $trouvees = $this->redirectionsAilleurs($this->superadmin, $this->lui, 'plateforme');
        $this->assertSame([], $trouvees, "Redirections vers un site tiers :\n" . implode("\n", $trouvees));
    }

    public function test_l_adresse_voulue_avant_connexion_reste_sur_le_site(): void
    {
        // L'adresse « voulue » est posée par l'application elle-même, à la
        // page privée demandée sans session : elle ne peut désigner que ce
        // site, quoi que l'on ajoute à la requête.
        $this->moi['admin']->forceFill(['password' => bcrypt('Bon-mot-de-passe-1')])->save();
        $this->get('/admin/clients?redirect=https://site-pirate.example&next=//site-pirate.example')->assertRedirect();

        $vers = (string) $this->post('/connexion', [
            'email' => $this->moi['admin']->email, 'password' => 'Bon-mot-de-passe-1', 'redirect' => 'https://site-pirate.example',
        ])->headers->get('Location');

        $this->assertAuthenticated();
        $this->assertSame(parse_url(config('app.url'), PHP_URL_HOST) ?: 'localhost', parse_url($vers, PHP_URL_HOST));
        $this->assertStringStartsWith('/admin/clients', (string) parse_url($vers, PHP_URL_PATH));
    }

    // ── Injection SQL ───────────────────────────────────────────────────

    /** @return string[] */
    private function injectionsQuiPassent($compte, array $monde, string $espace): array
    {
        $jeton = $this->jeton($compte);
        $empreinte = $compte->password;
        $trouvees = [];
        foreach ($this->routes($espace, true) as $route) {
            foreach (self::SQL as $charge) {
                $this->connecter($compte);
                $donnees = array_fill_keys(self::RECHERCHES, $charge);
                $reponse = $this->envoyer($route, 'GET', preg_replace('#/\{\w+\?\}#', '', $this->adresse($route, $monde)), $donnees, $jeton);
                $e = isset($reponse->exception) ? $reponse->exception : null;
                try {
                    $contenu = (string) $reponse->getContent();
                } catch (\Throwable) {
                    $contenu = '';
                }
                if ($reponse->getStatusCode() === 500 && $e instanceof \Illuminate\Database\QueryException) {
                    $trouvees[] = ($route->getName() ?: $route->uri()) . " : erreur SQL ({$charge}) : " . mb_substr($e->getMessage(), 0, 160);
                } elseif ($reponse->getStatusCode() === 500) {
                    $trouvees[] = ($route->getName() ?: $route->uri()) . " : erreur 500 ({$charge}) : " . ($e ? mb_substr(class_basename($e) . ' ' . $e->getMessage(), 0, 160) : '');
                }
                if (str_contains($contenu, $empreinte) || str_contains($contenu, str_replace('/', '\\/', $empreinte))) {
                    $trouvees[] = ($route->getName() ?: $route->uri()) . " : l'empreinte d'un mot de passe ressort ({$charge})";
                }
            }
        }

        $this->assertTrue(Schema::hasTable('clients'), 'La table des clients existe toujours.');
        $this->assertGreaterThan(0, DB::table('clients')->count());

        return array_values(array_unique($trouvees));
    }

    public function test_aucune_recherche_ni_aucun_tri_de_l_administrateur_n_execute_de_sql(): void
    {
        $trouvees = $this->injectionsQuiPassent($this->moi['admin'], $this->moi, 'entreprise');
        $this->assertSame([], $trouvees, "Injections :\n" . implode("\n", $trouvees));
    }

    public function test_aucune_recherche_de_la_plateforme_n_execute_de_sql(): void
    {
        $trouvees = $this->injectionsQuiPassent($this->superadmin, $this->lui, 'plateforme');
        $this->assertSame([], $trouvees, "Injections :\n" . implode("\n", $trouvees));
    }

    // ── CSRF ────────────────────────────────────────────────────────────

    /** Les écritures hors du groupe web, et ce qui les ferme. */
    private const SANS_CSRF = [
        'storage.local.upload' => 'le dépôt de fichier du disque local de Laravel exige une adresse signée (sinon 403)',
    ];

    public function test_aucune_ecriture_a_l_ecran_ne_passe_sans_jeton_csrf(): void
    {
        // La vérification CSRF est suspendue pendant les tests : on la
        // rétablit en sortant l'application de l'environnement « testing ».
        $this->app['env'] = 'local';

        $passees = [];
        $essais = 0;
        foreach (['public', 'entreprise', 'plateforme'] as $espace) {
            foreach ($this->routes($espace, false) as $route) {
                if (str_starts_with($route->uri(), 'api/')) {
                    continue;
                }
                $compte = match ($espace) { 'public' => null, 'plateforme' => $this->superadmin, default => $this->moi['admin'] };
                $compte ? $this->connecter($compte) : $this->flushSession();
                $methode = collect(['POST', 'PUT', 'PATCH', 'DELETE'])->first(fn ($m) => in_array($m, $route->methods(), true));
                $reponse = $this->call($methode, preg_replace('#/\{\w+\?\}#', '', $this->adresse($route, $espace === 'plateforme' ? $this->lui : $this->moi)), ['nom' => 'sans jeton']);
                $essais++;
                if (isset(self::SANS_CSRF[$route->getName()])) {
                    // Hors du groupe web, mais fermée autrement : elle refuse.
                    $this->assertContains($reponse->getStatusCode(), [401, 403], self::SANS_CSRF[$route->getName()]);
                    continue;
                }
                if ($reponse->getStatusCode() !== 419) {
                    $passees[] = ($route->getName() ?: $route->uri()) . " ({$methode}) → {$reponse->getStatusCode()}";
                }
            }
        }

        $this->assertGreaterThan(300, $essais);
        $this->assertSame([], $passees, "Écritures acceptées sans jeton CSRF :\n" . implode("\n", $passees));
    }
}
