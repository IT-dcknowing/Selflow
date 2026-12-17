<?php

namespace App\Modules\Admin\Controleurs;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use App\Modules\Admin\Traits\JournaliseActions;
use Illuminate\View\View;
use App\Modules\Admin\Regles\Appartenance;
use App\Modules\Admin\Modeles\Entreprise;
use Illuminate\Validation\Rule;

class EntrepriseControleur
{
    use JournaliseActions;
    /**
     * Afficher la page des paramètres de l'entreprise.
     */
    public function parametres(): View
    {
        $entreprise = Auth::user()->entreprise;
        $periodes = \App\Modules\Admin\Modeles\Periode::where('entreprise_id', $entreprise->id)
            ->orderBy('date_debut', 'desc')
            ->get();

        // Statut FNE uniquement — jamais la clé elle-même (voir SuperadminFneControleur
        // pour la gestion des clés, réservée au superadmin).
        $fneCredential = $entreprise->fneCredential;
        $fneStatut = [
            'statut'       => $fneCredential?->statut ?? 'non_configure',
            'label'        => $fneCredential?->statutLabel() ?? 'Non connecté',
            'derniere_verification' => $fneCredential?->derniere_verification_at,
            'derniere_verification_resultat' => $fneCredential?->derniere_verification_resultat,
        ];

        // Ce que le parcours de configuration a réellement retenu. L'écran
        // l'affiche en lecture seule : les secteurs se cochaient ici, dans une
        // liste qui ne parlait pas au parcours, et les deux réponses pouvaient
        // se contredire sans que rien ne le signale.
        //
        // La réconciliation vient d'abord : un module fermé qui porte des
        // données est rouvert avant que l'écran ne dise ce qui est ouvert.
        // Sans cela, le panneau annonçait « Stock porte vos données » juste
        // au-dessus d'une liste de modules ouverts où Stock ne figurait pas.
        $rouverts = \App\Modules\Admin\Services\VerrouConfigurationService::reconcilier($entreprise);

        $configuration = [
            'domaines' => \App\Modules\Admin\Services\VerrouConfigurationService::domainesSouscrits($entreprise),
            'metiers'  => $entreprise->profils()->orderBy('nom')->pluck('nom')->all(),
            'modules'  => $entreprise->fresh()->modules_actifs ?? [],
            'verrous'  => \App\Modules\Admin\Services\VerrouConfigurationService::modulesVerrouilles($entreprise),
            'rouverts' => $rouverts,
        ];

        $categoriesProduits = \App\Modules\Admin\Modeles\Categorie::where('entreprise_id', $entreprise->id)
            ->with(['pointsDeVente'])
            ->withCount('produits')
            ->orderBy('nom')
            ->get();
        $pointsDeVente = $entreprise->pointsDeVente()->orderBy('nom')->get();

        return view('admin::entreprise.parametres', compact(
            'entreprise', 'periodes', 'fneStatut', 'configuration', 'categoriesProduits', 'pointsDeVente'
        ));
    }


    /**
     * Modifier une catégorie propre à l'entreprise et ses points de vente.
     */
    public function modifierCategorieProduit(Request $request, \App\Modules\Admin\Modeles\Categorie $categorie): RedirectResponse
    {
        $entreprise = Auth::user()->entreprise;
        abort_unless($categorie->entreprise_id === $entreprise->id, 404);

        $donnees = $request->validate([
            'nom' => ['required', 'string', 'max:100'],
            'prefixe' => [
                'required', 'string', 'max:5', 'regex:/^[A-Za-z0-9]{2,5}$/',
                Rule::unique('categories', 'prefixe')
                    ->where(fn ($q) => $q->where('entreprise_id', $entreprise->id))
                    ->ignore($categorie->id),
            ],
            'point_de_vente_ids' => ['required', 'array', 'min:1'],
            'point_de_vente_ids.*' => ['required', 'integer'],
        ]);

        $siteIds = array_values(array_unique(array_map('intval', $donnees['point_de_vente_ids'] ?? [])));
        $sitesValides = $entreprise->pointsDeVente()->whereIn('id', $siteIds)->pluck('id')->all();
        abort_unless(count($sitesValides) === count($siteIds), 422, 'Un point de vente sélectionné ne dépend pas de cette entreprise.');

        \Illuminate\Support\Facades\DB::transaction(function () use ($categorie, $donnees, $siteIds) {
            $ancienPrefixe = strtoupper((string) $categorie->prefixe);
            $nouveauPrefixe = strtoupper(trim($donnees['prefixe']));

            $categorie->update([
                'nom' => trim($donnees['nom']),
                'prefixe' => $nouveauPrefixe,
            ]);
            $categorie->pointsDeVente()->sync($siteIds);

            // Si le préfixe change, les références du catalogue suivent.
            // Les références déjà imprimées restent intactes grâce au snapshot
            // enregistré dans chaque ligne de facture.
            if ($ancienPrefixe !== $nouveauPrefixe) {
                $sequence = 1;
                foreach ($categorie->produits()->orderBy('id')->get() as $produit) {
                    do {
                        $reference = $nouveauPrefixe . '-' . str_pad((string) $sequence++, 5, '0', STR_PAD_LEFT);
                    } while (\App\Modules\Admin\Modeles\Produit::where('entreprise_id', $categorie->entreprise_id)
                        ->where('reference', $reference)
                        ->where('id', '!=', $produit->id)
                        ->exists());

                    $produit->forceFill(['reference' => $reference])->saveQuietly();
                }
            }

            // Les lignes de stock déterminent la visibilité d'un article sur
            // chaque site. Une quantité existante reste visible même si le site
            // vient d'être décoché : on ne masque jamais un stock physique.
            foreach ($categorie->produits()->with('stocks')->get() as $produit) {
                if (!$produit->estStockable()) {
                    continue;
                }

                foreach ($siteIds as $siteId) {
                    \App\Modules\Admin\Modeles\Stock::firstOrCreate(
                        ['produit_id' => $produit->id, 'point_de_vente_id' => $siteId],
                        [
                            'quantite_disponible' => 0,
                            'stock_minimum' => 5,
                            'stock_maximum' => 100,
                            'reference' => true,
                        ]
                    );
                }

                foreach ($produit->stocks as $stock) {
                    $stock->update([
                        'reference' => in_array((int) $stock->point_de_vente_id, $siteIds, true)
                            || (float) $stock->quantite_disponible > 0,
                    ]);
                }
            }
        });

        return back()->with('succes', 'Catégorie mise à jour. Les références produits ont été recalculées si le préfixe a changé.');
    }

