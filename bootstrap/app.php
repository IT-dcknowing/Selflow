<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role'            => \App\Modules\Authentification\Middleware\VerifierRole::class,
            // L'offre et les modules : l'administrateur, jamais un délégué (17/12/2026).
            'admin.titulaire' => \App\Modules\Authentification\Middleware\ReserveeALAdministrateur::class,
            'apercu.readonly' => \App\Modules\Authentification\Middleware\ApercuLectureSeule::class,
            'caissier.acces'  => \App\Modules\Authentification\Middleware\VerifierAccesCaissier::class,
            'habilitation'    => \App\Modules\Authentification\Middleware\VerifierHabilitationRoute::class,
            'auth.api'        => \App\Modules\Authentification\Middleware\AuthentificationApiParJeton::class,
            'periode'         => \App\Modules\Authentification\Middleware\GestionPeriode::class,
            'modules'         => \App\Modules\Authentification\Middleware\VerifierModulesActifs::class,
            'forcer.mdp'      => \App\Modules\Authentification\Middleware\ForcerChangementMotDePasse::class,
            'hub.token'       => \App\Modules\Authentification\Middleware\VerifierJetonHub::class,
            'verify.hub.token'   => \App\Http\Middleware\VerifyHubToken::class,
            'inscription.complete' => \App\Modules\Authentification\Middleware\VerifierInscriptionComplete::class,
            'abonnement.actif' => \App\Modules\Authentification\Middleware\VerifierAbonnementActif::class,
            // Une pièce ne se transforme qu'une fois à la fois (26/10/2026).
            'piece.unique' => \App\Http\Middleware\UnTraitementParPiece::class,
            'piece.du_site' => \App\Http\Middleware\PieceDuSiteAffecte::class,
            // Les écrans comptables ne s'ouvrent qu'à qui a demandé la
            // comptabilité, ou à qui le superadministrateur l'a accordée.
            'comptabilite'    => \App\Modules\Authentification\Middleware\VerifierComptabiliteOuverte::class,
        ]);


        // **Le groupe `api` n'existait pas.** Les modules posent leurs routes
        // avec `Route::middleware('api')`, mais `withRouting()` n'ayant pas de
        // volet `api`, le groupe n'était jamais défini : les cinquante et une
        // routes d'API n'avaient donc **aucune limite de débit**, et
        // l'authentification par jeton pouvait être éprouvée sans compter.
        $middleware->group('api', [
            'throttle:api',
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
        ]);

        // IP bloquée (16/10/2026) : 403 avant tout le reste, sur les deux groupes.
        $middleware->prependToGroup('web', \App\Http\Middleware\BloquerIpInterdite::class);
        $middleware->prependToGroup('api', \App\Http\Middleware\BloquerIpInterdite::class);

        // Mise hors ligne par le superadministrateur (16/10/2026) : avant tout
        // le reste, et sur les deux groupes — une API ouverte pendant une
        // attaque laisserait la porte de derrière ouverte.
        $middleware->appendToGroup('web', \App\Http\Middleware\BloquerSiHorsLigne::class);
        $middleware->appendToGroup('api', \App\Http\Middleware\BloquerSiHorsLigne::class);

        // Selflow sur mesure (23/11/2026) : l'adresse désigne l'entreprise.
        $middleware->appendToGroup('web', \App\Http\Middleware\ReconnaitreEspaceSurMesure::class);

        // Traçabilité du trafic (16/10/2026) : en dernier, après la réponse.
        $middleware->appendToGroup('web', \App\Http\Middleware\JournaliserVisite::class);

        // Les écrans ordinaires : large, mais borné. Une boucle dans une page
        // ne doit pas pouvoir occuper le serveur à elle seule.
        $middleware->appendToGroup('web', 'throttle:web');

        // En-têtes de sécurité HTTP sur toutes les réponses web (Section 17.11)
        $middleware->appendToGroup('web', \App\Http\Middleware\AjouterEntetesSecurite::class);

        // Tableaux sans rechargement (22/12/2026) : le contenu nu d'un tableau ne
        // se garde jamais en mémoire à la place de la page.
        $middleware->appendToGroup('web', \App\Http\Middleware\EntetesDesTableaux::class);

        // Vérifier si l'entreprise rattachée est active ou bloquée
        $middleware->appendToGroup('web', \App\Http\Middleware\VerifierEntrepriseActive::class);

        // Le site de travail : un membre affecté reste sur son site, et le
        // site actif appartient à l'entreprise (19/10/2026).
        $middleware->appendToGroup('web', \App\Http\Middleware\ImposerLeSiteDeTravail::class);

        // Forcer le changement de mot de passe à la 1ère connexion (Section 13)
        $middleware->appendToGroup('web', \App\Modules\Authentification\Middleware\ForcerChangementMotDePasse::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\BoutonRetourCga::class);

        // Les conditions d'utilisation ne bloquent plus l'accès (30/11/2026,
        // propriétaire) : un message dans l'application les annonce
        // (gabarit `application`). `ImposerLesConditions` n'est plus branché.

        $middleware->redirectTo(function (Request $request) {
            if ($request->is('api/*')) {
                abort(response()->json([
                    'statut'  => 'erreur',
                    'message' => 'Non authentifié.'
                ], 401));
            }
            return route('connexion');
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );

        $exceptions->render(function (\Throwable $e, Request $request) {
            if ($request->is('api/*') || ! \App\Exceptions\Panne::estUne($e)) {
                return null;
            }

            // **L'utilisateur ne voit plus l'erreur** (décision du 15/10/2026) :
            // une page « en maintenance », la référence et les contacts de
            // l'assistance. Le détail va au superadministrateur, dans le
            // registre des pannes. La trace de Laravel ne reste qu'au poste
            // du développeur, ou au superadministrateur quand le débogage est
            // allumé.
            $panne = \App\Modules\Admin\Modeles\PanneConsignee::consigner($e, $request);

            $traceAutorisee = config('app.debug') && (
                app()->environment('local', 'testing')
                || (bool) $request->user()?->estSuperAdmin()
            );
            if ($traceAutorisee) {
                return null;
            }

            // Une alerte aux destinataires configurés (courriel + WhatsApp),
            // sans jamais bloquer la page. Les adresses ne sont plus en dur :
            // elles se règlent dans Pannes & assistance (16/10/2026).
            try {
                $corps  = 'Référence : ' . \App\Exceptions\Panne::reference($e) . "\n";
                $corps .= 'URL : ' . $request->fullUrl() . "\n";
                $corps .= 'Erreur : ' . $e->getMessage() . "\n";
                $corps .= 'Fichier : ' . $e->getFile() . ':' . $e->getLine() . "\n\n";
                $corps .= 'Le détail est au registre des pannes du superadministrateur.';

                \App\Modules\Admin\Services\AlerteSuperadminService::alerter(
                    \App\Modules\Admin\Services\AlerteSuperadminService::PANNE,
                    'Panne détectée en production',
                    $corps
                );
            } catch (\Throwable $mailError) {
                // L'envoi peut échouer (SMTP non configuré) : la page s'affiche quand même.
            }

            return response()->view('errors.500', [
                'reference' => \App\Exceptions\Panne::reference($e),
                'assistance' => [
                    'email'     => \App\Modules\Admin\Modeles\ParametrePlateforme::lire(\App\Modules\Admin\Modeles\ParametrePlateforme::ASSISTANCE_EMAIL),
                    'telephone' => \App\Modules\Admin\Modeles\ParametrePlateforme::lire(\App\Modules\Admin\Modeles\ParametrePlateforme::ASSISTANCE_TELEPHONE),
                ],
            ], 500);
        });
    })->create();
