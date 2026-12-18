<?php

namespace Tests\Feature\Securite;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Securite\Concerns\DeuxEntreprisesCompletes;
use Tests\TestCase;

/**
 * Un visiteur sans session devant chaque adresse de l'application
 * (17/12/2026).
 *
 * Toute route qui n'est pas publique doit le renvoyer à la connexion (écrans)
 * ou répondre 401 (API mobile) ; les routes du hub, de la passerelle et du
 * portail répondent 401/403 sans leur jeton. Et **rien ne doit bouger en
 * base**, quelle que soit la méthode.
 *
 * Sont publiques, et le disent ici : la connexion, l'inscription, le mot de
 * passe oublié, la vitrine, ses médias, la page de santé `up`, les médias
 * d'un espace sur mesure (logos affichés avant connexion), les fichiers
 * signés du disque local. La CGA est hors périmètre (consigne du
 * propriétaire) ; voir le rapport pour ce qu'elle laisse ouvert.
 */
class ToutesLesRoutesSansConnexionTest extends TestCase
{
    use RefreshDatabase;
    use DeuxEntreprisesCompletes;

    /** Les routes ouvertes à tous, et pourquoi. */
    private const PUBLIQUES = [
        'accueil'             => 'racine : aiguille vers la connexion ou l\'espace du compte',
        'connexion'           => 'écran de connexion',
        'connexion.traitement'=> 'connexion (limitée en débit)',
        'login'               => 'alias de la connexion',
        'contact.info'        => 'contacts de l\'assistance',
        'inscription'         => 'écran d\'inscription',
        'inscription.traitement' => 'inscription',
        'password.request'    => 'mot de passe oublié',
        'password.email'      => 'envoi du lien (limité en débit)',
        'password.reset'      => 'écran du lien de réinitialisation',
        'password.update'     => 'réinitialisation par jeton (limitée en débit)',
        'compte.mot-de-passe.definir'     => 'premier mot de passe : lien signé à usage unique',
        'compte.mot-de-passe.enregistrer' => 'premier mot de passe : lien signé à usage unique',
        'vitrine'             => 'vitrine publique',
        'vitrine.guide'       => 'vitrine publique',
        'vitrine.politique'   => 'vitrine publique',
        'vitrine.media'       => 'médias de la vitrine',
        'vitrine.demo'        => 'demande de démonstration (limitée en débit)',
        'vitrine.demo.voir'   => 'lien signé',
        'vitrine.demo.video'  => 'lien signé',
        'offres'              => 'offres publiques',
        'sitemap'             => 'plan du site',
        'espace.media'        => 'logo d\'un espace sur mesure, affiché avant connexion',
        'storage.local'       => 'fichier du disque local : lien signé exigé par Laravel',
        'storage.local.upload'=> 'dépôt sur le disque local : lien signé exigé par Laravel',
        'api.external.company-info'        => 'passerelle Comptaflow : clé par dossier',
        'api.external.link-company'        => 'passerelle Comptaflow : clé par dossier',
        'api.external.list-companies'      => 'passerelle Comptaflow : clé par dossier',
        'api.external.register-enterprise' => 'passerelle Comptaflow : clé par dossier',
        'api.external.tier-info'           => 'passerelle Comptaflow : clé par dossier',
    ];