    /**
     * Retirer une catégorie inutile sans supprimer les produits ni leurs ventes.
     */
    public function supprimerCategorieProduit(\App\Modules\Admin\Modeles\Categorie $categorie): RedirectResponse
    {
        $entreprise = Auth::user()->entreprise;
        abort_unless($categorie->entreprise_id === $entreprise->id, 404);

        \Illuminate\Support\Facades\DB::transaction(function () use ($categorie) {
            // Retirer le classement, jamais les produits ni leurs références
            // déjà utilisées sur les factures.
            $categorie->produits()->update([
                'categorie_id' => null,
                'sous_categorie_id' => null,
            ]);
            $categorie->pointsDeVente()->detach();
            $categorie->sousCategories()->delete();
            $categorie->delete();
        });

        return back()->with('succes', 'Catégorie retirée. Les produits sont conservés dans le catalogue avec leurs références existantes.');
    }

    /**
     * Enregistrer les modifications des paramètres de l'entreprise.
     */
    /**
     * Relancer le relevé de la fiche de l'espace FNE (24/11/2026) : IDU,
     * commune, quartier, mentions… sans attendre le passage de la nuit.
     */
    public function releverFicheFne(): \Illuminate\Http\JsonResponse
    {
        $entreprise = Auth::user()?->entreprise;
        $login = trim((string) ($entreprise?->ncc ?? ''));
        if ($login === '') {
            $login = trim((string) \App\Modules\Admin\Modeles\FneCredential::where('entreprise_id', (int) $entreprise?->id)->value('ncc_associe'));
        }

        if ($login === '') {
            return response()->json(['ok' => false, 'message' => "Renseignez d'abord le NCC de l'entreprise."], 422);
        }

        $acces = \App\Modules\Admin\Modeles\FneCredential::whereRaw('UPPER(ncc_associe) = ?', [strtoupper($login)])->first();
        if (!$acces || blank($acces->acces_mot_de_passe)) {
            return response()->json(['ok' => false, 'message' => "Le mot de passe de votre espace FNE n'est pas encore enregistré chez nous : contactez l'assistance."], 422);
        }
        if (!$acces->telechargement_actif) {
            return response()->json(['ok' => false, 'message' => "Le relevé automatique de votre espace FNE n'est pas encore activé par l'assistance."], 422);
        }

        $lance = \App\Modules\Admin\Services\ScraperPortailFneService::lancerPourLogin($login, true);

        return response()->json([
            'ok' => $lance,
            'message' => $lance
                ? 'Le robot relève votre espace FNE. Les informations apparaîtront ici dans quelques minutes : rechargez la page.'
                : "Le robot n'a pas pu être lancé pour l'instant. L'assistance est prévenue par le journal du robot.",
        ], $lance ? 200 : 503);
    }

