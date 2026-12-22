<?php

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Modeles\Achat;
use App\Modules\Admin\Modeles\AchatDetail;
use App\Modules\Admin\Modeles\Client;
use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Admin\Modeles\PortailFneFactureRecue;
use App\Modules\Admin\Modeles\PortailFneFactureRecueLigne;
use App\Modules\Admin\Modeles\Produit;
use App\Modules\Admin\Modeles\PropositionStock;
use App\Modules\Admin\Modeles\TresorerieJournal;
use App\Modules\Admin\Modeles\Vente;
use App\Modules\Admin\Modeles\VenteDetail;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Les factures relevées sur le portail FNE deviennent des ventes de Selflow.
 *
 * Demandé par le propriétaire du projet le 23/11/2026 : une facture émise hors
 * de Selflow, directement sur la plateforme de la DGI, est une facture comme
 * une autre — elle compte dans les indicateurs, le solde du client et la
 * comptabilité, et s'affiche normalisée, sans bouton « Normaliser ».
 *
 * ## Ce que cela touche du périmètre FNE gelé
 *
 * Exception n° 3 de `CLAUDE.md`, sur demande explicite du propriétaire. Rien
 * ne part à la DGI : `FneService`, les payloads, le code QR et le timbre ne
 * sont ni appelés ni modifiés. On écrit sur la vente ce que la plateforme a
 * **déjà certifié** — son numéro FNE, son lien de vérification, ses montants
 * et son timbre — exactement comme le fait une normalisation réussie.
 *
 * ## Ce qui n'est jamais repris
 *
 * Une facture dont le numéro FNE existe déjà sur une vente de Selflow, dans
 * n'importe quelle entreprise du même NCC : c'est une pièce que Selflow a
 * normalisée lui-même. Elle est marquée rapprochée, et la vente reste seule.
 */
class IntegrationFacturePortailService
{
    /** Ce que le portail écrit pour un client sans identité. */
    private const CLIENTS_DE_PASSAGE = ['clientdepassage', 'passage', 'clientpassage', ''];

    /** `paymentMethod` du portail → mode de paiement de Selflow. */
    private const MODES = [
        'cash'         => 'Espèces',
        'mobile-money' => 'Mobile Money',
        'mobilemoney'  => 'Mobile Money',
        'card'         => 'Banque',
        'transfer'     => 'Banque',
        'check'        => 'Banque',
        'deferred'     => 'Crédit',
    ];

    public const VENTE       = 'vente';
    public const AVOIR_VENTE = 'avoir_vente';
    public const ACHAT       = 'achat';
    public const AVOIR_ACHAT = 'avoir_achat';

    public const LIBELLES = [
        self::VENTE       => 'Factures de vente',
        self::AVOIR_VENTE => 'Avoirs clients',
        self::ACHAT       => 'Factures d’achat',
        self::AVOIR_ACHAT => 'Avoirs fournisseurs',
    ];

    /**
     * L'intégration d'une seule section (22/12/2026) : « intégrer uniquement
     * les avoirs ». `null` : toutes.
     */
    private ?string $seulement = null;

    public function limiterA(?string $nature): self
    {
        $this->seulement = isset(self::LIBELLES[$nature ?? '']) ? $nature : null;

        return $this;
    }

    /** La nature d'une pièce du portail, d'après sa liste et son sous-type. */
    public static function nature(PortailFneFactureRecue $facture): ?string
    {
        $emise = $facture->liste_portail === PortailFneFactureRecue::LISTE_EMISES;
        $recue = $facture->liste_portail === 'received';

        return match (true) {
            $emise && $facture->subtype === 'normal' => self::VENTE,
            $emise && $facture->subtype === 'refund' => self::AVOIR_VENTE,
            $recue && $facture->subtype === 'normal' => self::ACHAT,
            $recue && $facture->subtype === 'refund' => self::AVOIR_ACHAT,
            default => null,
        };
    }

    /**
     * Les pièces du portail qui attendent d'être intégrées : factures et
     * avoirs, émis et reçus (23/11/2026, « tous les types dans le même
     * style »).
     */
    public function enAttente(Entreprise $entreprise, bool $rapprocher = true): Collection
    {
        if ($rapprocher) {
            $this->rapprocherCeQueSelflowConnait($entreprise);
        }

        // Des pièces LÉGÈRES (16/12/2026) : ni leurs lignes ni leur contenu
        // brut. Pour L'ARTISAN AUTOMOBILE (6 556 pièces), la liste chargeait
        // toutes les lignes et faisait deux requêtes par pièce reçue, à chaque
        // lot de « Tout intégrer » : deux pièces intégrées en dix minutes.
        // `completes()` charge le reste, pour les seules pièces traitées.
        return self::piecesEnAttente($entreprise, self::COLONNES_LEGERES);
    }

    /** Ce qu'il faut pour lister, compter et filtrer les pièces en attente. */
    private const COLONNES_LEGERES = [
        'id', 'entreprise_id', 'login', 'reference', 'liste_portail', 'subtype',
        'emetteur_ncc', 'emetteur_nom', 'date_facture', 'statut_rapprochement', 'achat_id', 'point_de_vente_id',
    ];

    /**
     * Les pièces données, complètes (lignes et contenu brut), dans le même
     * ordre : celles d'une page, ou d'un lot à intégrer.
     */
    public function completes(Collection $pieces): Collection
    {
        $ids = $pieces->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($ids === []) {
            return collect();
        }
        $parId = PortailFneFactureRecue::with('lignes')->whereIn('id', $ids)->get()->keyBy('id');

        return collect($ids)->map(fn (int $id) => $parId->get($id))->filter()->values();
    }

    /**
     * La requête des pièces en attente, et l'écart de nos propres BAPA revenus
     * par le relevé des achats, en une seule passe : un ensemble des numéros
     * de nos achats, plutôt que deux requêtes par pièce reçue.
     *
     * Seule une pièce REÇUE peut être notre propre BAPA. Sur une pièce émise,
     * l'émetteur est toujours notre NCC : le test l'écartait, et la page
     * restait vide alors que 158 factures attendaient (23/11/2026).
     */
    private static function piecesEnAttente(Entreprise $entreprise, array $colonnes): Collection
    {
        $nccEntreprise = strtoupper(preg_replace('/\s+/', '', (string) $entreprise->ncc));
        $nosBapa = Achat::query()
            ->whereNotNull('numero_fne')
            ->whereHas('pointDeVente', fn ($q) => $q->where('entreprise_id', $entreprise->id))
            ->pluck('numero_fne')->flip();

        return PortailFneFactureRecue::query()
            ->where('entreprise_id', $entreprise->id)
            ->whereIn('liste_portail', [PortailFneFactureRecue::LISTE_EMISES, 'received'])
            ->whereIn('subtype', ['normal', 'refund'])
            ->whereNull('achat_id')
            ->where(fn ($q) => $q->whereNull('statut_rapprochement')
                ->orWhereNotIn('statut_rapprochement', [PortailFneFactureRecue::RAPPROCHEE, PortailFneFactureRecue::ECARTEE]))
            ->orderBy('date_facture')
            ->orderBy('id')
            ->get($colonnes)
            ->reject(fn ($f) => $f->liste_portail === 'received' && (
                ($nccEntreprise !== '' && strtoupper(preg_replace('/\s+/', '', (string) $f->emetteur_ncc)) === $nccEntreprise)
                || ($f->reference && isset($nosBapa[$f->reference]))
            ))
            ->values();
    }

    /**
     * Le nombre de factures qui attendent d'être intégrées (15/12/2026) : la
     * pastille rouge du menu et le bandeau des autres pages.
     *
     * Il se lit sur chaque page : pas de chargement des lignes, pas de
     * rapprochement (c'est la page elle-même qui le fait), une requête légère
     * gardée deux minutes. Une facture compte une fois par numéro FNE, comme
     * les filtres de la page.
     */
    public static function nombreEnAttente(Entreprise $entreprise): int
    {
        return (int) \Illuminate\Support\Facades\Cache::remember(self::cleNombreEnAttente($entreprise->id), 120, function () use ($entreprise) {
            if (! Schema::hasTable('portail_fne_factures_recues') || ! Schema::hasColumn('portail_fne_factures_recues', 'liste_portail')) {
                return 0;
            }

            // Notre propre BAPA revenu par le relevé des achats : écarté,
            // comme sur la page (même passe que la page).
            return self::piecesEnAttente($entreprise, ['id', 'reference', 'liste_portail', 'emetteur_ncc', 'date_facture'])
                ->unique(fn ($f) => $f->reference ?: '#' . $f->id)
                ->count();
        });
    }

