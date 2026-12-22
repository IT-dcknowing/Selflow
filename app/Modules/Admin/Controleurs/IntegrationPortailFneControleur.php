<?php

namespace App\Modules\Admin\Controleurs;

use App\Http\Controllers\Controller;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Admin\Modeles\PortailFneFactureRecue;
use App\Modules\Admin\Modeles\Produit;
use App\Modules\Admin\Services\IntegrationFacturePortailService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

/**
 * « Factures FNE à intégrer » : les factures émises sur le portail de la DGI,
 * hors de Selflow, deviennent des ventes après validation (23/11/2026).
 */
class IntegrationPortailFneControleur extends Controller
{
    public function __construct(private IntegrationFacturePortailService $service)
    {
    }

    public function index(): View|RedirectResponse
    {
        $entreprise = Auth::user()->entreprise;
        // Ce que le robot a déposé s'importe sans attendre le planificateur
        // (15/12/2026) — au plus une fois toutes les 10 minutes.
        \App\Modules\Admin\Services\ArtisanEnArrierePlan::importerLesReleves();
        $toutes = $this->service->enAttente($entreprise);
        $Service = \App\Modules\Admin\Services\IntegrationFacturePortailService::class;

        // Un seul parcours pour toutes les pièces (30/11/2026) : l'onglet DGI
        // des achats renvoie ici, filtré sur les achats, ou sur une pièce.
        $nature = in_array(request('nature'), [$Service::VENTE, $Service::AVOIR_VENTE, $Service::ACHAT, $Service::AVOIR_ACHAT], true) ? request('nature') : null;
        $toutesNatures = $toutes;
        if (request()->filled('facture')) {
            $toutes = $toutes->where('id', (int) request('facture'))->values();
        } elseif ($nature) {
            $toutes = $toutes->filter(fn ($f) => $Service::nature($f) === $nature)->values();
        }

        // 25 par page : 158 formulaires d'un coup, chacun avec le catalogue
        // entier en liste déroulante, rendaient la page interminable.
        $page = max(1, (int) request('page', 1));
        // Une page qui n'existe plus (les pièces ont été intégrées entre-temps)
        // ramène à la dernière, au lieu d'afficher « rien en attente ».
        $dernierePage = max(1, (int) ceil($toutes->count() / 25));
        if ($page > $dernierePage) {
            return redirect()->route('admin.ventes.portail_fne.index', array_merge(request()->except('page'), $dernierePage > 1 ? ['page' => $dernierePage] : []));
        }
        $factures = new \Illuminate\Pagination\LengthAwarePaginator(
            // Seules les pièces de la page sont lues en entier (16/12/2026).
            $this->service->completes($toutes->forPage($page, 25)), $toutes->count(), 25, $page,
            ['path' => request()->url(), 'query' => request()->query()]
        );

        $propositions = $factures->getCollection()->mapWithKeys(fn (PortailFneFactureRecue $f) => [
            $f->id => $this->service->proposer($f, $entreprise),
        ]);

        // Les lignes de la page, regroupées (24/11/2026) : par catégorie
        // d'article, les prestations et les lignes libres à part, avec les
        // comptes qui seront passés. On sait ainsi ce qu'il faut vérifier.
        // Par nature (24/11/2026, propriétaire : « pas uniquement les ventes,
        // toutes les factures à intégrer, même les avoirs ») : ventes, avoirs
        // émis, achats, avoirs reçus. Le nombre de pièces en attente compte
        // toutes les pages ; le détail des groupes, celles de la page.
        $courts = [$Service::VENTE => 'Ventes', $Service::AVOIR_VENTE => 'Avoirs émis', $Service::ACHAT => 'Achats', $Service::AVOIR_ACHAT => 'Avoirs reçus'];
        $groupes = [];
        // `$cleNature` et non `$nature` (16/12/2026) : la boucle écrasait le
        // filtre choisi, et l'onglet noir restait sur « Avoirs reçus », la
        // dernière nature parcourue, quel que soit l'onglet cliqué.
        foreach ($courts as $cleNature => $libelle) {
            $groupes[$cleNature] = ['libelle' => $libelle, 'pieces' => 0, 'sur_la_page' => 0, 'groupes' => []];
        }
        // Le nombre de FACTURES, une par numéro FNE (15/12/2026, propriétaire :
        // « le nombre de factures, et non leur contenu ») : une facture relevée
        // sous deux identifiants du portail ne compte qu'une fois.
        $vues = [];
        foreach ($toutesNatures as $f) {
            $n = $Service::nature($f);
            $cle = $f->reference ?: '#' . $f->id;
            if (isset($groupes[$n]) && ! isset($vues[$n][$cle])) {
                $vues[$n][$cle] = true;
                $groupes[$n]['pieces']++;
            }
        }
        foreach ($propositions as $proposition) {
            $n = $proposition['nature'] ?? null;
            if (!isset($groupes[$n])) {
                continue;
            }
            $groupes[$n]['sur_la_page']++;
            foreach ($proposition['lignes'] as $l) {
                $produit = $l['produit'];
                if ($produit) {
                    $stocke = method_exists($produit, 'estStockable') ? $produit->estStockable() : ($produit->type !== 'service');
                    $cle = ($stocke ? 'Articles stockés' : 'Prestations de services') . ' · ' . ($produit->categorie ?: 'Sans catégorie');
                } else {
                    $cle = str_starts_with((string) $l['compte'], '706') ? 'Lignes libres · prestations de services' : 'Lignes libres · hors catalogue';
                }
                $ligne = $l['ligne'];
                $g = &$groupes[$n]['groupes'][$cle];
                $g ??= ['lignes' => 0, 'montant' => 0.0, 'comptes' => [], 'libre' => ! $produit];
                $g['lignes']++;
                $g['montant'] += (float) $ligne->quantite * (float) $ligne->prix_unitaire * (1 - (float) $ligne->remise / 100);
                $g['comptes'][(string) $l['compte']] = true;
                unset($g);
            }
            ksort($groupes[$n]['groupes']);
        }
        $groupes = array_filter($groupes, fn ($g) => $g['pieces'] > 0);
        // La pastille du menu dit le même nombre que la page.
        \Illuminate\Support\Facades\Cache::put($Service::cleNombreEnAttente($entreprise->id), (int) collect($groupes)->sum('pieces'), 120);

        return view('admin::portail-fne.integration', [
            'groupes'       => $groupes,
            'natureFiltre'  => $nature,
            'factureFiltre' => request()->integer('facture') ?: null,
            'arrierePlan'   => \App\Modules\Admin\Services\IntegrationPortailEnArrierePlan::etat($entreprise->id),
            'factures'      => $factures,
            'propositions'  => $propositions,
            'pointsDeVente' => PointDeVente::where('entreprise_id', $entreprise->id)->orderBy('nom')->get(['id', 'nom']),
            'articles'      => Produit::where('entreprise_id', $entreprise->id)->orderBy('nom')->get(['id', 'nom', 'reference']),
        ]);
    }