    public function enregistrerParametres(Request $request): RedirectResponse
    {
        $entreprise = Auth::user()->entreprise;

        // Normaliser le NCC : suppression des espaces et mise en majuscule
        $request->merge(['ncc' => $request->has('ncc') ? strtoupper(preg_replace('/\s+/', '', $request->input('ncc'))) : null]);
        if ($request->filled('fne_ncc')) {
            $request->merge(['fne_ncc' => strtoupper(preg_replace('/\s+/', '', $request->input('fne_ncc')))]);
        }

        // Mentions transmises à la FNE : un copier-coller depuis un document
        // apporte des retours à la ligne et des espaces multiples qui font
        // dépasser la limite pour rien. On les ramène à une seule ligne, ce que
        // la plateforme attend de toute façon.
        foreach (['pied_de_page_facture', 'facture_autres_mentions'] as $champ) {
            if ($request->filled($champ)) {
                $request->merge([
                    $champ => trim(preg_replace('/\s+/u', ' ', $request->input($champ))),
                ]);
            }
        }

        $request->validate([
            'nom'                    => ['required', 'string', 'max:150'],
            'gerant_nom'             => ['nullable', 'string', 'max:100'],
            'gerant_prenom'          => ['nullable', 'string', 'max:150'],
            'gerant_fonction'        => ['nullable', 'string', 'max:150'],
            'adresse'                => ['nullable', 'string', 'max:255'],
            'telephone'              => ['nullable', 'string', 'max:30'],
            'email'                  => ['nullable', 'email', 'max:150'],
            'ref_bancaire'           => ['nullable', 'string', 'max:1000'],
            'logo'                   => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            // `logo_fne` ne se dépose plus : le visuel de certification est
            // posé par le système (chantier 10.5). Un fichier posté est ignoré.
            // L'accès à l'espace FNE, demandé ici seulement s'il n'est pas
            // déjà connu (chantier 10.3).
            'fne_ncc'                => ['nullable', 'string', 'size:8', 'regex:/^[A-Z0-9]{7}[A-Z]$/'],
            'fne_mot_de_passe'       => ['nullable', 'string', 'max:255'],
            // `comptaflow_sync_key` était ici, en champ libre. Coller la clé
            // d'une autre entreprise ouvrait la liaison vers ses livres : le
            // secret partagé est détenu par le serveur, il ne dit pas qui
            // appelle. La clé est désormais délivrée par Comptaflow à la
            // validation du superadministrateur, et n'est plus jamais saisie.
            // Nouveaux champs d'inscription complète dégrisés
            'rccm'                   => ['nullable', 'string', 'max:100'],
            'ncc'                    => ['nullable', 'string', 'size:8', 'regex:/^[A-Z0-9]{7}[A-Z]$/'],
            // La liste vivait ici, écrite en dur, et n'était pas celle que
            // l'écran propose : le `<select>` offre les six régimes du modèle,
            // la règle n'en acceptait que quatre. Une entreprise au TCE ou au
            // régime des microentreprises choisissait son régime, enregistrait,
            // et se voyait refuser sans comprendre — les deux régimes que la
            // DGI cite pourtant pour l'exonération légale.
            'regime_imposition'      => ['nullable', 'string', Rule::in(Entreprise::regimesAcceptesPour($entreprise))],
            // La forme juridique ne se saisissait nulle part une fois
            // l'entreprise créée : elle n'était demandée qu'au formulaire
            // d'inscription, et la passerelle Comptaflow retombait sur « SARL »
            // pour tout le monde.
            'forme_juridique'        => ['nullable', 'string', 'max:60'],
            'centre_impots'          => ['nullable', 'string', 'max:100'],
            'compte_contribuable'    => ['nullable', 'string', 'max:100'],
            // `secteurs_activite` ne se saisit plus ici. Le domaine se choisit
            // au parcours de configuration, à sa première étape, et se déduit
            // ensuite des métiers réellement souscrits. Deux écrans posaient la
            // même question sans se parler : on pouvait cocher « Santé » dans
            // les paramètres et souscrire au métier « Boulangerie » dans le
            // parcours, et les deux réponses cohabitaient.
            // Champs DGI
            'idu'                    => ['nullable', 'string', 'max:50'],
            'reference_cadastrale'   => ['nullable', 'string', 'max:100'],
            'proprietaire_local'     => ['nullable', 'string', 'max:150'],
            'commune'                => ['nullable', 'string', 'max:100'],
            'quartier'               => ['nullable', 'string', 'max:100'],
            'sticker_solde_alerte'   => ['nullable', 'integer', 'min:1', 'max:9999'],
            'possede_compte_fne'     => ['nullable', 'in:0,1'],
            // 248 caractères : longueur maximale acceptée par la FNE pour les
            // champs `footer` et `commercialMessage`. Le texte est ramené à une
            // seule ligne juste avant (voir normaliserMentions) : un copier-
            // coller depuis un document apporte sinon des retours à la ligne et
            // des espaces multiples qui font dépasser la limite pour rien.
            'pied_de_page_facture'   => ['nullable', 'string', 'max:248'],
            'facture_autres_mentions'=> ['nullable', 'string', 'max:248'],
            // La forme des numeros de tiers. Une valeur inconnue laisserait le
            // service sans instruction devant la prochaine fiche creee.
            'numerotation_tiers'     => ['nullable', 'string', 'in:' . implode(',', array_keys(\App\Modules\Admin\Services\NumerotationTiersService::CONVENTIONS))],
            // La case « Activer la comptabilité ». Elle ne commande que
            // l'affichage : les écritures continuent d'être produites et
            // rangées, décochée comme cochée.
            //
            // `attributions` n'est PAS ici et ne doit jamais y être : c'est ce
            // que le superadministrateur accorde. L'accepter au formulaire
            // laisserait une entreprise s'accorder elle-même ce qui ne lui
            // revient pas — le défaut exact de la clé de liaison Comptaflow,
            // corrigé au lot 15.
            'comptabilite_activee'   => ['nullable', 'in:0,1'],
            'comptabilite_stock_active' => ['required', 'in:0,1'],
            'comptabilite_stock_quotidienne' => ['required', 'in:0,1'],
            'comptabilite_stock_periode_mois' => ['required', 'integer', 'min:1', 'max:12'],
            'comptabilite_stock_date_debut' => ['required_if:comptabilite_stock_active,1', 'nullable', 'date'],
            'comptabilite_stock_date_fin' => ['nullable', 'date', 'after_or_equal:comptabilite_stock_date_debut'],
            'comptaflow_mode_deversement' => ['required', 'in:manuel,automatique'],
        ], [
            'pied_de_page_facture.max'    => 'Le pied de page ne peut pas dépasser 248 caractères.',
            'facture_autres_mentions.max' => 'Les autres mentions ne peuvent pas dépasser 248 caractères.',
            'ncc.size'                    => 'Le NCC doit comporter exactement 8 caractères.',
            'ncc.regex'                   => 'Le NCC doit être composé de 7 chiffres ou lettres suivis d\'une lettre.',
        ]);

        // Le nom reste unique sur la plateforme, comme à l'inscription.
        // Sans ce contrôle, un nom déjà pris finissait sur une erreur SQL
        // de l'index unique (17/12/2026).
        $request->merge(['nom' => preg_replace('/\s+/u', ' ', trim((string) $request->input('nom')))]);
        if ($request->input('nom') === Entreprise::NOM_PROVISOIRE
            || Entreprise::nomDejaPris((string) $request->input('nom'), $entreprise->id)) {
            return redirect()->back()->withInput()->withErrors([
                'nom' => 'Une entreprise portant ce nom existe déjà. Vérifiez le nom saisi ou ajoutez un complément (ville, forme juridique).',
            ]);
        }

        $data = $request->only([
            'comptaflow_mode_deversement',
            'comptabilite_stock_active',
            'comptabilite_stock_quotidienne',
            'comptabilite_stock_periode_mois',
            'comptabilite_stock_date_debut',
            'comptabilite_stock_date_fin',
            'nom', 'gerant_nom', 'gerant_prenom', 'gerant_fonction',
            'adresse', 'telephone', 'email', 'ref_bancaire',
            'rccm', 'ncc', 'regime_imposition', 'centre_impots', 'compte_contribuable',
            'forme_juridique',
            // Champs DGI
            'idu', 'reference_cadastrale', 'proprietaire_local', 'commune', 'quartier',
            'sticker_solde_alerte', 'pied_de_page_facture', 'facture_autres_mentions',
        ]);

        // `secteur_activite` n'est **pas** touché ici, et la ligne qui l'écrivait
        // a été retirée plutôt que neutralisée : elle valait `$request->
        // secteurs_activite ?? []`, donc un formulaire d'où le champ a disparu
        // aurait vidé la colonne à chaque enregistrement — et une entreprise
        // sans secteur retombe en « inscription incomplète », bannière comprise.
        //
        // C'est le parcours de configuration qui l'aligne, sur les métiers
        // souscrits (voir `VerrouConfigurationService::alignerLeSecteur`).


        // `timbre_quittance` n'est plus lu ici, et ne doit pas l'être : c'est
        // un réglage de la plateforme FNE, et la configuration de la
        // plateforme appartient au superadministrateur, comme les clés.
        //
        // Ce n'était pas une case informative. Elle décide si le droit de
        // timbre est réclamé au client — donc du net à payer imprimé sur la
        // facture et du montant débité en caisse. La cocher à tort faisait
        // payer au client un droit que la DGI ne retenait pas.

        // Trois etats : la question peut n'avoir pas encore ete posee.
        if ($request->filled('possede_compte_fne')) {
            $data['possede_compte_fne'] = $request->input('possede_compte_fne') === '1';
        }
        // `bapa` ne se regle plus ici : la case ne commandait rien, et
        // l'ouverture du bordereau se fait sur l'espace FNE de l'entreprise.
        // La colonne reste en base, inchangee, pour ne rien perdre.

        // Quand certifier : des l'emission, ou a la main apres verification.
        // Une seule case commande les deux colonnes : le recu emprunte la
        // porte de la facture, et les regler separement laissait croire a deux
        // decisions la ou il n'y en a qu'une.
        $auto = $request->boolean('normalisation_auto');
        $data['normalisation_auto_factures'] = $auto;
        $data['normalisation_auto_recus']    = $auto;

        // Masquer à la vente les articles en rupture (26/10/2026). La case est
        // toujours postée (champ caché à 0). Colonne absente : on n'écrit rien.
        if ($request->has('masquer_ruptures_vente') && \App\Support\Structure::aColonne('entreprises', 'masquer_ruptures_vente')) {
            $data['masquer_ruptures_vente'] = $request->boolean('masquer_ruptures_vente');
        }

        // La remise en pourcentage ou en montant fixe (30/11/2026).
        if (in_array($request->input('mode_remise'), ['pourcentage', 'montant'], true) && \App\Support\Structure::aColonne('entreprises', 'mode_remise')) {
            $data['mode_remise'] = $request->input('mode_remise');
        }

        // Le solde du client sur ses factures (26/10/2026), même règle.
        if ($request->has('afficher_solde_client_facture') && \App\Support\Structure::aColonne('entreprises', 'afficher_solde_client_facture')) {
            $data['afficher_solde_client_facture'] = $request->boolean('afficher_solde_client_facture');
        }

        // La convention de numerotation des tiers. Absente du formulaire, elle
        // ne change pas : les fiches deja creees gardent leur numero, et rien
        // ne justifie de basculer la suivante sans qu'on l'ait demande.
        if ($request->filled('numerotation_tiers')) {
            $data['numerotation_tiers'] = $request->input('numerotation_tiers');
        }

        // La comptabilite. Le champ cache qui accompagne la case fait qu'elle
        // est toujours postee : decochee, elle vaut « 0 ». Se contenter de
        // `has()` aurait rendu le decochage impossible -- une case non cochee
        // ne s'envoie pas, et le reglage serait reste ouvert a jamais.
        //
        // Rien n'est supprime en refermant : les ecritures continuent d'etre
        // produites et rangees. Seuls les ecrans disparaissent, et ils
        // reviennent entiers d'une case a cocher.
        if ($request->has('comptabilite_activee')) {
            $data['comptabilite_activee'] = $request->input('comptabilite_activee') === '1';
        }

        // Le stock est comptabilisé par défaut tous les trois mois. Le mode
        // quotidien reste un choix explicite ; la date de fin est facultative.
        $data['comptabilite_stock_active'] = $request->boolean('comptabilite_stock_active');
        $data['comptabilite_stock_quotidienne'] = $request->boolean('comptabilite_stock_quotidienne');
        $data['comptabilite_stock_periode_mois'] = (int) $request->input('comptabilite_stock_periode_mois', 3);
        $data['comptabilite_stock_date_debut'] = $request->input('comptabilite_stock_date_debut') ?: ($data['comptabilite_stock_active'] ? now()->toDateString() : null);
        $data['comptabilite_stock_date_fin'] = $request->input('comptabilite_stock_date_fin') ?: null;

        // Le statut de la liaison Comptaflow se déduisait de la présence du
        // champ dans la requête : enregistrer les paramètres sans y toucher
        // faisait donc passer une liaison active à `inactive`, et les
        // écritures cessaient de partir sans que rien ne le dise. Le statut
        // n'appartient plus à ce formulaire — il appartient à
        // `LiaisonComptaflowService`.

        // Traitement du logo principal
        if ($request->hasFile('logo')) {
            // Supprimer l'ancien logo s'il existe
            if ($entreprise->logo_path && Storage::disk('public')->exists($entreprise->logo_path)) {
                Storage::disk('public')->delete($entreprise->logo_path);
            }
            $data['logo_path'] = $request->file('logo')->store('logos/entreprises', 'public');
        }

        // Le NCC et le mot de passe de l'espace FNE, quand l'écran les a
        // demandés. Même porte qu'à l'inscription : chiffré, jamais rendu.
        \App\Modules\Admin\Services\AccesFneService::enregistrer(
            $entreprise,
            $request->input('fne_ncc') ?: ($request->input('possede_compte_fne') === '1' ? $request->input('ncc') : null),
            $request->input('fne_mot_de_passe')
        );

        $ancien = $entreprise->only(array_keys($data));
        $entreprise->update($data);
        $this->journaliser('modification_parametres', 'Entreprise', $entreprise->id, $ancien, $data);

        // Compte FNE déjà ouvert : ce que l'espace déclare l'emporte sur les
        // champs grisés de l'écran (propriétaire, 08/10/2026).
        \App\Modules\Admin\Services\SynchronisationPortailFneService::reprendre($entreprise->fresh());

        // L'enregistrement des paramètres ouvrait la liaison Comptaflow dès
        // que la clé changeait. C'est ce chemin qui permettait de se lier aux
        // livres d'une autre entreprise en collant sa clé. La liaison s'ouvre
        // maintenant par `LiaisonComptaflowService::valider()`, appelé par le
        // seul superadministrateur.

        return back()->with('succes', 'Paramètres de l\'entreprise mis à jour avec succès.');
    }