    public static function cleNombreEnAttente(int $entrepriseId): string
    {
        return 'factures_fne_a_integrer:' . $entrepriseId;
    }

    public static function oublierNombreEnAttente(int $entrepriseId): void
    {
        \Illuminate\Support\Facades\Cache::forget(self::cleNombreEnAttente($entrepriseId));
    }

    /**
     * Les factures que Selflow a normalisées lui-même : rapprochées, jamais
     * reprises. On cherche dans toutes les entreprises du même NCC — le
     * 23/11/2026, douze des vingt-neuf factures relevées pour DC-KNOWING CGA
     * (n° 29) avaient été normalisées sous l'ancienne fiche (n° 10).
     */
    public function rapprocherCeQueSelflowConnait(Entreprise $entreprise, ?array $seulement = null): int
    {
        $memeNcc = Entreprise::query()->whereNotNull('ncc')->get()
            ->filter(fn (Entreprise $e) => EntreprisePortailFne::comparable($e->ncc) === EntreprisePortailFne::comparable($entreprise->ncc))
            ->pluck('id');

        $factures = PortailFneFactureRecue::query()
            ->where('entreprise_id', $entreprise->id)
            // Les pièces reçues aussi (16/12/2026) : un achat déjà saisi dans
            // Selflow sous le numéro du fournisseur partait « à compléter à la
            // main » au lieu d'être rapproché. Le traitement des reçues plus
            // bas n'était jamais atteint.
            ->whereIn('liste_portail', [PortailFneFactureRecue::LISTE_EMISES, 'received'])
            ->whereNull('achat_id')
            ->when($seulement !== null, fn ($q) => $q->whereIn('id', $seulement))
            ->where(fn ($q) => $q->whereNull('statut_rapprochement')
                ->orWhere('statut_rapprochement', '!=', PortailFneFactureRecue::RAPPROCHEE))
            // Sans le contenu brut (16/12/2026) : des milliers de pièces
            // relues à chaque passage pour n'en comparer que le numéro.
            ->get(['id', 'entreprise_id', 'reference', 'liste_portail', 'statut_rapprochement', 'achat_id']);

        if ($factures->isEmpty()) {
            return 0;
        }

        $ventes = Vente::query()
            ->with('pointDeVente:id,entreprise_id')
            ->whereIn('numero_fne', $factures->where('liste_portail', PortailFneFactureRecue::LISTE_EMISES)->pluck('reference')->filter())
            ->whereHas('pointDeVente', fn ($q) => $q->whereIn('entreprise_id', $memeNcc))
            ->get()
            ->keyBy('numero_fne');

        // Les pièces reçues déjà saisies : l'achat porte le numéro du fournisseur.
        $achats = Achat::query()
            ->with('pointDeVente:id,entreprise_id')
            ->whereIn('numero_facture_fournisseur', $factures->where('liste_portail', 'received')->pluck('reference')->filter())
            ->whereHas('pointDeVente', fn ($q) => $q->whereIn('entreprise_id', $memeNcc))
            ->get()
            ->keyBy('numero_facture_fournisseur');

        $n = 0;
        foreach ($factures as $facture) {
            if ($facture->liste_portail === 'received') {
                $achat = $achats->get($facture->reference);
                if ($achat && !$facture->achat_id && (int) $achat->pointDeVente?->entreprise_id === (int) $entreprise->id) {
                    $facture->update(['achat_id' => $achat->id, 'statut_rapprochement' => PortailFneFactureRecue::RAPPROCHEE,
                        'note_rapprochement' => "Déjà dans Selflow : {$achat->numero_facture}."]);
                    EcritureFactureRecueService::synchroniser($facture->refresh());
                    $n++;
                }
                continue;
            }

            $vente = $ventes->get($facture->reference);
            if (!$vente) {
                continue;
            }
            $facture->update([
                'statut_rapprochement' => PortailFneFactureRecue::RAPPROCHEE,
                'note_rapprochement'   => "Déjà dans Selflow : {$vente->numero_facture}"
                    . ($vente->pointDeVente?->entreprise_id !== $entreprise->id ? " (entreprise n° {$vente->pointDeVente?->entreprise_id})" : '')
                    . '.',
            ]);
            $n++;
        }

        return $n;
    }

    /**
     * Ce que l'intégration ferait de cette facture : point de vente, client,
     * article et compte de chaque ligne. Rien n'est écrit.
     *
     * @return array<string, mixed>
     */
    public function proposer(PortailFneFactureRecue $facture, Entreprise $entreprise): array
    {
        $brut = (array) ($facture->contenu_brut ?? []);

        $nature = self::nature($facture);
        $estAchat = in_array($nature, [self::ACHAT, self::AVOIR_ACHAT], true);

        $lignes = $facture->lignes->map(function ($ligne) use ($entreprise, $brut, $estAchat) {
            $produit = $this->articlePour($entreprise, $ligne->reference_article, $ligne->designation);

            return [
                'ligne'   => $ligne,
                'produit' => $produit,
                'taux'    => $this->tauxTva($ligne->taxes),
                'compte'  => $produit
                    ? ($estAchat ? ImputationService::compteAchat($produit, $entreprise->id) : ImputationService::compteVente($produit, $entreprise->id))
                    : ($estAchat ? $this->compteAchatLigneLibre($entreprise) : $this->compteLigneLibre($entreprise, $brut)),
            ];
        });

        // Une pièce reçue suit la règle du 22/12/2026 : site unique, point de
        // livraison lu sur la facture, sinon c'est l'utilisateur qui choisit.
        // Le siège n'est alors qu'une proposition.
        $nomSite = $estAchat ? '' : (string) ($brut['clientPointOfSale'] ?? '');
        $siteAchat = $estAchat ? $this->siteDeLAchat($facture, $entreprise, $nature === self::AVOIR_ACHAT) : null;

        return [
            'nature'         => $nature,
            'point_de_vente' => $estAchat ? $siteAchat['site'] : $this->pointDeVentePour($entreprise, $nomSite),
            // Pourquoi ce point de vente, pour une pièce reçue (22/12/2026).
            'raison_point_de_vente' => $siteAchat['raison'] ?? null,
            'code_point_de_vente'   => $siteAchat['code'] ?? null,
            'nom_point_de_vente' => $nomSite,
            'client'         => $estAchat ? null : (trim((string) ($brut['clientNcc'] ?? '')) === '' ? null : $this->clientPour($entreprise, $brut)),
            'client_divers'  => !$estAchat && trim((string) ($brut['clientNcc'] ?? '')) === '',
            'client_nom'     => $estAchat
                ? ($facture->emetteur_nom ?: 'Fournisseur')
                : (trim((string) ($brut['clientCompanyName'] ?? '')) ?: 'Client de passage'),
            'client_ncc'     => $estAchat ? (string) $facture->emetteur_ncc : trim((string) ($brut['clientNcc'] ?? '')),
            'mode_paiement'  => $this->mode($brut['paymentMethod'] ?? $facture->moyen_paiement),
            'origine'        => trim((string) ($brut['parentReference'] ?? '')),
            'reconnu_ncc'    => $this->tiersReconnuParNcc($entreprise, $facture, $estAchat),
            'lignes'         => $lignes,
        ];
    }

    /**
     * Le point de vente d'une pièce reçue, et pourquoi (règle du 22/12/2026,
     * `SiteDUneFactureRecueService`). Passent avant la règle : le site déjà
     * posé sur la pièce (par le relevé quand l'entreprise n'en a qu'un, ou à
     * la main, 16/12/2026), et, pour un avoir, celui de sa facture d'origine.
     *
     * @return array{site: PointDeVente|null, code: string, raison: string}
     */
    public function siteDeLAchat(PortailFneFactureRecue $facture, Entreprise $entreprise, bool $estAvoir = false): array
    {
        $sites = $this->sites($entreprise);
        $pose = $facture->point_de_vente_id ? $sites->firstWhere('id', (int) $facture->point_de_vente_id) : null;
        if ($pose && $sites->count() > 1) {
            return ['site' => $pose, 'code' => SiteDUneFactureRecueService::CHOISI, 'raison' => 'déjà affectée à ce point de vente'];
        }

        $brut = (array) ($facture->contenu_brut ?? []);
        $origine = $estAvoir ? trim((string) ($brut['parentReference'] ?? '')) : '';
        if ($origine !== '' && $sites->count() > 1) {
            $parent = Achat::query()->where('numero_facture_fournisseur', $origine)
                ->whereIn('point_de_vente_id', $sites->pluck('id'))->first(['id', 'point_de_vente_id']);
            if ($parent) {
                return ['site' => $sites->firstWhere('id', (int) $parent->point_de_vente_id),
                    'code' => SiteDUneFactureRecueService::ORIGINE, 'raison' => "celui de la facture d'origine {$origine}"];
            }
        }

        return app(SiteDUneFactureRecueService::class)
            ->decider($sites, $brut, $facture->lignes->pluck('designation')->all(), (string) $entreprise->nom);
    }

