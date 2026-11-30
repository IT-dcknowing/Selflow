<?php

namespace App\Modules\Authentification\Controleurs;

use App\Http\Controllers\Controller;
use App\Modules\Admin\Modeles\JournalAudit;
use App\Support\Conditions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** L'acceptation des conditions d'utilisation (30/11/2026). */
class ConditionsControleur extends Controller
{
    public function afficher(): View|RedirectResponse
    {
        return view('authentification::conditions', ['version' => Conditions::VERSION]);
    }

    public function accepter(Request $request): RedirectResponse
    {
        $request->validate(['accepte' => ['accepted']], ['accepte.accepted' => "Cochez la case pour accepter les conditions d'utilisation."]);

        $u = $request->user();
        $u->forceFill(['conditions_acceptees_le' => now(), 'conditions_version' => Conditions::VERSION])->saveQuietly();

        try {
            JournalAudit::create([
                'utilisateur_id' => $u->id, 'entreprise_id' => $u->entreprise_id, 'action' => 'acceptation_conditions',
                'entite' => 'Utilisateur', 'entite_id' => $u->id, 'adresse_ip' => $request->ip(),
                'description' => "Conditions d'utilisation acceptées (version du " . \Illuminate\Support\Carbon::parse(Conditions::VERSION)->format('d/m/Y') . ') par ' . trim($u->prenom . ' ' . $u->nom),
            ]);
        } catch (\Throwable) {
            // La preuve se garde aussi sur la fiche de l'utilisateur.
        }

        return back()->with('succes', 'Merci : vous avez pris connaissance des conditions d\'utilisation mises à jour.');
    }
}
