<?php

namespace App\Modules\Authentification\Controleurs;

use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Laravel\Socialite\Facades\Socialite;
use App\Modules\Admin\Services\TrousseauEntrepriseService;

class GoogleAuthControleur
{
    /**
     * Rediriger vers Google pour l'authentification.
     */
    public function rediriger(Request $request): RedirectResponse
    {
        $offre = (string) $request->query('offre', '');
        if ($offre !== '' && array_key_exists($offre, \App\Modules\Admin\Regles\Abonnements::offres())) {
            session(['inscription_offre' => $offre]);
        }

        return Socialite::driver('google')->redirect();
    }

    /**
     * Traiter le retour de Google (callback).
     */
    public function callback(): RedirectResponse
    {
        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (\Exception $e) {
            return redirect()->route('connexion')
                ->withErrors(['connexion_erreur' => 'Authentification Google échouée. Veuillez réessayer.']);
        }

        // 1. Chercher un utilisateur existant avec cet email
        $utilisateur = Utilisateur::where('email', $googleUser->getEmail())->first();

        if ($utilisateur) {
            session()->forget('inscription_offre');
            // ── Connexion directe ──────────────────────────────────────────
            // **Jamais pour un superadministrateur** (17/12/2026). Le compte qui
            // voit toutes les entreprises ne s'ouvre que par son mot de passe :
            // par Google, il héritait de la sécurité d'un compte Gmail, et
            // « se souvenir de moi » était forcé.
            if ($utilisateur->estSuperAdmin()) {
                return redirect()->route('connexion')
                    ->withErrors(['connexion_erreur' => 'La connexion avec Google n\'est pas ouverte à ce compte. Connectez-vous avec votre adresse et votre mot de passe.']);
            }
            if ($utilisateur->statut === 'en_attente') {
                return redirect()->route('connexion')
                    ->withErrors(['connexion_erreur' => 'Votre inscription est en attente de validation par notre équipe.']);
            }
            if ($utilisateur->statut !== 'actif') {
                return redirect()->route('connexion')
                    ->withErrors(['connexion_erreur' => 'Votre compte est désactivé. Veuillez contacter le service client.']);
            }

            Auth::login($utilisateur, true);
            request()->session()->regenerate();

            return $this->redirigerSelonRole($utilisateur);
        }

        // 2. Nouveau compte : on demande d'abord le nom de l'entreprise ─────
        //
        // Rien n'est créé tant que le nom n'est pas connu (propriétaire,
        // 17/12/2026). Avant, l'entreprise naissait sous un nom provisoire
        // « [PENDING_ONBOARDING] », qui partait tel quel dans l'alerte au
        // superadministrateur et dans le courriel d'ouverture. L'identité
        // Google est gardée en session, côté serveur, le temps de l'étape.
        session([self::SESSION => [
            'email'   => (string) $googleUser->getEmail(),
            'nom'     => (string) ($googleUser->getName() ?? ''),
            'avatar'  => $googleUser->getAvatar(),
            'expire'  => now()->addMinutes(self::DUREE_ETAPE_MINUTES)->timestamp,
        ]]);

        return redirect()->route('inscription.google.entreprise');
    }

    /** Clé de session de l'identité Google en attente du nom d'entreprise. */
    public const SESSION = 'inscription_google';

    /** Délai pour donner le nom après le retour de Google. */
    public const DUREE_ETAPE_MINUTES = 30;

    /** L'identité Google en attente, ou null si absente ou expirée. */
    private function identiteEnAttente(): ?array
    {
        $identite = session(self::SESSION);
        if (! is_array($identite) || blank($identite['email'] ?? null) || ($identite['expire'] ?? 0) < now()->timestamp) {
            session()->forget(self::SESSION);

            return null;
        }

        return $identite;
    }

    /**
     * Étape « Nom de votre entreprise » de l'inscription par Google.
     */
    public function afficherEntreprise(): View|RedirectResponse
    {
        $identite = $this->identiteEnAttente();
        if (! $identite) {
            return $this->sessionExpiree();
        }

        return view('authentification::inscription_google', [
            'prenom'        => explode(' ', trim($identite['nom']), 2)[0] ?? '',
            'email'         => $identite['email'],
            'nomEntreprise' => $identite['nom_entreprise'] ?? '',
        ]);
    }

