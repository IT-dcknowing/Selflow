<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Services\RapportsHubService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * GET /api/rapports/{cle} — les rapports que le FlowHub affiche au dirigeant
 * (format commun : Hub-a-envoyer/2026-11-23-rapports/CONTRAT-RAPPORTS.md).
 *
 * Derrière le jeton du Hub (`hub.token`), comme /api/dashboard/kpis. Pas de
 * session : l'entreprise est **obligatoire**. L'API des indicateurs, sans
 * elle, additionne les sites de toutes les entreprises ; un rapport refuse.
 */
class HubRapportsController extends Controller
{
    private const RAPPORTS = [
        'analyse-activite'  => 'analyseActivite',
        'factures-vente'    => 'facturesDeVente',
        'factures-achat'    => 'facturesDAchat',
        'resultat-par-site' => 'resultatParSite',
    ];

    /** Les rapports qu'on peut restreindre à un site (`?site=`). */
    private const AVEC_SITE = ['analyse-activite', 'factures-vente', 'factures-achat'];

    public function show(Request $request, string $cle): JsonResponse
    {
        if (!isset(self::RAPPORTS[$cle])) {
            return self::erreur("Rapport inconnu : {$cle}.", 404);
        }

        $companyId = $request->query('company_id') ?? $request->header('X-Company-Id');
        if ($companyId === null || $companyId === '') {
            return self::erreur('Le paramètre company_id est obligatoire.', 422);
        }

        $entreprise = ctype_digit((string) $companyId)
            ? Entreprise::whereNull('corbeille_le')->find((int) $companyId)
            : null;
        if (!$entreprise) {
            return self::erreur('Entreprise introuvable.', 404);
        }

        $periode = self::periode($request);
        if (!$periode) {
            return self::erreur('Exercice inconnu.', 404);
        }
        [$debut, $fin, $libelle] = $periode;

        $service = new RapportsHubService($entreprise, $debut, $fin, $libelle);

        $siteId = null;
        if (in_array($cle, self::AVEC_SITE, true) && ($site = $request->query('site')) !== null && $site !== '') {
            $siteId = ctype_digit((string) $site) ? (int) $site : 0;
            if (!$service->sites()->contains('id', $siteId)) {
                return self::erreur('Site introuvable pour cette entreprise.', 404);
            }
        }

        try {
            $methode = self::RAPPORTS[$cle];
            $donnees = in_array($cle, self::AVEC_SITE, true)
                ? $service->{$methode}($siteId)
                : $service->{$methode}();
        } catch (\Throwable $e) {
            Log::error("[Hub] rapport SellFlow « {$cle} » en échec : " . $e->getMessage());

            return self::erreur('Le rapport n\'a pas pu être calculé : ' . Str::limit($e->getMessage(), 160), 500);
        }

        return response()->json([
            'status' => 'success',
            'data'   => $donnees,
            'meta'   => ['version' => RapportsHubService::VERSION, 'genere_le' => now()->toIso8601String()],
        ]);
    }

    /**
     * [début, fin, libellé] : l'exercice (une année civile, comme
     * /api/dashboard/exercices) entier, ou l'un de ses mois — mêmes règles que
     * `DashboardApiController::periode`. `null` pour un exercice impossible.
     *
     * `month` vaut `3` avec un exercice, ou `2026-03` sans exercice.
     */
    private static function periode(Request $request): ?array
    {
        $exercice = (string) ($request->query('exercice_id') ?? '');
        if ($exercice !== '' && !preg_match('/^\d{4}$/', $exercice)) {
            return null;
        }
        $annee = $exercice !== '' ? (int) $exercice : (int) date('Y');
        $mois = (string) $request->query('month', '');

        if (preg_match('/^(\d{4})-(\d{1,2})$/', $mois, $m)) {
            [$annee, $mois] = [(int) $m[1], $m[2]];
        }
        if ($annee < 2000 || $annee > (int) date('Y') + 1) {
            return null;
        }
        $mois = ctype_digit((string) $mois) ? (int) $mois : 0;

        if ($mois >= 1 && $mois <= 12) {
            $debut = Carbon::create($annee, $mois, 1)->startOfMonth();

            return [$debut, $debut->copy()->endOfMonth(), Str::ucfirst($debut->locale('fr')->translatedFormat('F Y'))];
        }

        $debut = Carbon::create($annee, 1, 1)->startOfYear();

        return [$debut, $debut->copy()->endOfYear(), "Exercice {$annee}"];
    }

    private static function erreur(string $message, int $code): JsonResponse
    {
        return response()->json(['status' => 'error', 'message' => $message], $code);
    }
}
