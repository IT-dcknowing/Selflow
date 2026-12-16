<?php

namespace App\Modules\Authentification\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Le jeton du FlowHub, seule clé de `routes/api.php`.
 *
 * Ces routes donnent la liste des entreprises, leurs indicateurs, leurs rapports
 * de ventes, et commandent le relevé du portail FNE avec le mot de passe d'un
 * client : l'en-tête `X-Hub-Token` doit être égal à `HUB_TOKEN` du `.env`.
 *
 * **Aucune valeur de repli.** Le jeton valait « super_secret_123 » quand le `.env`
 * n'en donnait pas, en clair dans le dépôt. Constaté le 23/11/2026 sur le serveur :
 * avec lui, `/api/companies` rendait les 64 entreprises de Selflow. Désormais, sans
 * jeton d'au moins 32 caractères, l'API refuse tout (503), comme RHFlow et
 * ComptaFlow : mieux vaut un tableau de bord du Hub qui ne charge pas qu'une porte
 * ouverte. L'ancienne valeur, trop courte, ne peut plus servir même si elle reste
 * écrite dans un `config/services.php` du serveur.
 */
class VerifierJetonHub
{
    public const LONGUEUR_MINIMALE = 32;

    public function handle(Request $request, Closure $next): Response
    {
        $jetonAttendu = (string) config('services.hub.token');

        if (strlen($jetonAttendu) < self::LONGUEUR_MINIMALE) {
            Log::error('API Hub fermée : HUB_TOKEN absent du .env ou trop court ('
                . self::LONGUEUR_MINIMALE . ' caractères minimum).');

            return response()->json([
                'status'  => 'error',
                'message' => 'API Hub non configurée sur Selflow.',
            ], 503);
        }

        $jetonRecu = $request->header('X-Hub-Token');

        // hash_equals compare en temps constant : le temps de réponse ne dit pas
        // combien de caractères sont justes.
        if (!is_string($jetonRecu) || $jetonRecu === '' || !hash_equals($jetonAttendu, $jetonRecu)) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Non autorisé. Token Hub invalide ou manquant.',
            ], 401);
        }

        return $next($request);
    }
}