    /**
     * Les pièces reçues en attente dont le point de vente n'est pas sûr, pour
     * la fenêtre ouverte à l'intégration (22/12/2026) : toutes, et non celles
     * de la page. Rangées par lieu lu sur la facture, sinon par fournisseur :
     * un seul choix vaut pour les 62 factures livrées à « ANGRE 8ème ».
     *
     * Un avoir dont la facture d'origine est dans Selflow, ou attend elle
     * aussi, n'y figure pas : il suivra sa facture.
     *
     * @return array<int, array{libelle: string, livraison: bool, proposition: int|null, pieces: array<int, array<string, mixed>>}>
     */
    public function sitesAChoisir(Entreprise $entreprise, bool $reconnus = false, ?string $nature = null): array
    {
        if (in_array($nature, [self::VENTE, self::AVOIR_VENTE], true) || $this->sites($entreprise)->count() < 2) {
            return [];
        }

        $recues = $this->enAttente($entreprise, false)
            ->filter(fn ($f) => $f->liste_portail === 'received' && ! $f->point_de_vente_id)->values();
        if ($reconnus) {
            $recues = $this->filtrerReconnus($entreprise, $recues);
        }
        $references = $recues->pluck('reference')->filter()->flip();
        if ($nature !== null) {
            $recues = $recues->filter(fn ($f) => self::nature($f) === $nature)->values();
        }
        $regle = app(SiteDUneFactureRecueService::class);

        $groupes = [];
        foreach ($recues->pluck('id')->chunk(200) as $ids) {
            foreach (PortailFneFactureRecue::with('lignes')->whereIn('id', $ids->all())->orderBy('date_facture')->orderBy('id')->get() as $piece) {
                $estAvoir = $piece->subtype === 'refund';
                $brut = (array) ($piece->contenu_brut ?? []);
                if ($estAvoir && isset($references[trim((string) ($brut['parentReference'] ?? ''))])) {
                    continue;
                }
                $avis = $this->siteDeLAchat($piece, $entreprise, $estAvoir);
                if (! SiteDUneFactureRecueService::aChoisir($avis['code'])) {
                    continue;
                }

                $lieux = $regle->livraisons($brut, $piece->lignes->pluck('designation')->all());
                $fournisseur = trim((string) $piece->emetteur_nom) ?: 'Fournisseur';
                $libelle = $lieux !== [] ? implode(' / ', $lieux) : $fournisseur;
                $cle = ($lieux !== [] ? 'l:' : 'f:') . self::cle($libelle);
                $groupes[$cle] ??= ['libelle' => $libelle, 'livraison' => $lieux !== [], 'proposition' => $avis['site']?->id, 'pieces' => []];
                $groupes[$cle]['pieces'][] = [
                    'id'          => (int) $piece->id,
                    'reference'   => (string) $piece->reference,
                    'fournisseur' => $fournisseur,
                    'date'        => $piece->date_facture?->format('d/m/Y') ?? '',
                    'ttc'         => $piece->totaux()['ttc'],
                    'avoir'       => $estAvoir,
                ];
            }
        }

        // Les lieux lus d'abord, puis les plus gros groupes.
        $groupes = array_values($groupes);
        usort($groupes, fn ($a, $b) => [$b['livraison'], count($b['pieces'])] <=> [$a['livraison'], count($a['pieces'])]);

        return $groupes;
    }

    /**
     * Range des pièces en attente sous le point de vente choisi par
     * l'utilisateur. Rien n'est intégré ici : la pièce garde la décision.
     *
     * @param  array<int, array{point_de_vente_id: int, factures: array<int, int>}>  $affectations
     */
    public function affecterLesSites(Entreprise $entreprise, array $affectations): int
    {
        $sites = $this->sites($entreprise)->pluck('id')->map(fn ($id) => (int) $id)->all();
        foreach ($affectations as $a) {
            if (! in_array((int) $a['point_de_vente_id'], $sites, true)) {
                throw new \DomainException("Ce point de vente n'existe pas dans votre entreprise.");
            }
        }

        return DB::transaction(function () use ($entreprise, $affectations) {
            $n = 0;
            foreach ($affectations as $a) {
                foreach (array_chunk(array_map('intval', $a['factures']), 500) as $ids) {
                    // Une pièce déjà devenue un achat ne bouge pas.
                    $n += PortailFneFactureRecue::query()
                        ->where('entreprise_id', $entreprise->id)
                        ->where('liste_portail', 'received')
                        ->whereNull('achat_id')
                        ->whereIn('id', $ids)
                        ->update(['point_de_vente_id' => (int) $a['point_de_vente_id']]);
                }
            }

            return $n;
        });
    }

    /**
     * Le compte d'une ligne hors catalogue.
     *
     * 1. la configuration globale générale de l'entreprise, si elle en a une ;
     * 2. sinon 706000 (prestations de services) pour une entreprise de
     *    services — ce que dit le secteur de sa fiche DGI —, 701000
     *    (ventes de marchandises) pour les autres.
     */
    public function compteLigneLibre(Entreprise $entreprise, array $brut = []): string
    {
        $global = ImputationService::configurationGlobale(null, 'compte_vente', $entreprise->id);
        if ($global !== null) {
            return $global;
        }

        $secteur = Str::lower(Str::ascii((string) ($brut['company']['sector'] ?? '')));

        return str_contains($secteur, 'service')
            ? (string) config('selflow.plan_comptable_defaut.service_defaut', '706000')
            : (string) config('selflow.plan_comptable_defaut.vente_defaut', '701000');
    }

    /**
     * Le client (ou le fournisseur) de la pièce est-il déjà dans Selflow sous
     * le même NCC ? (23/11/2026, choix B du propriétaire : signalé et
     * intégrable en un clic, sans intégration automatique.)
     */
    public function tiersReconnuParNcc(Entreprise $entreprise, PortailFneFactureRecue $facture, ?bool $estAchat = null): bool
    {
        $estAchat ??= in_array(self::nature($facture), [self::ACHAT, self::AVOIR_ACHAT], true);
        $ncc = EntreprisePortailFne::comparable($estAchat
            ? $facture->emetteur_ncc
            : (((array) ($facture->contenu_brut ?? []))['clientNcc'] ?? ''));

        if ($ncc === '') {
            return false;
        }

        $modele = $estAchat ? \App\Modules\Admin\Modeles\Fournisseur::class : Client::class;
        $connus = $this->memoire['ncc:' . $modele . ':' . $entreprise->id] ??= $modele::where('entreprise_id', $entreprise->id)
            ->whereNotNull('ncc')->pluck('ncc')
            ->mapWithKeys(fn ($n) => [EntreprisePortailFne::comparable($n) => true])->all();

        return isset($connus[$ncc]);
    }

    /**
     * Les pièces dont le client ou le fournisseur est déjà dans Selflow sous
     * le même NCC. Le NCC du client d'une vente est dans le contenu brut, que
     * la liste légère ne porte pas : on le lit ici, par paquets.
     */
    public function filtrerReconnus(Entreprise $entreprise, Collection $pieces): Collection
    {
        $bruts = [];
        $ventes = $pieces->filter(fn ($f) => ! in_array(self::nature($f), [self::ACHAT, self::AVOIR_ACHAT], true))->pluck('id');
        foreach ($ventes->chunk(500) as $paquet) {
            PortailFneFactureRecue::whereIn('id', $paquet->all())->get(['id', 'contenu_brut'])
                ->each(function ($f) use (&$bruts) { $bruts[$f->id] = $f->contenu_brut; });
        }

        return $pieces->filter(function ($f) use ($entreprise, $bruts) {
            if (array_key_exists($f->id, $bruts)) {
                $f->setAttribute('contenu_brut', $bruts[$f->id]);
            }

            return $this->tiersReconnuParNcc($entreprise, $f);
        })->values();
    }

