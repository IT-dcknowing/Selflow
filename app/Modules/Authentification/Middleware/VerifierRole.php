<?php

namespace App\Modules\Authentification\Middleware;

use App\Modules\Authentification\Modeles\Utilisateur;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class VerifierRole
{
    /**
     * Vérifier que l'utilisateur authentifié possède le rôle requis.
     *
     * @param string ...$roles Rôles autorisés (séparés par des virgules)
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        if (! Auth::check()) {
            return redirect()->route('connexion');
        }

        $utilisateur = Auth::user();

        // Une route qui demande `admin` accepte aussi les accès délégués.
        //
        // Ils n'avaient aucun espace : `role:admin` comparait à l'identique, et
        // un compte créé pour aider tombait sur un refus, ou sur la boucle de
        // redirection de la racine. Or déléguer, c'est précisément ouvrir son
        // propre espace à quelqu'un d'autre.
        //
        // **Cela n'ouvre rien par soi-même** : `habilitation` s'exécute juste
        // après, ferme par défaut, et un délégué n'a que ce qu'on lui a coché.
        // Ce middleware-ci dit dans quel espace on travaille ; l'autre dit ce
        // qu'on y fait.
        $acceptes = in_array('admin', $roles, true)
            ? array_merge($roles, Utilisateur::ROLES_DELEGUES)
            : $roles;

        if (! in_array($utilisateur->role, $acceptes, true)) {
            return $this->horsDeSonEspace($request, $utilisateur, $roles);
        }

        return $next($request);
    }

    /**
     * La page demandée n'est pas de l'espace du compte connecté (15/12/2026).
     *
     * **Le cas ordinaire n'est pas une tentative d'intrusion.** La session est
     * commune à tous les onglets du navigateur : « Accéder » ou « Se
     * connecter » dans « Switch entreprise » remplace le superadministrateur
     * par le compte du client **dans tous les onglets**, et le premier clic
     * dans un autre onglet superadmin tombait sur « Accès non autorisé ». Se
     * connecter avec un autre compte dans un autre onglet fait la même chose.
     *
     * - assistance ouverte et page superadmin demandée : l'assistance se
     *   referme (tracée comme d'habitude) et la page s'ouvre ;
     * - sinon : retour à l'espace du compte connecté, avec un message qui dit
     *   sous quel compte on est.
     *
     * Une requête qui n'est pas une navigation (formulaire, appel JSON) garde
     * son refus : la rejouer ailleurs n'aurait pas de sens.
     */
    private function horsDeSonEspace(Request $request, Utilisateur $utilisateur, array $roles): Response
    {
        $message = 'Accès refusé. Vous n\'avez pas les droits nécessaires pour cette page.';

        if (! $request->isMethod('GET') || $request->expectsJson()) {
            abort(403, $message);
        }

        $incarnation = $request->session()->get(\App\Modules\Admin\Controleurs\SuperadminSwitchControleur::SESSION);
        if (in_array('superadmin', $roles, true) && is_array($incarnation) && ! empty($incarnation['superadmin_id'])) {
            return redirect()->route('assistance.quitter.lien', ['retour' => $request->getRequestUri()]);
        }

        $compte = $utilisateur->email ?: trim($utilisateur->prenom . ' ' . $utilisateur->nom);

        return redirect()->route('accueil')->with('avertissement',
            "Cette page n'est pas de l'espace du compte connecté ({$compte}). Vous êtes ramené à votre espace. "
            . 'Si vous vous êtes connecté avec un autre compte dans un autre onglet, c\'est ce compte qui est actif dans tout le navigateur.');
    }
}
