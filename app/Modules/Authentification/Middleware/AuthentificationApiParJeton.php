<?php

namespace App\Modules\Authentification\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Modules\Authentification\Modeles\Utilisateur;
use Symfony\Component\HttpFoundation\Response;

class AuthentificationApiParJeton
{
    /**
     * Gérer la requête d'API sécurisée par jeton.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $authorization = $request->header('Authorization');

        if (!$authorization || !str_starts_with($authorization, 'Bearer ')) {
            return response()->json([
                'statut' => 'erreur',
                'message' => 'Non authentifié. Jeton manquant ou mal formé.'
            ], 401);
        }

        $jeton = substr($authorization, 7);

        // La base ne garde que l'empreinte du jeton (audit du 16/10/2026). Un
        // jeton délivré avant, conservé en clair, est encore reconnu une fois
        // et remplacé par son empreinte : l'application mobile n'a pas à se
        // reconnecter.
        $empreinte = hash('sha256', $jeton);
        $utilisateur = Utilisateur::where('jeton_api', $empreinte)
            ->where('statut', 'actif')
            ->first();

        // Jamais pour une valeur au format d'une empreinte : sinon l'empreinte
        // lue dans une copie de la base servirait elle-même de jeton.
        if (!$utilisateur && $jeton !== '' && !preg_match('/^[0-9a-f]{64}$/', $jeton)) {
            $utilisateur = Utilisateur::where('jeton_api', $jeton)
                ->where('statut', 'actif')
                ->first();
            $utilisateur?->forceFill(['jeton_api' => $empreinte])->save();
        }

        if (!$utilisateur) {
            return response()->json([
                'statut' => 'erreur',
                'message' => 'Non authentifié. Jeton d\'accès invalide ou compte inactif.'
            ], 401);
        }

        // **Le jeton expire (17/12/2026).** Il valait sans limite : un
        // téléphone perdu, une copie du jeton gardaient l'accès tant que
        // personne ne se déconnectait. Un jeton délivré avant n'a pas
        // d'échéance : il en reçoit une à son premier passage, plutôt que de
        // déconnecter d'un coup toute l'application mobile.
        if (Utilisateur::expirationDuJetonApiEnPlace()) {
            $echeance = $utilisateur->jeton_api_expire_le;

            if ($echeance === null) {
                $utilisateur->forceFill([
                    'jeton_api_expire_le' => now()->addDays(Utilisateur::DUREE_JETON_API_JOURS),
                ])->save();
            } elseif ($echeance->isPast()) {
                $utilisateur->forceFill(['jeton_api' => null, 'jeton_api_expire_le' => null])->save();

                return response()->json([
                    'statut' => 'erreur',
                    'message' => 'Session expirée. Reconnectez-vous.'
                ], 401);
            }
        }

        // Authentifier l'utilisateur pour la requête courante
        Auth::login($utilisateur);

        return $next($request);
    }
}
