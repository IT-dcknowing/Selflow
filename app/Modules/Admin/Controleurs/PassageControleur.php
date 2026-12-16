<?php

namespace App\Modules\Admin\Controleurs;

use App\Http\Controllers\Controller;
use App\Modules\Admin\Modeles\Client;
use App\Modules\Admin\Modeles\CodeJournal;
use App\Modules\Admin\Modeles\Intervenant;
use App\Modules\Admin\Modeles\Passage;
use App\Modules\Admin\Modeles\PassageLigne;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Admin\Modeles\Produit;
use App\Modules\Admin\Modeles\Vente;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Les passages en salon (30/11/2026, FOR MEN, module sur mesure « passages »).
 *
 * On ne facture pas en même temps qu'on règle : le client est servi, on note
 * au fil de l'eau ce qu'il prend et l'employé qui l'exécute, on ajoute ou on
 * retire à tout moment. Au règlement, on choisit le client et ce qu'il doit ;
 * la facture s'établit alors par le circuit de vente habituel
 * (`VenteControleur::enregistrer`) : stock, écritures, caisse et FNE ne
 * changent pas.
 */
class PassageControleur extends Controller
{
    private function entreprise()
    {
        $entreprise = Auth::user()->entreprise;
        abort_unless(Passage::moduleActif($entreprise), 404);

        return $entreprise;
    }

    /** « admin » ou « caissier » : les mêmes écrans, dans l'un ou l'autre espace. */
    private function prefixe(): string
    {
        return request()->routeIs('caissier.*') ? 'caissier' : 'admin';
    }

    private function sien(Passage $passage): void
    {
        abort_unless((int) $passage->entreprise_id === (int) Auth::user()->entreprise_id, 404);
    }

    private function site(): ?int
    {
        $actif = session('point_de_vente_actif_id');

        return is_numeric($actif) ? (int) $actif : (Auth::user()->point_de_vente_id
            ?? PointDeVente::where('entreprise_id', Auth::user()->entreprise_id)->orderBy('id')->value('id'));
    }

    /** Les passages en cours, et l'ouverture d'un nouveau. */
    public function index(Request $request): View
    {
        $entreprise = $this->entreprise();

        $passages = Passage::with(['client:id,nom,telephone', 'lignes.intervenant:id,nom', 'pointDeVente:id,nom'])
            ->where('entreprise_id', $entreprise->id)
            ->where('statut', $request->input('statut') === 'regle' ? Passage::REGLE : Passage::OUVERT)
            ->when(Auth::user()->estAffecteAUnSite(), fn ($q) => $q->where('point_de_vente_id', Auth::user()->point_de_vente_id))
            ->when($request->filled('q'), fn ($q) => $q->whereHas('client', fn ($c) => $c->where('nom', 'like', '%' . $request->input('q') . '%')->orWhere('telephone', 'like', '%' . $request->input('q') . '%')))
            ->latest('updated_at')->limit(200)->get();

        return view('admin::passages.index', [
            'passages' => $passages,
            'clients'  => Client::where('entreprise_id', $entreprise->id)->where(fn ($q) => $q->whereNull('est_apporteur')->orWhere('est_apporteur', false))->orderBy('nom')->get(['id', 'nom', 'telephone']),
            'statut'   => $request->input('statut') === 'regle' ? Passage::REGLE : Passage::OUVERT,
            'p'        => $this->prefixe(),
        ]);
    }

    /** Ouvrir un passage pour un client (existant, ou nouveau : nom et téléphone). */
    public function creer(Request $request): RedirectResponse
    {
        $entreprise = $this->entreprise();
        $donnees = $request->validate([
            'client_id'  => ['nullable', 'integer'],
            'client_nom' => ['nullable', 'string', 'max:190'],
            'telephone'  => ['nullable', 'string', 'max:40'],
        ]);

        $client = filled($donnees['client_id'] ?? null)
            ? Client::where('entreprise_id', $entreprise->id)->findOrFail((int) $donnees['client_id'])
            : null;
        if (! $client) {
            $nom = trim((string) ($donnees['client_nom'] ?? ''));
            if ($nom === '') {
                return back()->withErrors(['client_nom' => 'Choisissez le client, ou saisissez son nom.'])->withInput();
            }
            $client = Client::create(['entreprise_id' => $entreprise->id, 'nom' => $nom, 'telephone' => $donnees['telephone'] ?? null, 'type_facturation' => 'B2C']);
        }

        $passage = Passage::create([
            'entreprise_id' => $entreprise->id, 'point_de_vente_id' => $this->site(),
            'client_id' => $client->id, 'statut' => Passage::OUVERT, 'utilisateur_id' => Auth::id(),
        ]);

        return redirect()->route($this->prefixe() . '.passages.voir', $passage)->with('succes', 'Passage ouvert pour ' . $client->nom . '.');
    }