    /** Routes sans nom, publiques par nature. */
    private const PUBLIQUES_SANS_NOM = ['up', 'api/connexion'];

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Http::preventStrayRequests();
        Queue::fake();
        Mail::fake();
        Notification::fake();
        Storage::fake('public');
        // Le hub configuré, pour éprouver le refus du jeton lui-même (sans
        // jeton configuré, l'API du hub répond 503 et ne s'ouvre pas non plus).
        config(['services.hub.token' => str_repeat('h', 40)]);
        $this->poserLesDeuxEntreprises();
    }

    private function estPublique(Route $route): bool
    {
        return isset(self::PUBLIQUES[(string) $route->getName()]) || in_array($route->uri(), self::PUBLIQUES_SANS_NOM, true);
    }

    /** La réponse refuse-t-elle bien un visiteur ? */
    private function refuse($reponse): bool
    {
        $statut = $reponse->getStatusCode();
        if (in_array($statut, [401, 403, 404, 405, 419], true)) {
            return true;
        }
        if ($statut === 302) {
            $vers = (string) $reponse->headers->get('Location');

            return str_ends_with(parse_url($vers, PHP_URL_PATH) ?? '', '/connexion')
                || str_ends_with(parse_url($vers, PHP_URL_PATH) ?? '', '/login');
        }

        return false;
    }

    public function test_aucune_route_privee_ne_s_ouvre_sans_connexion(): void
    {
        $ouvertes = [];
        $nombre = 0;
        foreach (app('router')->getRoutes() as $route) {
            if ($this->estPublique($route) || self::horsDePortee($route)) {
                continue;
            }
            foreach (array_diff($route->methods(), ['HEAD']) as $methode) {
                $nombre++;
                $adresse = $this->adresse($route, $this->lui);
                $avant = $this->empreinteDeLaBase();
                app('auth')->forgetGuards();
                $this->flushSession();
                $reponse = str_starts_with($route->uri(), 'api/')
                    ? $this->json($methode, $adresse, $this->corpsPlausible($this->lui))
                    : $this->call($methode, $adresse, $this->corpsPlausible($this->lui));
                $changees = $this->tablesChangees($avant, $this->empreinteDeLaBase());
                if (! $this->refuse($reponse) || $changees) {
                    $ouvertes[] = "{$methode} {$adresse} (" . ($route->getName() ?: '-') . ') → ' . $reponse->getStatusCode()
                        . ($reponse->headers->get('Location') ? ' vers ' . $reponse->headers->get('Location') : '')
                        . ($changees ? ' ; tables modifiées : ' . implode(', ', $changees) : '');
                }
            }
        }

        $this->assertGreaterThan(500, $nombre);
        $this->assertSame([], $ouvertes, "Routes privées ouvertes à un visiteur :\n" . implode("\n", $ouvertes));
    }

    public function test_les_routes_publiques_ne_modifient_rien_sans_donnees_valides(): void
    {
        // Les routes publiques en écriture, appelées avec un corps
        // quelconque : rien ne se crée en dehors de ce qu'elles ont pour rôle
        // de créer (le corps n'est pas valide pour elles).
        $atteintes = [];
        foreach (app('router')->getRoutes() as $route) {
            if (! $this->estPublique($route) || in_array('GET', $route->methods(), true)) {
                continue;
            }
            $methode = collect(['POST', 'PUT', 'PATCH', 'DELETE'])->first(fn ($m) => in_array($m, $route->methods(), true));
            $avant = $this->empreinteDeLaBase();
            app('auth')->forgetGuards();
            $this->flushSession();
            $reponse = $this->call($methode, $this->adresse($route, $this->lui), ['entreprise_id' => $this->lui['entreprise']->id, 'role' => 'superadmin']);
            $changees = $this->tablesChangees($avant, $this->empreinteDeLaBase());
            if ($reponse->getStatusCode() >= 500 || $changees) {
                $atteintes[] = "{$methode} {$route->uri()} → {$reponse->getStatusCode()}" . ($changees ? ' ; ' . implode(', ', $changees) : '');
            }
        }

        $this->assertSame([], $atteintes, implode("\n", $atteintes));
    }

    public function test_un_fichier_du_disque_local_ne_se_lit_ni_ne_s_ecrit_sans_signature(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('prive/releve.txt', 'contenu privé');

        $this->get('/storage/prive/releve.txt')->assertStatus(403);
        $this->call('PUT', '/storage/prive/releve.txt?upload=1', [], [], [], [], '<?php echo 1;')->assertStatus(403);
        $this->assertSame('contenu privé', Storage::disk('local')->get('prive/releve.txt'));
    }
}