    /** Le compte d'une ligne d'achat hors catalogue : configuration globale, sinon 601000. */
    public function compteAchatLigneLibre(Entreprise $entreprise): string
    {
        return ImputationService::configurationGlobale(null, 'compte_achat', $entreprise->id)
            ?? (string) config('selflow.plan_comptable_defaut.achat_defaut', '601000');
    }

    /**
     * Intègre la pièce selon sa nature : vente, avoir de vente, achat, avoir d'achat.
     *
     * @param  array<string, mixed>  $choix
     */
    public function integrer(PortailFneFactureRecue $facture, Entreprise $entreprise, ?int $utilisateurId, array $choix = []): Vente|Achat
    {
        return match (self::nature($facture)) {
            self::VENTE       => $this->integrerVente($facture, $entreprise, $utilisateurId, $choix),
            self::AVOIR_VENTE => $this->integrerAvoirVente($facture, $entreprise, $utilisateurId, $choix),
            self::ACHAT       => $this->integrerAchat($facture, $entreprise, $utilisateurId, $choix, false),
            self::AVOIR_ACHAT => $this->integrerAchat($facture, $entreprise, $utilisateurId, $choix, true),
            default           => throw new \DomainException("La pièce {$facture->reference} n'est ni une facture ni un avoir."),
        };
    }

    /**
     * Intègre la facture comme une vente normalisée.
     *
     * @param  array{point_de_vente_id?: int|null, lignes?: array<int, array{produit_id?: int|null, compte?: string|null}>}  $choix
     */
    public function integrerVente(PortailFneFactureRecue $facture, Entreprise $entreprise, ?int $utilisateurId, array $choix = []): Vente
    {
        if ((int) $facture->entreprise_id !== (int) $entreprise->id) {
            throw new \DomainException('Cette facture du portail appartient à une autre entreprise.');
        }

        $proposition = $this->proposer($facture, $entreprise);

        $pdvId = (int) ($choix['point_de_vente_id'] ?? $proposition['point_de_vente']?->id ?? 0);
        $pdv = PointDeVente::where('entreprise_id', $entreprise->id)->find($pdvId);
        if (!$pdv) {
            throw new \DomainException("Choisissez le point de vente de la facture {$facture->reference}.");
        }

        return DB::transaction(function () use ($facture, $entreprise, $utilisateurId, $choix, $proposition, $pdv) {
            // Verrou et seconde lecture : deux clics simultanés ne créent
            // pas deux ventes pour une seule pièce certifiée.
            $facture = PortailFneFactureRecue::whereKey($facture->id)->lockForUpdate()->firstOrFail();
            if (Vente::where('numero_fne', $facture->reference)->exists()) {
                throw new PieceDejaDansSelflow("La facture {$facture->reference} est déjà dans Selflow.");
            }

            $brut   = (array) ($facture->contenu_brut ?? []);
            // Un client sans NCC (B2C) va sous « Client divers » (25/11/2026,
            // propriétaire) ; son nom reste sur la vente (`nom_client_origine`).
            $b2c    = trim((string) ($brut['clientNcc'] ?? '')) === '';
            $client = $b2c ? Client::divers($entreprise) : ($proposition['client'] ?? $this->creerClient($entreprise, $brut));
            $mode   = $proposition['mode_paiement'];
            $credit = $mode === 'Crédit';
            $numero = NumerotationService::genererNumeroVente($entreprise->id, 'Facture', null, $pdv->id);
            $date   = $facture->date_facture?->toDateString() ?? now()->toDateString();
            $lien   = $facture->urlDeVerification();

            $vente = Vente::create([
                'point_de_vente_id'    => $pdv->id,
                'utilisateur_id'       => $utilisateurId,
                'client_id'            => $client?->id,
                'numero_facture'       => $numero,
                'date_vente'           => $date,
                'mode_paiement'        => $mode,
                'montant_ht'           => (float) $facture->montant_ht,
                'montant_tva'          => (float) $facture->montant_tva,
                'montant_ttc'          => (float) $facture->montant_ttc,
                'montant_autres_taxes' => (float) ($facture->autres_taxes ?? 0),
                'remise'               => 0,
                'statut'               => $credit ? 'Crédit' : 'Payé',
                'etape'                => 'Facture',
                'type_piece'           => Vente::TYPE_FACTURE,
                // Ce que la plateforme a déjà certifié, recopié tel quel.
                'normalise'            => true,
                'numero_fne'           => $facture->reference,
                'fne_invoice_id'       => $facture->fne_id,
                'qr_code_data'         => $lien,
                'fichier_fne_pdf_url'  => $lien,
                'fne_certifie_at'      => $facture->date_facture,
                'fne_montant_ttc'      => (float) $facture->montant_ttc,
                'fne_montant_tva'      => (float) $facture->montant_tva,
                'fne_timbre_fiscal'    => (float) ($facture->timbre_fiscal ?? 0),
                'autres_mentions'      => 'Facture émise sur le portail FNE de la DGI, reprise dans Selflow.',
            ]);
            $this->noterLeNomDuClient($vente, $brut);

            $avecCompte = \App\Support\Structure::aColonne('vente_details', 'compte_vente');

            foreach ($proposition['lignes'] as $i => $p) {
                $ligne    = $p['ligne'];
                $compte   = trim((string) ($choix['lignes'][$i]['compte'] ?? '')) ?: $p['compte'];
                $produit  = $this->produitChoisi($p, $choix, $i, $entreprise, $compte, false);
                $quantite = (float) $ligne->quantite;
                $prix     = (float) $ligne->prix_unitaire;
                $remise   = (float) ($ligne->remise ?? 0);
                $ht       = round($quantite * $prix * (1 - $remise / 100), 2);
                $tva      = round($ht * $p['taux'] / 100, 2);

                $detail = VenteDetail::create(array_filter([
                    'vente_id'          => $vente->id,
                    'produit_id'        => $produit?->id,
                    'reference_produit' => $produit?->reference ?? $ligne->reference_article,
                    'libelle_virtuel'   => $produit ? null : ($ligne->designation ?: 'Ligne du portail FNE'),
                    'quantite'          => $quantite,
                    // La sortie de stock passe par une proposition à valider :
                    // marquée livrée, la ligne ne revient pas dans la file des
                    // livraisons, où elle serait sortie une seconde fois.
                    'quantite_livree'   => $quantite,
                    'unite'             => $ligne->unite ?: 'Unité',
                    'prix_unitaire'     => $prix,
                    'remise_taux'       => $remise,
                    'montant_tva'       => $tva,
                    'montant_ttc'       => $ht + $tva,
                    'compte_vente'      => ($avecCompte && !$produit) ? $compte : null,
                ], fn ($v) => $v !== null));

                if ($produit && $produit->estStockable() && PropositionStock::disponible()) {
                    PropositionStock::create([
                        'entreprise_id'     => $entreprise->id,
                        'point_de_vente_id' => $pdv->id,
                        'produit_id'        => $produit->id,
                        'vente_id'          => $vente->id,
                        'vente_detail_id'   => $detail->id,
                        'sens'              => 'sortie',
                        'quantite'          => $quantite,
                        'origine'           => 'portail_fne',
                        'reference'         => $numero,
                        'statut'            => PropositionStock::PROPOSEE,
                    ]);
                }
            }

            $vente->refresh();
            $netAPayer = $vente->netAPayer();

            ComptabiliteService::genererEcrituresVente($vente, $credit ? 0 : $netAPayer, $mode, $date);

            if (!$credit && $netAPayer > 0) {
                $solde = TresorerieJournal::where('point_de_vente_id', $pdv->id)
                    ->orderByDesc('created_at')->value('solde_resultat') ?? 0;

                TresorerieJournal::create([
                    'point_de_vente_id'  => $pdv->id,
                    'date_operation'     => $date,
                    'type_operation'     => 'Encaissement',
                    'libelle'            => ComptabiliteService::libelleTresorerieVente($vente),
                    'mode_paiement'      => $mode,
                    'montant_entree'     => $netAPayer,
                    'montant_sortie'     => 0,
                    'solde_resultat'     => $solde + $netAPayer,
                    'reference_document' => $numero,
                ]);
            }

            $facture->update([
                'statut_rapprochement' => PortailFneFactureRecue::RAPPROCHEE,
                'note_rapprochement'   => "Intégrée comme {$numero}.",
                'point_de_vente_id'    => $pdv->id,
            ]);

            return $vente;
        });
    }

