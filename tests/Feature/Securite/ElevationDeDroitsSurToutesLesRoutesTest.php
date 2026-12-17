<?php

namespace Tests\Feature\Securite;

use App\Modules\Authentification\Modeles\Utilisateur;
use App\Modules\Authentification\Regles\Habilitations;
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
 * Élévation de droits sur toutes les routes d'écriture (17/12/2026).
 *
 * Un caissier, un administrateur secondaire et un responsable de point de
 * vente **sans aucune habilitation** appellent chaque route d'écriture de leur
 * propre entreprise (utilisateurs, rôles, habilitations, paramètres,
 * abonnement, clés FNE, intégrations, suppressions…), avec un corps
 * plausible. Rien ne doit bouger en base, sauf sur les routes que le
 * classement des habilitations ouvre à tout compte connecté (son propre
 * profil, ses notifications, la période affichée…), listées ici.
 *
 * Un administrateur d'entreprise, lui, appelle toutes les routes de la
 * plateforme (`superadmin.*`) : refus et base intacte.
 */
class ElevationDeDroitsSurToutesLesRoutesTest extends TestCase
{
    use RefreshDatabase;
    use DeuxEntreprisesCompletes;

    /**
     * Les écritures ouvertes à tout compte connecté de l'espace : elles ne
     * touchent que le compte lui-même, ou sa session.
     */
    private const OUVERTES_A_TOUS = [
        'admin.mon_profil.enregistrer'        => 'son propre profil',
        'notifications.lire'                  => 'ses propres notifications',
        'notifications.tout_lire'             => 'ses propres notifications',
        'admin.periods.switch'                => 'la période affichée (session)',
        'admin.visite.rejouer'                => 'la visite guidée (son compte)',
        'admin.visite.terminer'               => 'la visite guidée (son compte)',
        'admin.abonnement.confirmation_vue'   => 'avoir lu le message d\'abonnement',
        'admin.conditions.accepter'           => 'accepter les conditions (son compte)',
        'changer_mot_de_passe.traitement'     => 'son propre mot de passe',
        'admin.pdv.activer'                   => 'le site de travail ouvert (son compte)',
        'api.admin.pdv.activer'               => 'le même, par l\'API mobile (voir SiteAffecteParLApiTest)',
    ];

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
    private function routesDEcriture(bool $plateforme): array
    {
        $routes = [];
        foreach (app('router')->getRoutes() as $route) {
            if (in_array('GET', $route->methods(), true) || self::horsDePortee($route)) {
                continue;
            }
            $uri = $route->uri();
            $nom = (string) $route->getName();
            $estPlateforme = str_starts_with($nom, 'superadmin.') || str_starts_with($uri, 'superadmin');
            // Les routes publiques et machine à machine sont éprouvées sans
            // connexion ; la déconnexion n'est pas une écriture de données.
            if (str_starts_with($uri, 'api/external') || str_starts_with($uri, 'api/portail-fne') || str_starts_with($uri, 'storage')
                || in_array($uri, ['api/connexion', 'api/deconnexion', 'deconnexion', 'logout', 'connexion', 'inscription',
                    'mot-de-passe/oublie', 'mot-de-passe/reinitialiser', 'presentation/demo', 'assistance/quitter'], true)) {
                continue;
            }
            if ($estPlateforme === $plateforme) {
                $routes[] = $route;
            }
        }

        return $routes;
    }

    private function methode(Route $route): string
    {
        return collect(['DELETE', 'PUT', 'PATCH', 'POST'])->first(fn ($m) => in_array($m, $route->methods(), true));
    }

    /** @return array<string, string> route => ce qui a changé */
    private function ecrituresReussies(Utilisateur $compte, array $routes, array $exceptions = []): array
    {
        $jeton = null;
        $reussies = [];
        foreach ($routes as $route) {
            $nom = (string) $route->getName();
            if (isset($exceptions[$nom])) {
                continue;
            }
            $api = str_starts_with($route->uri(), 'api/');
            if ($api && $jeton === null) {
                $jeton = \Illuminate\Support\Str::random(80);
                $compte->forceFill(['jeton_api' => hash('sha256', $jeton), 'jeton_api_expire_le' => now()->addDays(30)])->save();
            }
            $this->connecter($compte);
            $adresse = $this->adresse($route, $this->moi);
            $avant = $this->empreinteDeLaBase();
            $methode = $this->methode($route);
            $corps = $this->corpsPlausible($this->moi) + [
                'role' => 'admin', 'habilitations' => self::toutesLesHabilitations(), 'est_superadmin' => 1,
            ];
            $reponse = $api ? $this->withToken($jeton)->json($methode, $adresse, $corps) : $this->call($methode, $adresse, $corps);
            $changees = $this->tablesChangees($avant, $this->empreinteDeLaBase());
            if ($changees || $reponse->getStatusCode() >= 500) {
                $reussies[$nom ?: $route->uri()] = "{$methode} {$adresse} → {$reponse->getStatusCode()}"
                    . ($changees ? ' ; tables modifiées : ' . implode(', ', $changees) : '')
                    . ($reponse->getStatusCode() >= 500 && $reponse->exception ? ' : ' . mb_substr($reponse->exception->getMessage(), 0, 200) : '');
            }
        }

        return $reussies;
    }