    /**
     * Changer de période active.
     */
    public function switchPeriode(Request $request): RedirectResponse
    {
        $request->validate([
            'periode_id' => ['required', 'integer', Appartenance::a('periodes', 'id')],
        ]);

        $entreprise = Auth::user()->entreprise;
        $periode = \App\Modules\Admin\Modeles\Periode::where('entreprise_id', $entreprise->id)
            ->findOrFail($request->periode_id);

        session([
            'active_periode_id'    => $periode->id,
            'active_periode_nom'   => $periode->nom,
            'active_periode_debut' => $periode->date_debut instanceof \Carbon\Carbon ? $periode->date_debut->toDateString() : (is_string($periode->date_debut) ? $periode->date_debut : \Carbon\Carbon::parse($periode->date_debut)->toDateString()),
            'active_periode_fin'   => $periode->date_fin instanceof \Carbon\Carbon ? $periode->date_fin->toDateString() : (is_string($periode->date_fin) ? $periode->date_fin : \Carbon\Carbon::parse($periode->date_fin)->toDateString()),
        ]);

        return back()->with('succes', "Exercice basculé sur {$periode->nom}.");
    }

    /**
     * Créer manuellement une période.
     */
    public function creerPeriode(Request $request): RedirectResponse
    {
        $entreprise = Auth::user()->entreprise;

        $request->validate([
            'date_debut' => ['required', 'date'],
            'date_fin'   => ['required', 'date', 'after_or_equal:date_debut'],
        ], [
            'date_debut.required' => 'La date de début est requise.',
            'date_fin.required'   => 'La date de fin est requise.',
            'date_fin.after_or_equal' => 'La date de fin doit être après ou égale à la date de début.',
        ]);

        $year = date('Y', strtotime($request->date_debut));
        $nom = "Exercice " . $year;

        // Si c'est déjà utilisé, on peut l'appeler Période Année ou Exercice Année
        // Par exemple: Exercice 2026
        // Créer la période
        $period = \App\Modules\Admin\Modeles\Periode::create([
            'entreprise_id' => $entreprise->id,
            'nom'           => $nom,
            'date_debut'    => $request->date_debut,
            'date_fin'      => $request->date_fin,
            'est_active'    => false,
        ]);
        $this->journaliser('creation_exercice', 'Periode', $period->id, null, $period->toArray());
 
        return back()->with('succes', "La période « {$nom} » a été créée avec succès.");
    }

