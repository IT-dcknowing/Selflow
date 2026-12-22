<?php

namespace App\Modules\Admin\Controleurs;

use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Admin\Modeles\Referentiel\Categorie;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use App\Modules\Admin\Services\TrousseauEntrepriseService;
use App\Modules\Admin\Services\ExpressionSqlPortable;

class SuperadminControleur
{
    use \App\Modules\Admin\Traits\JournaliseActions;

    /**
     * Afficher le tableau de bord SuperAdmin avec KPIs enrichis.
     */
    public function tableauDeBord(): View
    {
        // ── KPI Globaux ──
        $totalEntreprises   = Entreprise::count();
        $totalPdvs          = PointDeVente::count();
        $totalUtilisateurs  = Utilisateur::count();

        // ── Utilisateurs par rôle ──
        $totalAdmins    = Utilisateur::where('role', 'admin')->count();
        $totalCaissiers = Utilisateur::where('role', 'caissier')->count();
        $totalActifsJour = Utilisateur::whereDate('updated_at', today())->count();

        // ── PDV par entreprise (moyennes) ──
        $avgPdvParEntreprise = $totalEntreprises > 0
            ? round($totalPdvs / $totalEntreprises, 1)
            : 0;

        // ── Entreprises par plan d'abonnement ──
        $parPlan = Entreprise::select('plan_abonnement', DB::raw('count(*) as total'))
            ->groupBy('plan_abonnement')
            ->pluck('total', 'plan_abonnement')
            ->toArray();

        // ── Inscriptions des 6 derniers mois ──
        $inscriptionsParMois = Entreprise::select(
                DB::raw(ExpressionSqlPortable::annee('created_at') . ' as annee'),
                DB::raw(ExpressionSqlPortable::mois('created_at') . ' as mois'),
                DB::raw('count(*) as total')
            )
            ->where('created_at', '>=', now()->subMonths(6))
            ->groupBy('annee', 'mois')
            ->orderBy('annee')->orderBy('mois')
            ->get()
            ->map(fn($r) => [
                'label' => \Carbon\Carbon::createFromDate($r->annee, $r->mois, 1)->translatedFormat('M Y'),
                'total' => $r->total,
            ]);

        // ── Modules les plus utilisés ──
        $tousModules = [];
        Entreprise::whereNotNull('modules_actifs')->get()->each(function ($e) use (&$tousModules) {
            $mods = is_array($e->modules_actifs) ? $e->modules_actifs : json_decode($e->modules_actifs, true) ?? [];
            foreach ($mods as $m) {
                $tousModules[$m] = ($tousModules[$m] ?? 0) + 1;
            }
        });
        arsort($tousModules);
        $modulesPopulaires = array_slice($tousModules, 0, 6, true);

        // ── Entreprises récentes ──
        $entreprisesRecentes = Entreprise::withCount('pointsDeVente')
            ->orderBy('created_at', 'desc')
            ->take(5)
            ->get();

        // ── Entreprises sans utilisateurs ──
        $entreprisesSansUsers = Entreprise::doesntHave('utilisateurs')->count();

        return view('admin::superadmin.tableau_de_bord', compact(
            'totalEntreprises',
            'totalPdvs',
            'totalUtilisateurs',
            'totalAdmins',
            'totalCaissiers',
            'totalActifsJour',
            'avgPdvParEntreprise',
            'parPlan',
            'inscriptionsParMois',
            'modulesPopulaires',
            'entreprisesRecentes',
            'entreprisesSansUsers'
        ));
    }

    /**
     * Liste complète des entreprises.
     */
    /**
     * Les entreprises, en PDF ou en Excel (23/11/2026), avec les filtres de
     * l'écran (état, entreprise, NCC, point de vente) : on exporte ce qu'on
     * regarde.
     */
    public function exporterEntreprises(Request $request, string $format, \App\Modules\Admin\Services\DocumentPdfService $pdf): \Symfony\Component\HttpFoundation\Response
    {
        abort_unless(in_array($format, ['pdf', 'excel'], true), 404);

        $etat = (string) $request->query('etat', 'tous');
        $ncc = trim((string) $request->query('ncc', ''));
        $requete = Entreprise::horsCorbeille()->with('fneCredential')->withCount(['pointsDeVente', 'utilisateurs', 'produits']);
        match ($etat) {
            'confirme' => $requete->where('statut', 'actif'),
            'cree' => $requete->where('statut', 'en_attente'),
            'echeances_10' => $requete->whereNotNull('abonnement_expire_le')->whereBetween('abonnement_expire_le', [now(), now()->addDays(10)]),
            'echus' => $requete->whereNotNull('abonnement_expire_le')->where('abonnement_expire_le', '<', now()),
            default => null,
        };
        if (filled($request->query('entreprise_id'))) {
            $requete->whereKey($request->query('entreprise_id'));
        }
        if ($ncc !== '') {
            $requete->where(fn ($q) => $q->where('ncc', 'like', '%' . $ncc . '%')
                ->orWhereHas('fneCredential', fn ($c) => $c->where('ncc_associe', 'like', '%' . $ncc . '%')));
        }
        $pdv = trim((string) $request->query('pdv', ''));
        if ($pdv !== '') {
            $requete->whereHas('pointsDeVente', fn ($p) => $p->where('nom', 'like', '%' . $pdv . '%'));
        }

        $lignes = $requete->orderBy('nom')->get()->values()->map(fn (Entreprise $e, $i) => [
            'n' => $i + 1,
            'nom' => $e->nom,
            'ncc' => $e->ncc ?: '',
            'rccm' => $e->rccm ?: '',
            'regime' => $e->regime_imposition ?: '',
            'gerant' => trim(($e->gerant_prenom ?? '') . ' ' . ($e->gerant_nom ?? '')),
            'email' => $e->email ?: '',
            'telephone' => $e->telephone ?: '',
            'statut' => $e->statut === 'actif' ? 'Validée' : ($e->statut === 'en_attente' ? 'À valider' : ucfirst((string) $e->statut)),
            'offre' => \App\Modules\Admin\Regles\Abonnements::libelle($e->plan_abonnement),
            'echeance' => $e->abonnement_expire_le?->format('d/m/Y') ?? '',
            'sites' => (int) $e->points_de_vente_count,
            'utilisateurs' => (int) $e->utilisateurs_count,
            'articles' => (int) $e->produits_count,
            'fne' => $e->fneCredential ? 'Oui' : 'Non',
            'creee' => $e->created_at?->format('d/m/Y') ?? '',
        ]);

        $titres = ['N°', 'Entreprise', 'NCC', 'RCCM', 'Régime', 'Gérant', 'E-mail', 'Téléphone', 'Statut', 'Offre', 'Échéance', 'Sites', 'Utilisateurs', 'Articles', 'Compte FNE', 'Créée le'];
        $nomFichier = 'Entreprises-Selflow-' . now()->format('Y-m-d');

        if ($format === 'pdf') {
            return response($pdf->listeEntreprises(['lignes' => $lignes, 'titres' => $titres, 'filtre' => $etat]), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="' . $nomFichier . '.pdf"',
            ]);
        }