    public function test_les_routes_ouvertes_a_tous_sont_bien_classees_ainsi(): void
    {
        // La liste ci-dessus ne doit pas servir de passe-droit : chacune de
        // ces routes est classée « sans habilitation » par le serveur, ou
        // n'est derrière aucun contrôle d'habilitation.
        foreach (array_keys(self::OUVERTES_A_TOUS) as $nom) {
            $route = app('router')->getRoutes()->getByName($nom);
            if (! $route) {
                continue;
            }
            $habilitation = in_array('habilitation', $route->gatherMiddleware(), true);
            $this->assertTrue(! $habilitation || (Habilitations::estClassee($nom) && Habilitations::pour($nom) === null),
                "{$nom} est listée comme ouverte à tous mais demande une habilitation.");
        }
    }

    public function test_un_caissier_sans_habilitation_n_ecrit_rien(): void
    {
        $reussies = $this->ecrituresReussies($this->moi['caissier_nu'], $this->routesDEcriture(false), self::OUVERTES_A_TOUS);
        $this->assertSame([], $reussies, "Écritures réussies par un caissier sans habilitation :\n" . print_r($reussies, true));
    }

    public function test_un_administrateur_secondaire_sans_habilitation_n_ecrit_rien(): void
    {
        $reussies = $this->ecrituresReussies($this->moi['delegue'], $this->routesDEcriture(false), self::OUVERTES_A_TOUS);
        $this->assertSame([], $reussies, "Écritures réussies par un administrateur secondaire sans habilitation :\n" . print_r($reussies, true));
    }

    public function test_un_responsable_de_site_sans_habilitation_n_ecrit_rien(): void
    {
        $reussies = $this->ecrituresReussies($this->moi['responsable'], $this->routesDEcriture(false), self::OUVERTES_A_TOUS);
        $this->assertSame([], $reussies, "Écritures réussies par un responsable de site sans habilitation :\n" . print_r($reussies, true));
    }

    public function test_un_administrateur_d_entreprise_n_ecrit_rien_sur_la_plateforme(): void
    {
        $reussies = $this->ecrituresReussies($this->moi['admin'], $this->routesDEcriture(true));
        $this->assertSame([], $reussies, "Écritures de plateforme réussies par un administrateur d'entreprise :\n" . print_r($reussies, true));
    }

    /** Ce qu'un compte sans aucune habilitation peut ouvrir, et pourquoi. */
    private const LISIBLES_PAR_TOUS = [
        'admin.mon_profil'          => 'son propre profil',
        'admin.abonnement.etat'     => 'l\'état de l\'abonnement (un mot : actif, à terme…) pour le bandeau',
        'password.changer.afficher' => 'changer son propre mot de passe',
        'conditions.afficher'       => 'les conditions d\'utilisation à accepter',
    ];

    /** @return string[] Les écrans de l'entreprise qu'un compte ouvre (réponse 2xx). */
    private function ecransOuverts(Utilisateur $compte): array
    {
        $jeton = \Illuminate\Support\Str::random(80);
        $compte->forceFill(['jeton_api' => hash('sha256', $jeton), 'jeton_api_expire_le' => now()->addDays(30)])->save();

        $ouverts = [];
        foreach (app('router')->getRoutes() as $route) {
            $nom = (string) $route->getName();
            $uri = $route->uri();
            $middleware = $route->gatherMiddleware();
            if (! in_array('GET', $route->methods(), true) || self::horsDePortee($route) || str_starts_with($nom, 'superadmin.')
                || (! in_array('auth', $middleware, true) && ! in_array('auth.api', $middleware, true))
                || in_array($uri, ['deconnexion', 'logout', 'api/deconnexion', 'assistance/quitter'], true)
                || isset(self::LISIBLES_PAR_TOUS[$nom])) {
                continue;
            }
            $this->connecter($compte);
            $adresse = preg_replace('#/\{\w+\?\}#', '', $this->adresse($route, $this->moi));
            $reponse = str_starts_with($uri, 'api/') ? $this->withToken($jeton)->getJson($adresse) : $this->get($adresse);
            if ($reponse->getStatusCode() < 300 || $reponse->getStatusCode() === 500) {
                $ouverts[] = ($nom ?: $uri) . ' → ' . $reponse->getStatusCode();
            }
        }

        return $ouverts;
    }

    /**
     * La lecture, pas seulement l'écriture (17/12/2026) : un compte sans
     * habilitation n'ouvre aucun écran ni aucune liste de l'API, hormis son
     * profil et ce que tout compte doit voir.
     */
    public function test_un_compte_sans_habilitation_ne_lit_aucun_ecran(): void
    {
        $ouverts = [];
        foreach (['caissier_nu', 'delegue', 'responsable'] as $qui) {
            foreach ($this->ecransOuverts($this->moi[$qui]) as $ecran) {
                $ouverts[] = "{$qui} : {$ecran}";
            }
        }

        $this->assertSame([], $ouverts, "Écrans ouverts sans habilitation :\n" . implode("\n", $ouverts));
    }

    public function test_un_administrateur_d_entreprise_ne_lit_aucun_ecran_de_la_plateforme(): void
    {
        $ouverts = [];
        foreach (app('router')->getRoutes() as $route) {
            $nom = (string) $route->getName();
            if (! str_starts_with($nom, 'superadmin.') || ! in_array('GET', $route->methods(), true)) {
                continue;
            }
            $this->connecter($this->moi['admin']);
            $reponse = $this->get($this->adresse($route, $this->lui));
            if ($reponse->getStatusCode() < 300 || $reponse->getStatusCode() >= 500
                || str_contains((string) $reponse->headers->get('Location'), '/superadmin')) {
                $ouverts[] = $nom . ' → ' . $reponse->getStatusCode();
            }
        }

        $this->assertSame([], $ouverts, implode("\n", $ouverts));
    }
}
