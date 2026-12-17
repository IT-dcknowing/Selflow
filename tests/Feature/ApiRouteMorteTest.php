<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Une route d'API ne vise que des méthodes qui existent (17/12/2026).
 *
 * `POST /api/admin/ventes/devis/enregistrer` visait `enregistrerDevis`, absente
 * de `VenteApiControleur` : chaque appel tombait en erreur 500.
 */
class ApiRouteMorteTest extends TestCase
{
    public function test_l_enregistrement_de_devis_par_l_api_n_existe_plus(): void
    {
        $uris = array_map(fn ($route) => $route->uri(), Route::getRoutes()->getRoutes());

        $this->assertNotContains('api/admin/ventes/devis/enregistrer', $uris);
    }

    public function test_chaque_route_d_api_vise_une_methode_existante(): void
    {
        $mortes = [];
        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/')) {
                continue;
            }
            $action = $route->getAction('uses');
            if (! is_string($action) || ! str_contains($action, '@')) {
                continue;
            }
            [$classe, $methode] = explode('@', $action, 2);
            if (! method_exists($classe, $methode)) {
                $mortes[] = $route->uri() . ' → ' . $action;
            }
        }

        $this->assertSame([], $mortes, 'Des routes d\'API visent une méthode absente.');
    }
}
