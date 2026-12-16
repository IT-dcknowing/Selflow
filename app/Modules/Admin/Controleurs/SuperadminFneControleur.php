<?php

namespace App\Modules\Admin\Controleurs;

use App\Http\Controllers\Controller;
use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\FneCredential;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

/**
 * Gestion superadmin des clés API FNE (Facture Normalisée Électronique / DGI).
 *
 * Règle de sécurité (voir /PLAN/FNE-gestion-des-cles.md) : toute action de
 * consultation en clair, modification ou suppression d'une clé exige la
 * re-saisie du mot de passe du superadmin CONNECTÉ dans la même requête
 * (pas de "déverrouillage" de session qui resterait actif pour d'autres
 * actions). L'ajout initial d'une clé (elle n'existe pas encore) n'exige
 * pas de mot de passe — il n'y a rien de sensible à protéger avant qu'elle
 * n'existe en base.
 */
class SuperadminFneControleur extends Controller
{
    /**
     * Tableau de bord FNE : liste des entreprises avec leur statut
     * (jamais les clés elles-mêmes tant qu'elles ne sont pas explicitement révélées).
     */
    public function index()
    {
        $entreprises = Entreprise::with('fneCredential')
            ->orderBy('nom')
            ->get()
            ->map(function ($e) {
                $cred = $e->fneCredential;
                return [
                    'entreprise'   => $e,
                    'credential'   => $cred,
                    'statut'       => $cred?->statut ?? 'non_configure',
                    'statut_label' => $cred?->statutLabel() ?? 'Non connecté',
                    'cle_test_masquee'   => $cred ? FneCredential::masquer($cred->cle_test) : '—',
                    'cle_reelle_masquee' => $cred ? FneCredential::masquer($cred->cle_reelle) : '—',

                    // Ce que l'entreprise a fourni de son côté. C'est tout ce
                    // qu'on lui demande — la configuration, elle, se fait ici.
                    // Sans ces deux colonnes, le superadministrateur devait
                    // ouvrir les paramètres de chaque entreprise pour savoir
                    // laquelle avait déjà un compte et à laquelle il manquait
                    // de quoi en ouvrir un.
                    'possede_compte_fne'      => $e->possede_compte_fne,
                    'informations_manquantes' => $e->informationsFneManquantes(),
                    'timbre_quittance'        => (bool) $e->timbre_quittance,
                    'telechargement_actif'    => (bool) ($cred?->telechargement_actif ?? false),
                    'route_normalisation'     => $cred?->route_normalisation ?? 'api',
                    'portail_normalisation_robot' => $cred?->portail_normalisation_robot ?? 'test',
                    'mode_normalisation_robot' => $cred?->mode_normalisation_robot ?? 'sauvegarder',
                ];
            });

        return view('admin::superadmin.fne.index', compact('entreprises'));
    }

    /**
     * Ajouter/mettre à jour la clé de TEST d'une entreprise.
     * Mot de passe requis (comme pour toute action voir/modifier/supprimer
     * sur une clé) — y compris pour la clé de test, par cohérence.
     */
    public function ajouterCleTest(Request $request, Entreprise $entreprise): RedirectResponse
    {
        $request->validate([
            'cle_test'     => ['required', 'string', 'min:8', 'max:500'],
            'ncc_associe'  => ['nullable', 'string', 'max:30'],
            'mot_de_passe' => ['required', 'string'],
        ]);

        if (!Hash::check($request->mot_de_passe, Auth::user()->password)) {
            return back()->with('error', '❌ Mot de passe incorrect. Action annulée.');
        }

        $cred = FneCredential::firstOrNew(['entreprise_id' => $entreprise->id]);
        $cred->cle_test = $request->cle_test;
        $cred->cle_test_ajoutee_at = now();
        $cred->cle_test_ajoutee_par = Auth::id();
        $cred->ncc_associe = $request->ncc_associe ?: $cred->ncc_associe;
        if ($cred->statut === 'non_configure' || empty($cred->statut)) {
            $cred->statut = 'test';
        }
        $cred->save();

        Log::info("[FNE] Clé de test ajoutée/modifiée pour l'entreprise #{$entreprise->id} par l'utilisateur #" . Auth::id());

        return back()->with('success', "✅ Clé de test FNE enregistrée pour « {$entreprise->nom} ».");
    }