    /**
     * L'avoir émis sur le portail devient l'avoir de sa facture de vente.
     *
     * La facture d'origine doit être dans Selflow (normalisée par Selflow ou
     * déjà intégrée) : un avoir s'écrit contre une vente. Les lignes sont
     * celles que la DGI a certifiées ; la marchandise qui revient passe par
     * une proposition d'entrée en stock.
     */
    private function integrerAvoirVente(PortailFneFactureRecue $facture, Entreprise $entreprise, ?int $utilisateurId, array $choix): Vente
    {
        $this->appartient($facture, $entreprise);
        $brut = (array) ($facture->contenu_brut ?? []);
        $origine = trim((string) ($brut['parentReference'] ?? ''));

        $chercher = fn () => $origine === '' ? null : Vente::query()
            ->where('numero_fne', $origine)
            ->whereHas('pointDeVente', fn ($q) => $q->where('entreprise_id', $entreprise->id))
            ->first();
        $parent = $chercher() ?? ($this->trouverLOrigine($facture, $entreprise, $origine, $utilisateurId) ? $chercher() : null);

        $proposition = $this->proposer($facture, $entreprise);

        // La facture d'origine n'est ni dans Selflow, ni dans le relevé, ni
        // sur le portail (ou le portail ne peut pas être interrogé) : en
        // dernier recours, l'avoir s'intègre seul, au point de vente de la
        // pièce, contre le compte du client (16/12/2026). La comptabilité d'un
        // avoir ne passe que par le client et les comptes de ses lignes.
        $pdvSansOrigine = null;
        if (! $parent) {
            $pdvSansOrigine = PointDeVente::where('entreprise_id', $entreprise->id)
                ->find((int) ($choix['point_de_vente_id'] ?? $proposition['point_de_vente']?->id ?? 0));
            if (! $pdvSansOrigine) {
                throw new \DomainException("Choisissez le point de vente de l'avoir {$facture->reference}.");
            }
        }

        return DB::transaction(function () use ($facture, $entreprise, $utilisateurId, $choix, $proposition, $parent, $pdvSansOrigine, $origine) {
            $facture = $this->verrouiller($facture);
            if (Vente::where('numero_fne', $facture->reference)->exists()) {
                throw new PieceDejaDansSelflow("L'avoir {$facture->reference} est déjà dans Selflow.");
            }
            $clientSansOrigine = null;
            if (! $parent) {
                $brut = (array) ($facture->contenu_brut ?? []);
                $clientSansOrigine = trim((string) ($brut['clientNcc'] ?? '')) === ''
                    ? Client::divers($entreprise)
                    : ($proposition['client'] ?? $this->creerClient($entreprise, $brut));
            }

            $pdvId  = (int) ($parent?->point_de_vente_id ?? $pdvSansOrigine->id);
            $numero = NumerotationService::genererNumeroVente($entreprise->id, 'Facture', 'avoir', $pdvId);
            $date   = $facture->date_facture?->toDateString() ?? now()->toDateString();
            $lien   = $facture->urlDeVerification();

            $avoir = Vente::create([
                'point_de_vente_id'   => $pdvId,
                'utilisateur_id'      => $utilisateurId,
                'client_id'           => $parent ? $parent->client_id : $clientSansOrigine?->id,
                'numero_facture'      => $numero,
                'date_vente'          => $date,
                'mode_paiement'       => $parent ? $parent->mode_paiement : ($proposition['mode_paiement'] ?? 'Crédit'),
                'montant_ht'          => (float) $facture->montant_ht,
                'montant_tva'         => (float) $facture->montant_tva,
                'montant_ttc'         => (float) $facture->montant_ttc,
                'montant_autres_taxes'=> (float) ($facture->autres_taxes ?? 0),
                'remise'              => 0,
                'statut'              => Vente::STATUT_AVOIR,
                'type_facture'        => 'avoir',
                'etape'               => 'Facture',
                'parent_id'           => $parent?->id,
                'raison_avoir'        => $parent ? 'Avoir client établi sur le portail FNE de la DGI'
                    : 'Avoir client établi sur le portail FNE de la DGI, sur la facture ' . ($origine ?: 'inconnue') . ' (' . $this->sansSonOrigine() . ')',
                'normalise'           => true,
                'numero_fne'          => $facture->reference,
                'fne_invoice_id'      => $facture->fne_id,
                'qr_code_data'        => $lien,
                'fichier_fne_pdf_url' => $lien,
                'fne_certifie_at'     => $facture->date_facture,
                'fne_montant_ttc'     => (float) $facture->montant_ttc,
                'fne_montant_tva'     => (float) $facture->montant_tva,
                'fne_timbre_fiscal'   => (float) ($facture->timbre_fiscal ?? 0),
                'autres_mentions'     => 'Avoir client établi sur le portail FNE de la DGI, repris dans Selflow.',
            ]);
            $this->noterLeNomDuClient($avoir, (array) ($facture->contenu_brut ?? []));

            $this->lignesDeVente($avoir, $proposition, $choix, $entreprise, $pdvId, 'entree', $numero);

            ComptabiliteService::genererEcritureAvoirVente($avoir->fresh());

            $facture->update([
                'statut_rapprochement' => PortailFneFactureRecue::RAPPROCHEE,
                'note_rapprochement'   => $parent ? "Intégré comme {$numero}, avoir de {$parent->numero_facture}."
                    : "Intégré comme {$numero}, avoir de la facture " . ($origine ?: 'inconnue') . ', ' . $this->sansSonOrigine() . '.',
                'point_de_vente_id'    => $pdvId,
            ]);

            return $avoir;
        });
    }

