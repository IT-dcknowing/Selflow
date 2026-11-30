<?php

namespace App\Modules\Admin\Controleurs;

use App\Http\Controllers\Controller;
use App\Modules\Admin\Modeles\Achat;
use App\Modules\Admin\Modeles\BrouillonAchat;
use App\Modules\Admin\Modeles\Fournisseur;
use App\Modules\Admin\Services\DuplicationPieceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Les brouillons d'achat (30/11/2026, propriétaire), comme ceux des ventes :
 * on prépare l'achat, on l'enregistre sans facturer ; « Passer en facture »
 * le rouvre dans l'écran d'achat.
 */
class BrouillonAchatControleur extends Controller
{
    public function index(): View
    {
        return view('admin::achats.brouillons', [
            'brouillons' => BrouillonAchat::with(['utilisateur:id,nom,prenom', 'pointDeVente:id,nom'])
                ->where('entreprise_id', Auth::user()->entreprise_id)
                ->when(Auth::user()->estAffecteAUnSite(), fn ($q) => $q->where('point_de_vente_id', Auth::user()->point_de_vente_id))
                ->latest('updated_at')->get(),
        ]);
    }

    public function enregistrer(Request $request): RedirectResponse
    {
        $lignes = collect((array) $request->input('articles', []))
            ->filter(fn ($l) => is_array($l) && (filled($l['produit_id'] ?? null) || filled($l['libelle_virtuel'] ?? null)))
            ->map(fn ($l) => [
                'produit_id' => (string) ($l['produit_id'] ?? ''),
                'libelle_virtuel' => (string) ($l['libelle_virtuel'] ?? ''),
                'unite' => (string) ($l['unite'] ?? 'Unité'),
                'quantite' => (float) ($l['quantite'] ?? 0),
                'prix_unitaire' => (float) ($l['prix_unitaire'] ?? 0),
                'remise_taux' => (float) ($l['remise_taux'] ?? 0),
            ])->values()->all();

        if ($lignes === []) {
            return back()->withInput()->with('error', 'Ajoutez au moins un article avant d\'enregistrer le brouillon.');
        }

        $donnees = $request->except(['_token', 'articles', 'jeton_envoi', 'brouillon_id']);
        $donnees['lignes'] = $lignes;
        $total = collect($lignes)->sum(fn ($l) => $l['prix_unitaire'] * $l['quantite'] * (1 - $l['remise_taux'] / 100));
        $total *= 1 - min(100, max(0, (float) $request->input('remise_taux', 0))) / 100;

        $libelle = filled($request->input('fournisseur_id'))
            ? Fournisseur::where('entreprise_id', Auth::user()->entreprise_id)->whereKey((int) $request->input('fournisseur_id'))->value('nom')
            : (trim((string) $request->input('fournisseur_nom_bapa')) ?: null);

        $attributs = [
            'entreprise_id' => Auth::user()->entreprise_id,
            'point_de_vente_id' => session('point_de_vente_actif_id') && is_numeric(session('point_de_vente_actif_id')) ? (int) session('point_de_vente_actif_id') : Auth::user()->point_de_vente_id,
            'utilisateur_id' => Auth::id(),
            'libelle' => $libelle ? mb_substr($libelle, 0, 250) : 'Fournisseur à choisir',
            'total' => round($total, 2),
            'lignes' => count($lignes),
            'donnees' => $donnees,
        ];

        $existant = $request->filled('brouillon_id')
            ? BrouillonAchat::where('entreprise_id', Auth::user()->entreprise_id)->find((int) $request->input('brouillon_id'))
            : null;
        $existant ? $existant->update($attributs) : BrouillonAchat::create($attributs);

        return redirect()->route('admin.achats.brouillons')
            ->with('succes', 'Brouillon d\'achat enregistré.')
            ->with('brouillon_enregistre', true);
    }

    /** Voir le brouillon d'achat en entier (30/11/2026). */
    public function voir(BrouillonAchat $brouillon): View
    {
        abort_unless((int) $brouillon->entreprise_id === (int) Auth::user()->entreprise_id, 404);
        $d = (array) $brouillon->donnees;
        $noms = \App\Modules\Admin\Modeles\Produit::where('entreprise_id', Auth::user()->entreprise_id)
            ->whereIn('id', collect((array) ($d['lignes'] ?? []))->pluck('produit_id')->filter())->pluck('nom', 'id');
        $lignes = collect((array) ($d['lignes'] ?? []))->map(fn ($l) => [
            'libelle' => filled($l['libelle_virtuel'] ?? null) ? $l['libelle_virtuel'] : ($noms[(int) ($l['produit_id'] ?? 0)] ?? 'Article'),
            'quantite' => (float) ($l['quantite'] ?? 0),
            'unite' => (string) ($l['unite'] ?? 'Unité'),
            'prix' => (float) ($l['prix_unitaire'] ?? 0),
            'remise' => (float) ($l['remise_taux'] ?? 0),
            'tva' => 0.0,
            'libre' => blank($l['produit_id'] ?? null),
        ])->values();

        return view('admin::brouillons.voir', [
            'brouillon' => $brouillon,
            'nature' => 'achat',
            'tiers' => ! empty($d['fournisseur_id']) ? Fournisseur::where('entreprise_id', Auth::user()->entreprise_id)->find((int) $d['fournisseur_id'])?->nom : ($d['fournisseur_nom_bapa'] ?? null),
            'date' => $d['date_achat'] ?? null,
            'donnees' => $d,
            'lignes' => $lignes,
            'lienFacture' => route('admin.achats.nouveau', ['brouillon' => $brouillon->id]),
            'lienListe' => route('admin.achats.brouillons'),
        ]);
    }

    public function supprimer(BrouillonAchat $brouillon): RedirectResponse
    {
        abort_unless((int) $brouillon->entreprise_id === (int) Auth::user()->entreprise_id, 404);
        $brouillon->delete();

        return back()->with('succes', 'Brouillon supprimé.');
    }

    /** « Dupliquer » une facture d'achat : un brouillon complet, rouvert aussitôt. */
    public function dupliquer(Achat $achat): RedirectResponse
    {
        $achat->loadMissing('pointDeVente:id,entreprise_id');
        abort_unless((int) ($achat->pointDeVente->entreprise_id ?? 0) === (int) Auth::user()->entreprise_id, 404);
        $brouillon = DuplicationPieceService::brouillonDAchat($achat, Auth::id());

        return redirect()->route('admin.achats.nouveau', ['brouillon' => $brouillon->id])
            ->with('succes', 'Duplicata de ' . $achat->numero_facture . ' prêt : vérifiez, puis enregistrez.');
    }

    public static function pourLAchat(?int $id): ?BrouillonAchat
    {
        return $id && \App\Support\Structure::aTable('brouillons_achat')
            ? BrouillonAchat::where('entreprise_id', Auth::user()->entreprise_id)->find($id) : null;
    }
}
