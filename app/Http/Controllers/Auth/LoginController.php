<?php

namespace App\Http\Controllers\Auth;

use App\Modules\Admin\Modeles\PointDeVente;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

/**
 * L'aiguillage après connexion, appelé par CgaController (tel que fourni par
 * CGA Connect). La racine `accueil` dirige déjà chacun vers son espace selon
 * son rôle : on s'y remet plutôt que de dupliquer la règle.
 */
class LoginController
{
    /** Session : l'adresse de CGA Connect, pour le bouton « Retour à CGA Connect ». */
    public const SESSION_RETOUR_CGA = 'cga_connect_retour';

    public static function redirectToDashboard(): RedirectResponse
    {
        $user = Auth::user();

        if (request()->hasSession() && $user) {
            // Arrivé par le lien CGA Connect : on retient d'où l'on vient pour
            // le bouton de retour. Seuls ceux qui sont passés par CGA le voient.
            if (request()->routeIs('cga.connect')) {
                request()->session()->put(self::SESSION_RETOUR_CGA, self::adresseCga());
            }

            // Comme à la connexion classique : on rouvre le point de vente
            // d'hier s'il appartient encore à l'entreprise. C'est le nom du site
            // que la DGI reçoit ; le deviner certifierait sous le mauvais magasin.
            $pdvId = $user->pointDeVenteDOuverture();
            $pdv = $pdvId ? PointDeVente::where('entreprise_id', $user->entreprise_id)->find($pdvId) : null;
            if ($pdv) {
                request()->session()->put(['point_de_vente_actif_id' => $pdv->id, 'point_de_vente_actif_nom' => $pdv->nom]);
            }
        }

        return redirect()->route('accueil');
    }

    /** CGA_CONNECT_URL si elle est posée, sinon le site d'où vient le clic. */
    private static function adresseCga(): string
    {
        $configuree = config('services.cga_connect.url');
        if ($configuree) {
            return $configuree;
        }

        $referent = request()->headers->get('referer');
        if ($referent && parse_url($referent, PHP_URL_HOST) !== request()->getHost()) {
            return $referent;
        }

        return '';
    }
}