    /**
     * La facture (ou l'avoir) reçue d'un fournisseur devient un achat (ou un
     * avoir d'achat) de Selflow.
     *
     * Elle était déjà passée en écriture par `EcritureFactureRecueService` :
     * rattachée à l'achat, cette écriture est contre-passée et c'est l'achat
     * qui porte la charge, une seule fois. La marchandise passe par une
     * proposition d'entrée (ou de sortie, pour un avoir).
     */
    private function integrerAchat(PortailFneFactureRecue $facture, Entreprise $entreprise, ?int $utilisateurId, array $choix, bool $estAvoir): Achat
    {
        $this->appartient($facture, $entreprise);
        $proposition = $this->proposer($facture, $entreprise);

        // Le siège proposé n'est pas un choix : sans décision de l'utilisateur,
        // la pièce l'attend (22/12/2026).
        $incertain = SiteDUneFactureRecueService::aChoisir($proposition['code_point_de_vente']);
        $pdvId = (int) ($choix['point_de_vente_id'] ?? ($incertain ? 0 : $proposition['point_de_vente']?->id) ?? 0);
        $pdv = PointDeVente::where('entreprise_id', $entreprise->id)->find($pdvId);

        $parent = null;
        if ($estAvoir) {
            $origine = $proposition['origine'];
            $chercher = fn () => $origine === '' ? null : Achat::query()
                ->where('numero_facture_fournisseur', $origine)
                ->whereHas('pointDeVente', fn ($q) => $q->where('entreprise_id', $entreprise->id))
                ->first();
            $parent = $chercher() ?? ($this->trouverLOrigine($facture, $entreprise, $origine, $utilisateurId) ? $chercher() : null);
            // Sans facture d'origine dans Selflow, le relevé ou le portail,
            // l'avoir s'intègre seul au point de vente de la pièce, contre le
            // compte du fournisseur : le dernier recours (16/12/2026).
            // La proposition du siège ne sépare pas un avoir de sa facture :
            // sauf point de vente changé à la main, il va où est sa facture.
            if ($parent && ($pdvId === 0 || ($pdvId === (int) $proposition['point_de_vente']?->id
                && $proposition['code_point_de_vente'] !== SiteDUneFactureRecueService::CHOISI))) {
                $pdv = $parent->pointDeVente ?? $pdv;
            }
        }

        if (!$pdv) {
            throw new \DomainException("Choisissez le point de vente qui a reçu la pièce {$facture->reference} : {$proposition['raison_point_de_vente']}.");
        }

        // La raison reste sur la pièce : on sait, après coup, pourquoi elle est là.
        $raisonSite = match (true) {
            ! $incertain && (int) $pdv->id === (int) $proposition['point_de_vente']?->id => $proposition['raison_point_de_vente'],
            $parent && (int) $pdv->id === (int) $parent->point_de_vente_id => "celui de la facture d'origine {$proposition['origine']}",
            default => 'choisi à la main',
        };

        // L'achat naît rattaché à sa pièce : pas de rapprochement de toute
        // l'entreprise à chaque achat (16/12/2026).
        return Achat::sansRapprochementAutomatique(fn () => DB::transaction(function () use ($facture, $entreprise, $utilisateurId, $choix, $proposition, $pdv, $parent, $estAvoir, $raisonSite) {
            $facture = $this->verrouiller($facture);
            if (Achat::where('numero_facture_fournisseur', $facture->reference)
                ->whereHas('pointDeVente', fn ($q) => $q->where('entreprise_id', $entreprise->id))->exists()) {
                throw new PieceDejaDansSelflow("La pièce {$facture->reference} est déjà dans Selflow.");
            }

            $fournisseur = EcritureFactureRecueService::fournisseurDe($facture, $entreprise);
            $mode   = $estAvoir ? ($parent?->mode_paiement ?: 'Crédit') : $proposition['mode_paiement'];
            $credit = $estAvoir || $mode === 'Crédit';
            $numero = NumerotationService::genererNumeroAchat($entreprise->id, 'Facture', $estAvoir ? 'avoir' : null, $pdv->id);
            $date   = $facture->date_facture?->toDateString() ?? now()->toDateString();

            // Les totaux de l'en-tête, ou ceux des lignes quand le relevé ne les
            // apporte pas : un achat intégré à 0 F n'était compté nulle part
            // (30/11/2026, « tout affiche zéro en achat »).
            $totaux = $facture->totaux();

            $achat = Achat::create(array_filter([
                'point_de_vente_id'          => $pdv->id,
                'utilisateur_id'             => $utilisateurId,
                'fournisseur_id'             => $fournisseur->id,
                'numero_facture'             => $numero,
                'numero_facture_fournisseur' => $facture->reference,
                'date_achat'                 => $date,
                'mode_paiement'              => $mode,
                'montant_ht'                 => $totaux['ht'],
                'montant_tva'                => $totaux['tva'],
                'montant_ttc'                => $totaux['ttc'],
                'remise'                     => 0,
                'statut'                     => $estAvoir ? 'Payé' : ($credit ? 'Crédit' : 'Payé'),
                'etape'                      => 'Facture',
                'type_facture'               => $estAvoir ? 'avoir' : 'normale',
                'parent_id'                  => $parent?->id,
                'autres_mentions'            => 'Pièce certifiée reçue sur le portail FNE de la DGI, reprise dans Selflow.',
            ], fn ($v) => $v !== null));

            $avecCompte = \App\Support\Structure::aColonne('achat_details', 'compte_achat');

            foreach ($proposition['lignes'] as $i => $p) {
                $ligne = $p['ligne'];
                $compte   = trim((string) ($choix['lignes'][$i]['compte'] ?? '')) ?: $p['compte'];
                $produit  = $this->produitChoisi($p, $choix, $i, $entreprise, $compte, true);
                $quantite = (float) $ligne->quantite;
                $prix     = (float) $ligne->prix_unitaire;
                $remise   = (float) ($ligne->remise ?? 0);
                $ht       = round($quantite * $prix * (1 - $remise / 100), 2);
                $tva      = round($ht * $p['taux'] / 100, 2);

                $detail = AchatDetail::create(array_filter([
                    'achat_id'              => $achat->id,
                    'produit_id'            => $produit?->id,
                    'reference_produit'     => $produit?->reference ?? $ligne->reference_article,
                    'libelle_virtuel'       => $produit ? null : ($ligne->designation ?: 'Ligne du portail FNE'),
                    'quantite'              => $quantite,
                    // L'entrée en stock passe par une proposition : marquée
                    // reçue, la ligne ne revient pas dans la file des réceptions.
                    'quantite_receptionnee' => $quantite,
                    'unite'                 => $ligne->unite ?: 'Unité',
                    'prix_unitaire'         => $prix,
                    'remise_taux'           => $remise,
                    'montant_tva'           => $tva,
                    'montant_ttc'           => $ht + $tva,
                    'compte_achat'          => ($avecCompte && !$produit) ? $compte : null,
                ], fn ($v) => $v !== null));

                $this->proposerMouvement($entreprise, $pdv->id, $produit, $estAvoir ? 'sortie' : 'entree', $quantite, $numero, null);
            }

            $achat->refresh();

            if ($estAvoir) {
                ComptabiliteService::genererEcritureAvoirAchat($achat);
            } else {
                $paye = $credit ? 0.0 : (float) $achat->montant_ttc;
                ComptabiliteService::genererEcrituresAchat($achat, $paye, $mode, $date);

                if ($paye > 0) {
                    $solde = TresorerieJournal::where('point_de_vente_id', $pdv->id)->orderByDesc('created_at')->value('solde_resultat') ?? 0;
                    TresorerieJournal::create([
                        'point_de_vente_id'  => $pdv->id,
                        'date_operation'     => $date,
                        'type_operation'     => 'Décaissement',
                        'libelle'            => ComptabiliteService::libelleTresorerieAchat($achat),
                        'mode_paiement'      => $mode,
                        'montant_entree'     => 0,
                        'montant_sortie'     => $paye,
                        'solde_resultat'     => $solde - $paye,
                        'reference_document' => $numero,
                    ]);
                }
            }

            $facture->update([
                'achat_id'             => $achat->id,
                'statut_rapprochement' => PortailFneFactureRecue::RAPPROCHEE,
                'note_rapprochement'   => ($estAvoir && ! $parent
                    ? "Intégrée comme {$numero}, avoir de la facture " . ($proposition['origine'] ?: 'inconnue') . ', ' . $this->sansSonOrigine() . '.'
                    : "Intégrée comme {$numero}.")
                    . " Point de vente {$pdv->nom} : {$raisonSite}.",
                'point_de_vente_id'    => $pdv->id,
            ]);

            // L'écriture passée à la réception du relevé est contre-passée :
            // l'achat porte désormais la charge.
            EcritureFactureRecueService::synchroniser($facture->refresh());

            return $achat;
        }));
    }

    /**
     * La pièce a-t-elle déjà trouvé sa place dans Selflow, par exemple
     * intégrée juste avant comme facture d'origine d'un avoir ?
     */
    public function dejaRangee(PortailFneFactureRecue $facture): bool
    {
        $frais = PortailFneFactureRecue::query()->whereKey($facture->id)->first(['id', 'achat_id', 'statut_rapprochement']);

        return $frais && ($frais->achat_id || $frais->statut_rapprochement === PortailFneFactureRecue::RAPPROCHEE);
    }

    /**
     * La facture d'origine d'un avoir qui n'est pas encore dans Selflow
     * (16/12/2026, propriétaire : « on cherche sa facture d'abord… c'est juste
     * un rattachement qu'on fait ») : dans le relevé de l'année, puis, pour
     * une année antérieure, sur le portail.
     *
     * Vrai quand elle vient d'entrer dans Selflow depuis le relevé : l'avoir
     * s'y rattache. Faux quand l'avoir s'intègre sans facture dans Selflow :
     * celle du portail est alors gardée pour la référence seule (ni vente, ni
     * achat, ni écriture), et sa raison la nomme. Lève OrigineDemandeeAuPortail
     * quand le robot est allé la chercher : l'avoir attend. Lève une
     * DomainException quand elle est dans le relevé mais demande un choix.
     */
    private function trouverLOrigine(PortailFneFactureRecue $avoir, Entreprise $entreprise, string $origine, ?int $utilisateurId): bool
    {
        $this->origineAbsenteDuPortail = false;
        $this->origineEnReference = null;
        if ($origine === '') {
            return false;
        }
        if ($this->integrerLOrigineDuPortail($entreprise, $origine, $utilisateurId)) {
            return true;
        }
        if ($this->erreurOrigine !== null) {
            throw new \DomainException("Intégrez d'abord la facture d'origine {$origine} de l'avoir {$avoir->reference} : " . $this->erreurOrigine);
        }

        $origines = app(OriginesDesAvoirsService::class);
        $suite = $origines->chercherAuPortail($avoir, $origine);

        if ($suite === OriginesDesAvoirsService::DEMANDEE) {
            throw new OrigineDemandeeAuPortail("L'avoir {$avoir->reference} attend sa facture d'origine {$origine}, demandée au portail FNE : il s'y rattachera dès qu'elle arrivera.");
        }

        $this->origineEnReference = $suite === OriginesDesAvoirsService::REFERENCE ? $origines->reference($avoir, $origine) : null;
        $this->origineAbsenteDuPortail = $suite === OriginesDesAvoirsService::ABSENTE;

        return false;
    }