    /** Le passage : ses lignes, qui les exécute, et l'ajout. */
    public function voir(Passage $passage): View
    {
        $entreprise = $this->entreprise();
        $this->sien($passage);
        $passage->load(['client', 'lignes.intervenant:id,nom', 'lignes.produit:id,nom,type', 'vente:id,numero_facture']);

        return view('admin::passages.voir', [
            'passage'      => $passage,
            'produits'     => Produit::where('entreprise_id', $entreprise->id)->selectionnables()->orderBy('nom')->get(['id', 'nom', 'prix_vente', 'type', 'categorie']),
            'intervenants' => $this->intervenants($entreprise),
            'autres'       => Passage::where('entreprise_id', $entreprise->id)->where('client_id', $passage->client_id)
                ->where('statut', Passage::OUVERT)->where('id', '!=', $passage->id)->count(),
            'p'            => $this->prefixe(),
        ]);
    }

    private function intervenants($entreprise)
    {
        return \App\Support\Structure::aTable('intervenants')
            ? Intervenant::where('entreprise_id', $entreprise->id)->where('actif', true)->orderBy('nom')->get(['id', 'nom', 'specialite'])
            : collect();
    }

    public function ajouterLigne(Request $request, Passage $passage): RedirectResponse
    {
        $entreprise = $this->entreprise();
        $this->sien($passage);
        abort_unless($passage->statut === Passage::OUVERT, 422, 'Ce passage est clos.');

        $donnees = $request->validate([
            'produit_id'     => ['nullable', 'integer'],
            'libelle'        => ['nullable', 'string', 'max:255'],
            'quantite'       => ['required', 'numeric', 'gt:0'],
            'prix_unitaire'  => ['nullable', 'numeric', 'min:0'],
            'remise_taux'    => ['nullable', 'numeric', 'min:0', 'max:100'],
            'intervenant_id' => ['nullable', 'integer'],
        ]);

        $produit = filled($donnees['produit_id'] ?? null)
            ? Produit::where('entreprise_id', $entreprise->id)->findOrFail((int) $donnees['produit_id']) : null;
        $libelle = trim((string) ($donnees['libelle'] ?? '')) ?: $produit?->nom;
        if (! $libelle) {
            return back()->withErrors(['produit_id' => 'Choisissez une prestation ou un produit, ou saisissez un libellé.']);
        }

        $passage->lignes()->create([
            'produit_id'     => $produit?->id,
            'libelle'        => $libelle,
            'quantite'       => (float) $donnees['quantite'],
            'prix_unitaire'  => isset($donnees['prix_unitaire']) && $donnees['prix_unitaire'] !== '' ? (float) $donnees['prix_unitaire'] : (float) ($produit->prix_vente ?? 0),
            'remise_taux'    => (float) ($donnees['remise_taux'] ?? 0),
            'intervenant_id' => $this->intervenantValide($entreprise, $donnees['intervenant_id'] ?? null),
        ]);
        $passage->touch();

        return back()->with('succes', $libelle . ' ajouté.');
    }

    public function modifierLigne(Request $request, Passage $passage, PassageLigne $ligne): RedirectResponse
    {
        $entreprise = $this->entreprise();
        $this->sien($passage);
        abort_unless((int) $ligne->passage_id === (int) $passage->id && $passage->statut === Passage::OUVERT, 404);

        $donnees = $request->validate([
            'libelle'        => ['required', 'string', 'max:255'],
            'quantite'       => ['required', 'numeric', 'gt:0'],
            'prix_unitaire'  => ['required', 'numeric', 'min:0'],
            'remise_taux'    => ['nullable', 'numeric', 'min:0', 'max:100'],
            'intervenant_id' => ['nullable', 'integer'],
        ]);
        $ligne->update([
            'libelle' => trim($donnees['libelle']), 'quantite' => (float) $donnees['quantite'], 'prix_unitaire' => (float) $donnees['prix_unitaire'],
            'remise_taux' => (float) ($donnees['remise_taux'] ?? 0), 'intervenant_id' => $this->intervenantValide($entreprise, $donnees['intervenant_id'] ?? null),
        ]);
        $passage->touch();

        return back()->with('succes', 'Ligne modifiée.');
    }

    public function supprimerLigne(Passage $passage, PassageLigne $ligne): RedirectResponse
    {
        $this->entreprise();
        $this->sien($passage);
        abort_unless((int) $ligne->passage_id === (int) $passage->id && $passage->statut === Passage::OUVERT, 404);
        $ligne->delete();
        $passage->touch();

        return back()->with('succes', 'Ligne retirée.');
    }

    public function annuler(Passage $passage): RedirectResponse
    {
        $this->entreprise();
        $this->sien($passage);
        abort_unless($passage->statut === Passage::OUVERT, 422);
        $passage->update(['statut' => Passage::ANNULE]);

        return redirect()->route($this->prefixe() . '.passages.index')->with('succes', 'Passage ' . $passage->numero() . ' annulé.');
    }

    private function intervenantValide($entreprise, $id): ?int
    {
        if (blank($id) || ! \App\Support\Structure::aTable('intervenants')) {
            return null;
        }

        return Intervenant::where('entreprise_id', $entreprise->id)->whereKey((int) $id)->value('id');
    }

