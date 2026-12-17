<?php

namespace App\Modules\Authentification\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class VerifierModulesActifs
{
    /** Liste vide : l'entreprise a tous les modules. */
    public const PAR_DEFAUT = ['principal', 'ventes', 'achats', 'stock', 'production', 'comptabilite', 'points_de_vente', 'produits', 'tiers', 'rapports', 'b2b', 'fne'];

    /**
     * Vérifier que le module demandé est actif pour l'entreprise de l'utilisateur.
     *
     * @param string $module Le module requis (ex: stock, production, comptabilite, etc.)
     */
    public function handle(Request $request, Closure $next, string $module): Response
    {
        if (! Auth::check()) {
            return redirect()->route('connexion');
        }

        $utilisateur = Auth::user();

        if (! $utilisateur->estSuperAdmin() && ! $utilisateur->entreprise) {
            abort(403, 'Accès refusé. Vous n\'êtes rattaché à aucune entreprise.');
        }

        if (! self::ouvre($utilisateur, $module)) {
            abort(403, 'Cette page fait partie du module « ' . \App\Modules\Admin\Modeles\Entreprise::libelleModule(strtolower($module))
                . ' », qui n\'est pas activé pour votre entreprise.');
        }

        return $next($request);
    }

    /**
     * La règle du middleware, pour les écrans : un lien vers une page
     * `modules:xxx` ne s'affiche qu'à qui la page s'ouvrira (ANO-SF-02,
     * 17/12/2026 : le lien des pièces refusées menait à un 403).
     */
    public static function ouvre(?\App\Modules\Authentification\Modeles\Utilisateur $utilisateur, string $module): bool
    {
        if (! $utilisateur) {
            return false;
        }

        // Le SuperAdmin a tous les accès aux modules
        if ($utilisateur->estSuperAdmin()) {
            return true;
        }

        $entreprise = $utilisateur->entreprise;
        if (! $entreprise) {
            return false;
        }

        $modulesActifs = $entreprise->modules_actifs;
        if (empty($modulesActifs)) {
            $modulesActifs = self::PAR_DEFAUT;
        }

        return in_array(strtolower($module), (array) $modulesActifs, true);
    }
}