    /**
     * La purge des données de test d'une entreprise au passage en production :
     * celle de la clé réelle (API), et depuis le 01/12/2026 celle du robot
     * quand son portail passe du test à la production (propriétaire).
     */
    private static function purgerLesDonneesDeTest(Entreprise $entreprise, callable $apres): void
    {
        $pdvIds = \App\Modules\Admin\Modeles\PointDeVente::where('entreprise_id', $entreprise->id)->pluck('id')->toArray();

        // La purge laisse sa trace au journal d'audit (14/12/2026) : ce qu'elle
        // va effacer, qui l'a déclenchée, quand. Sans elle, des produits
        // « disparus » ne s'expliquaient pas.
        try {
            \App\Modules\Admin\Modeles\JournalAudit::create([
                'utilisateur_id' => Auth::id(), 'entreprise_id' => Auth::user()?->entreprise_id,
                'action' => 'purge_donnees_test_fne', 'entite' => 'Entreprise', 'entite_id' => $entreprise->id,
                'nouvelle_valeur' => [
                    'entreprise' => $entreprise->nom,
                    'produits' => \Illuminate\Support\Facades\DB::table('produits')->where('entreprise_id', $entreprise->id)->count(),
                    'ventes' => $pdvIds ? \Illuminate\Support\Facades\DB::table('ventes')->whereIn('point_de_vente_id', $pdvIds)->count() : 0,
                    'achats' => $pdvIds ? \Illuminate\Support\Facades\DB::table('achats')->whereIn('point_de_vente_id', $pdvIds)->count() : 0,
                ],
                'adresse_ip' => request()->ip(),
            ]);
        } catch (\Throwable) {
        }

        \Illuminate\Support\Facades\DB::transaction(function() use ($pdvIds, $entreprise, $apres) {
            // Réinitialiser le solde stickers pour la production
            $entreprise->update(['fne_sticker_balance' => 0]);

            if (!empty($pdvIds)) {
                // 1. Découpler les relations parentes pour éviter les restrictions de clés étrangères
                \Illuminate\Support\Facades\DB::table('ventes')->whereIn('point_de_vente_id', $pdvIds)->update(['parent_id' => null, 'bon_livraison_id' => null]);
                \Illuminate\Support\Facades\DB::table('achats')->whereIn('point_de_vente_id', $pdvIds)->update(['parent_id' => null, 'b2b_negotiation_id' => null]);
                \Illuminate\Support\Facades\DB::table('bons_livraison')->whereIn('point_de_vente_id', $pdvIds)->update(['facture_vente_id' => null]);

                // 2. Supprimer les lignes et bons de livraison
                \Illuminate\Support\Facades\DB::table('bon_livraison_details')->whereIn('bon_livraison_id', function($q) use ($pdvIds) {
                    $q->select('id')->from('bons_livraison')->whereIn('point_de_vente_id', $pdvIds);
                })->delete();
                \Illuminate\Support\Facades\DB::table('bons_livraison')->whereIn('point_de_vente_id', $pdvIds)->delete();

                // 3. Supprimer les lignes de vente et d'achat
                \Illuminate\Support\Facades\DB::table('vente_details')->whereIn('vente_id', function($q) use ($pdvIds) {
                    $q->select('id')->from('ventes')->whereIn('point_de_vente_id', $pdvIds);
                })->delete();
                \Illuminate\Support\Facades\DB::table('achat_details')->whereIn('achat_id', function($q) use ($pdvIds) {
                    $q->select('id')->from('achats')->whereIn('point_de_vente_id', $pdvIds);
                })->delete();

                // 4. Supprimer les ventes, achats et transactions de stickers fictives
                \Illuminate\Support\Facades\DB::table('ventes')->whereIn('point_de_vente_id', $pdvIds)->delete();
                \Illuminate\Support\Facades\DB::table('achats')->whereIn('point_de_vente_id', $pdvIds)->delete();
                \Illuminate\Support\Facades\DB::table('sticker_transactions')->where('entreprise_id', $entreprise->id)->delete();

                // 5. Supprimer les mouvements de stock, ordres de production, transferts, fiches techniques, stocks et produits
                \Illuminate\Support\Facades\DB::table('mouvements_stock')->whereIn('point_de_vente_id', $pdvIds)->delete();
                \Illuminate\Support\Facades\DB::table('transferts_stock')
                    ->whereIn('point_de_vente_source_id', $pdvIds)
                    ->orWhereIn('point_de_vente_destination_id', $pdvIds)
                    ->delete();
                \Illuminate\Support\Facades\DB::table('ordres_production')->whereIn('point_de_vente_id', $pdvIds)->delete();
                
                // Supprimer les détails puis les fiches techniques de l'entreprise
                \Illuminate\Support\Facades\DB::table('fiche_technique_details')->whereIn('fiche_technique_id', function($q) use ($entreprise) {
                    $q->select('id')->from('fiches_techniques')->where('entreprise_id', $entreprise->id);
                })->delete();
                \Illuminate\Support\Facades\DB::table('fiches_techniques')->where('entreprise_id', $entreprise->id)->delete();
                
                // Supprimer le stock physique et enfin les produits de test de l'entreprise
                \Illuminate\Support\Facades\DB::table('stocks')->whereIn('point_de_vente_id', $pdvIds)->delete();
                \Illuminate\Support\Facades\DB::table('produits')->where('entreprise_id', $entreprise->id)->delete();

                // 6. Supprimer le journal de trésorerie (caisse/banque)
                \Illuminate\Support\Facades\DB::table('tresorerie_journal')->whereIn('point_de_vente_id', $pdvIds)->delete();

                // 7. Supprimer les écritures comptables associées
                \Illuminate\Support\Facades\DB::table('ecritures_comptables')->whereIn('point_de_vente_id', $pdvIds)->delete();

                // 8. Supprimer les négociations B2B (RFQ/Commandes)
                \Illuminate\Support\Facades\DB::table('b2b_negotiations')
                    ->where('entreprise_client_id', $entreprise->id)
                    ->orWhere('entreprise_fournisseur_id', $entreprise->id)
                    ->delete();
            }

            // Les opérations comptables (en-têtes des écritures) et le suivi du
            // robot de l'entreprise (01/12/2026).
            foreach (['operations', 'normalisations_robot'] as $table) {
                if (\Illuminate\Support\Facades\Schema::hasTable($table) && \Illuminate\Support\Facades\Schema::hasColumn($table, 'entreprise_id')) {
                    \Illuminate\Support\Facades\DB::table($table)->where('entreprise_id', $entreprise->id)->delete();
                }
            }

            $apres();
        });

    }