    public function integrer(Request $request, PortailFneFactureRecue $facture): RedirectResponse
    {
        IntegrationFacturePortailService::oublierNombreEnAttente((int) Auth::user()->entreprise_id);
        $entreprise = Auth::user()->entreprise;
        abort_unless((int) $facture->entreprise_id === (int) $entreprise->id, 404);

        $donnees = $request->validate([
            'point_de_vente_id'      => ['nullable', 'integer'],
            'lignes'                 => ['nullable', 'array'],
            'lignes.*.produit_id'    => ['nullable', 'integer'],
            'lignes.*.compte'        => ['nullable', 'string', 'max:20', 'regex:/^[0-9]{3,20}$/'],
        ]);

        try {
            $vente = $this->service->integrer($facture, $entreprise, Auth::id(), $donnees);
        } catch (\DomainException $e) {
            return back()->with('erreur', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('[portail FNE] intégration impossible de ' . $facture->reference . ' : ' . $e->getMessage());

            return back()->with('erreur', 'Une erreur s’est produite. Veuillez réessayer plus tard ou contacter le service assistance au '
                . config('selflow.assistance_telephone') . '.');
        }

        return back()->with('succes', "Facture {$facture->reference} intégrée comme {$vente->numero_facture}.");
    }

    /**
     * « Tout intégrer » : un lot par appel. L'écran rappelle tout seul jusqu'à
     * ce qu'il ne reste que des pièces à compléter à la main (23/11/2026 :
     * « 40 par clic, et les autres ? »).
     */
    /**
     * « Tout intégrer » en arrière-plan (23/11/2026) : la demande est notée,
     * un premier lot part tout de suite, le planificateur fait le reste. On
     * peut quitter la page.
     */
    public function lancerEnArrierePlan(Request $request, \App\Modules\Admin\Services\IntegrationPortailEnArrierePlan $arrierePlan): \Illuminate\Http\JsonResponse
    {
        IntegrationFacturePortailService::oublierNombreEnAttente((int) Auth::user()->entreprise_id);
        $entreprise = Auth::user()->entreprise;
        $arrierePlan->demander($entreprise, (int) Auth::id(), $request->boolean('reconnus'));
        // Un processus à part fait le travail (15/12/2026) : il continue page
        // fermée, et sans attendre le planificateur du serveur.
        \App\Modules\Admin\Services\ArtisanEnArrierePlan::lancer('integration-portail', ['portail-fne:integrer-demandes --secondes=1200'], 21);

        return response()->json($arrierePlan->lot($entreprise, 5));
    }

    /**
     * Ce que la fenêtre d'intégration demande (22/12/2026) : les factures
     * d'achat sans point de livraison reconnu, toutes pages confondues.
     */
    public function sitesAChoisir(Request $request): \Illuminate\Http\JsonResponse
    {
        return response()->json([
            'groupes' => $this->service->sitesAChoisir(Auth::user()->entreprise, $request->boolean('reconnus')),
        ]);
    }

    /** Les points de vente choisis dans la fenêtre, par lot. */
    public function affecterLesSites(Request $request): \Illuminate\Http\JsonResponse
    {
        $donnees = $request->validate([
            'affectations'                     => ['required', 'array', 'max:500'],
            'affectations.*.point_de_vente_id' => ['required', 'integer'],
            'affectations.*.factures'          => ['required', 'array', 'max:20000'],
        ]);

        try {
            $n = $this->service->affecterLesSites(Auth::user()->entreprise, $donnees['affectations']);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['affectees' => $n]);
    }

    public function etatArrierePlan(\App\Modules\Admin\Services\IntegrationPortailEnArrierePlan $arrierePlan): \Illuminate\Http\JsonResponse
    {
        $entreprise = Auth::user()->entreprise;
        $etat = \App\Modules\Admin\Services\IntegrationPortailEnArrierePlan::etat((int) $entreprise->id);

        // Filet : si le planificateur n'a pas touché la demande depuis 90 s
        // (cron arrêté), la page ouverte fait avancer un lot elle-même.
        if ($etat && $etat['etat'] !== 'termine'
            && \Illuminate\Support\Carbon::parse($etat['maj_le'])->lt(now()->subSeconds(30))) {
            // Plus rien n'avance depuis 30 s : on relance le processus, et la
            // page ouverte fait un lot elle-même en attendant.
            \App\Modules\Admin\Services\ArtisanEnArrierePlan::lancer('integration-portail', ['portail-fne:integrer-demandes --secondes=1200'], 21);
            $etat = $arrierePlan->lot($entreprise, 10);
        }

        return response()->json($etat);
    }

    public function integrerPretes(Request $request): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        IntegrationFacturePortailService::oublierNombreEnAttente((int) Auth::user()->entreprise_id);
        $entreprise = Auth::user()->entreprise;
        $ecartees = collect((array) $request->input('a_la_main', []))->map(fn ($id) => (int) $id);

        // 20 par appel : chaque intégration écrit une pièce et ses écritures,
        // et l'hébergement coupe une requête trop longue.
        // « Intégrer les reconnus par NCC » : seulement les pièces dont le
        // client ou le fournisseur est déjà dans Selflow sous le même NCC.
        $reconnusSeulement = $request->boolean('reconnus');
        $candidates = $this->service->enAttente($entreprise)
            ->reject(fn ($f) => $ecartees->contains($f->id))
            ->values();
        if ($reconnusSeulement) {
            $candidates = $this->service->filtrerReconnus($entreprise, $candidates);
        }
        $lot = $this->service->completes($candidates->take(20));
        $faites = 0;
        $aLaMain = [];
        $attente = 0;

        foreach ($lot as $facture) {
            try {
                $this->service->integrer($facture, $entreprise, Auth::id());
                $faites++;
            } catch (\App\Modules\Admin\Services\PieceDejaDansSelflow) {
                // Déjà saisie : rapprochée, elle sort de la liste (16/12/2026).
                if ($this->service->rapprocherCeQueSelflowConnait($entreprise, [$facture->id]) === 0
                    && ! $this->service->dejaRangee($facture)) {
                    $aLaMain[] = $facture->id;
                }
            } catch (\App\Modules\Admin\Services\OrigineDemandeeAuPortail) {
                // Écartée de ce passage : sa facture d'origine est demandée au portail.
                $aLaMain[] = $facture->id;
                $attente++;
            } catch (\DomainException) {
                $aLaMain[] = $facture->id;
            } catch (\Throwable $e) {
                Log::error('[portail FNE] intégration impossible de ' . $facture->reference . ' : ' . $e->getMessage());
                $aLaMain[] = $facture->id;
            }
        }

        // Ce qui reste : la liste, moins le lot qu'on vient de traiter.
        $restantes = max(0, $candidates->count() - $lot->count());

        if ($request->expectsJson()) {
            return response()->json(['faites' => $faites, 'a_la_main' => $aLaMain, 'attente' => $attente, 'restantes' => $restantes]);
        }

        return back()->with('succes', "{$faites} pièce(s) intégrée(s)" . ($aLaMain ? ', ' . count($aLaMain) . ' à compléter à la main.' : '.'));
    }

    public function ignorer(Request $request, PortailFneFactureRecue $facture): RedirectResponse
    {
        IntegrationFacturePortailService::oublierNombreEnAttente((int) Auth::user()->entreprise_id);
        abort_unless((int) $facture->entreprise_id === (int) Auth::user()->entreprise_id, 404);

        $this->service->ignorer($facture, (string) $request->input('motif', ''));

        return back()->with('succes', "Facture {$facture->reference} écartée.");
    }
}
