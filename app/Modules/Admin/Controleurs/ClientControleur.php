<?php

namespace App\Modules\Admin\Controleurs;

use App\Modules\Admin\Modeles\Client;
use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Services\NumerotationTiersService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class ClientControleur
{

    /** Les noms facturés sous « Client divers » (15/12/2026). */
    public function nomsDivers(Request $request): View
    {
        $entreprise = Auth::user()->entreprise;
        $recherche = trim((string) $request->input('q', ''));
        $noms = Client::nomsDivers((int) $entreprise->id, $recherche);

        return view('admin::clients.noms_divers', compact('noms', 'recherche'));
    }

    public function index(Request $request): View
    {
        $entreprise = Auth::user()->entreprise;
        $search = $request->input('search', '');

        $query = Client::where('entreprise_id', $entreprise->id)
            ->where(function ($q) {
                $q->where('source', '!=', 'comptaflow')
                  ->orWhereNull('source');
            })
            ->withCount('ventes')
            // Les tiers du point de vente consulté (20/10/2026).
            ->duSite($site = \App\Modules\Admin\Services\SiteConsulte::resoudre($request))
            ->orderBy('nom')
            ->orderBy('id');

        // Patients / Prestataires externes (24/11/2026, option « Prestataires »).
        $typeTiers = $entreprise->aAttribution('apporteurs') ? (string) $request->input('type_tiers', '') : '';

        // La recherche et le type portent sur les deux listes, Selflow et
        // ComptaFlow : la seconde restait entière, quel que soit le mot
        // cherché (22/12/2026).
        $filtrer = function ($requete) use ($search, $typeTiers) {
            if ($search) {
                $requete->where(function($q) use ($search) {
                    $q->where('nom', 'like', "%{$search}%")
                      ->orWhere('telephone', 'like', "%{$search}%")
                      ->orWhere('email', 'like', "%{$search}%")
                      ->orWhere('numero_tiers', 'like', "%{$search}%")
                      ->orWhere('ncc', 'like', "%{$search}%");
                });
            }
            if ($typeTiers === 'patients') {
                $requete->where(fn ($q) => $q->where('est_apporteur', false)->orWhereNull('est_apporteur'));
            } elseif ($typeTiers === 'prestataires') {
                $requete->where('est_apporteur', true);
            }
        };
        $filtrer($query);

        $clients = $query->paginate(15, ['*'], 'page_local')->withQueryString();

        $clientsComptaflow = Client::where('entreprise_id', $entreprise->id)
            ->where('source', 'comptaflow')
            ->withCount('ventes')
            ->tap($filtrer)
            ->orderBy('nom')
            ->orderBy('id')
            ->paginate(15, ['*'], 'page_comptaflow')
            ->withQueryString();

        $comptes = \App\Modules\Admin\Modeles\PlanComptable::obtenirComptesPrioritaires($entreprise->id);

        $filtreSite = \App\Modules\Admin\Services\SiteConsulte::pourLaVue($site);

        return view('admin::clients.index', compact('clients', 'clientsComptaflow', 'comptes', 'entreprise', 'search', 'filtreSite', 'typeTiers'));
    }

    public function creer(Request $request): RedirectResponse
    {
        $entreprise = Auth::user()->entreprise;
        // Normaliser le NCC : suppression des espaces et mise en majuscule
        $request->merge(['ncc' => $request->has('ncc') ? strtoupper(preg_replace('/\s+/', '', $request->input('ncc'))) : null]);
        $request->merge(['regime_imposition' => Entreprise::normaliserRegime($request->input('regime_imposition'))]);

        $request->validate([
            'nom'               => ['required', 'string', 'max:150'],
            'est_apporteur'     => ['nullable', 'boolean'],
            'type_facturation'  => ['nullable', 'in:B2B,B2C,B2G,B2F'],
            'telephone'         => ['nullable', 'string', 'max:30'],
            'email'             => ['nullable', 'email', 'max:150'],
            'adresse'           => ['nullable', 'string', 'max:255'],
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
            'ncc.required_if' => 'Le NCC est obligatoire pour un client de type B2B (Entreprise à Entreprise).',
            'ncc.size' => 'Le NCC doit contenir exactement 8 caractères.',
            'ncc.regex' => 'Le NCC doit comporter 8 caractères et se terminer par une lettre majuscule.',
            'regime_imposition.in' => Entreprise::REGIME_TIERS_INCONNU,
        ]);

        $request->merge(['compte_comptable' => \App\Modules\Admin\Services\ImputationService::compteDeTiers(
            $entreprise, 'client', $request->input('compte_comptable')
        )]);

        // **Le numéro de tiers n'est pas le compte général**, et il ne se
        // saisit plus à la main. Le système le fabrique, selon la convention
        // choisie dans les paramètres, exactement comme Comptaflow — qui
        // retrouve un tiers par égalité de chaîne. Une convention différente
        // d'un côté et de l'autre, et plus aucun tiers n'est reconnu.
        $numeroTiers = NumerotationTiersService::pourClient(
            $entreprise,
            (string) $request->input('compte_comptable'),
            (string) $request->input('nom')
        );

        $client = Client::create(array_merge(
            $request->only(['nom', 'type_facturation', 'telephone', 'email', 'adresse', 'ncc', 'rccm', 'regime_imposition', 'compte_comptable']),
            [
                'entreprise_id' => $entreprise->id,
                'numero_tiers'  => $numeroTiers,
                // Le NCC d'une entreprise ou d'une administration se garde.
                'ncc'           => Client::nccRetenu($request->input('type_facturation'), $request->input('ncc')),
                'est_apporteur' => $entreprise->aAttribution('apporteurs') && $request->boolean('est_apporteur'),
            ]
        ));

        $this->enregistrerPreferences($client, $request, $entreprise);

        return back()->with('succes', 'Client ajouté avec succès.');
    }

    public function modifier(Request $request, Client $client): RedirectResponse
    {
        $entreprise = Auth::user()->entreprise;
        abort_unless($client->entreprise_id === $entreprise->id, 404);

        if ($client->source === 'comptaflow') {
            // Uniquement les champs spécifiques à Selflow
            // Normaliser le NCC en entrée
            $request->merge(['ncc' => $request->has('ncc') ? strtoupper(preg_replace('/\s+/', '', $request->input('ncc'))) : null]);
            $request->merge(['regime_imposition' => Entreprise::normaliserRegime($request->input('regime_imposition'))]);
            $request->validate([
                'type_facturation'  => ['nullable', 'in:B2B,B2C,B2G,B2F'],
                'telephone'         => ['nullable', 'string', 'max:30'],
                'email'             => ['nullable', 'email', 'max:150'],
                'adresse'           => ['nullable', 'string', 'max:255'],
'ncc'               => ['required_if:type_facturation,B2B', 'nullable', 'string', 'size:8', 'regex:/^[A-Z0-9]{7}[A-Z]$/'],
            'rccm'              => ['nullable', 'string', 'max:100'],
            'regime_imposition' => ['nullable', 'string', \Illuminate\Validation\Rule::in(Entreprise::regimesAcceptesPourTiers($client->regime_imposition))],
                ], [
                'ncc.required_if' => 'Le NCC est obligatoire pour un client de type B2B.',
                'ncc.size' => 'Le NCC doit contenir exactement 8 caractères.',
                'ncc.regex' => 'Le NCC doit comporter 8 caractères et se terminer par une lettre majuscule.',
                'regime_imposition.in' => Entreprise::REGIME_TIERS_INCONNU,
            ]);

            $client->update(array_merge(
                $request->only(['type_facturation', 'telephone', 'email', 'adresse', 'rccm', 'regime_imposition']),
                ['ncc' => Client::nccRetenu($request->input('type_facturation'), $request->input('ncc')), 'est_apporteur' => $entreprise->aAttribution('apporteurs') && $request->boolean('est_apporteur')]
            ));
        } else {
            // Tous les champs
            // Normaliser le NCC en entrée
            $request->merge(['ncc' => $request->has('ncc') ? strtoupper(preg_replace('/\s+/', '', $request->input('ncc'))) : null]);
            $request->merge(['regime_imposition' => Entreprise::normaliserRegime($request->input('regime_imposition'))]);
            $request->validate([
                'nom'               => ['required', 'string', 'max:150'],
                'est_apporteur'     => ['nullable', 'boolean'],
                'type_facturation'  => ['nullable', 'in:B2B,B2C,B2G,B2F'],
                'telephone'         => ['nullable', 'string', 'max:30'],
                'email'             => ['nullable', 'email', 'max:150'],
                'adresse'           => ['nullable', 'string', 'max:255'],
                'ncc'               => ['required_if:type_facturation,B2B', 'nullable', 'string', 'size:8', 'regex:/^[A-Z0-9]{7}[A-Z]$/'],
                'rccm'              => ['nullable', 'string', 'max:100'],
                'regime_imposition' => ['nullable', 'string', \Illuminate\Validation\Rule::in(Entreprise::regimesAcceptesPourTiers($client->regime_imposition))],
                'compte_comptable'  => $entreprise->comptabiliteOuverte() ? [
                    'required',
                    'string',
                    \Illuminate\Validation\Rule::exists('plan_comptable', 'numero')->where(function ($q) use ($entreprise) {
                        $q->whereNull('entreprise_id')->orWhere('entreprise_id', $entreprise->id);
                    })
                ] : ['nullable'],
            ], [
                'ncc.required_if' => 'Le NCC est obligatoire pour un client de type B2B.',
                'ncc.size' => 'Le NCC doit contenir exactement 8 caractères.',
                'ncc.regex' => 'Le NCC doit comporter 8 caractères et se terminer par une lettre majuscule.',
                'regime_imposition.in' => Entreprise::REGIME_TIERS_INCONNU,
            ]);

            // Le numéro et le compte corrigés valent aussi pour les écritures
            // déjà passées (15/12/2026) : voir ReportCompteDeTiersService.
            $nouveauNumero = \App\Modules\Admin\Services\ReportCompteDeTiersService::numeroSaisi($client, $request->input('numero_tiers'));
            $ancienNumero = $client->numero_tiers;
            $ancienCompte = $client->compte_comptable ?: config('selflow.plan_comptable_defaut.client_collectif');
            $report = \Illuminate\Support\Facades\DB::transaction(function () use ($request, $entreprise, $client, $nouveauNumero, $ancienNumero, $ancienCompte) {
                $client->update(array_merge(
                    $request->only(array_merge(['nom', 'type_facturation', 'telephone', 'email', 'adresse', 'rccm', 'regime_imposition'], $entreprise->comptabiliteOuverte() ? ['compte_comptable'] : [])),
                    ['ncc' => Client::nccRetenu($request->input('type_facturation'), $request->input('ncc')), 'est_apporteur' => $entreprise->aAttribution('apporteurs') && $request->boolean('est_apporteur')]
                ));
                if ($nouveauNumero) {
                    $client->forceFill(['numero_tiers' => $nouveauNumero])->save();
                }

                return \App\Modules\Admin\Services\ReportCompteDeTiersService::reporter(
                    $entreprise->id, $ancienNumero, $client->numero_tiers,
                    $ancienCompte, $client->compte_comptable ?: config('selflow.plan_comptable_defaut.client_collectif')
                );
            });
        }

        $this->enregistrerPreferences($client, $request, $entreprise);

        return back()->with('succes', 'Client modifié avec succès.' . \App\Modules\Admin\Services\ReportCompteDeTiersService::phrase($report ?? []));
    }

    /** La fiche enrichie d'un espace sur mesure (style, cheveux…), si le module est actif. */
    private function enregistrerPreferences(Client $client, Request $request, Entreprise $entreprise): void
    {
        if (! $request->has('preferences') || ! Client::fichePreferencesActive($entreprise)) {
            return;
        }

        $client->forceFill(['preferences' => Client::preferencesDepuis($request->input('preferences')) ?: null])->save();
    }

    public function supprimer(Request $request, Client $client): RedirectResponse
    {
        $entreprise = Auth::user()->entreprise;
        abort_unless($client->entreprise_id === $entreprise->id, 404);

        if ($client->ventes_count > 0 || $client->ventes()->exists()
            || \App\Modules\Admin\Modeles\Vente::where('beneficiaire_id', $client->id)->exists()
            || \App\Modules\Admin\Modeles\Vente::where('apporteur_id', $client->id)->exists()) {
            return back()->with('erreur', 'Impossible de supprimer ce client : il est lié à des ventes enregistrées.');
        }

        $client->delete();
        return back()->with('succes', 'Client supprimé avec succès.');
    }
}
