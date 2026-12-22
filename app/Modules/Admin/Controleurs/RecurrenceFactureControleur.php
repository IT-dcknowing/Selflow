<?php

namespace App\Modules\Admin\Controleurs;

use App\Http\Controllers\Controller;
use App\Modules\Admin\Modeles\Achat;
use App\Modules\Admin\Modeles\RecurrenceFacture;
use App\Modules\Admin\Modeles\Vente;
use App\Modules\Admin\Services\RecurrenceFactureService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * La section « Récurrences » des ventes et des achats (30/11/2026,
 * propriétaire) : les factures qui reviennent le plus, et les programmations
 * (duplication en brouillon à date fixe), avec recherche, modification et
 * suppression.
 */
class RecurrenceFactureControleur extends Controller
{
    private function nature(Request $request): string
    {
        return $request->routeIs('admin.achats.*') ? 'achat' : 'vente';
    }

    public function index(Request $request): View
    {
        $nature = $this->nature($request);
        $eid = Auth::user()->entreprise_id;

        $programmations = RecurrenceFacture::with($nature === 'achat' ? ['achat.fournisseur:id,nom'] : ['vente.client:id,nom'])
            ->where('entreprise_id', $eid)->where('nature', $nature)
            ->when($request->filled('frequence'), fn ($q) => $q->where('frequence', $request->input('frequence')))
            ->when($request->input('statut') === 'active', fn ($q) => $q->where('active', true))
            ->when($request->input('statut') === 'arretee', fn ($q) => $q->where('active', false))
            ->when($request->filled('du'), fn ($q) => $q->whereDate('prochaine_le', '>=', $request->input('du')))
            ->when($request->filled('au'), fn ($q) => $q->whereDate('prochaine_le', '<=', $request->input('au')))
            ->orderByDesc('active')->orderBy('prochaine_le')
            ->get();

        if ($request->filled('q')) {
            $q = mb_strtolower(trim((string) $request->input('q')));
            $programmations = $programmations->filter(function (RecurrenceFacture $r) use ($q, $nature) {
                $p = $r->piece();
                $tiers = $nature === 'achat' ? ($p?->fournisseur?->nom) : ($p?->client?->nom);

                return str_contains(mb_strtolower(implode(' ', [$r->libelle, $p?->numero_facture, $p?->numero_fne, $tiers])), $q);
            })->values();
        }

        // Le choix d'une facture : les trois cents dernières, ou celles que la
        // recherche désigne parmi toutes les factures (22/12/2026).
        $mot = trim((string) $request->query('chercher_piece', ''));
        $chercher = function ($requete) use ($mot, $nature) {
            $requete->where(function ($w) use ($mot, $nature) {
                $w->where('numero_facture', 'like', "%{$mot}%")
                    ->orWhere('numero_fne', 'like', "%{$mot}%")
                    ->orWhereHas($nature === 'achat' ? 'fournisseur' : 'client', fn ($t) => $t->where('nom', 'like', "%{$mot}%"));
                $montant = str_replace([' ', "\u{a0}", "\u{202f}", 'F', ','], ['', '', '', '', '.'], $mot);
                if (is_numeric($montant)) {
                    $w->orWhereBetween('montant_ttc', [(float) $montant - 0.005, (float) $montant + 0.995]);
                }
            });
        };

        $factures = $nature === 'achat'
            ? Achat::with('fournisseur:id,nom')->whereHas('pointDeVente', fn ($q) => $q->where('entreprise_id', $eid))
                ->where('etape', 'Facture')->when($mot !== '', $chercher)->latest('date_achat')->latest('id')->limit(300)->get()
            : Vente::with('client:id,nom')->whereHas('pointDeVente', fn ($q) => $q->where('entreprise_id', $eid))
                ->where('etape', 'Facture')->where(fn ($q) => $q->whereNull('type_facture')->orWhere('type_facture', '!=', 'avoir'))
                ->when($mot !== '', $chercher)
                ->latest('date_vente')->latest('id')->limit(300)->get();

        $lots = \App\Support\Structure::aTable('duplications_lot')
            ? \App\Modules\Admin\Modeles\DuplicationLot::where('entreprise_id', $eid)->where('nature', $nature)->latest('id')->limit(50)->get()
            : collect();
        $tiers = $nature === 'achat'
            ? \App\Modules\Admin\Modeles\Fournisseur::where('entreprise_id', $eid)->orderBy('nom')->get(['id', 'nom'])
            : \App\Modules\Admin\Modeles\Client::where('entreprise_id', $eid)->orderBy('nom')->get(['id', 'nom']);

        return view('admin::recurrences.index', [
            'lots'           => $lots,
            'tiers'          => $tiers,
            'nature'         => $nature,
            'programmations' => $programmations,
            'recurrentes'    => RecurrenceFactureService::lesPlusRecurrentes($eid, $nature),
            'factures'       => $factures,
            'pieceChoisie'   => $request->integer('piece') ?: null,
            'prefixe'        => $nature === 'achat' ? 'admin.achats' : 'admin.ventes',
        ]);
    }