    /**
     * Ajouter/mettre à jour la clé RÉELLE (production) d'une entreprise.
     * Mot de passe requis : bascule l'entreprise en émission de factures
     * fiscalement opposables — action à haut risque si mal utilisée.
     */
    public function ajouterCleReelle(Request $request, Entreprise $entreprise): RedirectResponse
    {
        $request->validate([
            'cle_reelle'    => ['required', 'string', 'min:8', 'max:500'],
            'mot_de_passe'  => ['required', 'string'],
        ]);

        if (!Hash::check($request->mot_de_passe, Auth::user()->password)) {
            return back()->with('error', '❌ Mot de passe incorrect. Action annulée.');
        }

        $cred = FneCredential::firstOrNew(['entreprise_id' => $entreprise->id]);
        // 14/12/2026 : la purge ne vaut qu'au PREMIER passage en production.
        // Elle repartait à chaque enregistrement de la clé réelle — y compris
        // pour la corriger ou la renouveler — et effaçait alors les vrais
        // produits, ventes, achats, stocks et écritures de l'entreprise.
        $dejaEnProduction = $cred->exists && $cred->statut === 'validee' && filled($cred->getRawOriginal('cle_reelle'));
        $cred->cle_reelle = $request->cle_reelle;
        $cred->cle_reelle_ajoutee_at = now();
        $cred->cle_reelle_ajoutee_par = Auth::id();
        $cred->statut = 'validee';

        if ($dejaEnProduction) {
            $cred->save();
            Log::notice("[FNE] Clé RÉELLE mise à jour (sans purge : déjà en production) pour l'entreprise #{$entreprise->id} par l'utilisateur #" . Auth::id());

            return back()->with('success', "✅ Clé réelle FNE mise à jour pour « {$entreprise->nom} ». L'entreprise était déjà en production : aucune donnée n'a été touchée.");
        }

        // PURGE DES DONNÉES DE TEST DE L'ENTREPRISE (premier passage en production)
        self::purgerLesDonneesDeTest($entreprise, fn () => $cred->save());

        Log::warning("[FNE] Clé RÉELLE (production) activée et base de données purgée pour l'entreprise #{$entreprise->id} par l'utilisateur #" . Auth::id());

        return back()->with('success', "✅ Clé réelle FNE activée pour « {$entreprise->nom} ». La base de données de test a été purgée avec succès, l'entreprise est prête pour la production.");
    }

