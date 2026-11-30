<?php

namespace App\Modules\Admin\Controleurs;

use App\Http\Controllers\Controller;
use App\Modules\Admin\Modeles\Vente;
use App\Modules\Admin\Services\NormalisationParRobotService;
use App\Modules\Admin\Services\ScraperPortailFneService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

/** « Normaliser par le robot » (30/11/2026) : la facture part dans la file du robot du portail. */
class NormalisationRobotControleur extends Controller
{
    public function demander(Vente $vente): RedirectResponse
    {
        $vente->loadMissing('pointDeVente');
        abort_unless((int) ($vente->pointDeVente->entreprise_id ?? 0) === (int) Auth::user()->entreprise_id, 404);

        try {
            $demande = NormalisationParRobotService::demander($vente, Auth::id());
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }
        ScraperPortailFneService::lancerNormalisation($demande->login);

        return back()->with('succes', 'Facture ' . $vente->numero_facture . ' confiée au robot du portail FNE ('
            . ($demande->mode === 'generer' ? 'certification' : 'saisie et sauvegarde, sans certification') . ').');
    }
}