    /** « Régler » : le client choisi, ce qu'il doit (ses passages ouverts), et la caisse. */
    public function regler(Request $request): View
    {
        $entreprise = $this->entreprise();
        $clientId = $request->integer('client_id') ?: null;

        $dus = Passage::with(['client:id,nom', 'lignes'])->where('entreprise_id', $entreprise->id)->where('statut', Passage::OUVERT)->get()
            ->filter(fn (Passage $p) => $p->lignes->isNotEmpty())->groupBy('client_id');

        return view('admin::passages.regler', [
            'parClient'  => $dus,
            'clientId'   => $clientId,
            'passages'   => $clientId ? ($dus->get($clientId) ?? collect()) : collect(),
            'banques'    => CodeJournal::banques()->where('entreprise_id', $entreprise->id)->orderBy('intitule')->get(),
            'cocher'     => collect((array) $request->input('passages'))->map(fn ($v) => (int) $v)->all(),
            'mobiles'    => CodeJournal::mobileMoney()->where('entreprise_id', $entreprise->id)->orderBy('intitule')->get(['id', 'intitule']),
            'p'          => $this->prefixe(),
        ]);
    }

    /** Encaisser : une facture pour les passages cochés, par le circuit de vente habituel. */
    public function encaisser(Request $request): RedirectResponse
    {
        $entreprise = $this->entreprise();
        $donnees = $request->validate([
            'client_id'   => ['required', 'integer'],
            'passages'    => ['required', 'array', 'min:1'],
            'passages.*'  => ['integer'],
            'mode_paiement' => ['required', 'in:Caisse,Banque,Mobile Money,Crédit'],
        ], ['passages.required' => 'Cochez au moins un passage à régler.']);

        $passages = Passage::with('lignes')->where('entreprise_id', $entreprise->id)->where('statut', Passage::OUVERT)
            ->where('client_id', (int) $donnees['client_id'])->whereIn('id', $donnees['passages'])->get();
        $lignes = $passages->flatMap->lignes;
        if ($lignes->isEmpty()) {
            return back()->with('error', 'Rien à régler pour ce client.');
        }
        $site = (int) ($passages->first()->point_de_vente_id ?: $this->site());

        $articles = $lignes->values()->map(function (PassageLigne $l) {
            $produit = $l->produit_id ? Produit::find($l->produit_id) : null;
            $catalogue = $produit && $l->libelle === $produit->nom;

            return array_filter([
                'produit_id'      => $catalogue ? $produit->id : null,
                'libelle_virtuel' => $catalogue ? null : $l->libelle,
                'quantite'        => $l->quantite,
                'unite'           => $produit->unite ?? 'Unité',
                'prix_unitaire'   => $l->prix_unitaire,
                'remise_taux'     => $l->remise_taux,
                'tva'             => $catalogue ? $produit->taux_tva : null,
                'code_tva'        => $catalogue ? $produit->code_tva : null,
                'intervenant_id'  => $l->intervenant_id,
                'ajouter_catalogue' => $catalogue ? null : '0',
            ], fn ($v) => $v !== null && $v !== '');
        })->all();

        $sousRequete = Request::create('/' . $this->prefixe() . '/ventes/enregistrer', 'POST', array_merge($request->only([
            'mode_paiement', 'montant_paye', 'banque_id', 'moyen_bancaire', 'reference_paiement', 'mobile_money_operateur', 'mobile_money_journal_id',
        ]), [
            'client_id' => (int) $donnees['client_id'], 'date_vente' => now()->toDateString(), 'etape' => 'Facture',
            'articles' => $articles,
        ]));
        $sousRequete->setLaravelSession($request->session());
        $sousRequete->setUserResolver(fn () => Auth::user());
        $ancienSite = session('point_de_vente_actif_id');
        session(['point_de_vente_actif_id' => $site]);

        $dernier = (int) Vente::withoutGlobalScopes()->max('id');
        try {
            $reponse = app(VenteControleur::class)->enregistrer($sousRequete);
        } finally {
            session(['point_de_vente_actif_id' => $ancienSite]);
        }

        $vente = Vente::withoutGlobalScopes()->where('id', '>', $dernier)->where('point_de_vente_id', $site)
            ->where('client_id', (int) $donnees['client_id'])->orderBy('id')->first();
        if (! $vente) {
            $erreur = session('error') ?: 'La facture n\'a pas pu être établie.';

            return redirect()->route($this->prefixe() . '.passages.regler', ['client_id' => $donnees['client_id'], 'passages' => $donnees['passages']])->with('error', $erreur);
        }

        DB::transaction(fn () => Passage::whereIn('id', $passages->pluck('id'))->update([
            'statut' => Passage::REGLE, 'vente_id' => $vente->id, 'regle_le' => now(),
        ]));

        return redirect()->route($this->prefixe() . '.ventes.imprimer', $vente)
            ->with('succes', 'Facture ' . $vente->numero_facture . ' établie pour ' . $passages->count() . ' passage(s).');
    }
}