    /**
     * Révéler une clé en clair (test ou réelle). Mot de passe requis.
     * Réponse JSON éphémère : la clé n'est jamais injectée dans le HTML de
     * la page (pas de "afficher/masquer" côté client sur une valeur déjà
     * présente dans le DOM) — elle n'existe dans le navigateur qu'après
     * cette confirmation explicite, et seulement en mémoire JS.
     */
    public function voirCle(Request $request, Entreprise $entreprise): JsonResponse
    {
        $request->validate([
            'mot_de_passe' => ['required', 'string'],
            'type'         => ['required', 'in:test,reelle'],
        ]);

        if (!Hash::check($request->mot_de_passe, Auth::user()->password)) {
            return response()->json(['success' => false, 'message' => 'Mot de passe incorrect.'], 403);
        }

        $cred = $entreprise->fneCredential;
        if (!$cred) {
            return response()->json(['success' => false, 'message' => 'Aucune clé enregistrée.'], 404);
        }

        $cle = $request->type === 'test' ? $cred->cle_test : $cred->cle_reelle;
        if (empty($cle)) {
            return response()->json(['success' => false, 'message' => 'Cette clé n\'est pas renseignée.'], 404);
        }

        Log::warning("[FNE] Clé {$request->type} de l'entreprise #{$entreprise->id} consultée en clair par l'utilisateur #" . Auth::id());

        return response()->json(['success' => true, 'cle' => $cle]);
    }

    /**
     * Révéler les accès à l'espace FNE que l'entreprise a fournis : le NCC et
     * le mot de passe (propriétaire, 08/10/2026 — pour vérifier, ou ouvrir le
     * compte). Même porte que les clés : le mot de passe du superadministrateur,
     * une réponse JSON éphémère, jamais le HTML de la page, et une trace.
     */
    public function voirAcces(Request $request, Entreprise $entreprise): JsonResponse
    {
        $request->validate(['mot_de_passe' => ['required', 'string']]);

        if (!Hash::check($request->mot_de_passe, Auth::user()->password)) {
            return response()->json(['success' => false, 'message' => 'Mot de passe incorrect.'], 403);
        }

        $acces = $entreprise->fneCredential;
        if (!$acces || (blank($acces->ncc_associe) && blank($acces->acces_mot_de_passe))) {
            return response()->json(['success' => false, 'message' => "L'entreprise n'a fourni aucun accès FNE."], 404);
        }

        Log::warning("[FNE] Accès à l'espace FNE de l'entreprise #{$entreprise->id} consultés en clair par l'utilisateur #" . Auth::id());

        return response()->json([
            'success'      => true,
            'ncc'          => $acces->ncc_associe,
            'mot_de_passe' => $acces->acces_mot_de_passe,
            'fourni_le'    => $acces->acces_fourni_at?->format('d/m/Y à H:i'),
        ]);
    }