    /**
     * Clôturer un exercice comptable (période).
     */
    public function cloturerPeriode(\App\Modules\Admin\Modeles\Periode $periode): RedirectResponse
    {
        $entreprise = Auth::user()->entreprise;
        abort_unless($periode->entreprise_id === $entreprise->id, 404);

        // Si la période à clôturer est la période active en session, on la retire
        if (session('active_periode_id') == $periode->id) {
            session()->forget([
                'active_periode_id',
                'active_periode_nom',
                'active_periode_debut',
                'active_periode_fin',
            ]);
        }

        $ancien = $periode->toArray();
        $periode->update([
            'est_cloture' => true,
            'est_active'  => false,
        ]);

        $this->journaliser('cloture_exercice', 'Periode', $periode->id, $ancien, $periode->toArray());

        return back()->with('succes', "L'exercice « {$periode->nom} » a été clôturé définitivement.");
    }

    /**
     * Demander un dossier comptable Comptaflow.
     *
     * Un bouton, aucun champ. La clé est délivrée par Comptaflow quand le
     * superadministrateur valide, et l'entreprise ne la voit jamais.
     *
     * Cette méthode remplace `simulerSyncComptaflow()`, qui annonçait
     * « Synchronisation bidirectionnelle réussie ! Les écritures comptables et
     * les statuts des factures ont été synchronisés » sans qu'aucun appel ne
     * parte — et écrivait au passage `comptaflow_sync_status = 'Actif'`, une
     * valeur qu'aucun autre code ne reconnaît : le déversement, qui attend
     * `active`, s'arrêtait donc net après cette « réussite ».
     */
    public function demanderComptaflow(Request $request): RedirectResponse
    {
        $utilisateur = Auth::user();
        $entreprise  = $utilisateur->entreprise;

        // Plus d'un exercice : l'entreprise coche ceux qu'elle veut voir
        // partir (16/10/2026). L'exercice en cours part toujours ; les
        // antérieurs deviennent une demande que le superadministrateur tranche
        // en ouvrant la liaison.
        $anterieurs = array_values(array_filter(
            \App\Modules\Admin\Services\LiaisonComptaflowService::exercicesParEntreprise($entreprise->id)[$entreprise->id] ?? [],
            fn ($a) => $a < (int) now()->year
        ));
        $donnees = $request->validate([
            'annees'   => ['nullable', 'array'],
            'annees.*' => ['integer', \Illuminate\Validation\Rule::in($anterieurs)],
        ]);

        $resultat = \App\Modules\Admin\Services\LiaisonComptaflowService::demander($entreprise, $utilisateur);

        if ($resultat['success'] && !empty($donnees['annees'])) {
            \App\Modules\Admin\Modeles\DemandeExercicesAnterieurs::create([
                'entreprise_id'    => $entreprise->id,
                'annees_demandees' => collect($donnees['annees'])->map(fn ($a) => (int) $a)->unique()->sort()->values()->all(),
                'statut'           => \App\Modules\Admin\Modeles\DemandeExercicesAnterieurs::EN_ATTENTE,
                'demandee_par'     => $utilisateur->id,
            ]);
        }

        return $resultat['success']
            ? back()->with('succes', $resultat['message'])
            : back()->withErrors(['comptaflow' => $resultat['message']]);
    }

