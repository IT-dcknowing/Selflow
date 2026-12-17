<?php

namespace Tests\Feature\Securite;

use Illuminate\Foundation\Testing\RefreshDatabase;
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
 * « Teste chaque bouton » (17/12/2026) : chaque écran que l'on ouvre en
 * suivant un lien, pour chaque profil, sur une entreprise remplie.
 *
 * Complète PagesMortesTest, qui ouvre les pages **sans paramètre** pour
 * l'administrateur et le caissier sur une base presque vide :
 *
 * - ici, les pages **avec paramètre** (fiche d'une vente, d'un client, d'un
 *   achat, d'un bien, d'une négociation…), remplies avec les pièces de
 *   l'entreprise du profil, pour l'administrateur, le caissier, le délégué
 *   (administrateur secondaire), le responsable de point de vente, et la
 *   plateforme (superadmin) sur les fiches d'une entreprise cliente ;
 * - et les pages sans paramètre pour les trois profils que PagesMortesTest
 *   n'ouvre pas : délégué, responsable, superadmin.
 *
 * Un refus (403/404) ou une redirection est une réponse ; seule une erreur
 * 500 née d'une exception est une panne. L'entreprise voisine est couverte
 * par AttaquesEntreEntreprisesTest.
 */
class ChaqueEcranDeChaqueProfilTest extends TestCase
{
    use RefreshDatabase;
    use DeuxEntreprisesCompletes;

    /** Pages qui terminent la session ou partent ailleurs. */
    private const SANS_OBJET = ['deconnexion', 'logout', 'api/deconnexion', 'assistance/quitter'];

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
    private function pages(bool $avecParametre, bool $plateforme): array
    {
        $pages = [];
        foreach (app('router')->getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true) || self::horsDePortee($route)) {
                continue;
            }
            $uri = $route->uri();
            $nom = (string) $route->getName();
            if (in_array($uri, self::SANS_OBJET, true) || str_contains($uri, 'webhook') || str_starts_with($nom, 'assistance.quitter')) {
                continue;
            }
            $middleware = $route->gatherMiddleware();
            if (! in_array('auth', $middleware, true) && ! in_array('auth.api', $middleware, true)) {
                continue;
            }
            $estPlateforme = str_starts_with($nom, 'superadmin.') || str_starts_with($uri, 'superadmin');
            if ($estPlateforme !== $plateforme) {
                continue;
            }
            $aDesParametres = (bool) preg_match('/\{\w+\}/', $uri);
            if ($aDesParametres === $avecParametre) {
                $pages[] = $route;
            }
        }

        return $pages;
    }

    /** @return array<string, string> page => cause de la panne */
    private function pannes($compte, array $monde, array $pages): array
    {
        $jeton = Str::random(80);
        $compte->forceFill(['jeton_api' => hash('sha256', $jeton), 'jeton_api_expire_le' => now()->addDays(30)])->save();

        $pannes = [];
        foreach ($pages as $route) {
            // Les exports s'ouvrent dans les deux formats proposés.
            $adresses = [preg_replace('#/\{\w+\?\}#', '', $this->adresse($route, $monde))];
            if (in_array('format', $route->parameterNames(), true)) {
                $adresses[] = preg_replace('#/excel$#', '/pdf', $adresses[0]);
            }
            foreach ($adresses as $adresse) {
                $this->connecter($compte);
                $reponse = str_starts_with($route->uri(), 'api/') ? $this->withToken($jeton)->getJson($adresse) : $this->get($adresse);
                $e = isset($reponse->exception) ? $reponse->exception : null;
                if ($reponse->getStatusCode() === 500 || ($reponse->getStatusCode() >= 500 && $e !== null)) {
                    $pannes[$route->getName() ?: $route->uri()] = $e
                        ? class_basename($e) . ' : ' . mb_substr($e->getMessage(), 0, 300) . ' (' . str_replace(base_path() . '/', '', $e->getFile()) . ':' . $e->getLine() . ')'
                        : 'HTTP ' . $reponse->getStatusCode();
                }
                $this->flushHeaders();
            }
        }

        return $pannes;
    }

    private function rapport(array $pannes): string
    {
        return "Écrans en panne (500) :\n" . implode("\n", array_map(fn ($r, $c) => "- {$r} : {$c}", array_keys($pannes), $pannes));
    }

    public function test_il_y_a_bien_des_fiches_a_ouvrir(): void
    {
        $this->assertGreaterThan(40, count($this->pages(true, false)));
        $this->assertGreaterThan(5, count($this->pages(true, true)));
        $this->assertGreaterThan(20, count($this->pages(false, true)));
    }

    public function test_chaque_fiche_s_ouvre_pour_l_administrateur(): void
    {
        $pannes = $this->pannes($this->moi['admin'], $this->moi, $this->pages(true, false));
        $this->assertSame([], $pannes, $this->rapport($pannes));
    }

    public function test_chaque_fiche_s_ouvre_pour_le_caissier(): void
    {
        $pannes = $this->pannes($this->moi['caissier'], $this->moi, $this->pages(true, false));
        $this->assertSame([], $pannes, $this->rapport($pannes));
    }

    public function test_chaque_ecran_s_ouvre_pour_le_delegue(): void
    {
        // Avec toutes ses habilitations : sans elles, presque tout lui est
        // refusé (c'est l'objet d'ElevationDeDroitsSurToutesLesRoutesTest).
        $this->moi['delegue']->forceFill(['habilitations' => self::toutesLesHabilitations()])->save();
        $pannes = $this->pannes($this->moi['delegue'], $this->moi, array_merge($this->pages(false, false), $this->pages(true, false)));
        $this->assertSame([], $pannes, $this->rapport($pannes));
    }

    public function test_chaque_ecran_s_ouvre_pour_le_responsable_de_point_de_vente(): void
    {
        $this->moi['responsable']->forceFill(['habilitations' => self::toutesLesHabilitations()])->save();
        $pannes = $this->pannes($this->moi['responsable'], $this->moi, array_merge($this->pages(false, false), $this->pages(true, false)));
        $this->assertSame([], $pannes, $this->rapport($pannes));
    }

    public function test_chaque_ecran_de_la_plateforme_s_ouvre_pour_le_superadmin(): void
    {
        $pannes = $this->pannes($this->superadmin, $this->lui, array_merge($this->pages(false, true), $this->pages(true, true)));
        $this->assertSame([], $pannes, $this->rapport($pannes));
    }
}
