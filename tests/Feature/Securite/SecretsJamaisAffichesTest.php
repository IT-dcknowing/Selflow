<?php

namespace Tests\Feature\Securite;

use App\Modules\Admin\Modeles\FneCredential;
use App\Modules\Admin\Modeles\IntegrationPaiement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Securite\Concerns\DeuxEntreprisesCompletes;
use Tests\TestCase;

/**
 * Les secrets gardés en base ne sortent sur aucun écran ni aucune réponse
 * de l'API (17/12/2026) : clés FNE de test et de production, mot de passe
 * de l'espace FNE, clé de liaison Comptaflow, clés des passerelles de
 * paiement, empreinte des mots de passe, jeton de l'application mobile.
 *
 * Pas même pour la plateforme : un secret affiché se retrouve dans le code
 * de la page, une capture d'écran, un partage d'écran en assistance.
 */
class SecretsJamaisAffichesTest extends TestCase
{
    use RefreshDatabase;
    use DeuxEntreprisesCompletes;

    /** @var array<string, string> nom => valeur */
    private array $secrets = [];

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

        foreach ([$this->moi, $this->lui] as $monde) {
            $e = $monde['entreprise'];
            $s = [
                'comptaflow_sync_key' => 'cf-secret-' . Str::random(24),
                'cle_test' => 'fne-test-' . Str::random(24),
                'cle_reelle' => 'fne-prod-' . Str::random(24),
                'acces_mot_de_passe' => 'fne-mdp-' . Str::random(16),
            ];
            $e->forceFill(['comptaflow_sync_key' => $s['comptaflow_sync_key']])->save();
            FneCredential::updateOrCreate(['entreprise_id' => $e->id], [
                'cle_test' => $s['cle_test'], 'cle_reelle' => $s['cle_reelle'], 'acces_mot_de_passe' => $s['acces_mot_de_passe'], 'statut' => 'actif',
            ]);
            foreach ($s as $nom => $valeur) {
                $this->secrets["{$e->nom} {$nom}"] = $valeur;
            }
        }
        $passerelle = ['api_key' => 'pay-key-' . Str::random(20), 'api_secret' => 'pay-sec-' . Str::random(20), 'webhook_secret' => 'pay-wh-' . Str::random(20)];
        IntegrationPaiement::create(['fournisseur' => 'wave', 'environnement' => 'sandbox', 'actif' => true] + $passerelle);
        $this->secrets += $passerelle;
        // L'empreinte d'un mot de passe : son début suffit à la reconnaître.
        $this->secrets['empreinte de mot de passe'] = '$2y$';
    }

    /** @return Route[] */
    private function ecrans(bool $plateforme): array
    {
        $ecrans = [];
        foreach (app('router')->getRoutes() as $route) {
            $nom = (string) $route->getName();
            $uri = $route->uri();
            $middleware = $route->gatherMiddleware();
            if (! in_array('GET', $route->methods(), true) || self::horsDePortee($route)
                || (! in_array('auth', $middleware, true) && ! in_array('auth.api', $middleware, true))
                || in_array($uri, ['deconnexion', 'logout', 'api/deconnexion', 'assistance/quitter'], true)) {
                continue;
            }
            if ((str_starts_with($nom, 'superadmin.') || str_starts_with($uri, 'superadmin')) === $plateforme) {
                $ecrans[] = $route;
            }
        }

        return $ecrans;
    }

    /** @return string[] */
    private function fuites($compte, array $monde, array $ecrans): array
    {
        $jeton = Str::random(80);
        $compte->forceFill(['jeton_api' => hash('sha256', $jeton), 'jeton_api_expire_le' => now()->addDays(30)])->save();
        $secrets = $this->secrets + ['jeton mobile' => $jeton, 'empreinte du jeton' => hash('sha256', $jeton)];

        $fuites = [];
        foreach ($ecrans as $route) {
            $this->connecter($compte);
            $adresse = preg_replace('#/\{\w+\?\}#', '', $this->adresse($route, $monde));
            $reponse = str_starts_with($route->uri(), 'api/') ? $this->withToken($jeton)->getJson($adresse) : $this->get($adresse);
            try {
                $contenu = (string) $reponse->getContent();
            } catch (\Throwable) {
                continue;
            }
            foreach ($secrets as $nom => $valeur) {
                if (str_contains($contenu, $valeur) || str_contains($contenu, str_replace('$', '\\$', $valeur))) {
                    $fuites[] = ($route->getName() ?: $route->uri()) . " → {$nom}";
                }
            }
        }

        return $fuites;
    }

    public function test_la_plateforme_n_affiche_aucun_secret(): void
    {
        $fuites = $this->fuites($this->superadmin, $this->moi, array_merge($this->ecrans(true), $this->ecrans(false)));
        $this->assertSame([], $fuites, "Secrets affichés :\n" . implode("\n", $fuites));
    }

    public function test_l_administrateur_n_affiche_aucun_secret(): void
    {
        $fuites = $this->fuites($this->moi['admin'], $this->moi, $this->ecrans(false));
        $this->assertSame([], $fuites, "Secrets affichés :\n" . implode("\n", $fuites));
    }

    public function test_le_caissier_n_affiche_aucun_secret(): void
    {
        $fuites = $this->fuites($this->moi['caissier'], $this->moi, $this->ecrans(false));
        $this->assertSame([], $fuites, "Secrets affichés :\n" . implode("\n", $fuites));
    }

    public function test_les_secrets_sont_bien_en_place(): void
    {
        // Sans quoi l'épreuve ne prouverait rien.
        $this->assertSame($this->secrets[$this->moi['entreprise']->nom . ' comptaflow_sync_key'], $this->moi['entreprise']->fresh()->comptaflow_sync_key);
        $this->assertNotNull(DB::table('fne_credentials')->where('entreprise_id', $this->moi['entreprise']->id)->value('cle_reelle'));
    }
}