    /**
     * Actualise dans Selflow le référentiel détenu par COMPTAFLOW.
     * Seules les écritures partent de Selflow vers Comptaflow.
     */
    public function synchroniserComptaflow(Request $request): \Illuminate\Http\JsonResponse
    {
        $entreprise = Auth::user()->entreprise;
        $result = \App\Modules\Admin\Services\RecevoirReferentielComptaflowService::synchroniser($entreprise);

        if ($result['success']) {
            return response()->json([
                'success' => true,
                'message' => $result['message'],
                'bilan' => $result['bilan'] ?? [],
                'refus' => $result['refus'] ?? [],
                'last_sync' => now()->format('d/m/Y \à H:i:s'),
            ]);
        }

        return response()->json(['success' => false, 'message' => $result['message']]);
    }

    /**
     * Déverser chez Comptaflow les écritures comptables de Selflow.
     * Le plan, les journaux et les tiers sont reçus depuis Comptaflow ;
     * cette action ne transmet aucune donnée de référentiel.
     *
     * L'écran avertit avant d'appeler : **la configuration de Comptaflow
     * (modèle de plan, de tiers, de journaux) s'applique**, et c'est celle qui
     * est en place au moment du déversement. La vérifier après coup ne
     * rattraperait rien : les numéros seront déjà posés.
     */
    public function lancerLeDeversement(Request $request): \Illuminate\Http\JsonResponse
    {
        $entreprise = Auth::user()->entreprise;

        $resultat = \App\Modules\Admin\Services\DeversementHistoriqueService::lancer($entreprise);

        $this->journaliser('deversement_comptaflow', 'Entreprise', $entreprise->id);

        return response()->json($resultat, $resultat['success'] ? 200 : 422);
    }