    /**
     * Renseigner ou remplacer les identifiants du compte FNE depuis le superadmin.
     * Les secrets sont chiffrés par les casts du modèle FneCredential.
     */
    public function enregistrerAcces(Request $request, Entreprise $entreprise): JsonResponse
    {
        $donnees = $request->validate([
            'mot_de_passe_superadmin' => ['required', 'string'],
            'ncc' => ['required', 'string', 'size:8', 'regex:/^[A-Z0-9]{7}[A-Z]$/'],
            'mot_de_passe_fne' => ['required', 'string', 'max:255'],
        ]);

        if (!Hash::check($donnees['mot_de_passe_superadmin'], Auth::user()->password)) {
            return response()->json(['success' => false, 'message' => 'Mot de passe superadmin incorrect.'], 403);
        }

        $ncc = strtoupper(preg_replace('/\\s+/', '', $donnees['ncc']));
        $credential = FneCredential::firstOrNew(['entreprise_id' => $entreprise->id]);
        $credential->ncc_associe = $ncc;
        $credential->acces_mot_de_passe = $donnees['mot_de_passe_fne'];
        $credential->acces_fourni_at = now();
        $credential->save();

        // Les paramètres de l'entreprise ne doivent plus réclamer ces accès.
        $entreprise->forceFill(['possede_compte_fne' => true])->save();

        // Si le téléchargement était déjà autorisé, actualiser ses identifiants
        // sans jamais activer cette option à la faveur de cette saisie.
        if ($credential->telechargement_actif) {
            try {
                $inscrit = \App\Modules\Admin\Services\IdentifiantsScraperService::apresAccesFourni(
                    $entreprise, $ncc, $donnees['mot_de_passe_fne']
                );
                if (!$inscrit) {
                    throw new \RuntimeException('Le magasin du scraper a refusé les nouveaux identifiants.');
                }
            } catch (\Throwable $e) {
                Log::error('[FNE] Mise à jour des identifiants scraper échouée pour entreprise #' . $entreprise->id . ' : ' . $e->getMessage());
                return response()->json(['success' => true, 'warning' => 'Identifiants enregistrés, mais le magasin du téléchargement doit être actualisé.']);
            }
        }

        Log::notice('[FNE] Identifiants du compte FNE renseignés/remplacés par superadmin #' . Auth::id() . ' pour entreprise #' . $entreprise->id);
        return response()->json([
            'success' => true,
            'message' => 'Identifiants FNE enregistrés. La demande a été retirée des paramètres de l’entreprise.',
            'fourni_le' => $credential->acces_fourni_at?->format('d/m/Y à H:i'),
        ]);
    }
    /**
     * Supprimer une clé (test ou réelle). Mot de passe requis.
     */
    public function supprimerCle(Request $request, Entreprise $entreprise): RedirectResponse
    {
        $request->validate([
            'mot_de_passe' => ['required', 'string'],
            'type'         => ['required', 'in:test,reelle'],
        ]);

        if (!Hash::check($request->mot_de_passe, Auth::user()->password)) {
            return back()->with('error', '❌ Mot de passe incorrect. Action annulée.');
        }

        $cred = $entreprise->fneCredential;
        if (!$cred) {
            return back()->with('error', 'Aucune clé enregistrée pour cette entreprise.');
        }

        if ($request->type === 'test') {
            $cred->cle_test = null;
            $cred->cle_test_ajoutee_at = null;
            $cred->cle_test_ajoutee_par = null;
        } else {
            $cred->cle_reelle = null;
            $cred->cle_reelle_ajoutee_at = null;
            $cred->cle_reelle_ajoutee_par = null;
        }

        // Recalcul du statut après suppression
        if (empty($cred->cle_reelle) && empty($cred->cle_test)) {
            $cred->statut = 'non_configure';
        } elseif (empty($cred->cle_reelle)) {
            $cred->statut = 'test';
        }

        $cred->save();

        Log::warning("[FNE] Clé {$request->type} de l'entreprise #{$entreprise->id} supprimée par l'utilisateur #" . Auth::id());

        return back()->with('success', "🗑️ Clé {$request->type} supprimée pour « {$entreprise->nom} ».");
    }

    /**
     * Mettre à jour les notes libres superadmin (suivi de la demande DGI, etc.)
     * Pas de mot de passe requis : ce ne sont pas des données sensibles.
     */
    public function mettreAJourNotes(Request $request, Entreprise $entreprise): RedirectResponse
    {
        $request->validate(['notes_superadmin' => ['nullable', 'string', 'max:2000']]);

        $cred = FneCredential::firstOrNew(['entreprise_id' => $entreprise->id]);
        $cred->notes_superadmin = $request->notes_superadmin;
        $cred->save();

        return back()->with('success', 'Notes mises à jour.');
    }

