<?php

namespace App\Modules\Authentification\Controleurs;

use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use App\Modules\Admin\Services\AccesFneService;
use App\Modules\Admin\Services\TrousseauEntrepriseService;

class InscriptionControleur
{
    /** Afficher le formulaire d'inscription. */
    public function afficher(): View
    {
        // La liste des domaines n'est plus transmise : l'étape qui les cochait
        // est partie, le parcours de configuration s'en charge.
        return view('authentification::inscription', [
            'offres' => \App\Modules\Admin\Regles\Abonnements::offres(),
        ]);
    }

    /** Traiter la soumission du formulaire d'inscription. */
    public function inscrire(Request $request): RedirectResponse
    {
        // Deux étapes seulement bloquent la création : l'entreprise a besoin
        // d'un nom, et il lui faut un responsable qui puisse se connecter.
        // Tout le reste se renseigne aussi bien une fois dans l'application —
        // un formulaire de vingt champs se remplit mal, ou pas. Rien n'est
        // oublié pour autant : `estInscriptionComplete()` le signale, et le
        // garde `inscription.complete` retient ventes et achats tant que la
        // situation fiscale manque.
        //
        // Le NCC se met en majuscules **avant** la règle. Le champ s'affiche
        // en majuscules (text-transform) : qui tapait « 2603210a » voyait
        // « 2603210A » à l'écran, et se faisait refuser au motif que ce n'était
        // pas « 7 chiffres ou lettres suivis d'une lettre ». Les paramètres le
        // faisaient déjà ; l'inscription l'avait oublié (recette du 08/10/2026).
        foreach (['ncc', 'fne_ncc'] as $champNcc) {
            if ($request->filled($champNcc)) {
                $request->merge([$champNcc => strtoupper(preg_replace('/\s+/', '', (string) $request->input($champNcc)))]);
            }
        }

        // Un nom d'entreprise doit identifier une seule entité sur la plateforme.
        // Normaliser les espaces extérieurs et comparer sans tenir compte de la casse
        // évite de contourner la règle avec « ACME », « Acme » ou « ACME  ».
        $nomEntreprise = preg_replace('/\s+/u', ' ', trim((string) $request->input('nom_entreprise')));
        $request->merge(['nom_entreprise' => $nomEntreprise]);
        $nomNormalise = mb_strtolower($nomEntreprise, 'UTF-8');
        $nomDejaUtilise = Entreprise::query()
            ->where(fn ($q) => $q->where('nom_normalise', $nomNormalise)
                ->orWhereRaw('LOWER(TRIM(nom)) = ?', [$nomNormalise]))
            ->exists();

        if ($nomDejaUtilise) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'nom_entreprise' => 'Une entreprise portant ce nom existe déjà. Vérifiez le nom saisi avant de créer un nouvel espace.',
            ]);
        }

        // ── L'étape 3 est facultative : elle ne bloque jamais la création ──
        //
        // Qui cochait « J'ai déjà un compte FNE », tapait un bout de NCC puis
        // cliquait « Créer mon compte » se voyait refuser l'inscription au
        // motif que « le NCC doit comporter exactement 8 caractères » : une
        // étape annoncée facultative empêchait d'ouvrir l'espace (retour de
        // production du 15/10/2026). Une donnée fiscale mal formée est donc
        // écartée, l'entreprise créée, et l'utilisateur prévenu qu'il la
        // reprendra depuis ses paramètres. Seule la normalisation en a besoin.
        $ecartees = \App\Modules\Admin\Services\DonneesFiscalesFacultatives::ecarterLesInvalides($request);

        $request->validate([
            'nom_entreprise'      => ['required', 'string', 'max:150'],
            'offre'               => ['required', 'string', Rule::in(array_keys(\App\Modules\Admin\Regles\Abonnements::offres()))],
            'mois'                => ['nullable', 'integer', Rule::in(\App\Modules\Admin\Regles\Abonnements::DUREES_MOIS)],
            // La liste vivait ici, et n'était pas celle des autres écrans :
            // elle omettait TCE et RME. Voir Entreprise::REGIMES_IMPOSITION.
            'regime_imposition'   => ['nullable', 'string', Rule::in(Entreprise::regimesAcceptesPour())],
            'nom'                 => ['required', 'string', 'max:100'],
            'prenom'              => ['required', 'string', 'max:100'],
            'email'               => ['required', 'string', 'email', 'max:191', 'unique:utilisateurs,email'],
            'password'            => ['required', 'string', 'min:8', 'confirmed'],
            'conditions'          => ['accepted'],
            // Optionnels
            'adresse'             => ['nullable', 'string', 'max:255'],
            'telephone'           => ['nullable', 'string', 'max:30'],
            'rccm'                => ['nullable', 'string', 'max:100'],
            'compte_contribuable' => ['nullable', 'string', 'max:100'],
            // La forme juridique a quitté le formulaire : on demandait quatre
            // choses pour créer une entreprise dont une seule est
            // indispensable. Elle se renseigne depuis les paramètres, avec le
            // reste de l'identité légale.
            'centre_impots'       => ['nullable', 'string', 'max:100'],
            'ncc'                 => ['nullable', 'string', 'size:8', 'regex:/^[A-Z0-9]{7}[A-Z]$/'],

            // ── L'étape « facture normalisée » ──
            //
            // L'entreprise déclare si elle a déjà un compte FNE. Si oui, son
            // NCC et le mot de passe de son espace suffisent : tout le reste
            // est déjà chez la DGI, et le lui faire ressaisir ne ferait
            // qu'introduire des écarts. Si non, on relève ce qu'il faut pour
            // lui en ouvrir un.
            //
            // Le mot de passe est chiffré au repos et n'est jamais rendu à
            // l'écran. Voir AccesFneService.
            'possede_compte_fne'  => ['nullable', 'in:0,1'],
            'fne_ncc'             => ['nullable', 'string', 'size:8', 'regex:/^[A-Z0-9]{7}[A-Z]$/'],
            'fne_mot_de_passe'    => ['nullable', 'string', 'max:255'],
            // Le domaine ne se coche plus ici. Il se choisit à la première
            // étape du parcours de configuration, avec les métiers qui en
            // découlent, leurs rayons et leurs articles. Deux écrans posaient
            // la même question sans se parler : on pouvait déclarer « Santé »
            // à l'inscription et souscrire « Boulangerie » ensuite.
            'fonction_gerant'     => ['nullable', 'string', 'max:100'],
        ], [
            'nom_entreprise.required'    => 'Le nom de votre entreprise est obligatoire.',
            'regime_imposition.in'       => 'Régime invalide. Choisissez-en un dans la liste proposée.',
            'fne_ncc.size'               => 'Le NCC doit comporter exactement 8 caractères.',
            'fne_ncc.regex'              => 'Le NCC doit être composé de 7 chiffres ou lettres suivis d\'une lettre.',
            'ncc.size'                   => 'Le NCC doit comporter exactement 8 caractères.',
            'ncc.regex'                  => 'Le NCC doit être composé de 7 chiffres ou lettres suivis d\'une lettre.',
            'nom.required'               => 'Votre nom est obligatoire.',
            'prenom.required'            => 'Votre prénom est obligatoire.',
            'email.required'             => 'L\'adresse email est obligatoire.',
            'email.email'                => 'L\'adresse email n\'est pas valide.',
            'email.unique'               => 'Cette adresse email est déjà utilisée.',
            'password.required'          => 'Le mot de passe est obligatoire.',
            'password.min'               => 'Le mot de passe doit contenir au moins 8 caractères.',
            'password.confirmed'         => 'La confirmation du mot de passe ne correspond pas.',
            'conditions.accepted'        => 'Vous devez accepter les conditions d\'utilisation.',
        ]);

        DB::beginTransaction();
        try {
            // Recontrôle dans la transaction pour réduire le risque de deux
            // inscriptions simultanées portant le même nom.
            $doublonConcurrent = Entreprise::query()
                ->where(fn ($q) => $q->where('nom_normalise', $nomNormalise)
                ->orWhereRaw('LOWER(TRIM(nom)) = ?', [$nomNormalise]))
                ->lockForUpdate()
                ->exists();

            if ($doublonConcurrent) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'nom_entreprise' => 'Une entreprise portant ce nom existe déjà. Aucun nouvel espace n’a été créé.',
                ]);
            }

            // 1. Créer l'entreprise avec tous les champs
            $entreprise = Entreprise::create([
                // Normalisation automatique décochée par défaut (16/10/2026).
                ...Entreprise::REGLAGES_DE_DEPART,
                'nom'                 => trim($request->nom_entreprise),
                'email'               => trim($request->email),
                'telephone'           => trim($request->telephone ?? ''),
                'adresse'             => trim($request->adresse ?? ''),
                'rccm'                => trim($request->rccm ?? ''),
                'compte_contribuable' => trim($request->compte_contribuable ?? ''),
                'regime_imposition'   => $request->input('regime_imposition') ?: 'TEE',
                'ncc'                 => $request->filled('fne_ncc')
                    ? strtoupper(trim($request->fne_ncc))
                    : ($request->filled('ncc') ? strtoupper(trim($request->ncc)) : null),
                'centre_impots'       => trim($request->centre_impots ?? ''),
                // `secteur_activite` n'est plus écrit ici : la colonne se
                // remplit au parcours, dès le domaine choisi. Y poser un
                // tableau vide serait sans effet aujourd'hui, mais la ligne
                // survivrait au prochain écran qui la renseignerait avant.
                //
                // Tant qu'elle est vide, l'entreprise est « inscription
                // incomplète » et la bannière renvoie au parcours.
                // Trois états : la question peut n'avoir pas encore été posée,
                // l'étape étant facultative.
                'possede_compte_fne'  => $request->filled('possede_compte_fne')
                    ? $request->input('possede_compte_fne') === '1'
                    : null,
                'gerant_nom'          => trim($request->nom),
                'gerant_prenom'       => trim($request->prenom),
                'gerant_fonction'     => trim($request->fonction_gerant ?? ''),
                'modules_actifs'      => ['principal', 'ventes', 'achats', 'stock', 'production', 'comptabilite', 'points_de_vente', 'personnel', 'b2b', 'fne'],
                'statut'              => 'en_attente',
                // Le pack est choisi avant l'envoi de la demande. Il reste
                // en attente de validation/paiement par l'équipe ; les quotas
                // demandés sont néanmoins connus dès la création.
                'quota_points_de_vente' => (int) (\App\Modules\Admin\Regles\Abonnements::offres()[$request->offre]['points_de_vente'] ?? \App\Modules\Admin\Regles\Abonnements::QUOTA_PAR_DEFAUT),
                'plan_abonnement'     => \App\Modules\Admin\Regles\Abonnements::A_CHOISIR,
            ]);
            // `statut` est volontairement hors `$fillable` : l'état de validation
            // ne doit jamais être fourni par un formulaire d'entreprise.
            $entreprise->forceFill(['statut' => 'en_attente'])->save();
            $offreChoisie = \App\Modules\Admin\Regles\Abonnements::offres()[$request->offre];
            $entreprise->forceFill([
                'quota_utilisateurs' => $offreChoisie['utilisateurs'] ?? \App\Modules\Admin\Regles\Abonnements::QUOTA_PAR_DEFAUT,
                'abonnement_demande' => $request->offre,
                'abonnement_demande_le' => now(),
            ] + (\App\Support\Structure::aColonne('entreprises', 'abonnement_demande_mois')
                ? ['abonnement_demande_mois' => (int) ($request->input('mois') ?: 1)] : []))->save();

            // Sans plan comptable ni journal, la premiere vente s'impute sur des
            // comptes inventes a la volee. L'entreprise recoit donc de quoi
            // travailler des le premier jour ; ce qui ne lui sert pas, elle
            // l'archivera.
            TrousseauEntrepriseService::doter($entreprise);

            // L'acces a l'espace FNE, si l'entreprise en a deja un. Chiffre au
            // repos, jamais rendu a l'ecran, efface une fois le parametrage
            // releve : c'est un acces a un service de l'Etat, pas un reglage.
            AccesFneService::enregistrer(
                $entreprise,
                $request->fne_ncc ?: ($request->input('possede_compte_fne') === '1' ? $request->input('ncc') : null),
                $request->fne_mot_de_passe
            );

            // 2. Créer l'utilisateur admin principal
            $utilisateur = Utilisateur::create([
                'entreprise_id'         => $entreprise->id,
                'nom'                   => trim($request->nom),
                'prenom'                => trim($request->prenom),
                'email'                 => trim($request->email),
                'password'              => Hash::make($request->password),
                'role'                  => 'admin',
                'fonction'              => trim($request->fonction_gerant ?? ''),
                'statut'                => 'en_attente',
                'doit_changer_password' => false,
            ]);

            DB::commit();

            // Premier courriel du titulaire : demande reçue, en cours de
            // validation (17/12/2026). Un échec d'envoi ne défait pas
            // l'inscription : EnvoiCourriel le journalise.
            \App\Mail\EnvoiCourriel::envoyer($utilisateur->email, new \App\Mail\InscriptionRecue($utilisateur, false));

            // Alerte au superadministrateur : une entreprise vient de s'inscrire
            // (16/10/2026). Enveloppée : une alerte qui échoue ne gâche pas une
            // inscription réussie.
            try {
                \App\Modules\Admin\Services\AlerteSuperadminService::alerter(
                    \App\Modules\Admin\Services\AlerteSuperadminService::CREATION_ENTREPRISE,
                    'Nouvelle inscription à valider : ' . $entreprise->nom,
                    "Entreprise : {$entreprise->nom}\n"
                    . 'Administrateur : ' . trim(($utilisateur->prenom ?? '') . ' ' . ($utilisateur->nom ?? '')) . "\n"
                    . "Courriel : {$utilisateur->email}\n"
                    . 'Téléphone : ' . ($entreprise->telephone ?: '—') . "\n"
                    . "Inscription : formulaire\n"
                    . 'Pack demandé : ' . ($offreChoisie['nom'] ?? $request->offre) . "\n"
                    . 'Reçue le : ' . now()->format('d/m/Y à H:i') . "\n"
                    . 'Le compte reste fermé jusqu\'à votre validation.',
                    ['adresse' => route('superadmin.entreprises'), 'libelle' => 'Voir les inscriptions à valider']
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Alerte inscription non envoyée : ' . $e->getMessage());
            }

            // L'accès sera ouvert après validation par le superadministrateur.
            $redirection = redirect()->route('connexion')
                ->with('inscription_en_attente', 'Votre demande d’inscription est bien reçue et en cours de validation par notre équipe. Un courriel de confirmation vient de vous être envoyé.');

            if ($ecartees !== []) {
                $redirection->with('avertissement', 'Non retenu à l\'inscription : ' . implode(' ; ', $ecartees)
                    . '. Vous pourrez le renseigner depuis Paramètres › Fiscalité — il ne sert qu\'à la normalisation DGI.');
            }

            return $redirection;

        } catch (\Exception $e) {
            DB::rollBack();
            return back()
                ->withErrors(['inscription_erreur' => 'Erreur lors de la création : ' . $e->getMessage()])
                ->withInput($request->except('password', 'password_confirmation'));
        }
    }
}