        $classeur = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $feuille = $classeur->getActiveSheet();
        $feuille->setTitle('Entreprises');
        $feuille->setCellValue('A1', 'ENTREPRISES SELFLOW');
        $feuille->setCellValue('A2', 'Export du ' . now()->format('d/m/Y à H:i') . ' · ' . $lignes->count() . ' entreprise(s)');
        $feuille->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $feuille->fromArray($titres, null, 'A4');
        $feuille->fromArray($lignes->map(fn ($l) => array_values($l))->all(), null, 'A5');
        $derniere = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($titres));
        $feuille->getStyle('A4:' . $derniere . '4')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $feuille->getStyle('A4:' . $derniere . '4')->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('002B5C');
        foreach (range(1, count($titres)) as $c) {
            $feuille->getColumnDimension(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c))->setAutoSize(true);
        }
        // Le NCC et le téléphone restent du texte (zéros de tête).
        foreach (['C', 'H'] as $col) {
            $feuille->getStyle($col . '5:' . $col . (4 + max(1, $lignes->count())))->getNumberFormat()->setFormatCode('@');
        }
        $feuille->freezePane('C5');
        $feuille->setAutoFilter('A4:' . $derniere . (4 + max(1, $lignes->count())));

        return response()->streamDownload(function () use ($classeur) {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($classeur))->save('php://output');
        }, $nomFichier . '.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function entreprises(Request $request): View
    {
        $base = Entreprise::horsCorbeille()->whereNotNull('abonnement_expire_le');

        $abonnementsEchusTotal = (clone $base)->where('abonnement_expire_le', '<', now())->count();
        $abonnementsEchus = (clone $base)->where('abonnement_expire_le', '<', now())
            ->orderBy('abonnement_expire_le')->limit(20)->get();

        $limiteAlerte = now()->copy()->addDays(10);
        $abonnementsProchesTotal = (clone $base)->where('abonnement_expire_le', '>=', now())
            ->where('abonnement_expire_le', '<=', $limiteAlerte)->count();
        $abonnementsProches = (clone $base)->where('abonnement_expire_le', '>=', now())
            ->where('abonnement_expire_le', '<=', $limiteAlerte)
            ->orderBy('abonnement_expire_le')->limit(20)->get();

        $etat = (string) $request->query('etat', 'tous');
        $entrepriseId = $request->query('entreprise_id');
        $ncc = trim((string) $request->query('ncc', ''));

        $requete = Entreprise::horsCorbeille()->with('fneCredential')->withCount(['pointsDeVente', 'utilisateurs', 'produits']);
        if ($etat === 'confirme') {
            $requete->where('statut', 'actif');
        } elseif ($etat === 'cree') {
            $requete->where('statut', 'en_attente');
        } elseif ($etat === 'echeances_10') {
            $requete->whereNotNull('abonnement_expire_le')->whereBetween('abonnement_expire_le', [now(), $limiteAlerte]);
        } elseif ($etat === 'echus') {
            $requete->whereNotNull('abonnement_expire_le')->where('abonnement_expire_le', '<', now());
        }

        if (filled($entrepriseId)) {
            $requete->whereKey($entrepriseId);
        }
        if ($ncc !== '') {
            $requete->where(function ($q) use ($ncc) {
                $q->where('ncc', 'like', '%' . $ncc . '%')
                    ->orWhereHas('fneCredential', fn ($credential) => $credential->where('ncc_associe', 'like', '%' . $ncc . '%'));
            });
        }

        // Par point de vente (08/12/2026).
        $pdv = trim((string) $request->query('pdv', ''));
        if ($pdv !== '') {
            $requete->whereHas('pointsDeVente', fn ($p) => $p->where('nom', 'like', '%' . $pdv . '%'));
        }

        $entreprises = $requete->orderByDesc('created_at')->orderByDesc('id')->paginate(15)->withQueryString();
        $entreprisesPourFiltre = Entreprise::horsCorbeille()->orderBy('nom')->get(['id', 'nom']);
        $comptesEnAttenteTotal = Entreprise::horsCorbeille()->where('statut', 'en_attente')->count();

        // Ce qui attend le superadministrateur, en un seul endroit (23/11/2026).
        $aValider = [
            'inscriptions' => Entreprise::horsCorbeille()->where('statut', 'en_attente')
                ->with(['utilisateurs' => fn ($q) => $q->where('role', 'admin')->select('id', 'entreprise_id', 'nom', 'prenom', 'email')])
                ->orderBy('created_at')->limit(30)->get(),
            'paiements' => \App\Modules\Admin\Modeles\PaiementAbonnement::with('entreprise:id,nom')
                ->whereIn('statut', \App\Modules\Admin\Modeles\PaiementAbonnement::A_TRAITER)->orderBy('created_at')->limit(30)->get(),
            'stickers' => \App\Modules\Admin\Modeles\DemandeSticker::whereIn('statut', \App\Modules\Admin\Modeles\DemandeSticker::A_TRAITER)->count(),
            'liaisons' => Entreprise::horsCorbeille()->where('comptaflow_demande_statut', Entreprise::DEMANDE_EN_ATTENTE)->count(),
            'exercices' => \App\Modules\Admin\Modeles\DemandeExercicesAnterieurs::where('statut', \App\Modules\Admin\Modeles\DemandeExercicesAnterieurs::EN_ATTENTE)->count(),
        ];

        return view('admin::superadmin.entreprises.index', compact(
            'entreprises', 'entreprisesPourFiltre', 'comptesEnAttenteTotal', 'aValider',
            'etat', 'entrepriseId', 'ncc', 'pdv',
            'abonnementsEchus', 'abonnementsEchusTotal',
            'abonnementsProches', 'abonnementsProchesTotal'
        ));
    }

    /**
     * Afficher le formulaire de création d'entreprise.
     */
    public function creerFormulaire(): View
    {
        // Le parcours se déroule dans la section « Domaine d'activité », sans
        // quitter la page : tout ce qu'il affiche voyage avec elle.
        $referentiel = [
            'categories' => \App\Modules\Admin\Modeles\Referentiel\Categorie::withCount('profils')->orderBy('ordre')->get()
                ->map(fn ($c) => ['id' => $c->id, 'nom' => $c->nom, 'metiers' => $c->profils_count])->values(),
            'profils' => \App\Modules\Admin\Modeles\Referentiel\Profil::orderBy('nom')->get()
                ->map(fn ($p) => [
                    'code' => $p->code, 'nom' => $p->nom, 'categorie_id' => $p->categorie_id,
                    'description' => $p->description, 'modules' => $p->modulesOuverts(),
                ])->values(),
            'familles' => \App\Modules\Admin\Modeles\Referentiel\Famille::with('profil:id,code')->withCount('articles')->orderBy('code')->get()
                ->map(fn ($f) => ['profil' => $f->profil?->code, 'code' => $f->code, 'nom' => $f->nom, 'articles' => $f->articles_count])->values(),
            'socle' => Entreprise::MODULES_SOCLE,
            'structurels' => Entreprise::MODULES_STRUCTURELS,
            'libelles' => collect(Entreprise::TOUS_LES_MODULES)->mapWithKeys(fn ($m) => [$m => Entreprise::libelleModule($m)]),
        ];

        return view('admin::superadmin.entreprises.creer', compact('referentiel'));
    }

    /**
     * Enregistrer une nouvelle entreprise et créer son point de vente "Siège".
     */
    public function creer(Request $request): RedirectResponse
    {
        // Même règle que l'inscription publique : un nom d'entreprise ne peut
        // être réutilisé, même avec une casse ou des espaces extérieurs différents.
        $nomEntreprise = preg_replace('/\s+/u', ' ', trim((string) $request->input('nom')));
        $request->merge(['nom' => $nomEntreprise]);
        $nomNormalise = mb_strtolower($nomEntreprise, 'UTF-8');
        if (Entreprise::query()->where(fn ($q) => $q->where('nom_normalise', $nomNormalise)
                ->orWhereRaw('LOWER(TRIM(nom)) = ?', [$nomNormalise]))->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'nom' => 'Une entreprise portant ce nom existe déjà. Choisissez un nom distinct.',
            ]);
        }

        // Normaliser le NCC : suppression des espaces et mise en majuscule
        foreach (['ncc', 'fne_ncc'] as $champNcc) {
            if ($request->filled($champNcc)) {
                $request->merge([$champNcc => strtoupper(preg_replace('/\s+/', '', (string) $request->input($champNcc)))]);
            }
        }

        // La situation fiscale est facultative ici comme à l'inscription : une
        // donnée mal formée est écartée et signalée, la création ne tombe pas
        // pour elle (décision du 15/10/2026).
        $ecartees = \App\Modules\Admin\Services\DonneesFiscalesFacultatives::ecarterLesInvalides($request);

        $request->validate([
            'nom'                     => ['required', 'string', 'max:150', 'unique:entreprises,nom'],
            'forme_juridique'         => ['nullable', 'string', 'max:50'],
            'gerant_nom'              => ['nullable', 'string', 'max:100'],
            'gerant_prenom'           => ['nullable', 'string', 'max:150'],
            'gerant_fonction'         => ['nullable', 'string', 'max:150'],

            // ── Le responsable, et son mot de passe ──
            //
            // Cet écran créait une entreprise **et personne pour s'y
            // connecter** : aucun `Utilisateur` n'était enregistré, et le
            // formulaire ne demandait pas même un mot de passe. Toute
            // entreprise créée par le superadministrateur était donc
            // inutilisable, sans que rien ne le signale — il fallait ensuite
            // lui fabriquer un compte à la main.
            'email'                   => ['required', 'email', 'max:150', 'unique:utilisateurs,email'],
            'gerant_password'         => ['required', 'string', 'min:8', 'confirmed'],

            'telephone'               => ['nullable', 'string', 'max:30'],
            'adresse'                 => ['nullable', 'string', 'max:255'],
            'rccm'                    => ['nullable', 'string', 'max:100'],
            'ncc'                     => ['nullable', 'string', 'size:8', 'regex:/^[A-Z0-9]{7}[A-Z]$/'],
            'compte_contribuable'     => ['nullable', 'string', 'max:100'],
            'centre_impots'           => ['nullable', 'string', 'max:100'],
            // Le régime n'est pas une étiquette : `deduireCodeTva()` le compare
            // aux régimes d'exonération légale pour choisir entre TVAC et TVAD.
            // La règle acceptait ici n'importe quelle chaîne de 80 caractères,
            // et l'écran proposait cinq intitulés que rien ne reconnaît.
            'regime_imposition'       => ['nullable', 'string', Rule::in(Entreprise::regimesAcceptesPour())],
            'quota_points_de_vente'   => ['required', 'integer', 'min:1'],
            'quota_utilisateurs'      => ['nullable', 'integer', 'min:1'],
            'abonnement_expire_le'    => ['nullable', 'date'],
            'plan_abonnement'         => ['required', 'string', Rule::in(array_keys(\App\Modules\Admin\Regles\Abonnements::offres()))],

            // Le domaine et la situation fiscale sont des étapes facultatives,
            // ici comme à l'inscription : elles se complètent aussi bien une
            // fois dans l'application. Voir EtapesCreation.
            'secteur_activite'        => ['nullable', 'array'],
            'secteur_activite.*'      => ['string', Rule::in(Categorie::domaines())],
            'modules_actifs'          => ['nullable', 'array'],

            // ── Le parcours déroulé dans la section « Domaine d'activité » ──
            'parcours'                => ['nullable', 'array'],
            'parcours.categorie_id'   => ['nullable', 'integer', 'exists:referentiel_categories,id'],
            'parcours.profils'        => ['nullable', 'array'],
            'parcours.profils.*'      => ['string', 'exists:referentiel_profils,code'],
            'parcours.activite_autre' => ['nullable', 'string', 'max:150'],
            'parcours.modules'        => ['nullable', 'array'],
            'parcours.modules.*'      => ['string', Rule::in(Entreprise::TOUS_LES_MODULES)],
            'parcours.familles'       => ['nullable', 'array'],
            'parcours.familles.*'     => ['string', 'max:32'],

            // ── L'accès à l'espace FNE, si l'entreprise en a déjà un ──
            'possede_compte_fne'      => ['nullable', 'in:0,1'],
            'fne_ncc'                 => ['nullable', 'string', 'size:8', 'regex:/^[A-Z0-9]{7}[A-Z]$/'],
            'fne_mot_de_passe'        => ['nullable', 'string', 'max:255'],

            // Le mot de passe du compte Comptaflow etait demande ici : le
            // superadministrateur choisissait celui d'un client, et il partait
            // en clair dans le corps de la requete. Comptaflow envoie son
            // propre lien d'activation au responsable.
        ], [
            'email.required'           => "L'adresse du responsable est obligatoire : c'est avec elle qu'il se connectera.",
            'email.unique'             => 'Cette adresse est déjà utilisée par un autre compte.',
            'gerant_password.required' => "Sans mot de passe, le responsable ne pourra pas entrer dans son espace.",
            'gerant_password.min'      => 'Le mot de passe doit contenir au moins 8 caractères.',
            'gerant_password.confirmed'=> 'La confirmation du mot de passe ne correspond pas.',
        ]);

        // Tous les modules sont activés par défaut — l'admin peut en désactiver dans les paramètres
        $tousModules = ['principal', 'ventes', 'achats', 'stock', 'production', 'comptabilite', 'points_de_vente', 'personnel', 'b2b', 'fne'];
        $modulesChoisis = is_array($request->modules_actifs) ? $request->modules_actifs : [];
        $modules = array_unique(array_merge($tousModules, $modulesChoisis));

        // Créer l'entreprise
        $entreprise = Entreprise::create([
            // Normalisation automatique décochée par défaut (16/10/2026).
            ...Entreprise::REGLAGES_DE_DEPART,
            'nom'                    => $request->nom,
            'forme_juridique'        => $request->forme_juridique,
            'gerant_nom'             => $request->gerant_nom,
            'gerant_prenom'          => $request->gerant_prenom,
            'gerant_fonction'        => $request->gerant_fonction,
            'email'                  => $request->email,
            'telephone'              => $request->telephone,
            'adresse'                => $request->adresse,
            'rccm'                   => $request->rccm,
            'ncc'                    => $request->ncc,
            'compte_contribuable'    => $request->compte_contribuable,
            'centre_impots'          => $request->centre_impots,
            'regime_imposition'      => $request->input('regime_imposition') ?: 'TEE',
            'quota_points_de_vente'  => $request->quota_points_de_vente,
            'plan_abonnement'        => $request->plan_abonnement,
            'secteur_activite'       => $request->secteur_activite ?? [],
            'modules_actifs'         => $modules,
            // Trois états : la question peut n'avoir pas encore été posée,
            // l'étape étant facultative.
            'possede_compte_fne'     => $request->filled('possede_compte_fne')
                ? $request->input('possede_compte_fne') === '1'
                : null,
        ]);

        // Sans plan comptable ni journal, la premiere vente s'impute sur des
        // comptes inventes a la volee. L'entreprise recoit donc de quoi
        // travailler des le premier jour ; ce qui ne lui sert pas, elle
        // l'archivera.
        TrousseauEntrepriseService::doter($entreprise);
        $this->poserLesLimitesDeLOffre($entreprise, $request);

        // Domaine, métiers, modules et rayons choisis dans la section :
        // appliqués comme les étapes 1 à 4 du parcours de l'entreprise.
        $etapeAtteinte = \App\Modules\Admin\Services\SouscriptionProfilService::appliquerLeParcoursDeCreation(
            $entreprise, (array) $request->input('parcours', [])
        );

        // ── Le responsable, sans qui l'entreprise n'est atteignable par
        //    personne ──
        //
        // Cet écran ne créait aucun compte : l'entreprise naissait sans
        // administrateur, et il fallait ensuite lui en fabriquer un à la
        // main. `doit_changer_password` est posé parce que le mot de passe
        // vient d'un tiers — le superadministrateur — et non de son
        // propriétaire : il doit être remplacé à la première connexion.
        $responsable = Utilisateur::create([
            'entreprise_id'         => $entreprise->id,
            'nom'                   => $request->gerant_nom ?: 'Responsable',
            'prenom'                => $request->gerant_prenom ?: '',
            'email'                 => $request->email,
            'password'              => \Illuminate\Support\Facades\Hash::make($request->gerant_password),
            'role'                  => 'admin',
            'fonction'              => $request->gerant_fonction ?: 'Gérant',
            'statut'                => 'actif',
            'doit_changer_password' => true,
        ]);

        // L'acces a l'espace FNE, si l'entreprise en a deja un : chiffre au
        // repos, jamais rendu a l'ecran, efface une fois le parametrage releve.
        \App\Modules\Admin\Services\AccesFneService::enregistrer(
            $entreprise, $request->fne_ncc, $request->fne_mot_de_passe
        );

        // Un point de vente « Siège » se créait ici d'office, ville devinée en
        // coupant l'adresse à la première virgule, commune « Plateau »,
        // responsable « Responsable Général ». Trois informations inventées.
        //
        // **Le nom du point de vente est ce que la plateforme de la DGI
        // reçoit**, et elle refuse la facture s'il ne correspond à aucun site
        // déclaré sur l'espace FNE. Le créer d'office, c'est décider à la place
        // de l'entreprise du nom sous lequel ses pièces seront certifiées — et
        // celui-là, « Siège », a toutes les chances de ne pas être le sien.
        //
        // L'entreprise crée son premier point de vente elle-même ; tant qu'elle
        // ne l'a pas fait, l'écran le lui réclame et la caisse reste fermée.

        // ── Liaison COMPTAFLOW (si case cochée) ──
        //
        // Ce bloc tirait `Str::random(40)` et déclarait cette valeur « clé de
        // synchronisation » : Selflow inventait donc une clé que Comptaflow
        // devait accepter sur parole. Et il demandait au superadministrateur
        // de **choisir le mot de passe** du compte du client, qu'il envoyait
        // en clair dans le corps de la requête.
        //
        // Le provisionnement est passé au service : Comptaflow ouvre le
        // dossier, génère la clé, la renvoie, et envoie lui-même son lien
        // d'activation au responsable.
        $messageSupplement = '';
        if ($request->boolean('creer_compte_comptaflow')) {
            $resultat = \App\Modules\Admin\Services\LiaisonComptaflowService::valider($entreprise);

            $messageSupplement = $resultat['success']
                ? ' Le dossier Comptaflow a été ouvert et la liaison établie. ' . $resultat['message']
                : ' ⚠️ L\'entreprise Selflow est créée, mais le dossier Comptaflow n\'a pas pu être ouvert : ' . $resultat['message'];
        }

        // Le message parlait d'un point de vente « Siège » qui n'est plus créé
        // depuis longtemps : l'entreprise crée le sien.
        $message = 'Entreprise créée avec le compte de son responsable ('
            . $entreprise->email . '). Il devra changer son mot de passe à la première connexion.'
            . (\App\Mail\EnvoiCourriel::annoncerCompte($responsable, true) ? '' : \App\Mail\EnvoiCourriel::AVIS_NON_PARTI)
            . $messageSupplement;

        // « Suivant » : le domaine d'activité se règle par le même parcours
        // que celui de l'entreprise, de A à Z.
        // Le parcours reprend où la section l'a laissé : les prix et le stock
        // des articles créés (étape 5), ou les métiers si seul le domaine a
        // été choisi.
        $redirection = match (true) {
            $etapeAtteinte >= 4 => redirect()->route('superadmin.entreprises.parcours', [$entreprise, 'etape' => 5]),
            $etapeAtteinte >= 1, $request->input('suite') === 'parcours' => redirect()->route('superadmin.entreprises.parcours', $entreprise),
            default => redirect()->route('superadmin.entreprises'),
        };

        $redirection->with('succes', $message);
        if ($ecartees !== []) {
            $redirection->with('avertissement', 'Non retenu : ' . implode(' ; ', $ecartees) . '. À compléter depuis les paramètres de l\'entreprise.');
        }

        return $redirection;
    }

    /**
     * Afficher le formulaire de modification d'entreprise.
     */
    public function modifierFormulaire(Entreprise $entreprise): View
    {
        return view('admin::superadmin.entreprises.modifier', compact('entreprise'));
    }

    /**
     * Mettre à jour le secteur d'activité et les modules actifs de l'entreprise.
     */
    public function modifier(Request $request, Entreprise $entreprise): RedirectResponse
    {
        $request->validate([
            'nom'                     => ['required', 'string', 'max:150', 'unique:entreprises,nom,' . $entreprise->id],
            'gerant_nom'              => ['nullable', 'string', 'max:100'],
            'gerant_prenom'           => ['nullable', 'string', 'max:150'],
            'gerant_fonction'         => ['nullable', 'string', 'max:150'],
            'quota_points_de_vente'   => ['required', 'integer', 'min:1'],
            'quota_utilisateurs'      => ['nullable', 'integer', 'min:1'],
            'abonnement_expire_le'    => ['nullable', 'date'],
            // Les offres du 15/10/2026, et l'ancienne de l'entreprise si elle
            // en porte une : la garder ne doit pas refuser l'enregistrement.
            'plan_abonnement'         => ['required', 'string', Rule::in(array_merge(
                array_keys(\App\Modules\Admin\Regles\Abonnements::offres()),
                [$entreprise->plan_abonnement]
            ))],
            // Le domaine se règle par le parcours : il n'est plus exigé ici.
            'secteur_activite'        => ['nullable', 'array'],
            'secteur_activite.*'      => ['string', Rule::in(Categorie::domaines())],
            'modules_actifs'          => ['required', 'array'],
            // Les adresses e-mail (24/11/2026).
            'email'                   => ['nullable', 'email', 'max:150'],
            'telephone'               => ['nullable', 'string', 'max:30'],
            'responsable_email'       => ['nullable', 'email', 'max:150', Rule::unique('utilisateurs', 'email')->ignore(
                \App\Modules\Admin\Controleurs\IdentiteEntrepriseControleur::responsable($entreprise)?->id
            )],
        ], ['responsable_email.unique' => 'Cette adresse est déjà utilisée par un autre compte.']);

        if ($request->has('email')) {
            $entreprise->forceFill(['email' => $request->input('email'), 'telephone' => $request->input('telephone', $entreprise->telephone)])->save();
        }
        if ($request->filled('responsable_email') && ($responsable = \App\Modules\Admin\Controleurs\IdentiteEntrepriseControleur::responsable($entreprise))) {
            $responsable->forceFill(['email' => strtolower(trim((string) $request->input('responsable_email')))])->save();
        }

        // Conserver tous les modules activés par défaut même lors d'une mise à jour
        $tousModules = ['principal', 'ventes', 'achats', 'stock', 'production', 'comptabilite', 'points_de_vente', 'personnel', 'b2b', 'fne'];
        $modulesChoisis = is_array($request->modules_actifs) ? $request->modules_actifs : [];
        $modules = array_unique(array_merge($tousModules, $modulesChoisis));

        $entreprise->update([
            'nom'                    => $request->nom,
            'gerant_nom'             => $request->gerant_nom,
            'gerant_prenom'          => $request->gerant_prenom,
            'gerant_fonction'        => $request->gerant_fonction,
            'quota_points_de_vente'  => $request->quota_points_de_vente,
            'plan_abonnement'        => $request->plan_abonnement,
            'secteur_activite'       => $request->secteur_activite ?? $entreprise->secteur_activite,
            'modules_actifs'         => $modules,
        ]);
        $this->poserLesLimitesDeLOffre($entreprise, $request);

        // Le formulaire ne porte que les attributions avancées. Tout décocher
        // n'envoie rien : c'est le marqueur caché qui dit que la carte était
        // là. Et ce qu'elle ne montre pas (l'attribution « comptabilite »,
        // donnée depuis l'écran Attributions) est conservé, pas effacé.
        if ($request->has('attributions_formulaire')) {
            $cesCases = Entreprise::ATTRIBUTIONS_AVANCEES;
            $cochees = array_intersect(is_array($request->attributions) ? $request->attributions : [], $cesCases);
            $existantes = $entreprise->attributions;
            if (is_string($existantes)) {
                $existantes = json_decode($existantes, true);
            }
            $conservees = array_diff(is_array($existantes) ? $existantes : [], $cesCases);
            $entreprise->attributions = array_values(array_unique(array_merge($conservees, $cochees)));
            $entreprise->save();
        }

        return redirect()->route('superadmin.entreprises')->with('succes', 'Entreprise mise à jour avec succès.');
    }

    /**
     * L'offre et ses limites, telles que le superadministrateur les a posées :
     * les contraintes par défaut de l'offre, relevées s'il le souhaite.
     */
    private function poserLesLimitesDeLOffre(Entreprise $entreprise, Request $request): void
    {
        $code = $request->input('plan_abonnement');
        $expire = $request->filled('abonnement_expire_le')
            ? \Illuminate\Support\Carbon::parse($request->input('abonnement_expire_le'))->endOfDay()
            : null;

        $valeurs = [
            'quota_utilisateurs'   => $request->filled('quota_utilisateurs') ? (int) $request->input('quota_utilisateurs') : null,
            'abonnement_expire_le' => $expire,
        ];

        if ($entreprise->wasChanged('plan_abonnement') || $entreprise->wasRecentlyCreated) {
            $valeurs['abonnement_choisi_le'] = now();
            $valeurs['abonnement_statut'] = match ($code) {
                \App\Modules\Admin\Regles\Abonnements::PASS_CADEAU => \App\Modules\Admin\Regles\Abonnements::STATUT_ESSAI,
                \App\Modules\Admin\Regles\Abonnements::SUR_MESURE  => \App\Modules\Admin\Regles\Abonnements::STATUT_SUR_DEVIS,
                default => \App\Modules\Admin\Regles\Abonnements::STATUT_ACTIF,
            };
            if ($code === \App\Modules\Admin\Regles\Abonnements::PASS_CADEAU) {
                $valeurs['abonnement_expire_le'] = $expire ?? now()->addDays(\App\Modules\Admin\Regles\Abonnements::DUREE_PASS_CADEAU_JOURS);
                $valeurs['pass_cadeau_utilise_le'] = $entreprise->pass_cadeau_utilise_le ?? now();
            }
        }

        $entreprise->forceFill($valeurs)->save();
    }

    /**
     * Activer ou Bloquer une entreprise.
     */

    /**
     * Valider une inscription classique ou Google.
     */
    /** Valider d'un coup les inscriptions cochées (23/11/2026). */
    public function validerInscriptions(Request $request): RedirectResponse
    {
        $ids = collect((array) $request->input('entreprises', []))->map(fn ($id) => (int) $id)->filter();
        $faites = [];
        $refusees = [];

        foreach (Entreprise::horsCorbeille()->whereIn('id', $ids)->where('statut', 'en_attente')->get() as $entreprise) {
            $reponse = $this->validerInscription($entreprise);
            if (session()->has('erreur')) {
                $refusees[] = $entreprise->nom;
                session()->forget('erreur');
            } else {
                $faites[] = $entreprise->nom;
            }
        }

        $message = count($faites) . ' inscription(s) validée(s).';
        if ($refusees) {
            $message .= ' Pack à choisir avant validation : ' . implode(', ', $refusees) . '.';
        }

        return redirect()->route('superadmin.entreprises')->with($refusees && !$faites ? 'erreur' : 'succes', $message);
    }

    public function validerInscription(Entreprise $entreprise): RedirectResponse
    {
        abort_if($entreprise->estEnCorbeille(), 404);
        if ($entreprise->statut !== 'en_attente') {
            return back()->with('erreur', 'Cette inscription a déjà été traitée.');
        }

        if ($entreprise->plan_abonnement === \App\Modules\Admin\Regles\Abonnements::A_CHOISIR
            && blank($entreprise->abonnement_demande)) {
            return back()->with('erreur', 'Choisissez ou renseignez le pack de cette entreprise avant de valider son inscription.');
        }

        $mois = 0;
        DB::transaction(function () use ($entreprise, &$mois) {
            $entreprise->forceFill(['statut' => 'actif'])->save();
            $entreprise->utilisateurs()->where('statut', 'en_attente')->update(['statut' => 'actif']);
            // L'offre et l'échéance (25/11/2026) : elles n'étaient jamais posées.
            $mois = \App\Modules\Admin\Regles\Abonnements::activerALaValidation($entreprise);
        });

        $entreprise->utilisateurs()->where('role', 'admin')->where('statut', 'actif')->get()
            ->each(fn ($utilisateur) => \App\Mail\EnvoiCourriel::annoncerCompte($utilisateur, false));
        $this->journaliser('validation_inscription_entreprise', 'Entreprise', $entreprise->id);

        return redirect()->route('superadmin.entreprises')
            ->with('succes', "Inscription de « {$entreprise->nom} » validée. L'entreprise et son administrateur peuvent maintenant accéder à Selflow."
                . ($mois > 0 ? ' Abonnement ' . \App\Modules\Admin\Regles\Abonnements::libelle($entreprise->fresh()->plan_abonnement) . " : {$mois} mois, échéance le " . $entreprise->fresh()->abonnement_expire_le?->format('d/m/Y') . '.' : ''));
    }

    /**
     * Refuser une inscription sans effacer les informations reçues.
     */
    public function refuserInscription(Entreprise $entreprise): RedirectResponse
    {
        abort_if($entreprise->estEnCorbeille(), 404);
        if ($entreprise->statut !== 'en_attente') {
            return back()->with('erreur', 'Cette inscription a déjà été traitée.');
        }

        DB::transaction(function () use ($entreprise) {
            $entreprise->forceFill(['statut' => 'bloque'])->save();
            $entreprise->utilisateurs()->where('statut', 'en_attente')->update(['statut' => 'inactif']);
        });
        $this->journaliser('refus_inscription_entreprise', 'Entreprise', $entreprise->id);

        return redirect()->route('superadmin.entreprises')
            ->with('succes', "Inscription de « {$entreprise->nom} » refusée. Les données sont conservées.");
    }

    public function toggleStatus(Entreprise $entreprise): RedirectResponse
    {
        $nouveauStatut = $entreprise->statut === 'bloque' ? 'actif' : 'bloque';
        $entreprise->update(['statut' => $nouveauStatut]);
        
        $message = $nouveauStatut === 'bloque' 
            ? "L'entreprise « {$entreprise->nom} » et tous ses utilisateurs ont été bloqués avec succès."
            : "L'entreprise « {$entreprise->nom} » a été réactivée.";

        return redirect()->route('superadmin.entreprises')->with('succes', $message);
    }

    /**
     * Supprimer une entreprise.
     */
    public function supprimer(Entreprise $entreprise): RedirectResponse
    {
        // La suppression ne fait plus que dater la mise en corbeille :
        // instantané (16/10/2026). L'effacement réel, qui suivait toutes les
        // dépendances dans la requête, dépassait cinq minutes sur la base de
        // production et le navigateur rendait la main avant la fin. L'entreprise
        // reste 30 jours en corbeille, restaurable ; passé ce délai — ou sur
        // « Vider la corbeille » — l'effacement part en arrière-plan.
        if ($entreprise->estEnCorbeille()) {
            return redirect()->route('superadmin.corbeille')->with('erreur', "« {$entreprise->nom} » est déjà en corbeille.");
        }

        $entreprise->forceFill([
            'corbeille_le'  => now(),
            'corbeille_par' => \Illuminate\Support\Facades\Auth::id(),
        ])->save();

        Utilisateur::where('entreprise_id', $entreprise->id)->update(['statut' => 'inactif']);

        // Les adresses sont libérées tout de suite (20/10/2026) : la même
        // personne peut se réinscrire, par le formulaire ou par Google, sans
        // attendre la fin des 30 jours. La restauration les rend.
        Utilisateur::where('entreprise_id', $entreprise->id)->whereNull('email_avant_corbeille')->get()
            ->each(fn ($u) => $u->forceFill([
                'email_avant_corbeille' => $u->email,
                'email' => sprintf('corbeille.%d.%d@selflow.invalid', $entreprise->id, $u->id),
            ])->saveQuietly());

        $this->journaliser('mise_en_corbeille_entreprise', 'Entreprise', $entreprise->id, null, ['entreprise' => $entreprise->nom, 'ncc' => $entreprise->ncc]);

        return redirect()->route('superadmin.entreprises')->with('succes', sprintf(
            "« %s » est placée en corbeille. Elle y reste %d jours, restaurable à tout moment, avant son effacement définitif.",
            $entreprise->nom, Entreprise::JOURS_EN_CORBEILLE
        ));
    }

    /**
     * La corbeille : les entreprises supprimées, en attente d'effacement.
     */
    public function corbeille(): View
    {
        $entreprises = Entreprise::enCorbeille()
            ->withCount('utilisateurs')
            ->orderByDesc('corbeille_le')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('admin::superadmin.corbeille', compact('entreprises'));
    }

    /**
     * Restaurer une entreprise de la corbeille : elle redevient active, ses
     * utilisateurs aussi.
     */
    public function restaurer(Entreprise $entreprise): RedirectResponse
    {
        if (!$entreprise->estEnCorbeille()) {
            return redirect()->route('superadmin.corbeille')->with('erreur', "« {$entreprise->nom} » n'est pas en corbeille.");
        }

        $entreprise->forceFill(['corbeille_le' => null, 'corbeille_par' => null])->save();
        Utilisateur::where('entreprise_id', $entreprise->id)
            ->where('statut', 'inactif')->update(['statut' => 'actif']);

        // Les adresses reviennent — sauf celle qu'un autre compte a reprise
        // pendant la corbeille : on ne vole pas l'adresse de quelqu'un.
        $reprises = [];
        Utilisateur::where('entreprise_id', $entreprise->id)->whereNotNull('email_avant_corbeille')->get()
            ->each(function ($u) use (&$reprises) {
                if (Utilisateur::where('email', $u->email_avant_corbeille)->where('id', '!=', $u->id)->exists()) {
                    $reprises[] = $u->email_avant_corbeille;

                    return;
                }
                $u->forceFill(['email' => $u->email_avant_corbeille, 'email_avant_corbeille' => null])->saveQuietly();
            });

        $this->journaliser('restauration_entreprise', 'Entreprise', $entreprise->id);

        return redirect()->route('superadmin.corbeille')->with('succes', "« {$entreprise->nom} » est restaurée : elle et ses utilisateurs ont de nouveau accès."
            . ($reprises ? ' Adresse(s) reprise(s) entre-temps par un autre compte, à réattribuer depuis la fiche : ' . implode(', ', $reprises) . '.' : ''));
    }

    /**
     * Effacer définitivement une entreprise de la corbeille, tout de suite.
     */
    public function viderUne(Entreprise $entreprise): RedirectResponse
    {
        if (!$entreprise->estEnCorbeille()) {
            return redirect()->route('superadmin.corbeille')->with('erreur', "« {$entreprise->nom} » n'est pas en corbeille.");
        }

        // Tout de suite, et non plus en arrière-plan (20/10/2026) : sans file
        // d'attente qui tourne sur l'hébergement, l'effacement n'arrivait
        // jamais. La requête va au bout même si le navigateur se ferme.
        $nom = $entreprise->nom;
        if (self::effacerMaintenant([$entreprise->id]) === 0) {
            return redirect()->route('superadmin.corbeille')->with('erreur', "« {$nom} » n'a pas pu être effacée maintenant : la purge de la nuit s'en chargera. Le détail est au journal.");
        }
        $this->journaliser('effacement_entreprise', 'Entreprise', $entreprise->id);

        return redirect()->route('superadmin.corbeille')->with('succes', "« {$nom} » est effacée définitivement.");
    }

    /**
     * Vider toute la corbeille, tout de suite.
     */
    public function viderTout(): RedirectResponse
    {
        $ids = Entreprise::enCorbeille()->pluck('id');

        $effacees = self::effacerMaintenant($ids->all());

        $this->journaliser('vidage_corbeille', 'Entreprise', null, [], ['nombre' => $effacees]);

        return redirect()->route('superadmin.corbeille')->with('succes', sprintf(
            '%d entreprise(s) effacée(s) définitivement.', $effacees
        ) . ($effacees < $ids->count() ? ' Les autres seront effacées par la purge de la nuit.' : ''));
    }

    /**
     * Effacer des entreprises de la corbeille dans la requête même. Une
     * entreprise qui résiste (erreur) est laissée à la purge de la nuit, et
     * consignée.
     *
     * @param  array<int, int>  $ids
     */
    private static function effacerMaintenant(array $ids): int
    {
        @set_time_limit(0);
        ignore_user_abort(true);

        $effacees = 0;
        foreach ($ids as $id) {
            try {
                \App\Jobs\EffacerEntreprise::dispatchSync((int) $id);
                $effacees += Entreprise::withoutGlobalScopes()->whereKey($id)->exists() ? 0 : 1;
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('Effacement immédiat impossible', ['entreprise_id' => $id, 'erreur' => $e->getMessage()]);
            }
        }

        return $effacees;
    }

    /**
     * Liste complète des utilisateurs de toutes les entreprises.
     */
    public function utilisateurs(Request $request): View
    {
        // Les comptes de la plateforme ont leur propre écran (« Administration
        // interne ») : ils ne se listent ni ne se modifient ici (17/12/2026).
        $query = Utilisateur::with('entreprise')->where('role', '!=', 'superadmin');

        // Filtrer par nom/email d'utilisateur
        if ($request->filled('recherche_utilisateur')) {
            $search = $request->recherche_utilisateur;
            $query->where(function($q) use ($search) {
                $q->where('nom', 'like', "%{$search}%")
                  ->orWhere('prenom', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        // Filtrer par nom d'entreprise
        if ($request->filled('recherche_entreprise')) {
            $search = $request->recherche_entreprise;
            // Le nom d'aujourd'hui, ou un ancien nom (14/12/2026).
            $anciens = Entreprise::idsParAncienNom((string) $search);
            $query->whereHas('entreprise', function($q) use ($search, $anciens) {
                $q->where('nom', 'like', "%{$search}%")->orWhereIn('id', $anciens);
            });
        }

        // Filtrer par point de vente (08/12/2026) : le compte qui y est
        // affecté, et les administrateurs de l'entreprise qui le porte.
        if ($request->filled('recherche_pdv')) {
            $pdv = $request->recherche_pdv;
            $query->where(function ($q) use ($pdv) {
                $q->whereHas('pointDeVente', fn ($p) => $p->where('nom', 'like', "%{$pdv}%"))
                  ->orWhere(fn ($a) => $a->whereNull('point_de_vente_id')
                      ->whereHas('entreprise.pointsDeVente', fn ($p) => $p->where('nom', 'like', "%{$pdv}%")));
            });
        }

        $utilisateurs = $query->with('pointDeVente:id,nom')->orderBy('created_at', 'desc')->orderBy('id', 'desc')->paginate(15)->withQueryString();
        $entreprises = Entreprise::orderBy('nom')->get();

        return view('admin::superadmin.utilisateurs.index', compact('utilisateurs', 'entreprises'));
    }

    /**
     * Modifier un compte d'entreprise.
     *
     * **Ni un compte superadmin, ni une promotion vers superadmin**
     * (17/12/2026). Cette page relève de la gestion des entreprises : un
     * superadministrateur qui n'avait que ce droit pouvait y donner le rôle
     * superadmin avec toutes les habilitations, ou changer le mot de passe du
     * superadministrateur principal. Les comptes de la plateforme se gèrent
     * dans « Administration interne », sous son propre droit.
     */
    public function modifierUtilisateur(Request $request, Utilisateur $utilisateur): RedirectResponse
    {
        abort_if($utilisateur->estSuperAdmin(), 404);

        $request->validate([
            'role'          => ['required', 'string', 'in:admin,admin_secondaire,responsable_pdv,caissier'],
            'statut'        => ['required', 'string', 'in:actif,suspendu,inactif,en_attente'],
            'habilitations' => ['nullable', 'array'],
            'password'      => ['nullable', 'string', 'min:6'],
        ]);

        $data = [
            'role'          => $request->role,
            'statut'        => $request->statut,
            'habilitations' => $request->habilitations ?? [],
        ];

        if ($request->filled('password')) {
            $data['password'] = \Illuminate\Support\Facades\Hash::make($request->password);
        }

        $utilisateur->update($data);

        return redirect()->back()->with('succes', "L'utilisateur « {$utilisateur->nom} {$utilisateur->prenom} » a été mis à jour avec succès.");
    }

    // ─────────────────────────────────────────────────────────────
    // ADMINISTRATION INTERNE (SUPERADMINS CRUD)
    // ─────────────────────────────────────────────────────────────

    public function admins(Request $request): View
    {
        $query = Utilisateur::where('role', 'superadmin');

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('nom', 'like', "%{$search}%")
                  ->orWhere('prenom', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $admins = $query->orderBy('created_at', 'desc')->orderBy('id', 'desc')->paginate(15)->withQueryString();
        return view('admin::superadmin.admins.index', compact('admins'));
    }

    public function creerAdmin(): View
    {
        return view('admin::superadmin.admins.creer');
    }

    public function enregistrerAdmin(Request $request): RedirectResponse
    {
        $request->validate([
            'nom'           => ['required', 'string', 'max:100'],
            'prenom'        => ['required', 'string', 'max:150'],
            'email'         => ['required', 'email', 'max:150', 'unique:utilisateurs,email'],
            'password'      => ['required', 'string', 'min:8', 'confirmed'],
            'habilitations' => ['nullable', 'array'],
            'statut'        => ['required', 'string', 'in:actif,inactif'],
        ]);

        $admin = Utilisateur::create([
            'entreprise_id'         => null,
            'nom'                   => trim($request->nom),
            'prenom'                => trim($request->prenom),
            'email'                 => trim($request->email),
            'password'              => \Illuminate\Support\Facades\Hash::make($request->password),
            'role'                  => 'superadmin',
            'statut'                => $request->statut,
            'habilitations'         => $request->habilitations ?? [],
            'doit_changer_password' => false,
        ]);

        $avis = \App\Mail\EnvoiCourriel::annoncerCompte($admin, true) ? '' : \App\Mail\EnvoiCourriel::AVIS_NON_PARTI;

        return redirect()->route('superadmin.admins.index')->with('succes', 'Administrateur interne créé avec succès.' . $avis);
    }

    public function modifierAdmin(Utilisateur $utilisateur): View
    {
        return view('admin::superadmin.admins.modifier', compact('utilisateur'));
    }

    public function mettreAJourAdmin(Request $request, Utilisateur $utilisateur): RedirectResponse
    {
        $request->validate([
            'nom'           => ['required', 'string', 'max:100'],
            'prenom'        => ['required', 'string', 'max:150'],
            'email'         => ['required', 'email', 'max:150', 'unique:utilisateurs,email,' . $utilisateur->id],
            'password'      => ['nullable', 'string', 'min:8', 'confirmed'],
            'habilitations' => ['nullable', 'array'],
            'statut'        => ['required', 'string', 'in:actif,inactif'],
        ]);

        $data = [
            'nom'           => trim($request->nom),
            'prenom'        => trim($request->prenom),
            'email'         => trim($request->email),
            'statut'        => $request->statut,
            'habilitations' => $request->habilitations ?? [],
        ];

        if ($utilisateur->email === 'superadmin@gmail.com') {
            $data['habilitations'] = [];
        }

        if ($request->filled('password')) {
            $data['password'] = \Illuminate\Support\Facades\Hash::make($request->password);
        }

        $utilisateur->update($data);

        return redirect()->route('superadmin.admins.index')->with('succes', 'Administrateur interne mis à jour avec succès.');
    }

    public function supprimerAdmin(Utilisateur $utilisateur): RedirectResponse
    {
        // Cet écran ne gère que l'administration interne : un compte d'entreprise
        // ne se supprime pas d'ici.
        abort_unless($utilisateur->estSuperAdmin(), 404);

        if ($utilisateur->id === Auth::id()) {
            return redirect()->back()->with('erreur', 'Vous ne pouvez pas vous supprimer vous-même.');
        }

        if ($utilisateur->email === 'superadmin@gmail.com') {
            return redirect()->back()->with('erreur', 'Le super-administrateur principal ne peut pas être supprimé.');
        }

        $utilisateur->delete();

        return redirect()->route('superadmin.admins.index')->with('succes', 'Administrateur interne supprimé avec succès.');
    }

    // ─────────────────────────────────────────────────────────────
    // CONFIGURATION PLATEFORME — SECTEURS ↔ MODULES
    // ─────────────────────────────────────────────────────────────

    /** Définition des 10 modules de la plateforme */
    public static function tousLesModules(): array
    {
        return [
            'principal'      => ['label' => 'Tableau de bord',     'icone' => 'fa-chart-pie',          'par_defaut' => true,  'desactivable' => true],
            'ventes'         => ['label' => 'Ventes & Facturation', 'icone' => 'fa-cash-register',      'par_defaut' => true,  'desactivable' => true],
            'achats'         => ['label' => 'Achats',               'icone' => 'fa-cart-plus',          'par_defaut' => true,  'desactivable' => true],
            'stock'          => ['label' => 'Stock',                'icone' => 'fa-boxes-stacked',      'par_defaut' => true,  'desactivable' => true],
            'production'     => ['label' => 'Production',           'icone' => 'fa-industry',           'par_defaut' => true,  'desactivable' => true],
            'comptabilite'   => ['label' => 'Comptabilité & FNE',   'icone' => 'fa-book',               'par_defaut' => true,  'desactivable' => true],
            'points_de_vente'=> ['label' => 'Points de vente',      'icone' => 'fa-store',              'par_defaut' => true,  'desactivable' => true],
            'personnel'      => ['label' => 'Personnels & Accès',   'icone' => 'fa-users-gear',         'par_defaut' => true,  'desactivable' => true],
            'b2b'            => ['label' => 'Communication B2B',    'icone' => 'fa-handshake',          'par_defaut' => true,  'desactivable' => true],
            'fne'            => ['label' => 'FNE DGI',              'icone' => 'fa-file-invoice-dollar','par_defaut' => true,  'desactivable' => true],
        ];
    }

    /**
     * Les domaines d'activité, tels que le référentiel les nomme.
     *
     * L'écran « secteurs ↔ modules » range sa configuration **par nom de
     * domaine**. Douze noms écrits en dur vivaient ici, qui n'étaient ceux
     * d'aucune catégorie du référentiel : la configuration se classait donc
     * sous des clés — « Commercial », « Agricole » — qu'aucune entreprise ne
     * portait, et elle ne servait jamais.
     *
     * L'apparence reste locale : un domaine que la table ci-dessous ne connaît
     * pas reçoit une pastille neutre plutôt que rien.
     */
    public static function tousLesSecteurs(): array
    {
        $apparences = [
            'Commerce'              => ['icone' => 'fa-tag',             'couleur' => '#3b82f6'],
            'E-commerce'            => ['icone' => 'fa-cart-shopping',   'couleur' => '#6366f1'],
            'Production'            => ['icone' => 'fa-industry',        'couleur' => '#8b5cf6'],
            'Agriculture-Élevage'   => ['icone' => 'fa-seedling',        'couleur' => '#84cc16'],
            'Services'              => ['icone' => 'fa-handshake',       'couleur' => '#10b981'],
            'Restauration'          => ['icone' => 'fa-utensils',        'couleur' => '#ef4444'],
            'BTP-Travaux'           => ['icone' => 'fa-helmet-safety',   'couleur' => '#f97316'],
            'Location'              => ['icone' => 'fa-key',             'couleur' => '#f59e0b'],
            'Éducation'             => ['icone' => 'fa-graduation-cap',  'couleur' => '#0ea5e9'],
            'Professions libérales' => ['icone' => 'fa-briefcase',       'couleur' => '#14b8a6'],
            'Santé'                 => ['icone' => 'fa-stethoscope',     'couleur' => '#ec4899'],
            'ONG-Associations'      => ['icone' => 'fa-hand-holding-heart', 'couleur' => '#a855f7'],
        ];

        $secteurs = [];
        foreach (\App\Modules\Admin\Modeles\Referentiel\Categorie::domaines() as $nom) {
            $secteurs[$nom] = $apparences[$nom]
                ?? ['icone' => 'fa-circle-dot', 'couleur' => '#94a3b8'];
        }

        return $secteurs;
    }

    /** Chemin du fichier de config JSON */
    private function cheminConfig(): string
    {
        return storage_path('app/secteurs_modules.json');
    }

    /** Charger la configuration courante */
    private function chargerConfig(): array
    {
        $chemin = $this->cheminConfig();
        if (!file_exists($chemin)) {
            // Config par défaut : tous les modules actifs pour tous les secteurs
            $tousModules = array_keys(self::tousLesModules());
            $defaut = [];
            foreach (array_keys(self::tousLesSecteurs()) as $secteur) {
                $defaut[$secteur] = $tousModules;
            }
            $defaut['__defaut__'] = $tousModules; // modules activés pour une entreprise sans secteur
            return $defaut;
        }
        return json_decode(file_get_contents($chemin), true) ?? [];
    }

    public function secteursModules(): View
    {
        $modules = self::tousLesModules();
        $secteurs = self::tousLesSecteurs();
        $config = $this->chargerConfig();

        return view('admin::superadmin.secteurs_modules.index', compact('modules', 'secteurs', 'config'));
    }

    public function sauvegarderSecteursModules(Request $request): RedirectResponse
    {
        $tousModules = array_keys(self::tousLesModules());
        $tousSecteurs = array_merge(['__defaut__'], array_keys(self::tousLesSecteurs()));

        $config = [];
        foreach ($tousSecteurs as $secteur) {
            $cle = str_replace(['/', ' '], '_', $secteur);
            $modulesCoches = $request->input('modules_' . $cle, []);
            // Filtrer pour ne garder que des modules valides
            $config[$secteur] = array_values(array_intersect($modulesCoches, $tousModules));
        }

        file_put_contents($this->cheminConfig(), json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        return redirect()->route('superadmin.secteurs_modules.index')->with('succes', 'Configuration Secteurs ↔ Modules sauvegardée avec succès.');
    }
}