    /**
     * Autoriser ou suspendre le téléchargement automatique des documents FNE.
     */
    /**
     * Le portail où chercher les factures de l'entreprise (24/11/2026) : test
     * ou production, ou « selon les clés ». Le relevé est relancé aussitôt si
     * le téléchargement est activé.
     */
    public function choisirPortail(Request $request, Entreprise $entreprise): RedirectResponse
    {
        $choix = $request->validate(['portail_releve' => ['required', 'in:test,production,auto']])['portail_releve'];
        if (! \App\Support\Structure::aColonne('fne_credentials', 'portail_releve')) {
            return back()->with('error', 'Lancez d\'abord « php artisan migrate --force » sur le serveur.');
        }
        if ($choix === 'production' && trim((string) (config('selflow.portail_fne.url_production') ?: config('selflow.fne_api_url_production'))) === '') {
            return back()->with('error', 'L\'adresse du portail de production n\'est pas configurée (FNE_API_URL_PRODUCTION dans .env).');
        }

        $credential = FneCredential::firstOrNew(['entreprise_id' => $entreprise->id]);
        $credential->portail_releve = $choix === 'auto' ? null : $choix;
        $credential->save();

        if ($credential->telechargement_actif && $credential->ncc_associe) {
            \App\Modules\Admin\Services\ScraperPortailFneService::lancerPourLogin((string) $credential->ncc_associe);
        }
        Log::notice('[FNE] Portail des relevés « ' . $choix . ' » pour entreprise #' . $entreprise->id . ' par superadmin #' . Auth::id());

        $libelle = ['test' => 'le portail de TEST', 'production' => 'le portail de PRODUCTION', 'auto' => 'le portail déduit des clés'][$choix];

        return back()->with('success', '« ' . $entreprise->nom . ' » : les factures seront cherchées sur ' . $libelle . '.'
            . ($credential->telechargement_actif ? ' Relevé relancé.' : ''));
    }

    /**
     * La route de normalisation de l'entreprise (01/12/2026, propriétaire) :
     * l'API (par défaut) ou le robot du portail. L'une coupe l'autre. Le
     * robot demande le téléchargement activé ; son portail est le test par
     * défaut, la production une fois choisie.
     */
    public function choisirRouteNormalisation(Request $request, Entreprise $entreprise): RedirectResponse
    {
        $donnees = $request->validate([
            'route_normalisation'         => ['required', 'in:api,robot'],
            'portail_normalisation_robot' => ['nullable', 'in:test,production'],
            'mode_normalisation_robot'    => ['nullable', 'in:sauvegarder,generer'],
            'mot_de_passe'                => ['nullable', 'string'],
        ]);
        if (! \App\Support\Structure::aColonne('fne_credentials', 'route_normalisation')) {
            return back()->with('error', 'Jouez d\'abord les migrations (php artisan migrate).');
        }
        $credential = FneCredential::firstOrNew(['entreprise_id' => $entreprise->id]);

        if ($donnees['route_normalisation'] === 'api') {
            $credential->route_normalisation = 'api';
            $credential->save();

            return back()->with('success', '« ' . $entreprise->nom . ' » : normalisation par l\'API. Le robot est coupé.');
        }

        if (! $credential->telechargement_actif || blank($credential->ncc_associe) || blank($credential->acces_mot_de_passe)) {
            return back()->with('error', '« ' . $entreprise->nom . ' » : activez d\'abord le téléchargement FNE (NCC et mot de passe du portail) ; la normalisation par le robot passe par lui.');
        }

        $avant = $credential->route_normalisation === 'robot' ? ($credential->portail_normalisation_robot ?: 'test') : null;
        $portail = $donnees['portail_normalisation_robot'] ?? ($credential->portail_normalisation_robot ?: 'test');
        $purger = $portail === 'production' && $avant !== 'production';

        // Passer le robot en production purge les données de test, comme la
        // clé réelle de l'API : le mot de passe se confirme dans la page.
        if ($purger && ! Hash::check((string) ($donnees['mot_de_passe'] ?? ''), Auth::user()->password)) {
            return back()->with('error', '❌ Passage en production : saisissez votre mot de passe (les factures, écritures et mouvements de test seront supprimés). Rien n\'a changé.');
        }

        $credential->route_normalisation = 'robot';
        $credential->portail_normalisation_robot = $portail;
        if (\App\Support\Structure::aColonne('fne_credentials', 'mode_normalisation_robot')) {
            $credential->mode_normalisation_robot = $donnees['mode_normalisation_robot'] ?? ($credential->mode_normalisation_robot ?: 'sauvegarder');
        }

        if ($purger) {
            self::purgerLesDonneesDeTest($entreprise, fn () => $credential->save());
            Log::warning("[FNE] Robot passé en PRODUCTION et données de test purgées pour l'entreprise #{$entreprise->id} par l'utilisateur #" . Auth::id());
        } else {
            $credential->save();
        }

        $mode = ($credential->mode_normalisation_robot ?? 'sauvegarder') === 'generer' ? 'normalise directement' : 'enregistre seulement (sans certifier)';

        return back()->with('success', '« ' . $entreprise->nom . ' » : normalisation par le robot, sur le portail '
            . ($portail === 'production' ? 'de PRODUCTION' : 'de TEST') . ' ; le robot ' . $mode . '. La normalisation par l\'API est coupée.'
            . ($purger ? ' Les données de test ont été supprimées.' : ''));
    }

