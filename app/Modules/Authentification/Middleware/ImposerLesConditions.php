<?php

namespace App\Modules\Authentification\Middleware;

use App\Support\Conditions;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Les conditions d'utilisation avant tout accès (30/11/2026, propriétaire).
 * Tout utilisateur d'entreprise, quel que soit son mode d'inscription
 * (formulaire, compte créé par son administrateur, Comptaflow…), les accepte
 * une fois par version. Le superadministrateur, et l'assistance en
 * incarnation, ne les acceptent pas à la place du client.
 */
class ImposerLesConditions
{
    private const ROUTES_LIBRES = [
        'conditions.afficher', 'conditions.accepter', 'deconnexion',
        'assistance.quitter', 'assistance.quitter.lien',
        'password.changer.afficher', 'password.changer.traiter',
        'vitrine.politique', 'mesure.affichage',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $u = auth()->user();
        if (!$u || $u->role === 'superadmin' || session()->has('incarnation') || !Conditions::obligatoires()
            || Conditions::acceptees($u) || in_array($request->route()?->getName(), self::ROUTES_LIBRES, true)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => "Acceptez les conditions d'utilisation de Selflow pour continuer."], 403);
        }

        return redirect()->route('conditions.afficher');
    }
}