    /** Pourquoi la facture d'origine, présente dans le relevé, n'a pas pu être intégrée. */
    private ?string $erreurOrigine = null;

    /** Le portail a répondu sans la facture d'origine (pour la note de l'avoir). */
    private bool $origineAbsenteDuPortail = false;

    /** La facture d'origine d'une année antérieure, gardée pour la référence seule. */
    private ?\App\Modules\Admin\Modeles\PortailFneFactureOrigine $origineEnReference = null;

    /** Ce que dit l'avoir de sa facture d'origine, quand elle n'est pas dans Selflow. */
    private function sansSonOrigine(): string
    {
        if ($this->origineEnReference) {
            $date = $this->origineEnReference->date_facture?->format('d/m/Y');

            return 'facture' . ($date ? " du {$date}" : '') . ' retrouvée sur le portail FNE, gardée en référence seule, hors comptabilité';
        }

        return $this->origineAbsenteDuPortail ? 'introuvable sur le portail FNE' : 'antérieure à Selflow';
    }

    /**
     * La facture d'origine d'un avoir, quand elle attend dans le relevé du
     * portail : elle est intégrée d'abord, et l'avoir s'y rattache.
     */
    private function integrerLOrigineDuPortail(Entreprise $entreprise, string $origine, ?int $utilisateurId): bool
    {
        $this->erreurOrigine = null;
        if ($origine === '') {
            return false;
        }
        $piece = PortailFneFactureRecue::with('lignes')
            ->where('entreprise_id', $entreprise->id)
            ->where('reference', $origine)
            ->where('subtype', 'normal')
            ->whereNull('achat_id')
            ->where(fn ($q) => $q->whereNull('statut_rapprochement')
                ->orWhereNotIn('statut_rapprochement', [PortailFneFactureRecue::RAPPROCHEE, PortailFneFactureRecue::ECARTEE]))
            ->first();
        if (! $piece) {
            return false;
        }
        // Une section à la fois : l'avoir attend, sa facture n'est pas
        // intégrée à l'insu de l'utilisateur.
        if ($this->seulement !== null && self::nature($piece) !== $this->seulement) {
            $this->erreurOrigine = 'elle attend dans la section « ' . (self::LIBELLES[self::nature($piece)] ?? 'Autres pièces') . ' ».';

            return false;
        }

        try {
            $this->integrer($piece, $entreprise, $utilisateurId);

            return true;
        } catch (PieceDejaDansSelflow) {
            return false;
        } catch (\DomainException $e) {
            $this->erreurOrigine = $e->getMessage();

            return false;
        }
    }

    /** Les lignes d'une vente ou d'un avoir de vente, et leurs propositions de stock. */
    private function lignesDeVente(Vente $vente, array $proposition, array $choix, Entreprise $entreprise, int $pdvId, string $sens, string $numero): void
    {
        $avecCompte = \App\Support\Structure::aColonne('vente_details', 'compte_vente');

        foreach ($proposition['lignes'] as $i => $p) {
            $ligne = $p['ligne'];
            $compte   = trim((string) ($choix['lignes'][$i]['compte'] ?? '')) ?: $p['compte'];
            $produit  = $this->produitChoisi($p, $choix, $i, $entreprise, $compte, false);
            $quantite = (float) $ligne->quantite;
            $prix     = (float) $ligne->prix_unitaire;
            $remise   = (float) ($ligne->remise ?? 0);
            $ht       = round($quantite * $prix * (1 - $remise / 100), 2);
            $tva      = round($ht * $p['taux'] / 100, 2);

            $detail = VenteDetail::create(array_filter([
                'vente_id'          => $vente->id,
                'produit_id'        => $produit?->id,
                'reference_produit' => $produit?->reference ?? $ligne->reference_article,
                'libelle_virtuel'   => $produit ? null : ($ligne->designation ?: 'Ligne du portail FNE'),
                'quantite'          => $quantite,
                'quantite_livree'   => $quantite,
                'unite'             => $ligne->unite ?: 'Unité',
                'prix_unitaire'     => $prix,
                'remise_taux'       => $remise,
                'montant_tva'       => $tva,
                'montant_ttc'       => $ht + $tva,
                'compte_vente'      => ($avecCompte && !$produit) ? $compte : null,
            ], fn ($v) => $v !== null));

            $this->proposerMouvement($entreprise, $pdvId, $produit, $sens, $quantite, $numero, $vente, $detail->id);
        }
    }

    private function produitChoisi(array $p, array $choix, int $i, Entreprise $entreprise, string $compte, bool $estAchat): Produit
    {
        $produit = $p['produit'];
        if (array_key_exists('produit_id', $choix['lignes'][$i] ?? [])) {
            $choisi = $choix['lignes'][$i]['produit_id'];
            $produit = $choisi ? Produit::where('entreprise_id', $entreprise->id)->find((int) $choisi) : null;
        }

        // 25/11/2026 (propriétaire) : toute ligne du portail entre au
        // catalogue. Plus de ligne libre : l'article est créé avec son compte,
        // son prix et son type, et sert aux pièces suivantes.
        return $produit ?? $this->creerArticle($entreprise, $p['ligne'], $compte, (float) $p['taux'], $estAchat);
    }

