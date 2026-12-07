<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Auth\LoginController;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Le bouton « Retour à CGA Connect », posé sur chaque page HTML de ceux qui
 * sont arrivés par le lien CGA — et d'eux seuls.
 *
 * Il passe par un intergiciel plutôt que par un gabarit : les écrans n'ont
 * pas de gabarit commun, et un oubli laisserait la personne sans retour.
 */
class BoutonRetourCga
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (!Auth::check() || !$request->hasSession() || !$request->session()->has(LoginController::SESSION_RETOUR_CGA)) {
            return $response;
        }
        if (!str_contains((string) $response->headers->get('Content-Type'), 'text/html') || $request->ajax()) {
            return $response;
        }

        $contenu = $response->getContent();
        if (!is_string($contenu) || !str_contains($contenu, '</body>')) {
            return $response;
        }

        $url = (string) $request->session()->get(LoginController::SESSION_RETOUR_CGA);
        $bouton = view('components.retour_cga', ['url' => $url])->render();
        $position = strripos($contenu, '</body>');
        $response->setContent(substr($contenu, 0, $position) . $bouton . substr($contenu, $position));

        return $response;
    }
}