    private function regles(): array
    {
        return [
            'piece_id'     => ['required', 'integer'],
            'frequence'    => ['required', Rule::in(array_keys(RecurrenceFacture::FREQUENCES))],
            'prochaine_le' => ['required', 'date', 'after_or_equal:today'],
            'fin_le'       => ['nullable', 'date', 'after_or_equal:prochaine_le'],
            'libelle'      => ['nullable', 'string', 'max:190'],
        ];
    }

    private function pieceDeLEntreprise(string $nature, int $id): Vente|Achat
    {
        $classe = $nature === 'achat' ? Achat::class : Vente::class;
        $piece = $classe::with('pointDeVente:id,entreprise_id')->findOrFail($id);
        abort_unless((int) ($piece->pointDeVente->entreprise_id ?? 0) === (int) Auth::user()->entreprise_id, 404);

        return $piece;
    }

    public function enregistrer(Request $request): RedirectResponse
    {
        $nature = $this->nature($request);
        $donnees = $request->validate($this->regles(), ['prochaine_le.after_or_equal' => 'La date doit être aujourd\'hui ou plus tard.']);
        $this->pieceDeLEntreprise($nature, (int) $donnees['piece_id']);

        RecurrenceFacture::create($donnees + [
            'entreprise_id' => Auth::user()->entreprise_id, 'nature' => $nature, 'utilisateur_id' => Auth::id(), 'active' => true,
        ]);

        // Prévue pour aujourd'hui : le brouillon est créé tout de suite.
        RecurrenceFactureService::executer();

        return back()->with('succes', 'Récurrence programmée : la facture sera dupliquée en brouillon le '
            . \Illuminate\Support\Carbon::parse($donnees['prochaine_le'])->format('d/m/Y') . '.');
    }

    public function modifier(Request $request, RecurrenceFacture $recurrence): RedirectResponse
    {
        abort_unless((int) $recurrence->entreprise_id === (int) Auth::user()->entreprise_id, 404);
        $regles = $this->regles();
        unset($regles['piece_id']);
        $donnees = $request->validate($regles + ['active' => ['nullable', 'in:0,1']]);
        $donnees['active'] = $request->input('active', '1') === '1';
        $recurrence->update($donnees);
        RecurrenceFactureService::executer();

        return back()->with('succes', 'Récurrence modifiée.');
    }

    /**
     * La duplication en lot (30/11/2026) : toutes les factures d'une période
     * (d'un client ou fournisseur, au choix) en brouillon, tout de suite si la
     * date d'exécution est aujourd'hui, sinon à cette date.
     */
    public function dupliquerLot(Request $request): RedirectResponse
    {
        $nature = $this->nature($request);
        $donnees = $request->validate([
            'du'              => ['required', 'date'],
            'au'              => ['required', 'date', 'after_or_equal:du'],
            'tiers_id'        => ['nullable', 'integer'],
            'executer_le'     => ['required', 'date', 'after_or_equal:today'],
            'date_brouillons' => ['nullable', 'date'],
            'libelle'         => ['nullable', 'string', 'max:190'],
        ], ['executer_le.after_or_equal' => 'La date d\'exécution doit être aujourd\'hui ou plus tard.']);

        $lot = new \App\Modules\Admin\Modeles\DuplicationLot($donnees + [
            'entreprise_id' => Auth::user()->entreprise_id, 'nature' => $nature, 'utilisateur_id' => Auth::id(), 'statut' => 'programmee',
        ]);
        $nombre = RecurrenceFactureService::piecesDuLot($lot)->count();
        if ($nombre === 0) {
            return back()->withInput()->withErrors(['du' => 'Aucune facture sur cette période.']);
        }
        $lot->save();

        if ($lot->executer_le->lte(today())) {
            $crees = RecurrenceFactureService::executerLot($lot);

            return back()->with('succes', $crees . ' facture(s) dupliquée(s) en brouillon. Retrouvez-les dans les brouillons.');
        }

        return back()->with('succes', 'Duplication programmée : ' . $nombre . ' facture(s) seront dupliquées en brouillon le ' . $lot->executer_le->format('d/m/Y') . '.');
    }

    public function modifierLot(Request $request, \App\Modules\Admin\Modeles\DuplicationLot $lot): RedirectResponse
    {
        abort_unless((int) $lot->entreprise_id === (int) Auth::user()->entreprise_id && $lot->statut === 'programmee', 404);
        $lot->update($request->validate([
            'du'              => ['required', 'date'],
            'au'              => ['required', 'date', 'after_or_equal:du'],
            'executer_le'     => ['required', 'date', 'after_or_equal:today'],
            'date_brouillons' => ['nullable', 'date'],
            'libelle'         => ['nullable', 'string', 'max:190'],
        ]));

        return back()->with('succes', 'Duplication programmée modifiée.');
    }

    public function supprimerLot(\App\Modules\Admin\Modeles\DuplicationLot $lot): RedirectResponse
    {
        abort_unless((int) $lot->entreprise_id === (int) Auth::user()->entreprise_id, 404);
        $lot->delete();

        return back()->with('succes', 'Duplication programmée supprimée.');
    }

    public function supprimer(RecurrenceFacture $recurrence): RedirectResponse
    {
        abort_unless((int) $recurrence->entreprise_id === (int) Auth::user()->entreprise_id, 404);
        $recurrence->delete();

        return back()->with('succes', 'Récurrence supprimée. Les brouillons déjà créés restent.');
    }
}