    /**
     * L'article d'une ligne du portail, créé au catalogue (25/11/2026).
     *
     * Le portail ne dit pas si l'article se stocke : le compte retenu le dit.
     * Une prestation (706 en vente ; hors 601-603 en achat) ou une unité de
     * temps (heure, jour, forfait…) donne un service ; le reste, une
     * marchandise.
     */
    private function creerArticle(Entreprise $entreprise, PortailFneFactureRecueLigne $ligne, string $compte, float $taux, bool $estAchat): Produit
    {
        $nom = trim((string) ($ligne->designation ?: 'Article du portail FNE'));
        $deja = $this->articlePour($entreprise, $ligne->reference_article, $nom);
        if ($deja) {
            return $deja;
        }

        // Le type vient d'abord du système (30/11/2026) : les mots-clés et le
        // référentiel désignent la famille, qui sait si l'article se stocke.
        $famille = null;
        try {
            $famille = \App\Modules\Admin\Services\ClassementParReferentielService::familleDe($nom);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[portail FNE] classement impossible', ['nom' => $nom, 'erreur' => $e->getMessage()]);
        }
        $typeReferentiel = $famille ? \App\Modules\Admin\Services\ClassementParReferentielService::typeProduit($famille) : null;

        // À défaut : le compte retenu et l'unité.
        $unite = Str::lower(Str::ascii((string) $ligne->unite));
        $prestation = $estAchat
            ? !in_array(substr($compte, 0, 3), ['601', '602', '603'], true)
            : str_starts_with($compte, '706');
        if (preg_match('/\b(heure|h|jour|j|forfait|prestation|mois|seance|nuit|semaine)s?\b/', $unite)) {
            $prestation = true;
        }

        $reference = trim((string) $ligne->reference_article);
        $referenceLibre = $reference !== ''
            && ! isset($this->catalogue($entreprise)['ref'][$reference])
            && !Produit::where('entreprise_id', $entreprise->id)->where('reference', $reference)->exists();

        $prix = (float) $ligne->prix_unitaire;

        $produit = Produit::create(array_filter([
            'entreprise_id'   => $entreprise->id,
            'reference'       => $referenceLibre ? $reference : null,
            'nom'             => mb_substr($nom, 0, 255),
            'type'            => $typeReferentiel ?? ($prestation ? 'service' : 'marchandise'),
            'unite'           => $ligne->unite ?: 'Unité',
            'prix_vente'      => $estAchat ? 0 : $prix,
            'prix_achat'      => $estAchat ? $prix : 0,
            'taux_tva'        => $taux,
            'code_tva_manuel' => false,
            'compte_vente'    => $estAchat ? null : $compte,
            'compte_achat'    => $estAchat ? $compte : null,
            'statut'          => 'actif',
        ], fn ($v) => $v !== null));

        // Le domaine et le secteur se déduisent de l'article (25/11/2026) ;
        // un échec de classement n'empêche jamais l'intégration.
        try {
            if ($famille) {
                \App\Modules\Admin\Services\ClassementParReferentielService::rattacher($entreprise, $produit, $famille);
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[portail FNE] article non classé', ['produit' => $produit->id, 'erreur' => $e->getMessage()]);
        }

        // Les lignes suivantes du lot le retrouvent sans relire le catalogue.
        if (isset($this->memoire['catalogue:' . $entreprise->id])) {
            $this->retenirArticle($this->memoire['catalogue:' . $entreprise->id], $produit);
        }

        return $produit;
    }

    private function proposerMouvement(Entreprise $entreprise, int $pdvId, ?Produit $produit, string $sens, float $quantite, string $numero, ?Vente $vente, ?int $detailId = null): void
    {
        if (!$produit || !$produit->estStockable() || !PropositionStock::disponible()) {
            return;
        }

        PropositionStock::create([
            'entreprise_id'     => $entreprise->id,
            'point_de_vente_id' => $pdvId,
            'produit_id'        => $produit->id,
            'vente_id'          => $vente?->id,
            'vente_detail_id'   => $detailId,
            'sens'              => $sens,
            'quantite'          => $quantite,
            'origine'           => 'portail_fne',
            'reference'         => $numero,
            'statut'            => PropositionStock::PROPOSEE,
        ]);
    }

    private function appartient(PortailFneFactureRecue $facture, Entreprise $entreprise): void
    {
        if ((int) $facture->entreprise_id !== (int) $entreprise->id) {
            throw new \DomainException('Cette pièce du portail appartient à une autre entreprise.');
        }
    }

    private function verrouiller(PortailFneFactureRecue $facture): PortailFneFactureRecue
    {
        return PortailFneFactureRecue::whereKey($facture->id)->lockForUpdate()->firstOrFail();
    }

    /** Écarter une facture : elle ne sera plus proposée. */
    public function ignorer(PortailFneFactureRecue $facture, string $motif = ''): void
    {
        $facture->update([
            'statut_rapprochement' => PortailFneFactureRecue::ECARTEE,
            'note_rapprochement'   => trim('Écartée de l’intégration. ' . $motif),
        ]);
    }

    /* ------------------------------------------------------------------ */

    private static function cle(?string $texte): string
    {
        return preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii((string) $texte))) ?? '';
    }

    /**
     * Les sites, clients et articles de l'entreprise, lus une fois par lot
     * (16/12/2026) et non une fois par pièce ou par ligne : chaque ligne
     * relisait tout le catalogue, chaque pièce tous les clients.
     *
     * @var array<string, mixed>
     */
    private array $memoire = [];

    /** À appeler entre deux lots : ce qui a été créé ailleurs entre-temps. */
    public function oublierLaMemoire(): void
    {
        $this->memoire = [];
    }

    private function sites(Entreprise $entreprise): Collection
    {
        return $this->memoire['sites:' . $entreprise->id] ??= PointDeVente::where('entreprise_id', $entreprise->id)->get();
    }

    /** @return Collection<int, Client> */
    private function clients(Entreprise $entreprise): Collection
    {
        return $this->memoire['clients:' . $entreprise->id] ??= Client::where('entreprise_id', $entreprise->id)->get();
    }

    /** @return array{ref: array<string, Produit>, cle: array<string, Produit>} */
    private function catalogue(Entreprise $entreprise): array
    {
        if (! isset($this->memoire['catalogue:' . $entreprise->id])) {
            $index = ['ref' => [], 'cle' => []];
            // Les articles entiers : la vente et le stock lisent leur unité,
            // leurs prix et leur suivi de stock.
            foreach (Produit::where('entreprise_id', $entreprise->id)->orderBy('id')->get() as $p) {
                $this->retenirArticle($index, $p);
            }
            $this->memoire['catalogue:' . $entreprise->id] = $index;
        }

        return $this->memoire['catalogue:' . $entreprise->id];
    }

    /** Le premier article d'une référence ou d'un nom l'emporte, comme `first()`. */
    private function retenirArticle(array &$index, Produit $p): void
    {
        $ref = trim((string) $p->reference);
        if ($ref !== '' && ! isset($index['ref'][$ref])) {
            $index['ref'][$ref] = $p;
        }
        $cle = self::cle($p->nom);
        if ($cle !== '' && ! isset($index['cle'][$cle])) {
            $index['cle'][$cle] = $p;
        }
    }

    private function pointDeVentePour(Entreprise $entreprise, string $nom): ?PointDeVente
    {
        $sites = $this->sites($entreprise);
        $cle = self::cle($nom);

        if ($cle !== '') {
            $trouve = $sites->first(fn (PointDeVente $p) => self::cle($p->nom) === $cle);
            if ($trouve) {
                return $trouve;
            }
        }

        return $sites->count() === 1 ? $sites->first() : null;
    }

    /** Le nom du client porté par la pièce du portail, gardé sur la vente. */
    private function noterLeNomDuClient(Vente $vente, array $brut): void
    {
        $nom = trim((string) ($brut['clientCompanyName'] ?? ''));
        if ($nom !== '' && \App\Support\Structure::aColonne('ventes', 'nom_client_origine')) {
            $vente->forceFill(['nom_client_origine' => mb_substr($nom, 0, 255)])->saveQuietly();
        }
    }

    private function clientPour(Entreprise $entreprise, array $brut): ?Client
    {
        $ncc = EntreprisePortailFne::comparable($brut['clientNcc'] ?? '');
        $clients = $this->clients($entreprise);

        if ($ncc !== '') {
            $trouve = $clients->first(fn (Client $c) => EntreprisePortailFne::comparable($c->ncc) === $ncc);
            if ($trouve) {
                return $trouve;
            }
        }

        $nom = self::cle($brut['clientCompanyName'] ?? '');
        if ($ncc === '' && in_array($nom, self::CLIENTS_DE_PASSAGE, true)) {
            return null;
        }

        return $nom === '' ? null : $clients->first(fn (Client $c) => self::cle($c->nom) === $nom);
    }

    /**
     * Le client inconnu de Selflow est créé normalement (23/11/2026, propriétaire) :
     * dès qu'il porte un NCC, même si le portail l'appelle « Client de passage »,
     * ou dès qu'il a un vrai nom. Seule une vente sans NCC ni nom reste de passage.
     */
    private function creerClient(Entreprise $entreprise, array $brut): ?Client
    {
        $nom = trim((string) ($brut['clientCompanyName'] ?? ''));
        $ncc = trim((string) ($brut['clientNcc'] ?? ''));

        if ($ncc === '' && in_array(self::cle($nom), self::CLIENTS_DE_PASSAGE, true)) {
            return null;
        }

        if ($ncc !== '' && in_array(self::cle($nom), self::CLIENTS_DE_PASSAGE, true)) {
            $nom = 'Client NCC ' . $ncc;
        }

        $client = Client::create(array_filter([
            'entreprise_id'    => $entreprise->id,
            'nom'              => $nom,
            'ncc'              => $ncc ?: null,
            'telephone'        => trim((string) ($brut['clientPhone'] ?? '')) ?: null,
            'email'            => trim((string) ($brut['clientEmail'] ?? '')) ?: null,
            'type_facturation' => $ncc !== '' ? 'B2B' : 'B2C',
            'source'           => 'portail_fne',
        ], fn ($v) => $v !== null));

        // Les pièces suivantes du lot le retrouvent sans tout relire.
        if (isset($this->memoire['clients:' . $entreprise->id])) {
            $this->memoire['clients:' . $entreprise->id]->push($client);
        }
        unset($this->memoire['ncc:' . Client::class . ':' . $entreprise->id]);

        return $client;
    }

    private function articlePour(Entreprise $entreprise, ?string $reference, ?string $designation): ?Produit
    {
        $reference = trim((string) $reference);
        $catalogue = $this->catalogue($entreprise);

        if ($reference !== '' && isset($catalogue['ref'][$reference])) {
            return $catalogue['ref'][$reference];
        }

        $cle = self::cle($designation);

        return $cle === '' ? null : ($catalogue['cle'][$cle] ?? null);
    }

    /** Le taux de TVA d'une ligne : le portail met le taux dans `amount`. */
    private function tauxTva(mixed $taxes): float
    {
        foreach ((array) $taxes as $taxe) {
            if (is_array($taxe) && str_starts_with(strtoupper((string) ($taxe['shortName'] ?? '')), 'TVA')) {
                return (float) ($taxe['amount'] ?? 0);
            }
        }

        return 0.0;
    }

    private function mode(mixed $methode): string
    {
        $cle = Str::lower(trim((string) $methode));

        return self::MODES[$cle] ?? 'Espèces';
    }
}
