<?php

namespace App\Modules\Admin\Controleurs;

use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\Fournisseur;
use App\Modules\Admin\Services\NumerotationTiersService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class FournisseurControleur
{
    public function index(Request $request): View
    {
        $entreprise   = Auth::user()->entreprise;
        $search = $request->input('search', '');

        $query = Fournisseur::where('entreprise_id', $entreprise->id)
            ->where(function ($q) {
                $q->where('source', '!=', 'comptaflow')
                  ->orWhereNull('source');
            })
            ->withCount('achats')
            // Les tiers du point de vente consulté (20/10/2026).
            ->duSite($site = \App\Modules\Admin\Services\SiteConsulte::resoudre($request))
            ->orderBy('nom')
            ->orderBy('id');

        // La recherche porte sur les deux listes, Selflow et ComptaFlow : la
        // seconde restait entière, quel que soit le mot cherché (22/12/2026).
        $chercher = function ($requete) use ($search) {
            $requete->where(function($q) use ($search) {
                $q->where('nom', 'like', "%{$search}%")
                  ->orWhere('telephone', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('numero_tiers', 'like', "%{$search}%")
                  ->orWhere('ncc', 'like', "%{$search}%")
                  ->orWhere('secteur', 'like', "%{$search}%");
            });
        };
        if ($search) {
            $chercher($query);
        }

        $fournisseurs = $query->paginate(15, ['*'], 'page_local')->withQueryString();

        $fournisseursComptaflow = Fournisseur::where('entreprise_id', $entreprise->id)
             ->where('source', 'comptaflow')
             ->withCount('achats')
             ->when($search, $chercher)
             ->orderBy('nom')
             ->orderBy('id')
             ->paginate(15, ['*'], 'page_comptaflow')
             ->withQueryString();

        $comptes = \App\Modules\Admin\Modeles\PlanComptable::obtenirComptesPrioritaires($entreprise->id);

        $filtreSite = \App\Modules\Admin\Services\SiteConsulte::pourLaVue($site);

        return view('admin::fournisseurs.index', compact('fournisseurs', 'fournisseursComptaflow', 'comptes', 'entreprise', 'search', 'filtreSite'));
    }

    public function creer(Request $request): RedirectResponse
    {
        $entreprise = Auth::user()->entreprise;
        // Normaliser le NCC : suppression des espaces et mise en majuscule
        $request->merge(['ncc' => $request->has('ncc') ? strtoupper(preg_replace('/\s+/', '', $request->input('ncc'))) : null]);
        $request->merge(['regime_imposition' => Entreprise::normaliserRegime($request->input('regime_imposition'))]);

        $request->validate([
            'nom'               => ['required', 'string', 'max:150'],
            'type_facturation'  => ['nullable', 'in:B2B,B2C,B2G,B2F'],
            'telephone'         => ['nullable', 'string', 'max:30'],
            'email'             => ['nullable', 'email', 'max:150'],
            'adresse'           => ['nullable', 'string', 'max:255'],
            'secteur'           => ['nullable', 'string', 'max:100'],
            'ncc'               => ['required_if:type_facturation,B2B', 'nullable', 'string', 'size:8', 'regex:/^[A-Z0-9]{7}[A-Z]$/'],
            'rccm'              => ['nullable', 'string', 'max:100'],
            'regime_imposition' => ['nullable', 'string', \Illuminate\Validation\Rule::in(Entreprise::regimesAcceptesPourTiers())],
            // Comptabilité éteinte, le champ n'est plus à l'écran : il n'est
            // plus exigé, et ce qui serait posté est ignoré (chantier 3.1).
            'compte_comptable'  => $entreprise->comptabiliteOuverte() ? [
                'required',
                'string',
                \Illuminate\Validation\Rule::exists('plan_comptable', 'numero')->where(function ($q) use ($entreprise) {
                    $q->whereNull('entreprise_id')->orWhere('entreprise_id', $entreprise->id);
                })
            ] : ['nullable'],
        ], [
            'ncc.required_if' => 'Le NCC est obligatoire pour un fournisseur de type B2B (Entreprise à Entreprise).',
            'ncc.size' => 'Le NCC doit contenir exactement 8 caractères.',
            'ncc.regex' => 'Le NCC doit comporter 8 caractères et se terminer par une lettre majuscule.',
            'regime_imposition.in' => Entreprise::REGIME_TIERS_INCONNU,
        ]);

        $request->merge(['compte_comptable' => \App\Modules\Admin\Services\ImputationService::compteDeTiers(
            $entreprise, 'fournisseur', $request->input('compte_comptable')
        )]);

        // Le numéro ne se saisit plus à la main : le système le fabrique,
        // selon la convention des paramètres, exactement comme Comptaflow.
        $numeroTiers = NumerotationTiersService::pourFournisseur(
            $entreprise,
            (string) $request->input('compte_comptable'),
            (string) $request->input('nom')
        );

        Fournisseur::create(array_merge(
            $request->only(['nom', 'type_facturation', 'telephone', 'email', 'adresse', 'secteur', 'rccm', 'regime_imposition', 'compte_comptable']),
            [
                'entreprise_id' => $entreprise->id,
                'numero_tiers'  => $numeroTiers,
                'ncc'           => ($request->input('type_facturation') === 'B2B') ? $request->input('ncc') : null,
            ]
        ));

        return back()->with('succes', 'Fournisseur ajouté avec succès.');
    }

    public function modifier(Request $request, Fournisseur $fournisseur): RedirectResponse
    {
        $entreprise = Auth::user()->entreprise;
        abort_unless($fournisseur->entreprise_id === $entreprise->id, 404);

        if ($fournisseur->source === 'comptaflow') {
            // Normaliser le NCC en entrée
            $request->merge(['ncc' => $request->has('ncc') ? strtoupper(preg_replace('/\s+/', '', $request->input('ncc'))) : null]);
            $request->merge(['regime_imposition' => Entreprise::normaliserRegime($request->input('regime_imposition'))]);
            $request->validate([
                'type_facturation'  => ['nullable', 'in:B2B,B2C,B2G,B2F'],
                'telephone'         => ['nullable', 'string', 'max:30'],
                'email'             => ['nullable', 'email', 'max:150'],
                'adresse'           => ['nullable', 'string', 'max:255'],
                'secteur'           => ['nullable', 'string', 'max:100'],
                'ncc'               => ['required_if:type_facturation,B2B', 'nullable', 'string', 'size:8', 'regex:/^[A-Z0-9]{7}[A-Z]$/'],
                'rccm'              => ['nullable', 'string', 'max:100'],
                'regime_imposition' => ['nullable', 'string', \Illuminate\Validation\Rule::in(Entreprise::regimesAcceptesPourTiers($fournisseur->regime_imposition))],
            ], [
                'ncc.required_if' => 'Le NCC est obligatoire pour un fournisseur de type B2B.',
                'ncc.size' => 'Le NCC doit contenir exactement 8 caractères.',
                'ncc.regex' => 'Le NCC doit comporter 8 caractères et se terminer par une lettre majuscule.',
                'regime_imposition.in' => Entreprise::REGIME_TIERS_INCONNU,
            ]);

            $fournisseur->update(array_merge(
                $request->only(['type_facturation', 'telephone', 'email', 'adresse', 'secteur', 'rccm', 'regime_imposition']),
                ['ncc' => ($request->input('type_facturation') === 'B2B') ? $request->input('ncc') : null]
            ));
        } else {
            // Normaliser le NCC en entrée
            $request->merge(['ncc' => $request->has('ncc') ? strtoupper(preg_replace('/\s+/', '', $request->input('ncc'))) : null]);
            $request->merge(['regime_imposition' => Entreprise::normaliserRegime($request->input('regime_imposition'))]);

            $request->validate([
                'nom'               => ['required', 'string', 'max:150'],
                'type_facturation'  => ['nullable', 'in:B2B,B2C,B2G,B2F'],
                'telephone'         => ['nullable', 'string', 'max:30'],
                'email'             => ['nullable', 'email', 'max:150'],
                'adresse'           => ['nullable', 'string', 'max:255'],
                'secteur'           => ['nullable', 'string', 'max:100'],
                'ncc'               => ['required_if:type_facturation,B2B', 'nullable', 'string', 'size:8', 'regex:/^[A-Z0-9]{7}[A-Z]$/'],
                'rccm'              => ['nullable', 'string', 'max:100'],
                'regime_imposition' => ['nullable', 'string', \Illuminate\Validation\Rule::in(Entreprise::regimesAcceptesPourTiers($fournisseur->regime_imposition))],
                'compte_comptable'  => $entreprise->comptabiliteOuverte() ? [
                    'required',
                    'string',
                    \Illuminate\Validation\Rule::exists('plan_comptable', 'numero')->where(function ($q) use ($entreprise) {
                        $q->whereNull('entreprise_id')->orWhere('entreprise_id', $entreprise->id);
                    })
                ] : ['nullable'],
            ], [
                'ncc.required_if' => 'Le NCC est obligatoire pour un fournisseur de type B2B.',
                'ncc.size' => 'Le NCC doit contenir exactement 8 caractères.',
                'ncc.regex' => 'Le NCC doit comporter 8 caractères et se terminer par une lettre majuscule.',
                'regime_imposition.in' => Entreprise::REGIME_TIERS_INCONNU,
            ]);

            // Le numéro et le compte corrigés valent aussi pour les écritures
            // déjà passées (15/12/2026) : voir ReportCompteDeTiersService.
            $nouveauNumero = \App\Modules\Admin\Services\ReportCompteDeTiersService::numeroSaisi($fournisseur, $request->input('numero_tiers'));
            $ancienNumero = $fournisseur->numero_tiers;
            $ancienCompte = $fournisseur->compte_comptable ?: config('selflow.plan_comptable_defaut.fournisseur_collectif');
            $report = \Illuminate\Support\Facades\DB::transaction(function () use ($request, $entreprise, $fournisseur, $nouveauNumero, $ancienNumero, $ancienCompte) {
                $fournisseur->update(array_merge(
                    $request->only(array_merge(['nom', 'type_facturation', 'telephone', 'email', 'adresse', 'secteur', 'rccm', 'regime_imposition'], $entreprise->comptabiliteOuverte() ? ['compte_comptable'] : [])),
                    ['ncc' => ($request->input('type_facturation') === 'B2B') ? $request->input('ncc') : null]
                ));
                if ($nouveauNumero) {
                    $fournisseur->forceFill(['numero_tiers' => $nouveauNumero])->save();
                }

                return \App\Modules\Admin\Services\ReportCompteDeTiersService::reporter(
                    $entreprise->id, $ancienNumero, $fournisseur->numero_tiers,
                    $ancienCompte, $fournisseur->compte_comptable ?: config('selflow.plan_comptable_defaut.fournisseur_collectif')
                );
            });
        }

        return back()->with('succes', 'Fournisseur modifié avec succès.' . \App\Modules\Admin\Services\ReportCompteDeTiersService::phrase($report ?? []));
    }

    public function supprimer(Request $request, Fournisseur $fournisseur): RedirectResponse
    {
        $entreprise = Auth::user()->entreprise;
        abort_unless($fournisseur->entreprise_id === $entreprise->id, 404);

        if ($fournisseur->achats()->exists()) {
            return back()->with('erreur', 'Impossible de supprimer ce fournisseur : il est lié à des achats enregistrés.');
        }

        $fournisseur->delete();
        return back()->with('succes', 'Fournisseur supprimé avec succès.');
    }
}