    /**
     * Étape 1 : le nom de l'entreprise. Rien n'est encore créé ; le nom est
     * gardé avec l'identité Google et l'on passe au choix du pack, comme dans
     * le parcours d'inscription par étapes (propriétaire, 17/12/2026).
     */
    public function enregistrerEntreprise(Request $request): RedirectResponse
    {
        $identite = $this->identiteEnAttente();
        if (! $identite) {
            return $this->sessionExpiree();
        }

        $nomEntreprise = preg_replace('/\s+/u', ' ', trim((string) $request->input('nom_entreprise')));
        $request->merge(['nom_entreprise' => $nomEntreprise]);
        $request->validate([
            'nom_entreprise' => ['required', 'string', 'max:150'],
            'conditions'     => ['accepted'],
        ], [
            'nom_entreprise.required' => 'Le nom de votre entreprise est obligatoire.',
            'nom_entreprise.max'      => 'Le nom de votre entreprise ne doit pas dépasser 150 caractères.',
            'conditions.accepted'     => 'Vous devez accepter les conditions d\'utilisation.',
        ]);

        if ($nomEntreprise === Entreprise::NOM_PROVISOIRE || Entreprise::nomDejaPris($nomEntreprise)) {
            return back()->withInput()->withErrors([
                'nom_entreprise' => self::NOM_DEJA_PRIS,
            ]);
        }

        session([self::SESSION => array_merge($identite, [
            'nom_entreprise'          => $nomEntreprise,
            'conditions_acceptees_le' => now()->toIso8601String(),
        ])]);

        return redirect()->route('inscription.google.pack');
    }

    /**
     * Étape 2 : le choix du pack, le même que dans le formulaire d'inscription.
     */
    public function afficherPack(): View|RedirectResponse
    {
        $identite = $this->identiteEnAttente();
        if (! $identite) {
            return $this->sessionExpiree();
        }
        if (blank($identite['nom_entreprise'] ?? null)) {
            return redirect()->route('inscription.google.entreprise');
        }

        return view('authentification::inscription_google_pack', [
            'nomEntreprise' => $identite['nom_entreprise'],
            'email'         => $identite['email'],
            'offres'        => \App\Modules\Admin\Regles\Abonnements::offres(),
            'offreChoisie'  => old('offre', session('inscription_offre')),
        ]);
    }

