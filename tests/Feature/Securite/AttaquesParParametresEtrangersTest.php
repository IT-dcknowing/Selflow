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
 * L'entreprise voisine désignée **dans la requête** plutôt que dans l'adresse
 * (17/12/2026).
 *
 * Les filtres des listes (`pdv_id`, `point_de_vente_id`, `site`, `client_id`…)
 * et les champs des formulaires de création (`client_id`, `produit_id`,
 * `fournisseur_id`, `entreprise_id`…) portent des identifiants : l'attaquant y
 * met ceux de la victime.
 *
 * - une liste filtrée sur le site ou le tiers de la victime ne montre rien
 *   d'elle ;
 * - une création qui pointe sur sa pièce, son client ou son article ne crée
 *   rien qui la touche, et ne modifie rien de ce qui est à elle.
 */
class AttaquesParParametresEtrangersTest extends TestCase
{
    use RefreshDatabase;
    use DeuxEntreprisesCompletes;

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

    /** @return Route[] Les routes de l'espace d'une entreprise, sans paramètre d'adresse. */
    private function routes(bool $lecture): array
    {
        $routes = [];
        foreach (app('router')->getRoutes() as $route) {
            $uri = $route->uri();
            $nom = (string) $route->getName();
            if ($route->parameterNames() || self::horsDePortee($route)
                || str_starts_with($nom, 'superadmin.') || str_starts_with($uri, 'superadmin')
                || ! in_array('auth', $route->gatherMiddleware(), true) && ! in_array('auth.api', $route->gatherMiddleware(), true)) {
                continue;
            }
            if (in_array($uri, ['deconnexion', 'logout', 'api/deconnexion', 'assistance/quitter'], true)) {
                continue;
            }
            if (in_array('GET', $route->methods(), true) === $lecture) {
                $routes[] = $route;
            }
        }

        return $routes;
    }

    /** Les identifiants de la victime, sous tous les noms de filtre en usage. */
    private function filtresEtrangers(): array
    {
        $lui = $this->lui;
        $site = $lui['site']->id;

        return [
            'pdv_id' => $site, 'point_de_vente_id' => $site, 'site' => $site, 'site_id' => $site, 'pdv' => $site,
            'point_de_vente_source_id' => $site, 'point_de_vente_destination_id' => $lui['site2']->id,
            'client_id' => $lui['client']->id, 'fournisseur_id' => $lui['fournisseur']->id, 'produit_id' => $lui['produit']->id,
            'tiers_id' => $lui['client']->id, 'categorie_id' => $lui['categorie']->id, 'categorie' => $lui['categorie']->id,
            'vente_id' => $lui['vente']->id, 'achat_id' => $lui['achat']->id, 'utilisateur' => $lui['admin']->id,
            'vendeur_id' => $lui['admin']->id, 'utilisateur_id' => $lui['admin']->id, 'entreprise_id' => $lui['entreprise']->id,
            'entreprise' => $lui['entreprise']->id, 'company_id' => $lui['entreprise']->id, 'banque_id' => $lui['code']->id,
            'apporteur_id' => $lui['client']->id, 'periode_id' => $lui['periode']->id, 'compte' => $lui['compte']->numero,
        ];
    }

    /**
     * Une erreur 5xx qui n'est pas voulue. Les réponses 502/503 que l'application
     * rend elle-même (service FNE non configuré, passerelle injoignable) ne sont
     * pas des plantages : seule une exception non prévue en est un.
     */
    private static function plantage($reponse): ?string
    {
        if ($reponse->getStatusCode() < 500) {
            return null;
        }
        $exception = $reponse->exception;
        if ($exception === null && in_array($reponse->getStatusCode(), [502, 503], true)) {
            return null;
        }
        if ($exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface && $reponse->getStatusCode() !== 500) {
            return null;
        }

        return $exception ? mb_substr(get_class($exception) . ' : ' . $exception->getMessage(), 0, 240) : 'erreur ' . $reponse->getStatusCode();
    }

    public function test_les_listes_filtrees_sur_la_victime_ne_montrent_rien_d_elle(): void
    {
        $fuites = [];
        foreach (['admin', 'caissier'] as $qui) {
            foreach ($this->routes(true) as $route) {
                $this->connecter($this->moi[$qui]);
                $adresse = '/' . ltrim($route->uri(), '/') . '?' . http_build_query($this->filtresEtrangers());
                $reponse = str_starts_with($route->uri(), 'api/') ? $this->getJson($adresse) : $this->get($adresse);
                $statut = $reponse->getStatusCode();
                $contenu = '';
                try {
                    $contenu = (string) $reponse->getContent();
                } catch (\Throwable) {
                }
                $plantage = self::plantage($reponse);
                if ($plantage !== null || ($statut < 300 && str_contains($contenu, $this->marque))) {
                    $fuites[] = "{$qui} : " . ($route->getName() ?: $route->uri()) . " → {$statut}"
                        . ($plantage !== null ? ' : ' . $plantage : ' : la victime apparaît');
                }
            }
        }

        $this->assertSame([], $fuites, "Listes qui montrent la victime :\n" . implode("\n", $fuites));
    }

    public function test_une_creation_qui_pointe_sur_la_victime_ne_la_touche_pas(): void
    {
        $atteintes = [];
        $jeton = \Illuminate\Support\Str::random(80);
        $this->moi['admin']->forceFill(['jeton_api' => hash('sha256', $jeton), 'jeton_api_expire_le' => now()->addDays(30)])->save();

        foreach ($this->routes(false) as $route) {
            $this->connecter($this->moi['admin']);
            $methode = collect(['POST', 'PUT', 'PATCH', 'DELETE'])->first(fn ($m) => in_array($m, $route->methods(), true));
            $corps = $this->filtresEtrangers() + $this->corpsPlausible($this->lui);
            $avant = $this->empreinteDeLaVictime($this->lui);
            $reponse = str_starts_with($route->uri(), 'api/')
                ? $this->withToken($jeton)->json($methode, '/' . $route->uri(), $corps)
                : $this->call($methode, '/' . $route->uri(), $corps);
            $changees = $this->tablesChangees($avant, $this->empreinteDeLaVictime($this->lui));
            $plantage = self::plantage($reponse);
            if ($changees || $plantage !== null) {
                $atteintes[] = ($route->getName() ?: $route->uri()) . " → {$reponse->getStatusCode()}"
                    . ($changees ? ' ; touche la victime dans : ' . implode(', ', $changees) : '')
                    . ($plantage !== null ? ' : ' . $plantage : '');
            }
        }

        $this->assertSame([], $atteintes, "Créations qui touchent la victime :\n" . implode("\n", $atteintes));
    }
}
