<?php

namespace App\Modules\Admin\Controleurs;

use App\Modules\Admin\Modeles\Produit;
use App\Modules\Admin\Modeles\ProduitDetailLibre;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProduitControleur
{
    public function index(Request $request): View
    {
        $entreprise = Auth::user()->entreprise;

        // La recherche filtrait la page affichée, côté navigateur : un article
        // de la page 2 restait introuvable depuis la page 1 (retest de
        // production). Elle porte désormais sur tout le catalogue, et la
        // pagination garde les filtres.
        $filtres = [
            'q'         => trim((string) $request->query('q', '')),
            'categorie' => (int) $request->query('categorie', 0),
            'type'      => array_key_exists((string) $request->query('type'), Produit::TYPES) ? (string) $request->query('type') : '',
        ];

        // Le catalogue d'un site : ses articles (20/10/2026). L'administrateur
        // peut afficher tout le catalogue de l'entreprise (`?tout=1`) ; un
        // membre affecté à un site, non.
        $siteDuCatalogue = (! Auth::user()->estAffecteAUnSite() && $request->boolean('tout'))
            ? null
            : session('point_de_vente_actif_id');

        $produits   = Produit::where('entreprise_id', $entreprise->id)
            ->actifs()
            ->visiblesAuSite($siteDuCatalogue)
            ->when($filtres['q'] !== '', fn ($q) => self::rechercher($q, $filtres['q'], $siteDuCatalogue))
            ->when($filtres['categorie'] > 0, fn ($q) => $q->where('categorie_id', $filtres['categorie']))
            ->when($filtres['type'] !== '', fn ($q) => $q->where('type', $filtres['type']))
            ->with(['category', 'sousCategorieRelation', 'stocks', 'taxes'])
            ->orderBy('nom')
            ->orderBy('id')
            ->paginate(24)
            ->withQueryString();

        // Les articles archivés du site (17/12/2026, LA GLOIRE DISTRIBUTION 2 :
        // « en inventaire mais pas au catalogue »). L'inventaire, le stock et
        // l'écran d'entrée gardent un archivé tant qu'il porte une quantité ;
        // le catalogue, lui, n'en montrait aucun, et un clic sur l'icône
        // d'archive suffisait à faire disparaître un article sans moyen de le
        // retrouver. Ils sont listés sous le catalogue, avec leur stock et un
        // bouton pour les y remettre.
        $produits_archives = Produit::where('entreprise_id', $entreprise->id)
            ->archives()
            ->visiblesAuSite($siteDuCatalogue)
            ->when($filtres['q'] !== '', fn ($q) => self::rechercher($q, $filtres['q'], $siteDuCatalogue))
            ->with(['category', 'stocks'])
            ->orderBy('nom')
            ->orderBy('id')
            ->paginate(24, ['*'], 'page_archives')
            ->withQueryString();

        $comptes = \App\Modules\Admin\Modeles\PlanComptable::whereNull('entreprise_id')
            ->orWhere('entreprise_id', $entreprise->id)
            ->orderBy('numero')
            ->get();

        $categories = \App\Modules\Admin\Modeles\Categorie::where('entreprise_id', $entreprise->id)
            ->with('sousCategories')
            ->orderBy('nom')
            ->get();

        $syscohadaKws = \App\Modules\Admin\Modeles\CategorieSyscohada::where(function($q) use ($entreprise) {
                $q->whereNull('entreprise_id')->orWhere('entreprise_id', $entreprise->id);
            })
            ->orderBy('libelle_affiche')
            ->get();

        return view('admin::produits.index', compact(
            'produits', 'produits_archives', 'comptes', 'categories', 'syscohadaKws', 'filtres', 'siteDuCatalogue'
        ));
    }

    /**
     * La recherche du catalogue : nom, référence, et N° de l'article sur le
     * site (17/12/2026). L'inventaire affiche ce N° à côté de la référence ;
     * le chercher au catalogue ne donnait rien.
     */
    private static function rechercher($requete, string $saisie, $site)
    {
        $terme = '%' . str_replace(['%', '_'], ['\%', '\_'], $saisie) . '%';
        $numero = ltrim($saisie, '#Nn°º ');

        return $requete->where(function ($w) use ($terme, $numero, $site) {
            $w->where('nom', 'like', $terme)->orWhere('reference', 'like', $terme);
            if ($site && ctype_digit($numero) && \App\Modules\Admin\Modeles\Stock::colonneNumeroProduitExiste()) {
                $w->orWhereHas('stocks', fn ($s) => $s->where('stocks.point_de_vente_id', $site)
                    ->where('stocks.reference', true)
                    ->where('stocks.numero_produit', (int) $numero));
            }
        });
    }

    public function creer(Request $request): RedirectResponse
    {
        $entreprise = Auth::user()->entreprise;

        $request->validate([
            'nom'           => ['required', 'string', 'max:200'],
            'type'          => ['required', 'string', 'in:marchandise,matiere_premiere,produit_fini,consommable_stockable,consommable_non_stockable,service'],
            'categorie_id'  => ['nullable', 'string'],
            'sous_categorie_id' => ['nullable', 'string'],
            'nouvelle_categorie' => ['nullable', 'string', 'max:100'],
            'prefixe_categorie' => ['nullable', 'string', 'max:5'],
            'nouvelle_sous_categorie' => ['nullable', 'string', 'max:100'],
            'prix_achat'    => [$request->input('type') === 'service' ? 'nullable' : 'required', 'numeric', 'min:0'],
            'prix_vente'    => ['required', 'numeric', 'min:0'],
            'taux_tva'      => ['required', 'numeric', 'min:0'],
            // Comptabilité éteinte, ces deux champs ne sont plus à l'écran
            // (chantier 3.3) : le serveur décide, voir `comptesDeLArticle()`.
            // Exigés seulement quand la case « personnaliser » est cochée
            // (chantier 6.4) : sinon l'article hérite.
            'compte_vente'  => [$entreprise->comptabiliteOuverte() && $request->boolean('comptes_personnalises') ? 'required' : 'nullable', 'string', 'max:20'],
            'compte_achat'  => [$entreprise->comptabiliteOuverte() && $request->boolean('comptes_personnalises') ? 'required' : 'nullable', 'string', 'max:20'],
            'stock_actuel'  => [in_array($request->input('type'), ['service', 'consommable_non_stockable']) ? 'nullable' : 'required', 'integer', 'min:0'],
            'stock_minimum' => [in_array($request->input('type'), ['service', 'consommable_non_stockable']) ? 'nullable' : 'required', 'integer', 'min:0'],
            'unite'         => ['nullable', 'string', 'max:20'],
            // Champs FNE (DGI)
            'remise_taux'          => ['nullable', 'numeric', 'min:0', 'max:100'],
            'code_tva_manuel'      => ['nullable', 'boolean'],
            'code_tva'             => ['nullable', 'string', 'in:TVA,TVAB,TVAC,TVAD,AUTRE'],
            'taxes_produit'        => ['nullable', 'array'],
            'taxes_produit.*.nom'  => ['required_with:taxes_produit.*.taux', 'string', 'max:100'],
            'taxes_produit.*.taux' => ['required_with:taxes_produit.*.nom', 'numeric', 'gt:0', 'max:100'],
        ], [
            'taxes_produit.*.taux.gt'  => 'Le taux d\'une taxe doit être strictement supérieur à 0 %.',
            'taxes_produit.*.taux.max' => 'Le taux d\'une taxe ne peut pas dépasser 100 %.',
            'taxes_produit.*.nom.required_with' => 'Chaque taxe doit avoir un nom.',
            'remise_taux.max' => 'La remise ne peut pas dépasser 100 %.',
        ]);

        $reference = null;
        if ($request->input('reference_auto') === '0' || $request->input('reference_auto') === 0 || $request->input('reference_auto') === 'false') {
            $request->validate([
                'reference' => [
                    'required',
                    'string',
                    'max:100',
                    \Illuminate\Validation\Rule::unique('produits')->where(function ($q) use ($entreprise) {
                        $q->where('entreprise_id', $entreprise->id);
                    })
                ]
            ]);
            $reference = trim($request->input('reference'));
        }

        $categorieId = self::categorieDeLaFiche($request, $entreprise);

        $sousCategorieId = self::sousCategorieDeLaFiche($request, $categorieId);

        $produit = Produit::create([
            'entreprise_id'     => $entreprise->id,
            'reference'         => $reference,
            'nom'               => $request->nom,
            'type'              => $request->type,
            'categorie_id'      => $categorieId ?: null,
            'sous_categorie_id' => $sousCategorieId ?: null,
            'prix_achat'        => $request->input('type') === 'service' ? 0 : $request->prix_achat,
            'prix_vente'        => $request->prix_vente,
            'taux_tva'          => $request->taux_tva,
            ...self::comptesDeLArticle($request, $entreprise, null, $categorieId ?: null),
            'unite'             => $request->unite,
            'remise_taux'       => floatval($request->input('remise_taux', 0)),
            'code_tva_manuel'   => $request->boolean('code_tva_manuel'),
            // « AUTRE » signale un taux hors barème : le code DGI est alors déduit
            // du taux saisi plutôt que stocké tel quel.
            'code_tva'          => ($request->boolean('code_tva_manuel') && $request->input('code_tva') !== 'AUTRE')
                ? $request->input('code_tva')
                : null,
        ]);

        $this->enregistrerTaxesProduit($produit, $request->input('taxes_produit', []));

        // Initialisation des stocks par point de vente.
        //
        // Uniquement pour ce qui se compte. Une fiche etait creee pour tous les
        // types, services compris, avec un stock minimum de 5 : une prestation
        // restait donc a 0 pour un seuil de 5 et figurait en permanence dans
        // « Alertes stock ». Pour un cabinet comptable, dont tous les articles
        // sont des missions, le tableau de bord n'annoncait que des ruptures —
        // sur des choses qui ne s'epuisent pas.
        if (!$produit->estStockable()) {
            return back()->with('succes', 'Produit ajouté au catalogue avec succès. Référence générée : ' . $produit->reference);
        }

        $pdvs = $entreprise->pointsDeVente;
        $defaultPdvId = session('point_de_vente_actif_id')
            ?? auth()->user()->point_de_vente_id
            ?? ($pdvs->first()->id ?? null);
        $sitesCategorie = $categorieId
            ? \App\Modules\Admin\Modeles\Categorie::where('entreprise_id', $entreprise->id)
                ->find($categorieId)?->pointsDeVente()->pluck('points_de_vente.id')->all() ?? []
            : [];
        // Un article stockable n'est référencé que sur le site où on le crée
        // (14/12/2026, propriétaire : « une entrée dans un point de vente reste
        // dans ce point de vente »). Les sites de sa catégorie le référençaient
        // tous : créé à Abengourou dans « POISSON », partagée avec Mbatto, il
        // apparaissait au stock, à l'inventaire et en caisse de Mbatto. Il
        // gagne un autre site par un mouvement (transfert, achat, entrée).
        $sitesReferences = $defaultPdvId ? [(int) $defaultPdvId] : $sitesCategorie;
        if ($categorieId && $sitesCategorie === [] && $defaultPdvId) {
            \App\Modules\Admin\Modeles\Categorie::where('entreprise_id', $entreprise->id)
                ->find($categorieId)?->pointsDeVente()->sync([(int) $defaultPdvId]);
        }
        if ($categorieId && $sitesCategorie === [] && $defaultPdvId) {
            \App\Modules\Admin\Modeles\Categorie::where('entreprise_id', $entreprise->id)
                ->find($categorieId)?->pointsDeVente()->syncWithoutDetaching([(int) $defaultPdvId]);
        }

        /*
         * La fiche s'ouvre à zéro partout, et la quantité de départ entre par
         * la porte.
         *
         * Elle était écrite ici, directement dans `stocks` : aucun mouvement ne
         * la portait, le journal des mouvements ne la montrait pas, et le CUMP
         * (Coût Unitaire Moyen Pondéré) restait à zéro — si bien que la
         * première sortie valorisait la marchandise à rien, et que la
         * comptabilité de stock partait fausse dès le premier article.
         */
        foreach ($pdvs as $pdv) {
            $isDefault = ($pdv->id == $defaultPdvId);
            \App\Modules\Admin\Modeles\Stock::create([
                'produit_id'          => $produit->id,
                'point_de_vente_id'   => $pdv->id,
                'quantite_disponible' => 0,
                'stock_minimum'       => $isDefault ? $request->input('stock_minimum', 5) : 5,
                'stock_maximum'       => 100,
                // Référencé sur le site où on le crée, et non sur tous
                // (20/10/2026). Sans site actif, partout, comme avant.
                'reference'           => in_array((int) $pdv->id, array_map('intval', $sitesReferences), true),
            ]);
        }

        $quantiteDeDepart = (float) $request->input('stock_actuel', 0);

        if ($defaultPdvId && $quantiteDeDepart > 0 && $produit->estStockable()) {
            \App\Modules\Admin\Services\StockService::entree(
                $produit,
                (int) $defaultPdvId,
                $quantiteDeDepart,
                \App\Modules\Admin\Modeles\MouvementStock::STOCK_INITIAL,
                // Le prix d'achat saisi vaut coût d'entrée : c'est la seule
                // valeur connue le jour où l'article naît, et elle devient le
                // premier CUMP.
                ['cout_unitaire' => (float) $produit->prix_achat, 'reference' => $produit->reference]
            );
        }

        $numeroSite = $defaultPdvId ? $produit->numeroAuSite((int) $defaultPdvId) : null;

        return back()->with([
            'succes' => 'Produit ajouté au catalogue avec succès. Référence générée : ' . $produit->reference
                . ($numeroSite ? ' · N° point de vente : #' . $numeroSite : ''),
        ] + self::avertissementInventaire($produit, $entreprise));
    }

    /**
     * Remplacer les taxes personnalisées d'un produit (champ `customTaxes` de
     * la FNE au niveau de l'article).
     *
     * Ces taxes sont recopiées sur les lignes de vente au moment de la
     * facturation : les modifier ici n'altère jamais une facture déjà émise.
     */
    private function enregistrerTaxesProduit(Produit $produit, $taxes): void
    {
        $produit->taxes()->delete();

        foreach ((array) $taxes as $taxe) {
            $nom  = trim((string) ($taxe['nom'] ?? ''));
            $taux = floatval($taxe['taux'] ?? 0);

            if ($nom === '' || $taux <= 0 || $taux > 100) {
                continue;
            }

            $produit->taxes()->create(['nom' => $nom, 'taux' => $taux]);
        }
    }

    /**
     * Basculer le statut d'un produit entre actif et archivé.
     */
    public function archiver(Produit $produit): RedirectResponse
    {
        abort_unless($produit->entreprise_id === Auth::user()->entreprise_id, 404);

        $produit->update([
            'statut' => $produit->statut === 'actif' ? 'archive' : 'actif',
        ]);

        $msg = $produit->statut === 'archive'
            ? 'Produit archivé avec succès.'
            : 'Produit restauré dans le catalogue.'
        ;

        return back()->with('succes', $msg);
    }

    /**
     * Servir la photo d'un article quand `public/storage` n'est pas posé.
     *
     * Le chemin normal reste le lien de stockage, servi par le serveur web
     * sans passer par PHP. Mais une installation où `php artisan storage:link`
     * n'a pas été lancé rendait des adresses en 404 (Not Found — introuvable)
     * sans que rien ne le dise : les vignettes basculaient silencieusement sur
     * l'image d'attente, et les fonds de carte de l'écran de vente restaient
     * vides. Plutôt que d'exiger une commande dont personne ne se souvient,
     * l'application sait servir ses propres images.
     *
     * L'accès reste celui des données de l'entreprise : la photo d'un article
     * du voisin se refuse comme l'article lui-même.
     */
    public function voirPhoto(Produit $produit): StreamedResponse
    {
        abort_unless($produit->entreprise_id === Auth::user()->entreprise_id, 404);

        $chemin = $produit->photo;

        // Le chemin vient de la base, mais il a été écrit par un formulaire :
        // on ne descend pas dans l'arborescence sur la foi d'une colonne.
        abort_if(!$chemin || str_contains($chemin, '..') || !Storage::disk('public')->exists($chemin), 404);

        return Storage::disk('public')->response($chemin);
    }

    /**
     * Upload photo depuis l'interface web ou l'API mobile.
     * Retourne JSON pour l'API, redirect pour le web.
     */
    public function uploaderPhoto(Request $request, Produit $produit): JsonResponse
    {
        abort_unless($produit->entreprise_id === Auth::user()->entreprise_id, 404);

        $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        // Supprimer l'ancienne photo si elle existe
        if ($produit->photo) {
            Storage::disk('public')->delete($produit->photo);
        }

        $extension = $request->file('photo')->extension();
        $chemin    = 'produits/' . Str::uuid() . '.' . $extension;

        /*
         * L'écriture peut échouer, et elle le fait en production.
         *
         * Constaté le 25/09/2026 sur le serveur : « Erreur upload photo. »,
         * sans un mot de plus. Le dépôt écrit dans `storage/app/public`, un
         * répertoire que l'hébergement mutualisé ne rend pas toujours
         * inscriptible — et l'écran ne distinguait pas ce cas d'une session
         * expirée ou d'un fichier refusé.
         *
         * Le message dit désormais ce qui s'est passé. Un défaut qu'on ne peut
         * pas nommer ne se corrige pas : il se contourne, ou on l'abandonne.
         */
        try {
            $ecrit = $request->file('photo')->storeAs('', $chemin, 'public');
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("Photo d'article non enregistrée", [
                'produit' => $produit->id,
                'chemin'  => $chemin,
                'erreur'  => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => "Le fichier n'a pas pu être écrit sur le serveur. "
                    . "Le répertoire « storage/app/public/produits » doit être inscriptible.",
            ], 500);
        }

        if ($ecrit === false) {
            return response()->json([
                'success' => false,
                'message' => "Le fichier n'a pas pu être écrit sur le serveur. "
                    . "Vérifiez les droits du répertoire « storage/app/public/produits ».",
            ], 500);
        }

        $produit->update(['photo' => $chemin]);

        return response()->json([
            'success'   => true,
            'photo_url' => $produit->photo_url,
        ]);
    }

    public function modifier(Request $request, Produit $produit): RedirectResponse
    {
        abort_unless($produit->entreprise_id === Auth::user()->entreprise_id, 404);
        $entreprise = Auth::user()->entreprise;

        $isService = ($request->input('type') === 'service');
        $isNoStock = ($isService || $request->input('type') === 'consommable_non_stockable');

        $request->validate([
            'nom'           => ['required', 'string', 'max:200'],
            'type'          => ['required', 'string', 'in:marchandise,matiere_premiere,produit_fini,consommable_stockable,consommable_non_stockable,service'],
            'categorie_id'  => ['nullable', 'string'],
            'sous_categorie_id' => ['nullable', 'string'],
            'nouvelle_categorie' => ['nullable', 'string', 'max:100'],
            'prefixe_categorie' => ['nullable', 'string', 'max:5'],
            'nouvelle_sous_categorie' => ['nullable', 'string', 'max:100'],
            'prix_achat'    => [$isService ? 'nullable' : 'required', 'numeric', 'min:0'],
            'prix_vente'    => ['required', 'numeric', 'min:0'],
            'taux_tva'      => ['required', 'numeric', 'min:0'],
            // Comptabilité éteinte, ces deux champs ne sont plus à l'écran
            // (chantier 3.3) : le serveur décide, voir `comptesDeLArticle()`.
            // Exigés seulement quand la case « personnaliser » est cochée
            // (chantier 6.4) : sinon l'article hérite.
            'compte_vente'  => [$entreprise->comptabiliteOuverte() && $request->boolean('comptes_personnalises') ? 'required' : 'nullable', 'string', 'max:20'],
            'compte_achat'  => [$entreprise->comptabiliteOuverte() && $request->boolean('comptes_personnalises') ? 'required' : 'nullable', 'string', 'max:20'],
            // La quantite n'est plus modifiable depuis le catalogue : le champ
            // est en lecture seule et rien ne l'envoie. La regle reste
            // permissive pour ne pas refuser une requete qui le porterait
            // encore -- elle sera simplement ignoree.
            'stock_actuel'  => ['nullable', 'integer'],
            'stock_minimum' => [$isNoStock ? 'nullable' : 'required', 'integer', 'min:0'],
            'unite'         => ['nullable', 'string', 'max:20'],
            // Champs FNE (DGI)
            'remise_taux'          => ['nullable', 'numeric', 'min:0', 'max:100'],
            'code_tva_manuel'      => ['nullable', 'boolean'],
            'code_tva'             => ['nullable', 'string', 'in:TVA,TVAB,TVAC,TVAD,AUTRE'],
            'taxes_produit'        => ['nullable', 'array'],
            'taxes_produit.*.nom'  => ['required_with:taxes_produit.*.taux', 'string', 'max:100'],
            'taxes_produit.*.taux' => ['required_with:taxes_produit.*.nom', 'numeric', 'gt:0', 'max:100'],
            // Le suivi par lot et son préavis. La colonne est un `smallint` :
            // sans borne, une valeur démesurée serait tronquée en base, et le
            // préavis vaudrait autre chose que ce qui a été saisi.
            'date_arrivee'       => ['nullable', 'date'],
            'date_peremption'    => ['nullable', 'date'],
            'suivi_par_lot'      => ['nullable', 'boolean'],
            'preavis_peremption' => ['nullable', 'integer', 'min:0', 'max:3650'],
            // L'emballage consigné : il ne se posait que par l'import.
            'prix_consignation'  => ['nullable', 'numeric', 'min:0'],
            'delai_retour_jours' => ['nullable', 'integer', 'min:1', 'max:3650'],
        ], [
            'taxes_produit.*.taux.gt'  => 'Le taux d\'une taxe doit être strictement supérieur à 0 %.',
            'taxes_produit.*.taux.max' => 'Le taux d\'une taxe ne peut pas dépasser 100 %.',
            'taxes_produit.*.nom.required_with' => 'Chaque taxe doit avoir un nom.',
            'remise_taux.max' => 'La remise ne peut pas dépasser 100 %.',
            'preavis_peremption.max' => 'Un préavis de péremption se compte en jours, dix ans au plus.',
        ]);

        $categorieId = self::categorieDeLaFiche($request, $entreprise);

        $sousCategorieId = self::sousCategorieDeLaFiche($request, $categorieId);

        // Si la catégorie change et qu'aucune référence n'existe ou si on veut la recalculer
        // Notons que si le produit change de catégorie, on peut éventuellement générer une nouvelle référence, 
        // mais pour la traçabilité il vaut mieux garder l'originale à moins que l'utilisateur le souhaite.
        // La spécification demande "génération automatique et unique basée sur la catégorie" à la création.
        // Restons fidèles à la création pour garder la cohérence historique.

        // Le prix d'un site (20/10/2026) : sur une entreprise de plusieurs
        // sites, le prix saisi vaut pour le site actif seulement — sauf si
        // l'on coche « appliquer à tous les points de vente ».
        $siteDuPrix = Produit::siteDuPrix($entreprise->id);
        $prixPourLeSite = $siteDuPrix && !$request->boolean('prix_tous_sites');

        $produit->update([
            'nom'               => $request->nom,
            'type'              => $request->type,
            'categorie_id'      => $categorieId ?: null,
            'sous_categorie_id' => $sousCategorieId ?: null,
            'prix_achat'        => $isService ? 0 : $request->prix_achat,
            'prix_vente'        => $prixPourLeSite ? $produit->getRawOriginal('prix_vente') : $request->prix_vente,
            'taux_tva'          => $request->taux_tva,
            ...self::comptesDeLArticle($request, $entreprise, $produit, $categorieId ?: null),
            'unite'             => $request->unite,
            'remise_taux'       => floatval($request->input('remise_taux', 0)),
            'code_tva_manuel'   => $request->boolean('code_tva_manuel'),
            // « AUTRE » signale un taux hors barème : le code DGI est alors déduit
            // du taux saisi plutôt que stocké tel quel.
            'code_tva'          => ($request->boolean('code_tva_manuel') && $request->input('code_tva') !== 'AUTRE')
                ? $request->input('code_tva')
                : null,
            // **Ces deux champs étaient au formulaire et n'étaient pas
            // enregistrés.** L'utilisateur saisissait une date de péremption,
            // l'écran la reprenait vide à la visite suivante, et l'alerte des
            // rebuts ne voyait jamais l'article.
            'date_arrivee'       => $request->input('date_arrivee') ?: null,
            'date_peremption'    => $request->input('date_peremption') ?: null,
            // Le suivi par lot : la péremption appartient à l'arrivage, pas à
            // l'article. Une pharmacie qui reçoit trois arrivages de
            // paracétamol n'enregistrait qu'une date, la saisie du troisième
            // écrasant les deux premiers.
            'suivi_par_lot'      => $request->boolean('suivi_par_lot'),
            'preavis_peremption' => (int) $request->input('preavis_peremption', 30),
        ] + ($request->has('prix_consignation') ? [
            // Absents d'un formulaire (la fenêtre de modification rapide ne les
            // porte pas), ils ne s'effacent pas.
            'prix_consignation'  => $request->filled('prix_consignation') ? (float) $request->input('prix_consignation') : null,
            'delai_retour_jours' => $request->filled('delai_retour_jours') ? (int) $request->input('delai_retour_jours') : null,
        ] : []));

        $this->enregistrerTaxesProduit($produit, $request->input('taxes_produit', []));

        $pdvId = session('point_de_vente_actif_id')
            ?? auth()->user()->point_de_vente_id 
            ?? ($entreprise->pointsDeVente->first()->id ?? null);

        /*
         * **Le catalogue ne corrige plus la quantité.**
         *
         * Modifier un article réécrivait `quantite_disponible` avec ce que
         * portait le formulaire : la quantité montait ou descendait sans
         * mouvement, sans trace de qui l'avait fait ni pourquoi, et sans que le
         * CUMP en tienne compte. C'est une correction d'inventaire déguisée, et
         * l'inventaire a son écran — qui, lui, écrit l'écart, le date et le
         * signe.
         *
         * Le seuil d'alerte, lui, reste ici : c'est un réglage, pas une
         * quantité.
         */
        if ($pdvId && !$isNoStock) {
            \App\Modules\Admin\Modeles\Stock::updateOrCreate([
                'produit_id'        => $produit->id,
                'point_de_vente_id' => $pdvId,
            ], [
                'stock_minimum' => $request->input('stock_minimum', 5),
            ]);
        }

        if ($prixPourLeSite) {
            $fiche = \App\Modules\Admin\Modeles\Stock::firstOrNew(['produit_id' => $produit->id, 'point_de_vente_id' => $siteDuPrix]);
            if (!$fiche->exists) {
                $fiche->fill(['quantite_disponible' => 0, 'stock_minimum' => 5, 'stock_maximum' => 100]);
                $fiche->reference = true;
            }
            $fiche->prix_vente = $request->prix_vente;
            $fiche->save();
        } elseif ($request->boolean('prix_tous_sites')) {
            // Un seul prix pour tous : les prix propres aux sites s'effacent.
            \App\Modules\Admin\Modeles\Stock::where('produit_id', $produit->id)->update(['prix_vente' => null]);
        }

        return back()->with(['succes' => 'Produit mis à jour avec succès.'
            . ($prixPourLeSite ? ' Prix appliqué à ' . (session('point_de_vente_actif_nom') ?? 'ce point de vente') . ' seulement.' : '')]
            + self::avertissementInventaire($produit, $entreprise));
    }

    /**
     * Référencer un article sur un point de vente, ou l'en retirer
     * (20/10/2026) : le site ne le propose plus en caisse ni en stock.
     * Un membre affecté ne règle que son site (`ImposerLeSiteDeTravail`).
     */
    public function referencer(Request $request, Produit $produit): RedirectResponse
    {
        abort_unless($produit->entreprise_id === Auth::user()->entreprise_id, 404);

        $donnees = $request->validate([
            'point_de_vente_id' => ['required', 'integer'],
            'reference'         => ['required', 'boolean'],
        ]);
        $site = \App\Modules\Admin\Modeles\PointDeVente::where('entreprise_id', $produit->entreprise_id)
            ->findOrFail($donnees['point_de_vente_id']);

        $fiche = \App\Modules\Admin\Modeles\Stock::firstOrNew(['produit_id' => $produit->id, 'point_de_vente_id' => $site->id]);
        $referencer = (bool) $donnees['reference'];

        if (!$referencer && (float) $fiche->quantite_disponible > 0) {
            return back()->with('erreur', "« {$produit->nom} » a encore du stock à {$site->nom} : transférez-le ou soldez-le avant de le retirer de ce site.");
        }

        if (!$fiche->exists) {
            $fiche->fill(['quantite_disponible' => 0, 'stock_minimum' => 5, 'stock_maximum' => 100]);
        }
        $fiche->reference = $referencer;
        $fiche->save();

        return back()->with('succes', $referencer
            ? "« {$produit->nom} » est maintenant proposé à {$site->nom}."
            : "« {$produit->nom} » n'est plus proposé à {$site->nom}.");
    }

    /**
     * Page fiche détaillée d'un produit.
     */
    public function fiche(Produit $produit): View
    {
        abort_unless($produit->entreprise_id === Auth::user()->entreprise_id, 404);

        // Un membre affecté n'ouvre que les articles de son site (audit du 23/11/2026).
        if ($site = \App\Modules\Admin\Services\SiteAutorise::siteImpose()) {
            abort_unless(Produit::whereKey($produit->id)->visiblesAuSite($site)->exists(), 404);
        }

        $produit->load(['category', 'sousCategorieRelation', 'stocks.pointDeVente', 'detailsLibres']);

        // Les comptes proposés à l'exception (chantier 6.4), comme sur la
        // liste des articles.
        $comptes = \App\Modules\Admin\Modeles\PlanComptable::obtenirComptesPrioritaires($produit->entreprise_id);

        return view('admin::produits.fiche', compact('produit', 'comptes'));
    }

    /**
     * Modifier la description inventaire uniquement.
     */
    public function description(Request $request, Produit $produit): RedirectResponse
    {
        abort_unless($produit->entreprise_id === Auth::user()->entreprise_id, 404);

        $request->validate([
            'description_inventaire' => ['nullable', 'string', 'max:5000'],
        ]);

        $produit->update(['description_inventaire' => $request->input('description_inventaire')]);

        return back()->with('succes', 'Description inventaire mise à jour.');
    }

    /**
     * Ajouter un ou plusieurs détails libres.
     */
    public function ajouterDetails(Request $request, Produit $produit): RedirectResponse
    {
        abort_unless($produit->entreprise_id === Auth::user()->entreprise_id, 404);

        $request->validate([
            'details'             => ['required', 'array', 'min:1'],
            'details.*.titre'     => ['required', 'string', 'max:150'],
            'details.*.description' => ['nullable', 'string', 'max:2000'],
        ]);

        $ordre = $produit->detailsLibres()->max('ordre') ?? 0;

        foreach ($request->input('details', []) as $d) {
            if (!empty($d['titre'])) {
                ProduitDetailLibre::create([
                    'produit_id'  => $produit->id,
                    'titre'       => $d['titre'],
                    'description' => $d['description'] ?? '',
                    'ordre'       => ++$ordre,
                ]);
            }
        }

        return back()->with('succes', 'Détail(s) libre(s) ajouté(s) avec succès.');
    }

    /**
     * Supprimer un détail libre.
     */
    public function supprimerDetail(ProduitDetailLibre $detail): RedirectResponse
    {
        abort_unless(
            Produit::where('id', $detail->produit_id)
                ->where('entreprise_id', Auth::user()->entreprise_id)
                ->exists(),
            404
        );

        $detail->delete();

        return back()->with('succes', 'Détail supprimé.');
    }

    public function calculerReference(Request $request): JsonResponse
    {
        $entreprise = Auth::user()->entreprise;
        $entrepriseId = $entreprise->id;
        $categorieId  = $request->input('categorie_id');
        $reference    = \App\Modules\Admin\Modeles\Produit::genererReference($entrepriseId, $categorieId);

        $siteId = session('point_de_vente_actif_id')
            ?? auth()->user()->point_de_vente_id
            ?? $entreprise->pointsDeVente()->orderBy('id')->value('id');
        $numeroSite = ($siteId && \App\Modules\Admin\Modeles\Stock::colonneNumeroProduitExiste())
            ? \App\Modules\Admin\Modeles\Stock::prochainNumeroProduit((int) $siteId)
            : null;
        $siteNom = $siteId
            ? (session('point_de_vente_actif_nom') ?: \App\Modules\Admin\Modeles\PointDeVente::whereKey($siteId)->value('nom'))
            : null;

        return response()->json([
            'reference'   => $reference,
            'numero_site' => $numeroSite,
            'site_nom'    => $siteNom,
        ]);
    }

    /**
     * Les comptes de vente et d'achat d'un article, selon que la comptabilité
     * est ouverte ou non.
     *
     * Ouverte : ce que l'utilisateur a choisi. Éteinte, l'écran ne montre plus
     * aucun compte (chantier 3.3) et ce qui serait posté est ignoré : un
     * article neuf prend le compte de sa famille, sinon 701000 / 601000 ; un
     * article existant garde les siens — les écraser réécrirait en silence des
     * imputations choisies quand la comptabilité était ouverte.
     *
     * Pas de colonne vide : elle n'en accepte pas, et son défaut historique
     * (`701100`) est précisément la ventilation géographique que la section
     * 5 bis du journal a jugée fausse.
     *
     * @return array{compte_vente: string, compte_achat: string}
     */
    /**
     * La sous-catégorie de la fiche : une sous-catégorie de la catégorie
     * retenue, une à créer, ou aucune. Même défaut que la catégorie : la
     * chaîne `nouvelle` sans nom partait telle quelle en base.
     */
    private static function sousCategorieDeLaFiche(Request $request, ?int $categorieId): ?int
    {
        $valeur = trim((string) $request->input('sous_categorie_id', ''));

        if ($valeur === '' || !$categorieId) {
            return null;
        }

        if ($valeur === 'nouvelle') {
            if (!$request->filled('nouvelle_sous_categorie')) {
                return null;
            }

            return \App\Modules\Admin\Modeles\SousCategorie::create([
                'categorie_id' => $categorieId,
                'nom'          => trim($request->input('nouvelle_sous_categorie')),
            ])->id;
        }

        if (ctype_digit($valeur) && \App\Modules\Admin\Modeles\SousCategorie::where('categorie_id', $categorieId)->whereKey((int) $valeur)->exists()) {
            return (int) $valeur;
        }

        return null;
    }

    /**
     * La catégorie choisie sur la fiche, ou celle qu'on y crée à la volée.
     *
     * Créée ici, elle reçoit les comptes de stock et de variation du type de
     * l'article (recette du 08/10/2026) : sans eux, aucun de ses articles
     * n'écrivait à l'inventaire permanent, et rien ne le disait. Les comptes
     * de vente et d'achat, eux, restent à l'héritage — configuration globale
     * puis défaut —, comme pour toute catégorie.
     */
    /**
     * La catégorie choisie sur la fiche : un identifiant de l'entreprise,
     * une catégorie à créer, ou aucune.
     *
     * En production (MySQL), choisir « Nouvelle catégorie » sans lui donner
     * de nom renvoyait la chaîne `nouvelle` telle quelle, insérée dans
     * `produits.categorie_id` : erreur 500 « Incorrect integer value »
     * (SQLite, celui des épreuves, l'acceptait sans rien dire). Toute valeur
     * qui n'est pas une catégorie de l'entreprise est désormais refusée par
     * un message — l'identifiant d'une catégorie d'une autre entreprise
     * passait aussi.
     */
    private static function categorieDeLaFiche(Request $request, $entreprise): ?int
    {
        $categorieId = trim((string) $request->input('categorie_id', ''));

        if ($categorieId === '') {
            return null;
        }

        if ($categorieId === 'nouvelle' && !$request->filled('nouvelle_categorie')) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'nouvelle_categorie' => 'Donnez un nom à la nouvelle catégorie, ou choisissez une catégorie existante.',
            ]);
        }

        if ($categorieId !== 'nouvelle') {
            if (!ctype_digit($categorieId) || !\App\Modules\Admin\Modeles\Categorie::where('entreprise_id', $entreprise->id)->whereKey((int) $categorieId)->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'categorie_id' => 'Cette catégorie n\'existe pas dans votre catalogue.',
                ]);
            }

            return (int) $categorieId;
        }

        $prefixe = strtoupper(trim((string) $request->input('prefixe_categorie')));
        if (empty($prefixe)) {
            $prefixe = strtoupper(substr(preg_replace('/[^a-zA-Z]/', '', trim($request->input('nouvelle_categorie'))), 0, 4));
        }
        if (empty($prefixe)) {
            $prefixe = 'PROD';
        }

        // Unicité du préfixe
        $prefixeOriginal = $prefixe;
        $compteur = 1;
        while (\App\Modules\Admin\Modeles\Categorie::where('entreprise_id', $entreprise->id)->where('prefixe', $prefixe)->exists()) {
            $prefixe = substr($prefixeOriginal, 0, 3) . $compteur;
            $compteur++;
        }

        return \App\Modules\Admin\Modeles\Categorie::create([
            'entreprise_id' => $entreprise->id,
            'nom'           => trim($request->input('nouvelle_categorie')),
            'prefixe'       => $prefixe,
            ...\App\Modules\Admin\Modeles\Categorie::comptesDeStockPourType($request->input('type')),
        ])->id;
    }

    /**
     * Ce qu'il faut dire d'un article qui se stocke sans pouvoir écrire à
     * l'inventaire permanent — sa catégorie n'a pas de compte de stock ou de
     * variation. Rien, si la comptabilité est éteinte ou si tout est en ordre.
     *
     * @return array<string, mixed>
     */
    private static function avertissementInventaire(Produit $produit, $entreprise): array
    {
        $produit = $produit->fresh('categorieRelation');

        if (!$entreprise->comptabiliteOuverte()
            || !$produit->estStockable()
            || \App\Modules\Admin\Services\ImputationService::peutTenirLInventairePermanent($produit)) {
            return [];
        }

        $famille = $produit->categorieRelation?->nom;

        return [
            'avertissement' => 'Les mouvements de stock de « ' . $produit->nom . ' » ne passeront pas en comptabilité : '
                . ($famille
                    ? 'sa catégorie « ' . $famille . ' » n\'a pas de compte de stock et de variation. Renseignez-les dans la configuration des comptes.'
                    : 'sans catégorie, il n\'a pas de compte de stock et de variation. Rangez-le dans une catégorie qui les porte.'),
            'avertissement_action' => ['url' => route('admin.comptabilite.configuration'), 'label' => 'Configuration des comptes'],
        ];
    }

    private static function comptesDeLArticle(Request $request, $entreprise, ?Produit $existant, $categorieId): array
    {
        if ($entreprise->comptabiliteOuverte()) {
            // La case cochée : l'exception, portée par l'article, prime sur la
            // configuration globale (chantier 6.4).
            if ($request->boolean('comptes_personnalises')) {
                return ['compte_vente' => $request->compte_vente, 'compte_achat' => $request->compte_achat];
            }

            // Décochée : l'article revient à l'héritage — et ne garde pas en
            // silence l'ancienne valeur, qui passerait sinon pour une
            // exception à la prochaine lecture.
            $modele = new Produit([
                'entreprise_id' => $entreprise->id,
                'type'          => $request->input('type', $existant?->type),
                'categorie_id'  => $categorieId,
            ]);

            return [
                'compte_vente' => \App\Modules\Admin\Services\ImputationService::compteHerite($modele, 'compte_vente'),
                'compte_achat' => \App\Modules\Admin\Services\ImputationService::compteHerite($modele, 'compte_achat'),
            ];
        }

        if ($existant) {
            return [
                'compte_vente' => $existant->compte_vente ?: config('selflow.plan_comptable_defaut.vente_defaut'),
                'compte_achat' => $existant->compte_achat ?: config('selflow.plan_comptable_defaut.achat_defaut'),
            ];
        }

        $famille = $categorieId ? \App\Modules\Admin\Modeles\Categorie::where('entreprise_id', $entreprise->id)->find($categorieId) : null;

        return [
            'compte_vente' => trim((string) $famille?->compte_vente) ?: config('selflow.plan_comptable_defaut.vente_defaut'),
            'compte_achat' => trim((string) $famille?->compte_achat) ?: config('selflow.plan_comptable_defaut.achat_defaut'),
        ];
    }
}