    /**
     * Étape 2, envoi : l'entreprise et son administrateur sont créés (en
     * attente), puis le titulaire et le superadministrateur sont prévenus.
     */
    public function enregistrerPack(Request $request): RedirectResponse
    {
        $identite = $this->identiteEnAttente();
        if (! $identite) {
            return $this->sessionExpiree();
        }
        $nomEntreprise = (string) ($identite['nom_entreprise'] ?? '');
        if ($nomEntreprise === '') {
            return redirect()->route('inscription.google.entreprise');
        }

        $offres = \App\Modules\Admin\Regles\Abonnements::offres();
        $request->validate([
            'offre' => ['required', 'string', \Illuminate\Validation\Rule::in(array_keys($offres))],
            'mois'  => ['nullable', 'integer', \Illuminate\Validation\Rule::in(\App\Modules\Admin\Regles\Abonnements::DUREES_MOIS)],
        ], [
            'offre.required' => 'Choisissez votre pack.',
            'offre.in'       => 'Choisissez un pack dans la liste proposée.',
        ]);
        $offreDemandee = (string) $request->input('offre');
        $detailsOffre  = $offres[$offreDemandee];
        $mois = $detailsOffre['prix'] ? (int) ($request->input('mois') ?: 1) : null;

        // Le même compte Google a pu finir l'inscription dans un autre onglet.
        if (Utilisateur::where('email', $identite['email'])->exists()) {
            session()->forget([self::SESSION, 'inscription_offre']);

            return redirect()->route('connexion')
                ->with('inscription_en_attente', 'Votre demande d\'inscription a déjà été reçue. Votre espace sera accessible après validation par notre équipe.');
        }

        $parties = explode(' ', trim($identite['nom']), 2);
        $prenom  = ($parties[0] ?? '') !== '' ? $parties[0] : 'Utilisateur';
        $nom     = $parties[1] ?? 'Selflow';

        DB::beginTransaction();
        try {
            // Le nom a pu être pris entre les deux étapes.
            if (Entreprise::query()->where('nom_normalise', mb_strtolower($nomEntreprise, 'UTF-8'))->lockForUpdate()->exists()
                || Entreprise::nomDejaPris($nomEntreprise)) {
                DB::rollBack();

                return redirect()->route('inscription.google.entreprise')->withErrors([
                    'nom_entreprise' => self::NOM_DEJA_PRIS,
                ]);
            }

            $entreprise = Entreprise::create([
                // Normalisation automatique décochée par défaut (16/10/2026).
                ...Entreprise::REGLAGES_DE_DEPART,
                'nom'                 => $nomEntreprise,
                'email'               => $identite['email'],
                'gerant_nom'          => strtoupper($nom),
                'gerant_prenom'       => $prenom,
                'modules_actifs'      => ['principal', 'ventes', 'achats', 'stock', 'production', 'comptabilite', 'points_de_vente', 'personnel', 'b2b', 'fne'],
                'secteur_activite'    => [],
                'quota_points_de_vente' => (int) ($detailsOffre['points_de_vente'] ?? \App\Modules\Admin\Regles\Abonnements::QUOTA_PAR_DEFAUT),
                'plan_abonnement'     => \App\Modules\Admin\Regles\Abonnements::A_CHOISIR,
                'statut'              => 'en_attente',
            ]);
            // `statut` est volontairement hors `$fillable` : l'état de validation
            // ne doit jamais être fourni par un formulaire d'entreprise.
            $entreprise->forceFill(['statut' => 'en_attente'])->save();
            $entreprise->forceFill([
                'quota_points_de_vente' => $detailsOffre['points_de_vente'] ?? \App\Modules\Admin\Regles\Abonnements::QUOTA_PAR_DEFAUT,
                'quota_utilisateurs' => $detailsOffre['utilisateurs'] ?? \App\Modules\Admin\Regles\Abonnements::QUOTA_PAR_DEFAUT,
                'abonnement_demande' => $offreDemandee,
                'abonnement_demande_le' => now(),
            ] + (\App\Support\Structure::aColonne('entreprises', 'abonnement_demande_mois')
                ? ['abonnement_demande_mois' => $mois ?: 1] : []))->save();

            // Sans plan comptable ni journal, la premiere vente s'impute sur des
            // comptes inventes a la volee. L'entreprise recoit donc de quoi
            // travailler des le premier jour ; ce qui ne lui sert pas, elle
            // l'archivera.
            TrousseauEntrepriseService::doter($entreprise);

            $utilisateur = Utilisateur::create([
                'entreprise_id'         => $entreprise->id,
                'nom'                   => strtoupper($nom),
                'prenom'                => $prenom,
                'email'                 => $identite['email'],
                'password'              => Hash::make(Str::random(32)), // mdp aléatoire — compte Google
                'role'                  => 'admin',
                'statut'                => 'en_attente',
                'doit_changer_password' => false,
                'avatar_path'           => $identite['avatar'] ?? null,
            ]);

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            // Le détail technique va au journal, pas à l'écran : le message
            // SQL montrait au visiteur le nom de la base et la requête
            // (17/12/2026).
            \Illuminate\Support\Facades\Log::error('Inscription Google impossible : ' . $e->getMessage(), [
                'email' => $identite['email'],
            ]);

            return back()->withInput()->withErrors([
                'inscription_erreur' => 'Impossible de créer votre compte pour le moment. Réessayez dans quelques minutes ou contactez le service client.',
            ]);
        }

        session()->forget([self::SESSION, 'inscription_offre']);

        // Premier courriel du titulaire : demande prise en compte, en cours
        // de validation.
        \App\Mail\EnvoiCourriel::envoyer($utilisateur->email, new \App\Mail\InscriptionRecue($utilisateur, true));

        try {
            \App\Modules\Admin\Services\AlerteSuperadminService::alerter(
                \App\Modules\Admin\Services\AlerteSuperadminService::CREATION_ENTREPRISE,
                'Nouvelle inscription à valider : ' . $entreprise->nom,
                \App\Mail\InscriptionRecue::resumePourSuperadmin($entreprise, $utilisateur, 'avec Google'),
                ['adresse' => route('superadmin.entreprises'), 'libelle' => 'Voir les inscriptions à valider']
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Alerte inscription Google non envoyée : ' . $e->getMessage());
        }

        return redirect()->route('connexion')
            ->with('inscription_en_attente', 'La demande d\'inscription de « ' . $entreprise->nom . ' » est prise en compte et en cours de validation par notre équipe. Un courriel de confirmation vient de vous être envoyé.');
    }

    private const NOM_DEJA_PRIS = 'Une entreprise portant ce nom existe déjà. Vérifiez le nom saisi ou ajoutez un complément (ville, forme juridique).';

    private function sessionExpiree(): RedirectResponse
    {
        return redirect()->route('inscription')
            ->withErrors(['inscription_erreur' => 'Votre session d\'inscription avec Google a expiré. Recommencez avec le bouton Google.']);
    }

    /**
     * Rediriger selon le rôle.
     */
    private function redirigerSelonRole(Utilisateur $utilisateur): RedirectResponse
    {
        return match ($utilisateur->role) {
            'superadmin' => redirect()->route('superadmin.tableau_de_bord'),
            'admin'      => redirect()->route('admin.tableau_de_bord'),
            'caissier'   => redirect()->to(\App\Modules\Authentification\Regles\Habilitations::accueil($utilisateur)),
            default      => redirect()->route('connexion'),
        };
    }
}