    public function basculerTelechargement(Request $request, Entreprise $entreprise): RedirectResponse
    {
        $request->validate(['telechargement_actif' => ['required', 'in:0,1']]);

        $credential = FneCredential::firstOrNew(['entreprise_id' => $entreprise->id]);
        $actif = $request->input('telechargement_actif') === '1';

        if ($actif && (blank($credential->ncc_associe) || blank($credential->acces_mot_de_passe))) {
            return back()->with('error', 'Activation impossible : le NCC et le mot de passe FNE doivent être renseignés.');
        }

        $credential->telechargement_actif = $actif;
        $credential->save();

        if ($actif) {
            try {
                $inscrit = \App\Modules\Admin\Services\IdentifiantsScraperService::apresAccesFourni(
                    $entreprise, $credential->ncc_associe, $credential->acces_mot_de_passe
                );
                if (!$inscrit) {
                    throw new \RuntimeException('Impossible d’inscrire les identifiants dans le magasin du scraper.');
                }
            } catch (\Throwable $e) {
                $credential->telechargement_actif = false;
                $credential->save();
                Log::error('[FNE] Échec activation téléchargement entreprise #' . $entreprise->id . ' : ' . $e->getMessage());
                return back()->with('error', 'Le lancement a échoué. Autorisation désactivée ; consultez laravel.log.');
            }
        } else {
            \App\Modules\Admin\Services\IdentifiantsScraperService::retirer((string) $credential->ncc_associe);
            // Sans téléchargement, pas de robot : la normalisation revient à l'API (01/12/2026).
            if (\App\Support\Structure::aColonne('fne_credentials', 'route_normalisation') && $credential->route_normalisation === 'robot') {
                $credential->route_normalisation = 'api';
                $credential->save();
            }
        }

        Log::notice('[FNE] Téléchargement ' . ($actif ? 'activé' : 'désactivé') . ' pour entreprise #' . $entreprise->id . ' par superadmin #' . Auth::id());
        return back()->with('success', 'Téléchargement FNE ' . ($actif ? 'activé' : 'désactivé') . ' pour « ' . $entreprise->nom . ' ».');
    }

    /**
     * Reporter l'option de timbre de quittance de l'espace FNE de l'entreprise.
     *
     * **Ce réglage vivait dans les paramètres de l'entreprise, sous une
     * étiquette « informatif » qui promettait qu'il ne changeait aucun
     * montant.** C'était faux. Il décide si le droit de timbre — barème de
     * l'article 873 du CGI — est réclamé au client sur les règlements en
     * espèces : il entre dans le net à payer imprimé sur la facture, dans le
     * débit du compte client et dans la dette envers l'État. Coché à tort, il
     * faisait payer au client un droit que la plateforme ne retenait pas.
     *
     * Il rejoint donc la configuration de la plateforme, qui appartient au
     * superadministrateur — comme les clés. L'entreprise ne fournit que des
     * informations ; c'est le superadministrateur qui les reporte, au moment
     * où il configure la clé et où il a l'espace FNE sous les yeux.
     *
     * L'API ne communique pas ce réglage : il ne peut être que constaté.
     */
    public function basculerTimbre(Request $request, Entreprise $entreprise): RedirectResponse
    {
        $request->validate(['timbre_quittance' => ['required', 'in:0,1']]);

        $actif = $request->input('timbre_quittance') === '1';

        $entreprise->update(['timbre_quittance' => $actif]);

        return back()->with('success', sprintf(
            'Timbre de quittance %s pour %s.',
            $actif ? 'activé' : 'désactivé',
            $entreprise->nom
        ));
    }
}
