<?php

namespace App\Modules\Admin\Modeles;

use App\Modules\Admin\Modeles\Concerns\IdentifiantOpaque;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Entreprise extends Model
{
    /**
     * Nom provisoire posé par l'inscription Google, en attendant que
     * l'entreprise donne le sien (fenêtre d'accueil ou paramètres).
     */
    public const NOM_PROVISOIRE = '[PENDING_ONBOARDING]';

    /**
     * Ce nom est-il déjà porté par une autre entreprise ? Même comparaison
     * que l'inscription : sans tenir compte de la casse ni des espaces.
     */
    public static function nomDejaPris(string $nom, ?int $saufEntrepriseId = null): bool
    {
        $normalise = mb_strtolower(preg_replace('/\s+/u', ' ', trim($nom)), 'UTF-8');
        if ($normalise === '') {
            return false;
        }

        return static::query()
            ->when($saufEntrepriseId, fn ($q) => $q->whereKeyNot($saufEntrepriseId))
            ->where(fn ($q) => $q->where('nom_normalise', $normalise)
                ->orWhereRaw('LOWER(TRIM(nom)) = ?', [$normalise]))
            ->exists();
    }

    use IdentifiantOpaque;

    protected $table = 'entreprises';

    // Toute nouvelle entreprise démarre sur le régime TEE si aucun régime
    // n'est fourni ; les entreprises existantes conservent leur valeur.
    protected $attributes = [
        'regime_imposition' => 'TEE',
    ];

    protected $fillable = [
        'nom',
        'forme_juridique',
        'gerant_nom',
        'gerant_prenom',
        'gerant_fonction',
        'adresse',
        'telephone',
        'email',
        'rccm',
        'compte_contribuable',
        'ncc',
        'regime_imposition',
        'centre_impots',
        'ref_bancaire',
        'logo_path',
        'logo_fne_path',
        'quota_points_de_vente',
        'plan_abonnement',
        'secteur_activite',
        'modules_actifs',
        'modules_autorises',
        // La case que l'entreprise coche elle-même dans ses paramètres.
        'comptabilite_activee',
        'masquer_ruptures_vente',
        'mode_remise',
        'afficher_solde_client_facture',
        // `attributions` ne figure PAS ici, et c'est délibéré : c'est ce que
        // le superadministrateur accorde. Assignable en masse, le formulaire
        // des paramètres aurait permis à une entreprise de s'accorder
        // elle-même ce qui ne lui revient pas — le défaut exact de la clé de
        // liaison Comptaflow, corrigé au lot 15.
        'souscription_etape',
        'souscription_terminee_le',
        'activite_autre',
        'domaines_personnalises',
        'domaines_souscrits',
        'secteurs_personnalises',
        'secteurs_personnalises_par_domaine',
        'secteurs_selectionnes_par_domaine',
        'modules_personnalises',
        // La clé de liaison Comptaflow ne figure PAS ici, et c'est délibéré :
        // elle était un champ du formulaire des paramètres, et coller celle
        // d'une autre entreprise ouvrait la liaison vers ses livres. Elle
        // s'écrit désormais par `LiaisonComptaflowService`, qui la reçoit de
        // Comptaflow, et par lui seul. Voir la migration
        // `liaison_comptaflow_delivree_et_non_saisie`.
        'comptaflow_sync_status',
        'comptaflow_mode_deversement',
        // Comptabilisation du stock : active par défaut, par périodes de trois mois.
        // Le quotidien reste une option explicite.
        'comptabilite_stock_active',
        'comptabilite_stock_quotidienne',
        'comptabilite_stock_periode_mois',
        'comptabilite_stock_date_debut',
        'comptabilite_stock_date_fin',
        'comptaflow_last_sync_at',
        'comptaflow_company_id',
        'comptaflow_demande_statut',
        'comptaflow_demande_le',
        'comptaflow_demande_par',
        'comptaflow_refus_motif',
        'comptaflow_liee_le',
        'comptaflow_revoquee_le',
        'comptaflow_cle_indice',
        'comptaflow_cle_tournee_le',
        'comptaflow_rotation_echouee_le',
        'comptaflow_cabinet_id',
        'comptaflow_cabinet_nom',
        'comptaflow_cabinet_membre',
        // Champs DGI / Fiscal
        'idu',
        'reference_cadastrale',
        'proprietaire_local',
        'commune',
        'quartier',
        'sticker_solde_alerte',
        'fne_sticker_balance',
        // Mode de facturation constaté chez la DGI ('stickers' | 'provision')
        // et solde correspondant. Voir FneService::enregistrerSoldeFne().
        'fne_mode_facturation',
        'fne_solde_provision',
        'fne_solde_maj_at',
        // null tant que la question n'a pas ete posee (voir migration).
        'possede_compte_fne',
        // Certifier des l'emission, ou a la main apres verification. Separes :
        // une boutique peut vouloir verifier ses factures et laisser partir ses
        // tickets de caisse tout seuls.
        'normalisation_auto_factures',
        'normalisation_auto_recus',
        // La forme des numeros de tiers : 411001 ou 411KONE. Chaque cabinet
        // comptable a la sienne.
        'numerotation_tiers',
        'timbre_quittance',
        'bapa',
        'pied_de_page_facture',
        'facture_autres_mentions',
    ];

    /**
     * La clé de liaison Comptaflow ne sort jamais en JSON (17/12/2026) : la
     * liste des entreprises de la plateforme la déchiffrait dans le code de
     * la page (fenêtre de détails), pour chaque entreprise liée. Les clés
     * FNE (`FneCredential`) et celles des passerelles de paiement étaient
     * déjà ainsi gardées.
     */
    protected $hidden = ['comptaflow_sync_key'];

    protected $casts = [
        'corbeille_le'       => 'datetime',
        'secteur_activite'   => 'array',
        'domaines_personnalises' => 'array',
        'domaines_souscrits' => 'array',
        'secteurs_personnalises' => 'array',
        'secteurs_personnalises_par_domaine' => 'array',
        'secteurs_selectionnes_par_domaine' => 'array',
        'modules_personnalises' => 'array',
        'modules_actifs'     => 'array',
        'modules_autorises'  => 'array',
        'comptabilite_activee' => 'boolean',
        'comptabilite_stock_active' => 'boolean',
        'comptabilite_stock_quotidienne' => 'boolean',
        'comptabilite_stock_periode_mois' => 'integer',
        'comptabilite_stock_date_debut' => 'date',
        'comptabilite_stock_date_fin' => 'date',
        'masquer_ruptures_vente' => 'boolean',
        'afficher_solde_client_facture' => 'boolean',
        'attributions'       => 'array',
        'souscription_terminee_le' => 'datetime',
        'abonnement_choisi_le'     => 'datetime',
        'abonnement_expire_le'     => 'datetime',
        'pass_cadeau_utilise_le'   => 'datetime',
        'abonnement_demande_le'    => 'datetime',
        'quota_utilisateurs'       => 'integer',
        'timbre_quittance'   => 'boolean',
        'bapa'               => 'boolean',
        'sticker_solde_alerte' => 'integer',
        'fne_sticker_balance' => 'integer',
        'fne_solde_provision' => 'decimal:2',
        'fne_solde_maj_at'    => 'datetime',
        'possede_compte_fne'  => 'boolean',
        'normalisation_auto_factures' => 'boolean',
        'normalisation_auto_recus'    => 'boolean',

        // Chiffrée en base : une sauvegarde égarée, ou un accès en lecture à
        // la table, livrait toutes les clés en clair — donc l'écriture dans
        // les livres de chaque entreprise.
        'comptaflow_sync_key'  => 'encrypted',
        'comptaflow_demande_le' => 'datetime',
        'comptaflow_liee_le'    => 'datetime',
        'comptaflow_revoquee_le' => 'datetime',
        'comptaflow_cle_tournee_le' => 'datetime',
        'comptaflow_rotation_echouee_le' => 'datetime',
        'comptaflow_last_sync_at' => 'datetime',
    ];

    /**
     * Le nom normalisé sert de clé d'unicité, indépendamment de la casse
     * et des espaces répétés. La contrainte SQL protège aussi les créations
     * simultanées qui passeraient entre deux validations HTTP.
     */
    protected static function booted(): void
    {
        static::creating(function (self $entreprise): void {
            $entreprise->comptabilite_stock_active ??= true;
            $entreprise->comptabilite_stock_quotidienne ??= false;
            $entreprise->comptabilite_stock_periode_mois ??= 3;
            $entreprise->comptabilite_stock_date_debut ??= now()->toDateString();
        });

        static::saving(function (self $entreprise): void {
            $nom = preg_replace('/\s+/u', ' ', trim((string) $entreprise->nom));
            // Le nom provisoire de l'inscription par Google n'est pas un nom
            // d'entreprise : chaque nouveau compte le reçoit. Il ne prend donc
            // pas de nom normalisé (NULL, que l'index unique laisse répéter).
            // Sinon le deuxième compte Google se heurtait au premier
            // (« Duplicate entry '[pending_onboarding]' », 17/12/2026). La
            // règle d'unicité reprend dès que l'entreprise donne son vrai nom.
            $entreprise->nom_normalise = ($nom !== '' && $nom !== self::NOM_PROVISOIRE)
                ? mb_strtolower($nom, 'UTF-8')
                : null;
        });
        // L'offre s'élargit (08/12/2026, propriétaire) : une entreprise passée
        // de Business (3 points de vente) à une offre supérieure reçoit aussitôt
        // les points de facturation que le portail déclare et que le quota
        // avait laissés de côté, et sa fiche reprend ce que le portail détient.
        // Sans attendre le relevé suivant, qui ignore un fichier déjà lu.
        static::updated(function (self $entreprise): void {
            if (! $entreprise->wasChanged('quota_points_de_vente')) {
                return;
            }
            $avant = (int) $entreprise->getOriginal('quota_points_de_vente');
            $apres = (int) $entreprise->quota_points_de_vente;
            $elargi = $apres <= 0 ? $avant > 0 : ($avant > 0 && $apres > $avant);
            if (! $elargi) {
                return;
            }
            \Illuminate\Support\Facades\DB::afterCommit(function () use ($entreprise) {
                try {
                    app(\App\Modules\Admin\Services\PointsDeVentePortailService::class)->importer($entreprise->fresh());
                    \App\Modules\Admin\Services\SynchronisationPortailFneService::reprendre($entreprise->fresh());
                    // Un relevé frais de la fiche et des points, en arrière-plan.
                    $login = $entreprise->fneCredential()->where('telechargement_actif', true)->value('ncc_associe');
                    if ($login) {
                        \App\Modules\Admin\Services\ScraperPortailFneService::lancerPourLogin($login, true);
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('[portail FNE] reprise après changement d\'offre impossible', ['entreprise' => $entreprise->id, 'erreur' => $e->getMessage()]);
                }
            });
        });
    }

    // ── La liaison Comptaflow ────────────────────────────────────────

    /** L'entreprise a demandé un dossier comptable ; le superadmin n'a pas tranché. */
    public const DEMANDE_EN_ATTENTE = 'en_attente';

    /** Le superadmin a validé : la clé est délivrée, la liaison ouverte. */
    public const DEMANDE_VALIDEE = 'validee';

    /** Le superadmin a refusé, avec un motif que l'entreprise voit. */
    public const DEMANDE_REFUSEE = 'refusee';

    /**
     * Les données de la fenêtre « Détails » de la liste des entreprises de
     * la plateforme (17/12/2026).
     *
     * Le script de cette fenêtre place les secteurs et « toutes les autres
     * informations » (adresse, gérant, mentions de facture…) dans son HTML
     * (innerHTML), et ces textes sont saisis par l'entreprise elle-même :
     * une adresse piégée exécutait du code chez le superadministrateur qui
     * ouvrait la fenêtre. Ces valeurs partent donc échappées. Seules restent
     * brutes celles que le script écrit comme du texte (textContent).
     */
    public function pourLaFenetreDeDetails(): array
    {
        $brutes = ['id', 'nom', 'email', 'telephone', 'ncc', 'rccm', 'plan_abonnement', 'quota_points_de_vente', 'modules_actifs'];
        $echapper = function ($valeur) use (&$echapper) {
            if (is_array($valeur)) {
                return array_map($echapper, $valeur);
            }

            return is_string($valeur) ? e($valeur) : $valeur;
        };

        $donnees = $this->toArray();
        foreach ($donnees as $cle => $valeur) {
            if (! in_array($cle, $brutes, true)) {
                $donnees[$cle] = $echapper($valeur);
            }
        }

        return $donnees;
    }

    public function liaisonComptaflowActive(): bool
    {
        if ($this->comptaflow_sync_status !== 'active' || $this->comptaflow_revoquee_le !== null) {
            return false;
        }

        // Une ancienne clé chiffrée avec un autre APP_KEY, ou une valeur
        // corrompue en base, peut faire lever DecryptException au simple
        // affichage de la page superadmin. L'état de liaison doit rester
        // consultable même si la clé doit être réémise.
        try {
            return filled($this->comptaflow_sync_key);
        } catch (\Illuminate\Contracts\Encryption\DecryptException $exception) {
            \Illuminate\Support\Facades\Log::warning(
                'Clé de liaison Comptaflow illisible pour l’entreprise #' . $this->getKey(),
                ['exception' => $exception::class]
            );

            return false;
        }
    }

    public function demandeComptaflowEnAttente(): bool
    {
        return $this->comptaflow_demande_statut === self::DEMANDE_EN_ATTENTE;
    }

    /**
     * De quoi reconnaître une clé sans la donner.
     *
     * Le superadministrateur doit pouvoir distinguer deux liaisons ; aucun
     * écran ne doit afficher une clé entière, ni pouvoir la copier.
     */
    public function indiceCleComptaflow(): ?string
    {
        return $this->comptaflow_cle_indice ? '••••' . $this->comptaflow_cle_indice : null;
    }

    /**
     * Les réglages d'une entreprise qui naît (retour du 16/10/2026) : la
     * normalisation automatique est **décochée**. Le client vérifie ses
     * premières pièces avant de les envoyer à la DGI, puis coche la case
     * dans ses paramètres s'il le souhaite. Les entreprises déjà en service
     * gardent leur réglage ; la colonne garde son défaut en base, pour ne
     * rien changer à celles qui n'ont jamais ouvert leurs paramètres.
     */
    public const REGLAGES_DE_DEPART = [
        'normalisation_auto_factures' => false,
        'normalisation_auto_recus'    => false,
    ];

    /**
     * Cette pièce doit-elle être certifiée dès son émission ?
     *
     * Le réglage est distinct pour la facture et pour le reçu. Le défaut est
     * l'automatique, qui était le seul comportement possible jusqu'ici.
     */
    public function normaliseAutomatiquement(\App\Modules\Admin\Modeles\Vente $vente): bool
    {
        $colonne = $vente->estRecu()
            ? 'normalisation_auto_recus'
            : 'normalisation_auto_factures';

        // `null` sur une base dont la migration vient de passer : on retient le
        // comportement d'avant, pour ne rien changer sans qu'on l'ait demandé.
        return $this->{$colonne} ?? true;
    }

    /** Combien de jours une entreprise reste en corbeille avant l'effacement réel. */
    public const JOURS_EN_CORBEILLE = 30;

    /** En corbeille : supprimée, mais pas encore effacée (retour du 16/10/2026). */
    public function estEnCorbeille(): bool
    {
        return $this->corbeille_le !== null;
    }

    /** Les jours restants avant l'effacement définitif, 0 si l'échéance est passée. */
    public function joursAvantEffacement(): int
    {
        if (!$this->corbeille_le) {
            return self::JOURS_EN_CORBEILLE;
        }

        return max(0, self::JOURS_EN_CORBEILLE - (int) $this->corbeille_le->diffInDays(now()));
    }

    /** Les entreprises actives : tout sauf la corbeille. */
    /**
     * Les entreprises qui ont porté ce nom (14/12/2026) : HEIBN, renommée
     * « GLOIRE DISTRIBUSTION SARL 2 » depuis ses paramètres, semblait avoir
     * disparu. Le traceur d'actions note chaque renommage.
     *
     * @return array<int, int>
     */
    public static function idsParAncienNom(string $terme): array
    {
        $terme = trim($terme);
        if ($terme === '' || ! \App\Support\Structure::aTable('journal_audit')) {
            return [];
        }

        return \App\Modules\Admin\Modeles\JournalAudit::where('action', 'modification_entreprise')->where('entite', 'Entreprise')
            ->where(fn ($q) => $q->where('description', 'like', '%nom : %' . $terme . '%')
                ->orWhere('nouvelle_valeur', 'like', '%nom : %' . $terme . '%'))
            ->pluck('entite_id')->filter()->unique()->values()->all();
    }

    /**
     * L'entreprise travaille déjà (15/12/2026) : des ventes ou des achats —
     * factures FNE intégrées, passées en écriture avec leurs comptes. Le
     * bandeau « Configurez votre métier » n'a plus lieu d'être.
     */
    public function dejaEnActivite(): bool
    {
        return \Illuminate\Support\Facades\Cache::remember('entreprise:en-activite:' . $this->id, now()->addMinutes(30), function () {
            $sites = \Illuminate\Support\Facades\DB::table('points_de_vente')->where('entreprise_id', $this->id)->pluck('id');
            if ($sites->isEmpty()) {
                return false;
            }

            return \Illuminate\Support\Facades\DB::table('ventes')->whereIn('point_de_vente_id', $sites)->exists()
                || \Illuminate\Support\Facades\DB::table('achats')->whereIn('point_de_vente_id', $sites)->exists();
        });
    }

    public function scopeHorsCorbeille($query)
    {
        return $query->whereNull('corbeille_le');
    }

    public function scopeEnCorbeille($query)
    {
        return $query->whereNotNull('corbeille_le');
    }

    public function pointsDeVente(): HasMany
    {
        return $this->hasMany(PointDeVente::class, 'entreprise_id');
    }

    public function utilisateurs(): HasMany
    {
        return $this->hasMany(\App\Modules\Authentification\Modeles\Utilisateur::class, 'entreprise_id');
    }

    public function produits(): HasMany
    {
        return $this->hasMany(Produit::class, 'entreprise_id');
    }

    public function clients(): HasMany
    {
        return $this->hasMany(Client::class, 'entreprise_id');
    }

    public function fournisseurs(): HasMany
    {
        return $this->hasMany(Fournisseur::class, 'entreprise_id');
    }

    public function fneCredential(): HasOne
    {
        return $this->hasOne(FneCredential::class, 'entreprise_id');
    }

    /**
     * Les régimes d'imposition, et leur libellé.
     *
     * La liste vivait en dur dans **quatre écrans**, avec quatre contenus
     * différents — et le régime n'est pas une étiquette : `deduireCodeTva()` le
     * compare aux régimes d'exonération légale pour choisir entre TVAC et TVAD.
     * Un sigle qui n'est pas celui du référentiel ne correspond à rien.
     *
     * L'écart le plus coûteux était celui de l'écran du superadministrateur :
     * il proposait « Réel Normal », « Bénéfice Forfaitaire », « Exonéré »… des
     * intitulés que rien ne reconnaît. Une entreprise créée par cette voie et
     * enregistrée « Exonéré » voyait ses lignes à 0 % partir en exonération
     * conventionnelle, quel que soit son régime réel.
     *
     * `REGIMES_EXONERATION_LEGALE`, sur `Produit`, reste gelé : cette liste-ci
     * n'y touche pas, elle fait seulement en sorte que les écrans proposent des
     * valeurs qu'il puisse reconnaître.
     */
    public const REGIMES_IMPOSITION = [
        'TEE' => "TEE — Taxe d'État de l'Entreprenant",
        'TCE' => "TCE — Taxe Communale de l'Entreprenant",
        'RME' => 'RME — Régime des Microentreprises',
        'RNE' => "RNE — Régime du Négoce et de l'Exportation",
        'RSI' => "RSI — Régime Simplifié d'Imposition",
        'RNI' => "RNI — Régime Normal d'Imposition",
    ];

    /**
     * Ce que chaque régime veut dire, en une phrase.
     *
     * L'écran d'inscription portait ces définitions dans son JavaScript, pour
     * quatre régimes sur six. Elles vivent ici pour que les deux écrans de
     * création les affichent, et n'en affichent qu'une version.
     */
    public const REGIMES_NOTICES = [
        'TEE' => "Taxe d'État de l'Entreprenant : pour les très petites entreprises et les auto-entrepreneurs. Taux fixe annuel, pas d'obligation de TVA.",
        'TCE' => "Taxe Communale de l'Entreprenant : la part communale du régime de l'entreprenant, pour les plus petites activités.",
        'RME' => "Régime des Microentreprises : impôt assis sur le chiffre d'affaires, comptabilité allégée.",
        'RNE' => "Régime du Négoce et de l'Exportation : impôt sur le bénéfice, comptabilité simplifiée.",
        'RSI' => "Régime Simplifié d'Imposition : pour les entreprises moyennes. TVA sur option, comptabilité standard.",
        'RNI' => "Régime Normal d'Imposition : TVA obligatoire, comptabilité complète SYSCOHADA.",
    ];

    /**
     * Les régimes qu'un formulaire peut accepter pour CETTE entreprise : le
     * référentiel, plus ce qu'elle porte déjà.
     *
     * Sans ce second terme, une entreprise enregistrée sous l'ancienne liste
     * — « Réel Normal », par exemple — ne pourrait plus enregistrer aucune
     * modification, même sans toucher à son régime. Même raisonnement que
     * `Categorie::domainesAcceptesPour()`.
     *
     * @return array<int, string>
     */
    public static function regimesAcceptesPour(?self $entreprise = null): array
    {
        $codes = array_keys(self::REGIMES_IMPOSITION);

        if ($entreprise?->regime_imposition) {
            $codes[] = $entreprise->regime_imposition;
        }

        return array_values(array_unique($codes));
    }

    /**
     * Les intitulés que les fiches des tiers ont portés, et le régime qu'ils
     * désignaient (recette du 08/10/2026).
     *
     * Les formulaires clients et fournisseurs avaient leur propre liste :
     * « TEE (Taxe sur l'Entreprise Employeuse) », « RS (Régime Simplifié) »,
     * « Exonéré »… Le TEE y était mal nommé, TCE et RME manquaient, et « RS »
     * ou « Exonéré » ne sont pas des régimes. Les tiers lisent désormais
     * `REGIMES_IMPOSITION`, comme l'entreprise. « Exonéré » n'a pas
     * d'équivalent : une fiche qui le porte le garde, voir
     * `regimesAcceptesPourTiers()`.
     */
    public const REGIME_TIERS_INCONNU = "Ce régime d'imposition n'est pas reconnu : choisissez l'un des régimes de la liste, ou laissez le champ vide.";

    public const REGIMES_ANCIENS = [
        'RS'               => 'RSI',
        'RÉEL SIMPLIFIÉ'   => 'RSI',
        'REEL SIMPLIFIE'   => 'RSI',
        'RÉEL NORMAL'      => 'RNI',
        'REEL NORMAL'      => 'RNI',
        'MICRO-ENTREPRISE' => 'RME',
        'MICROENTREPRISE'  => 'RME',
    ];

    /**
     * Le code d'un régime saisi ou importé : « rsi », « RS », « RSI — Régime
     * Simplifié d'Imposition » donnent RSI. Ce qui ne se reconnaît pas est
     * rendu tel quel, pour que la validation le refuse et le dise.
     */
    public static function normaliserRegime(?string $saisi): ?string
    {
        $saisi = trim((string) $saisi);

        if ($saisi === '') {
            return null;
        }

        $majuscules = mb_strtoupper($saisi);

        if (isset(self::REGIMES_IMPOSITION[$majuscules])) {
            return $majuscules;
        }

        if (isset(self::REGIMES_ANCIENS[$majuscules])) {
            return self::REGIMES_ANCIENS[$majuscules];
        }

        // Le libellé complet de la liste : « RSI — Régime Simplifié… ».
        $sigle = mb_strtoupper(trim((string) preg_split('/[\s—\-(]/u', $saisi, 2)[0]));

        return isset(self::REGIMES_IMPOSITION[$sigle]) ? $sigle : $saisi;
    }

    /**
     * Les régimes qu'une fiche de tiers peut porter : ceux du référentiel,
     * plus celui qu'elle porte déjà — une fiche enregistrée « Exonéré » doit
     * rester modifiable sans qu'on touche à son régime.
     *
     * @return array<int, string>
     */
    public static function regimesAcceptesPourTiers(?string $actuel = null): array
    {
        $codes = array_keys(self::REGIMES_IMPOSITION);

        if (filled($actuel)) {
            $codes[] = $actuel;
        }

        return array_values(array_unique($codes));
    }

    /**
     * Les informations que la plateforme FNE exige de l'entreprise.
     *
     * **C'est tout ce que l'entreprise a à fournir.** Les clés d'API et la
     * configuration de la plateforme relèvent du superadministrateur seul ;
     * l'entreprise, elle, déclare si elle a déjà un compte et reporte les
     * informations de son espace — ou rassemble celles qu'il faut pour
     * l'ouvrir.
     *
     * La liste vit ici, et non dans une vue, parce que **deux écrans la
     * lisent** : les paramètres de l'entreprise, qui la font remplir, et le
     * tableau FNE du superadministrateur, qui doit voir d'un coup d'œil à qui
     * il manque quoi avant de configurer une clé. Écrite deux fois, elle aurait
     * divergé au premier champ ajouté.
     *
     * @return array<int, array{champ: string, valeur: ?string, note: string}>
     */
    public function informationsFne(): array
    {
        return [
            ['champ' => 'Raison sociale',
             'valeur' => $this->nom !== '[PENDING_ONBOARDING]' ? $this->nom : null,
             'note' => 'Transmise comme « établissement » à chaque certification.'],
            ['champ' => 'NCC — Numéro de Compte Contribuable',
             'valeur' => $this->ncc,
             'note' => 'Identifie l\'entreprise auprès de la plateforme. Sans lui, rien n\'est certifié.'],
            ['champ' => 'Régime d\'imposition',
             'valeur' => $this->regime_imposition,
             'note' => 'Détermine le code de TVA appliqué aux articles exonérés (TVAC ou TVAD).'],
            ['champ' => 'RCCM',
             'valeur' => $this->rccm,
             'note' => 'Registre du Commerce et du Crédit Mobilier, exigé à l\'inscription.'],
            ['champ' => 'Centre des impôts',
             'valeur' => $this->centre_impots,
             'note' => 'Celui dont dépend l\'entreprise ; figure sur vos documents fiscaux.'],
            ['champ' => 'Adresse de l\'établissement',
             'valeur' => $this->adresse,
             'note' => 'Adresse physique du siège, telle que déclarée à la DGI.'],
            ['champ' => 'Téléphone',
             'valeur' => $this->telephone,
             'note' => 'Contact de l\'entreprise.'],
            ['champ' => 'Adresse e-mail',
             'valeur' => $this->email,
             'note' => 'Reçoit les notifications de la plateforme à chaque facture émise.'],
            ['champ' => 'Gérant : nom, prénom et fonction',
             'valeur' => trim(($this->gerant_nom ?? '') . ' ' . ($this->gerant_prenom ?? '')) ?: null,
             'note' => 'Représentant légal déclaré.'],
            ['champ' => 'Points de vente',
             'valeur' => $this->nombreDePointsDeVente() > 0
                 ? $this->nombreDePointsDeVente() . ' déclaré(s)'
                 : null,
             'note' => 'Leur nom doit être identique des deux côtés : la FNE refuse une facture dont le point de vente lui est inconnu.'],
        ];
    }

    /**
     * Les champs que le relevé du portail FNE ramène, et que Selflow reprend
     * pour une entreprise qui a déjà un compte (propriétaire, 08/10/2026 :
     * « tout doit être synchronisé »). Ils se grisent à l'écran : l'entreprise
     * n'a pas à les ressaisir.
     *
     * Le seuil d'alerte des stickers se saisit aussi à l'écran : il se grise
     * de même.
     */
    public const CHAMPS_REPRIS_DU_PORTAIL_FNE = [
        'email', 'telephone', 'adresse', 'commune', 'quartier', 'reference_cadastrale',
        'idu', 'proprietaire_local', 'ref_bancaire', 'pied_de_page_facture', 'facture_autres_mentions',
        'sticker_solde_alerte',
    ];

    /**
     * Les options de l'espace FNE que Selflow reprend aussi (propriétaire,
     * 08/10/2026) : c'est l'espace FNE qui fait foi. Le timbre de quittance
     * est requis pour normaliser une facture réglée en espèces ; le BAPA ne
     * gêne pas une entreprise qui n'en fait pas. Elles ne se saisissent pas à
     * l'écran : l'écran dit seulement ce que l'espace FNE a coché.
     */
    public const OPTIONS_REPRISES_DU_PORTAIL_FNE = ['timbre_quittance', 'bapa'];

    /**
     * Où en est la connexion de l'entreprise à la plateforme FNE
     * (propriétaire, 08/10/2026).
     *
     * | Code | Quand |
     * |---|---|
     * | `etablie` | la clé de production est posée et active |
     * | `test` | la clé de test est posée |
     * | `en_cours` | « J'ai déjà un compte », NCC et mot de passe fournis |
     * | `creation_en_cours` | « Je n'en ai pas encore », informations fiscales complètes |
     * | `acces_a_fournir` | « J'ai déjà un compte », NCC ou mot de passe manquant |
     * | `informations_a_completer` | « Je n'en ai pas encore », il manque des informations |
     * | `a_choisir` | la question n'a pas encore reçu de réponse |
     *
     * Les trois derniers appellent une saisie ; les quatre premiers sont des
     * états, que l'écran affiche sans redemander quoi que ce soit.
     *
     * @return array{code: string, libelle: string, detail: string, couleur: string, a_saisir: bool}
     */
    public function etatConnexionFne(): array
    {
        try {
            return $this->calculerEtatConnexionFne();
        } catch (\Illuminate\Contracts\Encryption\DecryptException $exception) {
            \Illuminate\Support\Facades\Log::warning(
                'Accès FNE illisible pour l’entreprise #' . $this->getKey(),
                ['exception' => $exception::class]
            );

            return [
                'code' => 'acces_a_verifier',
                'libelle' => 'Accès FNE à vérifier',
                'detail' => 'Une ancienne donnée chiffrée est illisible. Les accès doivent être renseignés à nouveau.',
                'couleur' => 'orange',
                'a_saisir' => true,
            ];
        }
    }

    private function calculerEtatConnexionFne(): array
    {
        $acces = $this->fneCredential;

        $etat = function (string $code, string $libelle, string $detail, string $couleur, bool $aSaisir = false) {
            return ['code' => $code, 'libelle' => $libelle, 'detail' => $detail, 'couleur' => $couleur, 'a_saisir' => $aSaisir];
        };

        if ($acces && $acces->statut === 'validee' && filled($acces->cle_reelle)) {
            return $etat('etablie', 'Connexion FNE établie',
                'Vos factures sont certifiées par la plateforme de la DGI.', 'vert');
        }

        if ($acces && filled($acces->cle_test)) {
            return $etat('test', 'Connexion FNE en test',
                'Vos factures passent par l\'environnement de test de la DGI, en attendant la mise en production.', 'bleu');
        }

        if ($this->possede_compte_fne === true) {
            $accesConnu = $acces && filled($acces->ncc_associe) && $acces->acces_fourni_at;

            return $accesConnu
                ? $etat('en_cours', 'Connexion FNE en cours',
                    'Vos accès sont reçus. La connexion de test, puis de production, est en cours de mise en place.', 'orange')
                : $etat('acces_a_fournir', 'Accès FNE à renseigner',
                    'Indiquez le NCC et le mot de passe de votre espace FNE.', 'orange', true);
        }

        if ($this->possede_compte_fne === false) {
            return $this->informationsFneManquantes() === 0
                ? $etat('creation_en_cours', 'Création du compte FNE en cours',
                    'Vos informations fiscales sont reçues. Nous ouvrons votre compte auprès de la DGI.', 'orange')
                : $etat('informations_a_completer', 'Informations fiscales à renseigner',
                    'Renseignez vos informations fiscales : elles servent à ouvrir votre compte FNE.', 'orange', true);
        }

        return $etat('a_choisir', 'Compte FNE à préciser',
            'Dites-nous si vous avez déjà un compte sur la plateforme FNE.', 'gris', true);
    }

    /** Combien de ces informations manquent encore. */
    public function informationsFneManquantes(): int
    {
        return collect($this->informationsFne())
            ->filter(fn ($i) => blank($i['valeur']))
            ->count();
    }

    public function estInscriptionComplete(): bool
    {
        return $this->elementsInscriptionManquants() === [];
    }

    /**
     * Ce qui manque pour qu'une pièce puisse partir à la DGI, et où le régler.
     *
     * ── Pourquoi une liste, et non un booléen ──
     *
     * L'écran de blocage disait « Terminer votre inscription avant de
     * continuer. Vous devez renseigner toutes les informations réglementaires »
     * — sans jamais dire **lesquelles**. L'utilisateur arrivait sur une page de
     * paramètres de trois écrans de haut et cherchait ce qui n'allait pas.
     *
     * ── Le point de vente, ajouté à la demande du propriétaire ──
     *
     * Il n'y figurait pas, et c'est le plus déterminant de tous. **Le nom du
     * point de vente est transmis tel quel à la plateforme de la DGI**, qui
     * refuse la facture s'il ne correspond à aucun site déclaré sur l'espace
     * FNE. Une entreprise sans point de vente ne peut donc rien certifier — et
     * l'application le lui laissait découvrir au premier encaissement.
     *
     * Ce qui manquait auparavant se comblait tout seul : la caisse créait un
     * « Siège » à Abidjan, commune Cocody, responsable « Superviseur ». Trois
     * informations inventées, sous un nom qui n'était pas celui de l'espace
     * FNE. La création d'office est retirée ; la réclamation la remplace.
     *
     * @return array<int, array{cle: string, libelle: string, ou: string}>
     */
    public function elementsInscriptionManquants(): array
    {
        // Le nom temporaire de l'inscription par Google : tant qu'il est là,
        // rien d'autre ne vaut la peine d'être demandé.
        if ($this->nom === '[PENDING_ONBOARDING]') {
            return [['cle' => 'nom', 'libelle' => 'Le nom de votre entreprise', 'ou' => 'identite']];
        }

        $manquants = [];

        $aRenseigner = [
            'nom'               => ['Le nom de votre entreprise', 'identite'],
            'gerant_fonction'   => ['La fonction du gérant', 'identite'],
            'adresse'           => ['L\'adresse de l\'entreprise', 'identite'],
            'ncc'               => ['Le NCC — sans lui, aucune pièce n\'est certifiée', 'fiscal'],
            'rccm'              => ['Le RCCM', 'fiscal'],
            // Le compte contribuable (CC) a été retiré des paramètres : il
            // désignait le même numéro que le NCC, saisi deux fois pour rien.
            'regime_imposition' => ['Le régime d\'imposition', 'fiscal'],
        ];

        foreach ($aRenseigner as $champ => [$libelle, $ou]) {
            if (blank($this->{$champ})) {
                $manquants[] = ['cle' => $champ, 'libelle' => $libelle, 'ou' => $ou];
            }
        }

        if (!is_array($this->secteur_activite) || count($this->secteur_activite) === 0) {
            $manquants[] = [
                'cle'     => 'secteur_activite',
                'libelle' => 'Votre domaine d\'activité',
                'ou'      => 'parcours',
            ];
        }

        // Compté à la demande : la question ne se pose qu'aux écrans de
        // blocage, et une requête de plus sur chaque page ne se justifie pas.
        if ($this->exists && $this->nombreDePointsDeVente() === 0) {
            $manquants[] = [
                'cle'     => 'point_de_vente',
                'libelle' => 'Au moins un point de vente — son nom part à la DGI avec chaque facture',
                'ou'      => 'points_de_vente',
            ];
        }

        return $manquants;
    }

    /**
     * Ce qui empêche d'enregistrer une vente ou un achat — et seulement cela.
     *
     * ── Le blocage n'est plus fiscal (retour de production du 15/10/2026) ──
     *
     * Ventes et achats restaient fermés tant que manquaient le NCC, le RCCM,
     * le régime, l'adresse, la fonction du gérant ou le domaine. Or une
     * entreprise peut tenir son stock, acheter, vendre et facturer sans jamais
     * normaliser : ces informations ne servent qu'à la DGI. Le contrôle fiscal
     * a donc quitté la saisie pour la normalisation
     * (`elementsNormalisationManquants`).
     *
     * Reste le point de vente : chaque pièce s'y rattache, et la caisse n'en
     * invente plus (voir `VenteControleur::nouvelle`).
     *
     * @return array<int, array{cle: string, libelle: string, ou: string}>
     */
    public function elementsBloquantsLaSaisie(): array
    {
        if ($this->nom === '[PENDING_ONBOARDING]') {
            return [];
        }

        return array_values(array_filter(
            $this->elementsInscriptionManquants(),
            fn (array $manquant) => $manquant['cle'] === 'point_de_vente'
        ));
    }

    /**
     * Ce qui manque pour normaliser une pièce auprès de la DGI.
     *
     * Le NCC et le régime partent dans chaque pièce ; le point de vente aussi,
     * sous son nom ; et sans accès FNE actif (la clé que DC-Knowing pose une
     * fois le compte relevé), la plateforme ne peut pas être appelée. Le reste
     * de l'identité (RCCM, adresse, domaine) se complète sans retenir la
     * normalisation.
     *
     * @return array<int, array{cle: string, libelle: string, ou: string}>
     */
    public function elementsNormalisationManquants(): array
    {
        $manquants = [];

        if (blank($this->ncc)) {
            $manquants[] = ['cle' => 'ncc', 'libelle' => 'Le NCC (numéro de compte contribuable)', 'ou' => 'fiscal'];
        }

        if (blank($this->regime_imposition)) {
            $manquants[] = ['cle' => 'regime_imposition', 'libelle' => 'Le régime d\'imposition', 'ou' => 'fiscal'];
        }

        if ($this->exists && $this->nombreDePointsDeVente() === 0) {
            $manquants[] = ['cle' => 'point_de_vente', 'libelle' => 'Un point de vente déclaré sur votre espace FNE', 'ou' => 'points_de_vente'];
        }

        if ($this->exists && blank($this->fneCredential?->cleActive())) {
            $manquants[] = [
                'cle'     => 'acces_fne',
                'libelle' => 'L\'accès FNE de l\'entreprise (identifiants de l\'espace DGI, activés par DC-Knowing)',
                'ou'      => 'fiscal',
            ];
        }

        return $manquants;
    }

    /**
     * La normalisation FNE est-elle activée pour l'entreprise ? Une clé FNE
     * (test ou réelle) posée par le superadmin. Seules ces entreprises ont le
     * timbre de quittance actif d'office (30/11/2026, propriétaire).
     */
    public function normalisationFneActivee(): bool
    {
        return (bool) $this->fneCredential?->estConfiguree();
    }

    public function peutNormaliser(): bool
    {
        return $this->elementsNormalisationManquants() === [];
    }

    /**
     * Profils d'activité auxquels cette entreprise a souscrit.
     *
     * Une activité mixte en cumule plusieurs : une quincaillerie qui livre des
     * chantiers souscrit au profil commerce et au profil BTP.
     */
    public function profils(): BelongsToMany
    {
        return $this->belongsToMany(
            \App\Modules\Admin\Modeles\Referentiel\Profil::class,
            'entreprise_profils',
            'entreprise_id',
            'profil_id'
        )->withPivot(['familles_creees', 'articles_crees', 'souscrit_le'])->withTimestamps();
    }

    /**
     * Ce que le superadministrateur peut ouvrir à une entreprise donnée.
     *
     * La clé est ce qui se range dans `attributions`, la valeur ce que l'écran
     * en dit. Un seul élément aujourd'hui ; la liste est faite pour grossir.
     */
    public const ATTRIBUTIONS = [
        'comptabilite'         => 'Comptabilité (base) — plan comptable, journaux, créances, configuration',
        'encaissements'        => 'Encaissements — gestion des encaissements de trésorerie',
        'decaissements'        => 'Décaissements — gestion des décaissements de trésorerie',
        'comptabilite_globale' => 'Opération & écriture globale — saisie et écritures générales',
        'grand_livre'          => 'Grand livre — consultation du grand livre comptable',
        'lettrage'             => 'Lettrage — lettrage des comptes et factures',
        // Accordées à part, comme les encaissements (16/10/2026) : la
        // comptabilité ouverte ne suffit plus à les proposer.
        'immobilisations'      => 'Immobilisations — biens, dotations et cessions',
        'balance'              => 'Balance de contrôle — accordée à part : la balance se tient dans Comptaflow',
        // Renommée le 24/11/2026 (propriétaire) : « Prestataires ».
        'apporteurs'           => 'Prestataires externes et patients — le prestataire (hôpital, clinique) paie, les patients sont rattachés à la facture',
    ];

    /** La balance de contrôle est-elle accordée à cette entreprise ? */
    public function balanceAccordee(): bool
    {
        return $this->aAttribution('balance');
    }

    /** Ce que la carte du superadministrateur coche, au-delà du socle. */
    public const ATTRIBUTIONS_AVANCEES = [
        'encaissements', 'decaissements', 'comptabilite_globale', 'grand_livre', 'lettrage', 'balance',
        'immobilisations',
    ];

    /** Les immobilisations sont-elles accordées par le superadmin ? */
    public function immobilisationsAccordees(): bool
    {
        return $this->aAttribution('immobilisations');
    }

    /** Les encaissements sont-ils accordés par le superadmin ? */
    public function encaissementsAccordes(): bool
    {
        return $this->aAttribution('encaissements');
    }

    /** Les décaissements sont-ils accordés par le superadmin ? */
    public function decaissementsAccordes(): bool
    {
        return $this->aAttribution('decaissements');
    }

    /** L'opération & écriture globale est-elle accordée par le superadmin ? */
    public function ecritureGlobaleAccordee(): bool
    {
        return $this->aAttribution('comptabilite_globale');
    }

    /** Le grand livre est-il accordé par le superadmin ? */
    public function grandLivreAccorde(): bool
    {
        return $this->aAttribution('grand_livre');
    }

    /** Le lettrage est-il accordé par le superadmin ? */
    public function lettrageAccorde(): bool
    {
        return $this->aAttribution('lettrage');
    }

    /**
     * L'entreprise voit-elle ses écrans comptables ?
     *
     * Deux chemins, et un seul suffit :
     *
     * 1. **Elle l'a demandé** — la case « Activer la comptabilité » de ses
     *    paramètres ;
     * 2. **Le superadministrateur le lui a accordé** — l'écran Attributions,
     *    qui passe outre son réglage.
     *
     * Le second ne se déduit pas du premier, et c'est le point : une
     * entreprise qui décoche sa case n'annule pas ce qu'on lui a accordé, et
     * elle ne peut pas s'accorder elle-même ce qui ne lui revient pas.
     *
     * Par défaut, **non**. Selflow est vente, achat, facturation, stock : les
     * numéros de compte, les codes journaux et le plan comptable ne sont pas
     * nécessaires pour établir une facture. La comptabilité intervient pour
     * ceux qui la veulent — et ceux-là ont Comptaflow, qui tient les livres.
     */
    /**
     * Cet utilisateur doit-il voir, à la vente, les articles en rupture ?
     * Réglage de l'entreprise (26/10/2026) : coché, ils disparaissent de la
     * caisse, du pas à pas et de l'API — sauf pour l'administrateur, qui voit
     * tout. Sans la colonne (migration pas encore jouée), rien n'est masqué.
     */
    public function masqueLesRupturesPour(?\App\Modules\Authentification\Modeles\Utilisateur $utilisateur): bool
    {
        return (bool) $this->masquer_ruptures_vente
            && $utilisateur !== null
            && $utilisateur->role !== 'admin';
    }

    public function comptabiliteOuverte(): bool
    {
        return (bool) $this->comptabilite_activee || $this->aAttribution('comptabilite');
    }

    /**
     * Le superadministrateur a-t-il accordé cette chose à cette entreprise ?
     */
    public function aAttribution(string $attribution): bool
    {
        $accordees = $this->attributions;

        if (is_string($accordees)) {
            $accordees = json_decode($accordees, true);
        }

        return is_array($accordees) && in_array($attribution, $accordees, true);
    }

    /**
     * Modules que l'entreprise a le droit d'activer.
     *
     * C'est le superadmin qui en décide, et il ouvre tout par défaut : une
     * entreprise sans restriction explicite peut tout activer.
     */
    public function modulesAutorises(): array
    {
        $autorises = $this->modules_autorises;

        if (is_string($autorises)) {
            $autorises = json_decode($autorises, true);
        }

        return is_array($autorises) && $autorises !== [] ? $autorises : self::TOUS_LES_MODULES;
    }

    /**
     * Un module ne peut être actif que s'il est autorisé.
     *
     * Les deux notions vivaient dans un seul tableau : personne ne savait si un
     * module absent venait d'un abonnement restreint ou d'une préférence.
     */
    /**
     * Ouvrir le module Stock quand l'entreprise tient des articles stockables
     * (20/10/2026) — s'il lui est autorisé, et sans rien fermer d'autre.
     */
    public function ouvrirLeStockSiBesoin(): void
    {
        $actifs = $this->modules_actifs;
        if (is_string($actifs)) {
            $actifs = json_decode($actifs, true);
        }
        $actifs = is_array($actifs) ? $actifs : [];

        // Vide, la liste vaut « tous les modules autorisés » : rien à ouvrir.
        if ($actifs === [] || in_array('stock', $actifs, true) || !in_array('stock', $this->modulesAutorises(), true)) {
            return;
        }

        $actifs[] = 'stock';
        $this->forceFill(['modules_actifs' => array_values(array_unique($actifs))])->saveQuietly();
    }

    public function moduleEstActif(string $module): bool
    {
        $actifs = $this->modules_actifs;

        if (is_string($actifs)) {
            $actifs = json_decode($actifs, true);
        }

        if (!is_array($actifs) || $actifs === []) {
            $actifs = $this->modulesAutorises();
        }

        return in_array($module, $actifs, true)
            && in_array($module, $this->modulesAutorises(), true);
    }

    /**
     * Ce que tout le monde reçoit, quel que soit le métier.
     *
     * Cette liste vivait **en double** — dans `SouscriptionControleur` pour
     * afficher les cases à cocher, et dans `SouscriptionProfilService` pour
     * écrire `modules_actifs`. Les deux copies avaient dérivé : `points_de_vente`
     * manquait aux deux, et la section disparaissait de la barre latérale
     * sitôt la souscription enregistrée, sans que rien ne l'explique. Une seule
     * liste, désormais.
     */
    public const MODULES_SOCLE = [
        'principal', 'points_de_vente', 'ventes', 'achats',
        'tiers', 'produits', 'rapports', 'comptabilite',
    ];

    /**
     * Ceux qu'on ne décoche pas.
     *
     * `principal` porte le socle. `points_de_vente` porte les sites, **le
     * personnel et les habilitations** : le décocher retirerait à
     * l'administrateur l'écran où il gère ses propres utilisateurs et leurs
     * droits. Personne ne fait ce choix en connaissance de cause.
     */
    public const MODULES_STRUCTURELS = ['principal', 'points_de_vente'];

    public const TOUS_LES_MODULES = [
        'principal', 'ventes', 'achats', 'stock', 'production', 'chantiers',
        'cycles', 'comptabilite', 'points_de_vente', 'produits', 'tiers',
        'rapports', 'b2b', 'fne',
    ];

    /**
     * Le nom que l'utilisateur lit dans sa barre latérale.
     *
     * Les écrans de configuration fabriquaient le leur à partir du code :
     * `ucfirst(str_replace('_', ' ', $module))`. Cela donnait « Comptabilite »
     * sans accent, « Points de vente » par chance, et « Fne » pour la section
     * que le menu appelle « Fiscalité & DGI ». L'utilisateur devait deviner que
     * la case qu'il cochait commandait la section qu'il voyait.
     *
     * Cette liste est la copie de celle des `nav-section` du gabarit. Elles
     * doivent rester d'accord ; une épreuve le vérifie.
     */
    public const LIBELLES_MODULES = [
        'principal'       => 'Tableau de bord',
        'ventes'          => 'Ventes',
        'achats'          => 'Achats',
        'stock'           => 'Stock',
        'production'      => 'Production',
        'chantiers'       => 'Chantiers',
        'cycles'          => 'Cycles agricoles',
        'comptabilite'    => 'Comptabilité',
        'points_de_vente' => 'Points de vente',
        'produits'        => 'Produits',
        'tiers'           => 'Tiers',
        'rapports'        => 'Rapports',
        'b2b'             => 'B2B',
        'fne'             => 'FNE DGI',
    ];

    public static function libelleModule(string $module): string
    {
        return self::LIBELLES_MODULES[$module] ?? ucfirst(str_replace('_', ' ', $module));
    }

    /**
     * Le nombre de points de vente, compté une fois par requête.
     *
     * Le middleware d'inscription, le gabarit et les écrans de blocage le
     * demandaient trois à neuf fois par page (audit de performance du
     * 16/10/2026). La mémoire vit dans le conteneur, qui naît et meurt avec la
     * requête — comme `ConfigurationCompte::pour` ; créer ou supprimer un
     * point de vente l'oublie.
     */
    public function nombreDePointsDeVente(): int
    {
        if (!$this->exists) {
            return 0;
        }

        $memoire = app()->bound('selflow.points_de_vente_comptes') ? app('selflow.points_de_vente_comptes') : [];

        if (!array_key_exists($this->id, $memoire)) {
            $memoire[$this->id] = $this->pointsDeVente()->count();
            app()->instance('selflow.points_de_vente_comptes', $memoire);
        }

        return $memoire[$this->id];
    }

    public static function oublierLesPointsDeVente(): void
    {
        app()->forgetInstance('selflow.points_de_vente_comptes');
    }
}
