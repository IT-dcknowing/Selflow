<?php

namespace App\Modules\Authentification\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Une page que seul l'administrateur de l'entreprise ouvre (17/12/2026).
 *
 * `role:admin` laisse passer les accès délégués — c'est voulu : ils
 * travaillent dans l'espace de l'administrateur, et les habilitations
 * tranchent ensuite écran par écran. Mais l'offre d'abonnement et les modules
 * du dossier engagent l'entreprise elle-même : changer d'offre ou ouvrir un
 * module n'est pas une tâche qu'on délègue. Un délégué y accédait pourtant,
 * ces pages n'étant gardées par aucune habilitation.
 */
class ReserveeALAdministrateur
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::check()) {
            return redirect()->route('connexion');
        }

        if (! Auth::user()->estAdmin()) {
            abort(403, 'Cette page est réservée à l\'administrateur de l\'entreprise : l\'offre d\'abonnement et les modules se décident par lui.');
        }

        return $next($request);
    }
}
