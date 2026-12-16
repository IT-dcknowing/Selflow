<?php

namespace App\Http\Middleware;

use App\Modules\Authentification\Middleware\VerifierJetonHub;

/**
 * Ancien nom (`verify.hub.token`) du contrôle du jeton du FlowHub.
 *
 * Aucune route ne l'utilise au 23/11/2026, mais il acceptait encore
 * « super_secret_123 » par défaut : une route qui l'aurait repris aurait rouvert
 * la porte. Il applique désormais exactement la règle de `hub.token`.
 */
class VerifyHubToken extends VerifierJetonHub
{
}