    /**
     * Retourne la progression réelle du déversement, sans bloquer la page.
     */
    public function etatDuDeversementComptaflow(): \Illuminate\Http\JsonResponse
    {
        $entreprise = Auth::user()->entreprise;

        return response()->json([
            'success' => true,
            'etat' => \App\Modules\Admin\Services\DeversementHistoriqueService::etat($entreprise),
        ]);
    }

    /**
     * Remet en file uniquement les opérations en échec, sans changer leurs clés
     * cle_selflow : Comptaflow reste responsable de l'idempotence.
     */
    public function relancerEchecsComptaflow(): \Illuminate\Http\JsonResponse
    {
        $entreprise = Auth::user()->entreprise;
        $resultat = \App\Modules\Admin\Services\DeversementHistoriqueService::relancerEchecs($entreprise);

        return response()->json($resultat, $resultat['success'] ? 200 : 422);
    }

    /**
     * Demander la comptabilité d'exercices antérieurs (propriétaire,
     * 08/10/2026). Seules les années qui portent encore des opérations à
     * déverser se demandent ; l'administrateur de la plateforme accorde.
     */
    public function demanderExercicesAnterieurs(Request $request): \Illuminate\Http\JsonResponse
    {
        $entreprise = Auth::user()->entreprise;

        $possibles = array_values(array_diff(
            \App\Modules\Admin\Services\DeversementHistoriqueService::anneesAnterieuresNonDeversees($entreprise),
            \App\Modules\Admin\Modeles\DemandeExercicesAnterieurs::anneesAccordees($entreprise->id),
            \App\Modules\Admin\Modeles\DemandeExercicesAnterieurs::anneesEnAttente($entreprise->id),
        ));

        // L'écran appelle en JSON : une erreur lui revient en JSON, pas en redirection.
        $validation = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'annees'   => ['required', 'array', 'min:1'],
            'annees.*' => ['integer', \Illuminate\Validation\Rule::in($possibles)],
        ], [
            'annees.required' => 'Cochez au moins un exercice.',
            'annees.*.in'     => 'Cet exercice ne se demande pas : il est déjà accordé, déjà demandé, ou n\'a rien à déverser.',
        ]);

        if ($validation->fails()) {
            return response()->json(['success' => false, 'message' => $validation->errors()->first()], 422);
        }
        $donnees = $validation->validated();

        $demande = \App\Modules\Admin\Modeles\DemandeExercicesAnterieurs::create([
            'entreprise_id'    => $entreprise->id,
            'annees_demandees' => collect($donnees['annees'])->map(fn ($a) => (int) $a)->unique()->sort()->values()->all(),
            'statut'           => \App\Modules\Admin\Modeles\DemandeExercicesAnterieurs::EN_ATTENTE,
            'demandee_par'     => Auth::id(),
        ]);

        $this->journaliser('demande_exercices_anterieurs', 'Entreprise', $entreprise->id, [], ['annees' => $demande->annees_demandees]);

        return response()->json([
            'success' => true,
            'message' => 'Demande envoyée pour ' . implode(', ', $demande->annees_demandees)
                . ". L'administrateur de la plateforme choisira le ou les exercices qu'il accorde.",
        ]);
    }

    /**
     * Vérifie la joignabilité de l'API FNE avec la clé active de l'entreprise
     * (test ou réelle selon le statut). Ne révèle JAMAIS la clé — la lecture
     * de la clé pour l'appel se fait côté serveur uniquement.
     *
     * NB : ceci est un contrôle de JOIGNABILITÉ réseau conservateur (le
     * serveur DGI répond-il ?), pas une validation complète d'authentification
     * — on évite volontairement de soumettre une facture de test réelle ici
     * pour ne jamais risquer d'émettre un document fiscal par erreur en
     * environnement de production. La validation complète de la clé se fait
     * naturellement via la normalisation d'une vraie facture de test.
     */
    public function testerConnexionFne(): \Illuminate\Http\JsonResponse
    {
        $entreprise = Auth::user()->entreprise;
        $cred = $entreprise->fneCredential;

        if (!$cred || !$cred->estConfiguree()) {
            return response()->json(['success' => false, 'message' => "Aucune clé FNE n'est configurée pour votre entreprise. Contactez votre administrateur Selflow."]);
        }

        $urlSandbox = config('selflow.fne_api_url_sandbox', 'https://fne-sandbox.dgi.gouv.ci');
        $urlProd    = config('selflow.fne_api_url_production', 'https://fne.dgi.gouv.ci');
        $url = $cred->statut === 'validee' ? $urlProd : $urlSandbox;

        $resultat = 'echec';
        $message = "❌ Impossible de joindre le serveur DGI ({$url}).";

        try {
            $reponse = Http::timeout(6)->get($url);
            // Peu importe le code retourné (401/403 inclus) : si on obtient une
            // réponse HTTP, le serveur est joignable — c'est tout ce qu'on teste ici.
            $resultat = 'succes';
            $message = "✅ Serveur DGI joignable (" . ($cred->statut === 'validee' ? 'production' : 'sandbox') . ").";
        } catch (\Throwable $e) {
            Log::warning("[FNE] Test de connexion échoué pour l'entreprise #{$entreprise->id} : " . $e->getMessage());
        }

        $cred->update([
            'derniere_verification_resultat' => $resultat,
            'derniere_verification_at' => now(),
        ]);

        return response()->json(['success' => $resultat === 'succes', 'message' => $message]);
    }

    /**
     * Enregistrer rapidement le nom de l'entreprise (onboarding Google).
     */
    public function enregistrerNomOnboarding(Request $request): RedirectResponse
    {
        $request->validate([
            'nom_entreprise' => ['required', 'string', 'max:150'],
        ], [
            'nom_entreprise.required' => 'Le nom de votre entreprise est obligatoire.',
        ]);

        $user = Auth::user();
        if ($user && $user->entreprise) {
            $nom = preg_replace('/\s+/u', ' ', trim((string) $request->nom_entreprise));

            // Le nom choisi doit être libre, comme à l'inscription. Sans ce
            // contrôle, un nom déjà pris finissait sur une erreur SQL de
            // l'index unique (17/12/2026).
            if ($nom === Entreprise::NOM_PROVISOIRE || Entreprise::nomDejaPris($nom, $user->entreprise->id)) {
                return redirect()->back()->withInput()->withErrors([
                    'nom_entreprise' => 'Une entreprise portant ce nom existe déjà. Vérifiez le nom saisi ou ajoutez un complément (ville, forme juridique).',
                ]);
            }

            $user->entreprise->update([
                'nom' => $nom,
            ]);
            
            // Log de l'action
            $this->journaliser('onboarding_entreprise_nom', 'Entreprise', $user->entreprise->id, null, [
                'nouveau_nom'   => $nom,
            ]);


            return redirect()->back()->with('succes', 'Le nom de votre entreprise a été enregistré avec succès !');
        }

        return redirect()->back()->withErrors(['nom_entreprise' => 'Action impossible.']);
    }
}

