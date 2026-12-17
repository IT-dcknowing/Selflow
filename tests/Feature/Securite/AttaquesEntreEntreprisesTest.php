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
 * Accès inter-entreprises (IDOR), sur **toutes** les adresses de l'application
 * qui désignent une pièce (17/12/2026).
 *
 * L'attaquant est administrateur de son entreprise, avec tous les modules et
 * toutes les attributions. Il remplit chaque paramètre d'adresse avec la pièce
 * correspondante de l'entreprise voisine — vente, avoir, achat, client,
 * fournisseur, article, stock, passage en caisse, règlement, personnel,
 * documents, exports — et appelle la route avec la méthode qu'elle attend.
 *
 * - en lecture : la réponse ne doit jamais porter la marque de la victime, ni
 *   rendre un document (PDF, tableur, image) ;
 * - en écriture : **rien ne doit bouger en base**, journaux exceptés.
 *
 * Les routes de la plateforme (`superadmin.*`) sont éprouvées à part
 * (élévation de droits) ; la CGA et Google sont hors périmètre.
 */
class AttaquesEntreEntreprisesTest extends TestCase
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

    /** @return Route[] Les routes à paramètre de pièce, hors plateforme. */
    private function routesAPiece(bool $lecture): array
    {
        $routes = [];
        foreach (app('router')->getRoutes() as $route) {
            if (! $route->parameterNames() || self::horsDePortee($route)) {
                continue;
            }
            $nom = (string) $route->getName();
            if (str_starts_with($nom, 'superadmin.') || str_starts_with($route->uri(), 'superadmin')) {
                continue;
            }
            // Ressources publiques ou signées, sans pièce d'entreprise.
            if (in_array($nom, ['password.reset', 'vitrine.media', 'storage.local', 'storage.local.upload'], true)
                || str_starts_with($route->uri(), 'api/rapports')) {
                continue;
            }
            $estLecture = in_array('GET', $route->methods(), true);
            if ($estLecture === $lecture) {
                $routes[] = $route;
            }
        }

        return $routes;
    }

    private function methode(Route $route): string
    {
        foreach (['DELETE', 'PUT', 'PATCH', 'POST', 'GET'] as $m) {
            if (in_array($m, $route->methods(), true)) {
                return $m;
            }
        }

        return 'GET';
    }

    /** La route désigne-t-elle une pièce (un modèle), et pas seulement un gabarit ? */
    private function viseUnePiece(Route $route): bool
    {
        foreach ($route->signatureParameters() as $p) {
            $type = $p->getType();
            if ($type && ! $type->isBuiltin() && is_subclass_of((string) $type, \Illuminate\Database\Eloquent\Model::class)) {
                return true;
            }
        }

        return false;
    }

    private function estUnDocument($reponse): bool
    {
        $type = strtolower((string) $reponse->headers->get('Content-Type'));
        $disposition = strtolower((string) $reponse->headers->get('Content-Disposition'));

        return str_contains($disposition, 'attachment') || str_contains($type, 'pdf') || str_contains($type, 'spreadsheet')
            || str_contains($type, 'image/') || str_contains($type, 'octet-stream') || str_contains($type, 'csv');
    }

    private function contenu($reponse): string
    {
        try {
            return (string) $reponse->getContent();
        } catch (\Throwable) {
            return '';
        }
    }

    public function test_le_terrain_couvre_les_routes_a_piece(): void
    {
        $this->assertGreaterThan(40, count($this->routesAPiece(true)));
        $this->assertGreaterThan(150, count($this->routesAPiece(false)));
    }

    public function test_l_administrateur_ne_lit_aucune_piece_de_l_entreprise_voisine(): void
    {
        $fuites = [];
        foreach ($this->routesAPiece(true) as $route) {
            $this->connecter($this->moi['admin']);
            $adresse = $this->adresse($route, $this->lui);
            $reponse = $route->getPrefix() === 'api' || str_starts_with($route->uri(), 'api/')
                ? $this->withToken($this->jeton($this->moi['admin']))->getJson($adresse)
                : $this->get($adresse);
            $statut = $reponse->getStatusCode();
            $nom = $route->getName() ?: $route->uri();

            if ($statut >= 500) {
                $fuites[$nom] = "panne {$statut} sur {$adresse}" . ($reponse->exception ? ' : ' . mb_substr($reponse->exception->getMessage(), 0, 200) : '');
            } elseif ($statut < 300 && (str_contains($this->contenu($reponse), $this->marque)
                || ($this->viseUnePiece($route) && $this->estUnDocument($reponse)))) {
                $fuites[$nom] = "{$statut} sur {$adresse} : la pièce de la victime est rendue";
            }
        }

        $this->assertSame([], $fuites, "Lectures inter-entreprises qui aboutissent :\n" . print_r($fuites, true));
    }

    public function test_le_caissier_habilite_ne_lit_aucune_piece_de_l_entreprise_voisine(): void
    {
        $fuites = [];
        foreach ($this->routesAPiece(true) as $route) {
            if (str_starts_with($route->uri(), 'api/')) {
                continue;
            }
            $this->connecter($this->moi['caissier']);
            $adresse = $this->adresse($route, $this->lui);
            $reponse = $this->get($adresse);
            $statut = $reponse->getStatusCode();
            if ($statut >= 500 || ($statut < 300 && (str_contains($this->contenu($reponse), $this->marque)
                || ($this->viseUnePiece($route) && $this->estUnDocument($reponse))))) {
                $fuites[$route->getName() ?: $route->uri()] = "{$statut} sur {$adresse}";
            }
        }

        $this->assertSame([], $fuites, "Lectures inter-entreprises du caissier :\n" . print_r($fuites, true));
    }

    public function test_l_administrateur_ne_modifie_aucune_piece_de_l_entreprise_voisine(): void
    {
        $atteintes = [];
        foreach ($this->routesAPiece(false) as $route) {
            $this->connecter($this->moi['admin']);
            $adresse = $this->adresse($route, $this->lui);
            $jeton = str_starts_with($route->uri(), 'api/') ? $this->jeton($this->moi['admin']) : null;
            $avant = $this->empreinteDeLaBase();
            $methode = $this->methode($route);
            $reponse = $jeton
                ? $this->withToken($jeton)->json($methode, $adresse, $this->corpsPlausible($this->lui))
                : $this->call($methode, $adresse, $this->corpsPlausible($this->lui));
            $changees = $this->tablesChangees($avant, $this->empreinteDeLaBase());
            $statut = $reponse->getStatusCode();
            if ($statut >= 500 || $changees) {
                $atteintes[$route->getName() ?: $route->uri()] = "{$methode} {$adresse} → {$statut}"
                    . ($changees ? ' ; tables modifiées : ' . implode(', ', $changees) : '')
                    . ($reponse->exception && $statut >= 500 ? ' : ' . mb_substr($reponse->exception->getMessage(), 0, 200) : '');
            }
        }

        $this->assertSame([], $atteintes, "Écritures inter-entreprises qui aboutissent :\n" . print_r($atteintes, true));
    }

    public function test_le_caissier_habilite_ne_modifie_aucune_piece_de_l_entreprise_voisine(): void
    {
        $atteintes = [];
        foreach ($this->routesAPiece(false) as $route) {
            if (str_starts_with($route->uri(), 'api/')) {
                continue;
            }
            $this->connecter($this->moi['caissier']);
            $adresse = $this->adresse($route, $this->lui);
            $avant = $this->empreinteDeLaBase();
            $methode = $this->methode($route);
            $reponse = $this->call($methode, $adresse, $this->corpsPlausible($this->lui));
            $changees = $this->tablesChangees($avant, $this->empreinteDeLaBase());
            $statut = $reponse->getStatusCode();
            if ($statut >= 500 || $changees) {
                $atteintes[$route->getName() ?: $route->uri()] = "{$methode} {$adresse} → {$statut}"
                    . ($changees ? ' ; tables modifiées : ' . implode(', ', $changees) : '');
            }
        }

        $this->assertSame([], $atteintes, "Écritures inter-entreprises du caissier :\n" . print_r($atteintes, true));
    }

    /** Un jeton d'API mobile pour ce compte, posé comme la connexion le pose. */
    private function jeton($compte): string
    {
        static $jetons = [];
        if (! isset($jetons[$compte->id]) || ! $compte->fresh()->jeton_api) {
            $jetons[$compte->id] = \Illuminate\Support\Str::random(80);
            $compte->forceFill([
                'jeton_api' => hash('sha256', $jetons[$compte->id]),
                'jeton_api_expire_le' => now()->addDays(30),
            ])->save();
        }

        return $jetons[$compte->id];
    }
}
