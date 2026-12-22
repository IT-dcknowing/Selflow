<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Les tableaux changent de page et de filtre sans recharger l'écran
 * (22/12/2026).
 *
 * Le navigateur redemande la même adresse avec l'en-tête `X-Selflow-Tableau` :
 * le contrôleur, les droits et les requêtes sont exactement ceux de la page,
 * seul le gabarit se réduit au contenu (`gabarits.application`). Les deux
 * réponses partagent donc une adresse : sans ces en-têtes, le bouton Retour
 * pouvait ressortir de la mémoire du navigateur le contenu nu, sans menu.
 */
class EntetesDesTableaux
{
    public const ENTETE = 'X-Selflow-Tableau';

    public static function demande(Request $request): bool
    {
        return $request->isMethod('GET') && $request->hasHeader(self::ENTETE);
    }

    public function handle(Request $request, Closure $next): Response
    {
        $reponse = $next($request);

        if ($request->isMethod('GET')) {
            $reponse->headers->set('Vary', self::ENTETE, false);
        }
        if (self::demande($request)) {
            $reponse->headers->set('Cache-Control', 'no-store, private');
        }

        return $reponse;
    }
}
