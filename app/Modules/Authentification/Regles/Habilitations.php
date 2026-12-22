<?php

namespace App\Modules\Authentification\Regles;

/**
 * Quelle habilitation chaque route exige.
 *
 * ## Le défaut que ce fichier corrige
 *
 * Le dictionnaire vivait dans le middleware, et la vérification s'écrivait :
 *
 *     if (isset($correspondances[$route])) { … }
 *
 * **Une route absente du dictionnaire passait donc sans contrôle.** Ce n'était
 * pas une décision, c'était un oubli qui s'aggravait à chaque lot : au moment
 * de l'audit, **quatre-vingt-huit routes** n'y figuraient pas — la balance, le
 * grand livre, le lettrage, l'inventaire, les immobilisations, les
 * consignations, et **l'import**, par lequel on crée des comptes utilisateurs.
 *
 * Le sens est désormais inversé : **ce qui n'est pas classé est refusé.**
 * Oublier une route ferme une porte au lieu d'en ouvrir une, et le test
 * `HabilitationsTest` échoue tant qu'une route nouvelle n'a pas été rangée.
 *
 * ## Les trois catégories
 *
 * - `PAR_ROUTE` — la route exige une habilitation nommée ;
 * - `OUVERTES` — la route est accessible à tout utilisateur admis dans
 *   l'espace, parce qu'elle ne donne accès à rien de plus que ce que
 *   l'utilisateur possède déjà : son profil, la période active, une liste
 *   déroulante. Chaque entrée porte sa raison ;
 * - **le reste** — refusé.
 *
 * Les noms de routes sont donnés sous leur forme `admin.` ; les routes
 * `caissier.` sont ramenées à cette forme avant la recherche, les deux espaces
 * partageant les mêmes écrans.
 */
class Habilitations
{
    /**
     * Les habilitations d'administration de la plateforme.
     *
     * **C'est ce qui remplace l'adresse écrite en dur.** Le middleware laissait
     * passer `superadmin@gmail.com` sans rien vérifier : le privilège tenait à
     * une chaîne dans le dépôt, et le dépôt publiait ainsi l'identité du compte
     * le plus puissant de la plateforme. Le privilège est désormais une donnée
     * — explicite, portée par la fiche, et qu'on peut retirer.
     *
     * @var array<int, string>
     */
    public const PLATEFORME = [
        'tableau_de_bord_superadmin',
        'gestion_entreprises',
        'gestion_comptaflow',
        'gestion_fne',
        'administration_interne',
        'gestion_secteurs_modules',
        'gestion_vitrine',
        // Le support : nom et adresses e-mail des entreprises (24/11/2026).
        'identite_entreprises',
    ];

    /**
     * Ce qu'une entreprise peut accorder à son personnel, module par module.
     *
     * ## Pourquoi cette liste existe
     *
     * Les cases étaient écrites en dur, **deux fois** — dans l'écran de
     * création et dans la fiche —, et sans lien avec les modules du dossier.
     * Trois conséquences, toutes constatées le 25/09/2026 :
     *
     * - une entreprise se voyait proposer des droits sur des modules qu'elle
     *   n'a pas. Accorder « Ordres de production » à un employé d'un commerce
     *   sans atelier ne lui ouvrait rien : la route refuse d'abord sur le
     *   module, et le droit ne servait qu'à encombrer l'écran ;
     * - la production, qui est un module à part entière, se trouvait rangée
     *   **sous Ventes et sous Achats** : ses fiches techniques d'un côté, ses
     *   ordres de l'autre, et le module lui-même nulle part ;
     * - deux droits exigés par leurs routes ne figuraient dans aucun des deux
     *   écrans, et personne ne pouvait donc les accorder.
     *
     * La liste est donc ici, une fois, et les écrans la parcourent.
     *
     * ## Ce que la clé de premier niveau veut dire
     *
     * C'est le **module** au sens de `Entreprise::TOUS_LES_MODULES`. Un groupe
     * dont le module n'est pas actif chez l'entreprise n'est pas affiché : elle
     * ne peut pas accorder ce qu'elle n'a pas.
     *
     * `principal` désigne ce qui n'est gardé par aucun module — le tableau de
     * bord, les rapports : tout le monde l'a.
     *
     * @var array<string, array<string, array<string, string>>>
     */
    public const CATALOGUE = [
        // Mis à jour le 15/10/2026 sur le menu tel qu'il est : chaque écran a
        // son droit. Livraisons, B2B, Fiscalité & DGI, stickers, consignations,
        // immobilisations et paramètres se cachaient derrière un droit voisin —
        // « Factures vente » ouvrait la gestion FNE, « Opération globale » les
        // immobilisations — sans que la liste le dise.
        'principal' => [
            'Tableau de bord' => [
                'tableau_de_bord_personnel' => 'Tableau de bord personnel',
                'tableau_de_bord_general'   => 'Tableau de bord général',
            ],
            'Rapports' => [
                'rapports_analyse' => "Analyse d'activité",
            ],
        ],
        'ventes' => [
            'Ventes' => [
                'nouvelle_vente'   => 'Nouvelle vente',
                'factures_vente'   => 'Factures vente & avoirs clients',
                // Retour du 18/10/2026 : annuler une facture se décide à part.
                'ventes_annuler'   => 'Annuler une facture vente (non normalisée)',
                // Retour du 26/10/2026 : annuler un devis ou une commande.
                'ventes_annuler_commande' => 'Annuler un devis ou un bon de commande vente',
                'ventes_livraisons' => 'Bons de livraison',
            ],
        ],
        'achats' => [
            'Achats' => [
                'nouvel_achat'   => 'Nouvel achat',
                'factures_achat' => 'Factures achat',
                'achats_annuler_commande' => "Annuler une demande de prix ou une commande d'achat",
            ],
        ],
        'b2b' => [
            'B2B' => [
                'b2b_negociations' => 'Négociations B2B (achats et demandes reçues)',
            ],
        ],
        'produits' => [
            'Produits' => [
                'catalogue_produits' => 'Catalogue produits',
            ],
        ],
        'tiers' => [
            'Tiers' => [
                'tiers_clients'      => 'Clients',
                'tiers_fournisseurs' => 'Fournisseurs',
            ],
        ],
        'stock' => [
            'Stock' => [
                'stock_articles'      => 'Articles, stock & entrées',
                'stock_mouvements'    => 'Mouvements & inventaire',
                'stock_consignations' => 'Consignations (emballages)',
            ],
        ],
        'production' => [
            'Production' => [
                'production_recettes' => 'Fiches techniques (recettes)',
                'production_ordres'   => 'Ordres de production',
            ],
        ],
        'points_de_vente' => [
            'Points de vente' => [
                'gestion_pdv'       => 'Points de vente',
                'gestion_personnel' => 'Personnels, accès & habilitations',
            ],
        ],
        'comptabilite' => [
            'Comptabilité' => [
                'tresorerie_encaissements'    => 'Encaissements',
                'tresorerie_decaissements'    => 'Décaissements',
                'tresorerie_journal'          => 'Solde & journal',
                'tresorerie_codes_journaux'   => 'Codes journaux',
                'comptabilite_globale'        => 'Opération & écriture globale',
                'comptabilite_creances'       => 'Créances & règlements',
                'comptabilite_plan_comptable' => 'Plan comptable',
                'immobilisations'             => 'Immobilisations',
            ],
        ],
        'fne' => [
            'FNE DGI' => [
                'fne_gestion'       => 'Gestion FNE, situation, factures émises/reçues',
                'stickers_commande' => 'Commander des stickers',
            ],
        ],
        'parametres' => [
            'Entreprise' => [
                'parametres_entreprise' => 'Paramètres de l\'entreprise & configuration',
            ],
        ],
    ];

    /**
     * Ce qui ouvre un groupe du catalogue, quand ce n'est pas un module du
     * même nom. Le catalogue cherchait les modules `produits` et `tiers`, que
     * l'inscription n'enregistre pas : les deux groupes manquaient de la
     * liste, alors que le menu les montre dès que les ventes ou les achats
     * sont ouverts.
     *
     * @var array<string, array<int, string>>
     */
    private const OUVERT_PAR = [
        'produits'   => ['ventes', 'achats', 'stock'],
        'tiers'      => ['ventes', 'achats'],
        'parametres' => [],
        // La trésorerie (solde, moyens de paiement, créances) est de toute
        // entreprise, module « comptabilité » coché ou non (20/10/2026).
        'comptabilite' => [],
        // Le menu « Fiscalité & DGI » suit le module comptable (ses routes aussi).
        'fne'        => ['fne', 'comptabilite'],
    ];

    /**
     * Les droits ajoutés le 15/10/2026, et celui qui les donnait jusque-là :
     * la migration les accorde à qui avait l'ancien, pour que personne ne
     * perde un écran.
     *
     * @var array<string, array<int, string>>
     */
    public const HERITES_DE = [
        'ventes_livraisons'     => ['stock_articles'],
        'b2b_negociations'      => ['nouvelle_vente', 'nouvel_achat'],
        'stock_consignations'   => ['stock_articles'],
        'immobilisations'       => ['comptabilite_globale'],
        'fne_gestion'           => ['factures_vente', 'gestion_pdv'],
        'stickers_commande'     => ['factures_vente'],
        'parametres_entreprise' => ['gestion_pdv'],
        // « Habilitations » n'ouvrait rien : l'onglet vit sur l'écran du
        // personnel, gardé par `gestion_personnel`.
        'gestion_personnel'     => ['gestion_habilitations'],
    ];

    /**
     * Le catalogue réduit à ce qu'une entreprise peut réellement accorder.
     *
     * @return array<string, array<string, string>>
     */
    public static function pourLEntreprise(?\App\Modules\Admin\Modeles\Entreprise $entreprise): array
    {
        $groupes = [];

        foreach (self::CATALOGUE as $module => $sesGroupes) {
            // `principal` n'est gardé par aucun module : tout le monde l'a.
            if ($module !== 'principal' && $entreprise && !self::groupeOuvert($entreprise, $module)) {
                continue;
            }

            foreach ($sesGroupes as $titre => $droits) {
                if ($entreprise) {
                    [$titre, $droits] = self::ceQueLEntrepriseDispose($entreprise, $titre, $droits);
                }
                if ($droits !== []) {
                    $groupes[$titre] = $droits;
                }
            }
        }

        return $groupes;
    }

    /**
     * Les droits d'un groupe, réduits à ce que l'entreprise dispose **à cet
     * instant**, selon les mêmes conditions que le menu (retour du
     * 15/10/2026 : toute la comptabilité était proposée alors qu'elle n'était
     * pas activée dans les paramètres).
     *
     * Comptabilité fermée, il ne reste que la trésorerie de caisse : le solde
     * et le journal, et les moyens de paiement. Ouverte, les encaissements,
     * décaissements et l'écriture globale suivent en plus leur attribution par
     * le superadministrateur — les immobilisations aussi (16/10/2026).
     *
     * @param  array<string, string>  $droits
     * @return array{0: string, 1: array<string, string>}
     */
    private static function ceQueLEntrepriseDispose(\App\Modules\Admin\Modeles\Entreprise $entreprise, string $titre, array $droits): array
    {
        if ($titre !== 'Comptabilité') {
            return [$titre, $droits];
        }

        $ouverte = $entreprise->comptabiliteOuverte();
        $offert = [
            'tresorerie_encaissements'    => $ouverte && $entreprise->encaissementsAccordes(),
            'tresorerie_decaissements'    => $ouverte && $entreprise->decaissementsAccordes(),
            'comptabilite_globale'        => $ouverte && $entreprise->ecritureGlobaleAccordee(),
            // Les créances relèvent de la trésorerie (20/10/2026).
            'comptabilite_creances'       => true,
            'comptabilite_plan_comptable' => $ouverte,
            'immobilisations'             => $ouverte && $entreprise->immobilisationsAccordees(),
        ];

        $droits = array_filter($droits, fn ($droit) => $offert[$droit] ?? true, ARRAY_FILTER_USE_KEY);

        if (! $ouverte) {
            // Le menu dit « Trésorerie » et « Moyens de paiement » : la liste aussi.
            if (isset($droits['tresorerie_codes_journaux'])) {
                $droits['tresorerie_codes_journaux'] = 'Moyens de paiement';
            }

            return ['Trésorerie', $droits];
        }

        return [$titre, $droits];
    }

    private static function groupeOuvert(\App\Modules\Admin\Modeles\Entreprise $entreprise, string $groupe): bool
    {
        if (! array_key_exists($groupe, self::OUVERT_PAR)) {
            return $entreprise->moduleEstActif($groupe);
        }

        $modules = self::OUVERT_PAR[$groupe];
        if ($modules === []) {
            return true;
        }

        foreach ($modules as $module) {
            if ($entreprise->moduleEstActif($module)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Les routes qui exigent une habilitation nommée.
     *
     * @var array<string, string>
     */
    public const PAR_ROUTE = [
        'admin.tableau_de_bord'          => 'tableau_de_bord_personnel',
        'admin.tableau_de_bord_general'  => 'tableau_de_bord_general',

        // ── Ventes ──
        'admin.ventes.nouvelle'                      => 'nouvelle_vente',
        'admin.ventes.derniere'                      => 'nouvelle_vente',
        'admin.ventes.enregistrer'                   => 'nouvelle_vente',
        'admin.ventes.factures'                      => 'factures_vente',
        // Relève FNE depuis les listes (08/12/2026) : non classées, elles
        // étaient fermées à tout compte non administrateur.
        'admin.ventes.factures.fne.actualiser' => 'factures_vente',
        'admin.ventes.factures.fne.actualiser.statut' => 'factures_vente',
        'admin.achats.factures.fne.actualiser' => 'factures_achat',
        'admin.achats.factures.fne.actualiser.statut' => 'factures_achat',
        'admin.achats.avoirs_fournisseurs.fne.actualiser' => 'factures_achat',
        'admin.achats.avoirs_fournisseurs.fne.actualiser.statut' => 'factures_achat',
        'admin.ventes.portail_fne.index'             => 'factures_vente',
        'admin.ventes.portail_fne.integrer'          => 'factures_vente',
        'admin.ventes.portail_fne.integrer_pretes'   => 'factures_vente',
        'admin.ventes.portail_fne.arriere_plan'      => 'factures_vente',
        'admin.ventes.portail_fne.etat'              => 'factures_vente',
        'admin.ventes.portail_fne.sites_a_choisir'   => 'factures_vente',
        'admin.ventes.portail_fne.affecter_les_sites' => 'factures_vente',
        'admin.ventes.portail_fne.ignorer'           => 'factures_vente',
        'admin.ventes.imprimer'                      => 'factures_vente',
        'admin.ventes.ticket'                        => 'factures_vente',
        // Le PDF veritable : meme piece, meme droit. Ce qui change est le
        // format du fichier rendu, pas qui a le droit de le lire.
        'admin.ventes.pdf'                           => 'factures_vente',
        'admin.ventes.ticket.pdf'                    => 'factures_vente',
        'admin.ventes.avoir'                         => 'factures_vente',
        // Annuler réinjecte le stock et contre-passe : un droit à part, que
        // « Factures vente » ne donne pas (retour du 18/10/2026).
        'admin.ventes.annuler'                       => 'ventes_annuler',
        'admin.ventes.annuler_commande'              => 'ventes_annuler_commande',
        'admin.achats.annuler_commande'              => 'achats_annuler_commande',
        'admin.ventes.avoir.creer_nouveau'           => 'factures_vente',
        'admin.ventes.normaliser'                    => 'factures_vente',
        'admin.ventes.modifier'                      => 'factures_vente',
        'admin.ventes.modifier.enregistrer'          => 'factures_vente',
        'admin.ventes.supprimer'                     => 'factures_vente',
        'admin.ventes.normaliser_robot'              => 'factures_vente',
        'admin.ventes.supprimer_facture'             => 'factures_vente',
        'admin.achats.supprimer_facture'             => 'factures_achat',
        'admin.ventes.confirmer'                     => 'factures_vente',
        'admin.ventes.facturer'                      => 'factures_vente',
        'admin.ventes.envoyer'                       => 'factures_vente',
        'admin.ventes.envoyer_email'                 => 'factures_vente',
        'admin.ventes.brouillons'                    => 'nouvelle_vente',
        'admin.ventes.brouillons.enregistrer'        => 'nouvelle_vente',
        'admin.ventes.brouillons.supprimer'          => 'nouvelle_vente',
        'admin.ventes.dupliquer'                     => 'nouvelle_vente',
        'admin.ventes.brouillons.voir'               => 'nouvelle_vente',
        'admin.ventes.brouillons.facturer'           => 'nouvelle_vente',
        'admin.ventes.brouillons.facturer_lot'       => 'nouvelle_vente',
        'admin.achats.brouillons.voir'               => 'nouvel_achat',
        'admin.achats.brouillons'                    => 'nouvel_achat',
        'admin.achats.brouillons.enregistrer'        => 'nouvel_achat',
        'admin.achats.brouillons.supprimer'          => 'nouvel_achat',
        'admin.achats.dupliquer'                     => 'nouvel_achat',
        'admin.ventes.recurrences'                   => 'factures_vente',
        'admin.ventes.recurrences.enregistrer'       => 'factures_vente',
        'admin.ventes.recurrences.modifier'          => 'factures_vente',
        'admin.ventes.recurrences.supprimer'         => 'factures_vente',
        'admin.ventes.duplication_lot'               => 'factures_vente',
        'admin.ventes.duplication_lot.modifier'      => 'factures_vente',
        'admin.ventes.duplication_lot.supprimer'     => 'factures_vente',
        'admin.achats.duplication_lot'               => 'factures_achat',
        'admin.achats.duplication_lot.modifier'      => 'factures_achat',
        'admin.achats.duplication_lot.supprimer'     => 'factures_achat',
        'admin.achats.recurrences'                   => 'factures_achat',
        'admin.achats.recurrences.enregistrer'       => 'factures_achat',
        'admin.achats.recurrences.modifier'          => 'factures_achat',
        'admin.achats.recurrences.supprimer'         => 'factures_achat',
        'admin.passages.index'                       => 'nouvelle_vente',
        'admin.passages.creer'                       => 'nouvelle_vente',
        'admin.passages.voir'                        => 'nouvelle_vente',
        'admin.passages.lignes.ajouter'              => 'nouvelle_vente',
        'admin.passages.lignes.modifier'             => 'nouvelle_vente',
        'admin.passages.lignes.supprimer'            => 'nouvelle_vente',
        'admin.passages.annuler'                     => 'nouvelle_vente',
        'admin.passages.regler'                      => 'nouvelle_vente',
        'admin.passages.encaisser'                   => 'nouvelle_vente',
        'admin.intervenants.index'                   => 'factures_vente',
        'admin.prestataires_externes.index'          => 'factures_vente',
        'admin.intervenants.creer'                   => 'factures_vente',
        'admin.intervenants.basculer'                => 'factures_vente',
        'admin.ventes.convertir.commande'            => 'factures_vente',
        'admin.ventes.convertir.facture'             => 'factures_vente',
        'admin.ventes.convertir_piece'               => 'factures_vente',
        'admin.ventes.accepter'                      => 'factures_vente',
        'admin.ventes.prolonger'                     => 'factures_vente',
        'admin.ventes.factures.details'              => 'factures_vente',
        'admin.ventes.factures.rechercher'           => 'factures_vente',
        'admin.ventes.factures.produits_categories'  => 'nouvelle_vente',
        'admin.ventes.livraison.creer'               => 'ventes_livraisons',
        'admin.ventes.livraison.enregistrer'         => 'ventes_livraisons',
        'admin.ventes.livraison.facturer'            => 'ventes_livraisons',
        'admin.ventes.livraison.voir'                => 'ventes_livraisons',
        'admin.ventes.livraison.livrer'              => 'ventes_livraisons',
        'admin.ventes.livraisons'                    => 'ventes_livraisons',

        // ── Achats ──
        'admin.achats.nouveau'                       => 'nouvel_achat',
        'admin.achats.enregistrer'                   => 'nouvel_achat',
        'admin.achats.factures'                      => 'factures_achat',
        'admin.achats.imprimer'                      => 'factures_achat',
        'admin.achats.pdf'                           => 'factures_achat',
        'admin.achats.bapa'                          => 'factures_achat',
        'admin.achats.avoir'                         => 'factures_achat',
        'admin.achats.avoir.creer_nouveau'           => 'factures_achat',
        'admin.achats.normaliser'                    => 'factures_achat',
        'admin.achats.modifier'                      => 'factures_achat',
        'admin.achats.modifier.enregistrer'          => 'factures_achat',
        'admin.achats.supprimer'                     => 'factures_achat',
        'admin.achats.confirmer'                     => 'factures_achat',
        'admin.achats.facturer'                      => 'factures_achat',
        'admin.achats.factures.details'              => 'factures_achat',
        'admin.achats.factures.rechercher'           => 'factures_achat',
        'admin.achats.factures.produits_categories'  => 'nouvel_achat',
        // Rattacher une pièce à la plateforme touche une donnée fiscale.
        'admin.achats.fne.attacher'                  => 'factures_achat',
        // Les factures relevées sur le portail sont des factures fournisseurs :
        // elles se lisent et se rattachent avec les autres. Le rattachement
        // n'écrit que dans `portail_fne_factures_recues.achat_id` — il ne crée
        // aucun achat et ne touche à aucune colonne gelée.
        'admin.achats.factures_recues.rattacher'     => 'factures_achat',
        'admin.achats.factures_recues.detacher'      => 'factures_achat',
        'admin.achats.factures_recues.ecarter'       => 'factures_achat',
        // Affecter une facture reçue à un point de vente : même permission, même
        // écran. Le geste range une charge sous un site — il ne crée rien et
        // n'écrit dans aucune colonne gelée.
        'admin.achats.factures_recues.affecter'      => 'factures_achat',
        'admin.achats.factures_recues.reintegrer'    => 'factures_achat',
        'admin.achats.factures_recues.imprimer'      => 'factures_achat',
        // Le document de la DGI se lit avec le même droit que la facture d'achat
        // qu'il constate : le laisser hors de cette liste le rendrait joignable
        // par quiconque a un compte, alors qu'il porte le détail d'une charge.
        'admin.achats.factures_recues.pdf'           => 'factures_achat',
        'admin.achats.transmettre_b2b'               => 'nouvel_achat',

        // ── Stock ──
        'admin.stock.index'                  => 'stock_articles',
        'admin.stock.mouvements'             => 'stock_mouvements',
        'admin.stock.propositions'           => 'stock_mouvements',
        'admin.stock.propositions.valider'   => 'stock_mouvements',
        'admin.stock.propositions.refuser'   => 'stock_mouvements',
        'admin.stock.rebut'                  => 'stock_articles',
        'admin.stock.rebut.retirer'          => 'stock_articles',
        'admin.stock.inventaire'             => 'stock_articles',
        'admin.stock.inventaire.enregistrer' => 'stock_articles',
        'admin.stock.inventaire.exporter'    => 'stock_articles',
        'admin.stock.entree'                 => 'stock_articles',
        'admin.stock.entree.enregistrer'     => 'stock_articles',
        'admin.stock.transferts.index'       => 'stock_articles',
        'admin.stock.transferts.creer'       => 'stock_articles',
        'admin.stock.transferts.valider'     => 'stock_articles',
        'admin.stock.transferts.rejeter'     => 'stock_articles',
        'admin.stock.receptions'             => 'stock_articles',
        'admin.stock.receptions.fiche'       => 'stock_articles',
        'admin.stock.receptions.valider'     => 'stock_articles',
        'admin.stock.livraisons'             => 'stock_articles',
        'admin.stock.livraisons.fiche'       => 'stock_articles',
        'admin.stock.livraisons.valider'     => 'stock_articles',

        // ── Emballages consignés ──
        // Une consignation est une dette de l'entreprise : la constater ou la
        // solder engage le bilan.
        'admin.consignations.index'       => 'stock_consignations',
        'admin.consignations.enregistrer' => 'stock_consignations',
        'admin.consignations.rendre'      => 'stock_consignations',
        'admin.consignations.non_retour'  => 'stock_consignations',

        // ── Trésorerie ──
        'admin.tresorerie.encaissements'          => 'tresorerie_encaissements',
        'admin.tresorerie.decaissements'          => 'tresorerie_decaissements',
        'admin.tresorerie.journal'                => 'tresorerie_journal',
        'admin.tresorerie.codes_journaux'         => 'tresorerie_codes_journaux',
        'admin.tresorerie.creer_code_journal'     => 'tresorerie_codes_journaux',
        'admin.tresorerie.poser_journaux_defaut' => 'tresorerie_codes_journaux',
        // Renommer un journal ou changer le compte qu'il mouvemente :
        // meme droit que le creer ou le supprimer.
        'admin.tresorerie.modifier_code_journal'  => 'tresorerie_codes_journaux',
        'admin.tresorerie.supprimer_code_journal' => 'tresorerie_codes_journaux',
        // Les moyens de paiement : la même table que les codes journaux, vue
        // sans sa colonne de compte. C'est l'écran qui reste quand la
        // comptabilité est fermée — même droit, donc, puisque c'est la même
        // liste. Leur donner une habilitation à part ferait qu'un même
        // collaborateur pourrait déclarer une banque sans pouvoir la voir le
        // jour où l'entreprise ouvrirait ses livres.
        'admin.tresorerie.moyens_paiement'           => 'tresorerie_codes_journaux',
        'admin.tresorerie.creer_moyen_paiement'      => 'tresorerie_codes_journaux',
        'admin.tresorerie.modifier_moyen_paiement'   => 'tresorerie_codes_journaux',
        'admin.tresorerie.supprimer_moyen_paiement'  => 'tresorerie_codes_journaux',
        'admin.banques.creer'                     => 'nouvelle_vente',

        // ── Comptabilité ──
        'admin.comptabilite.globale'                => 'comptabilite_globale',
        'admin.comptabilite.creances'               => 'comptabilite_creances',
        'admin.comptabilite.releve_tiers'           => 'comptabilite_creances',
        'admin.comptabilite.reglement'              => 'comptabilite_creances',
        'admin.comptabilite.enregistrer_reglement'  => 'comptabilite_creances',
        'admin.comptabilite.soldes_initiaux.enregistrer' => 'comptabilite_creances',
        'admin.comptabilite.soldes_initiaux.supprimer'   => 'comptabilite_creances',
        'admin.comptabilite.plan_comptable'         => 'comptabilite_plan_comptable',
        'admin.comptabilite.configuration'              => 'comptabilite_plan_comptable',
        'admin.comptabilite.configuration.enregistrer'  => 'comptabilite_plan_comptable',
        'admin.comptabilite.creer_compte_comptable' => 'comptabilite_plan_comptable',
        'admin.comptabilite.modifier_compte_comptable'  => 'comptabilite_plan_comptable',
        'admin.comptabilite.supprimer_compte_comptable' => 'comptabilite_plan_comptable',
        'admin.comptabilite.poser_plan_defaut'      => 'comptabilite_plan_comptable',
        // La balance et le grand livre montrent le résultat de l'entreprise
        // entière : ils relèvent de la comptabilité globale, non d'un écran de
        // caisse.
        'admin.comptabilite.balance'          => 'comptabilite_globale',
        'admin.comptabilite.grand_livre'      => 'comptabilite_globale',
        'admin.comptabilite.lettrage'         => 'comptabilite_creances',
        'admin.comptabilite.lettrer'          => 'comptabilite_creances',
        'admin.comptabilite.delettrer'        => 'comptabilite_creances',
        // Une écriture manuelle écrit directement au grand livre.
        'admin.comptabilite.ecriture_manuelle' => 'comptabilite_globale',
        // Les gabarits de libellé décident de ce que **toutes** les écritures
        // futures porteront au journal : c'est un réglage de comptabilité, pas
        // un écran de consultation.
        'admin.comptabilite.libelles'             => 'comptabilite_globale',
        'admin.comptabilite.libelles.enregistrer' => 'comptabilite_globale',
        'admin.comptabilite.libelles.apercu'      => 'comptabilite_globale',
        // La ventilation analytique compare les sites entre eux : elle montre
        // le résultat de l'entreprise entière, site par site.
        //
        // Elle relève de `rapports_analyse` et non de `comptabilite_globale`
        // depuis le 02/10/2026, où le lien a quitté le menu Comptabilité pour
        // le menu Rapports : c'est un rapport d'exploitation — quel magasin
        // gagne de l'argent — et non un écran de tenue de livres. Laisser
        // l'habilitation comptable aurait donné un lien visible dans Rapports
        // qui répondait 403 (Forbidden — accès interdit) à qui n'a que les
        // rapports, et qui disparaîtrait le jour où la comptabilité se masque.
        'admin.comptabilite.analytique' => 'rapports_analyse',

        // ── Immobilisations ──
        // Le parc et son amortissement portent l'actif du bilan et une charge
        // déductible : cela relève de la comptabilité, non de la caisse.
        'admin.immobilisations.index'       => 'immobilisations',
        'admin.immobilisations.creer'       => 'immobilisations',
        'admin.immobilisations.enregistrer' => 'immobilisations',
        'admin.immobilisations.fiche'       => 'immobilisations',
        'admin.immobilisations.modifier'    => 'immobilisations',
        'admin.immobilisations.ceder'       => 'immobilisations',
        'admin.immobilisations.dotation'    => 'immobilisations',
        'admin.immobilisations.cloturer'    => 'immobilisations',

        // ── Points de vente ──
        'admin.pdv.index'             => 'gestion_pdv',
        'admin.pdv.creer'             => 'gestion_pdv',
        'admin.pdv.modifier'          => 'gestion_pdv',
        'admin.pdv.activer_apercu'    => 'gestion_pdv',
        'admin.pdv.desactiver_apercu' => 'gestion_pdv',
        'admin.pdv.relever_le_portail'  => 'gestion_pdv',
        'admin.pdv.etat_du_portail'     => 'gestion_pdv',
        'admin.pdv.importer_du_portail' => 'gestion_pdv',
        'admin.pdv.load_file_fne'       => 'gestion_pdv',

        // ── Personnel ──
        'admin.personnel.index'     => 'gestion_personnel',
        'admin.personnel.creer'     => 'gestion_personnel',
        'admin.personnel.details'   => 'gestion_personnel',
        'admin.personnel.modifier'  => 'gestion_personnel',
        'admin.personnel.statut'    => 'gestion_personnel',
        'admin.personnel.supprimer' => 'gestion_personnel',

        // ── Catalogue ──
        'admin.produits.index'             => 'catalogue_produits',
        'admin.produits.creer'             => 'catalogue_produits',
        'admin.produits.modifier'          => 'catalogue_produits',
        'admin.produits.fiche'             => 'catalogue_produits',
        'admin.produits.referencer'    => 'catalogue_produits',
        'admin.produits.archiver'          => 'catalogue_produits',
        'admin.produits.description'       => 'catalogue_produits',
        'admin.produits.photo'             => 'catalogue_produits',
        'admin.produits.details.ajouter'   => 'catalogue_produits',
        'admin.produits.details.supprimer' => 'catalogue_produits',
        'admin.produits.calculer_reference' => 'catalogue_produits',

        // ── Production ──
        'admin.production.fiches_techniques.index'               => 'production_recettes',
        'admin.production.fiches_techniques.creer'               => 'production_recettes',
        'admin.production.fiches_techniques.enregistrer'         => 'production_recettes',
        'admin.production.fiches_techniques.modifier'            => 'production_recettes',
        'admin.production.fiches_techniques.modifier.enregistrer' => 'production_recettes',
        'admin.production.fiches_techniques.supprimer'           => 'production_recettes',
        'admin.production.ordres.index'                          => 'production_ordres',
        'admin.production.ordres.creer'                          => 'production_ordres',
        'admin.production.ordres.enregistrer'                    => 'production_ordres',
        'admin.production.ordres.valider'                        => 'production_ordres',
        // L'annulation défait ce que la validation a fait : même habilitation.
        'admin.production.ordres.annuler'                        => 'production_ordres',
        'admin.production.ordres.voir'                           => 'production_ordres',
        'admin.production.ordres.imprimer'                       => 'production_ordres',

        // ── B2B ──
        'admin.b2b.negociations.client'      => 'b2b_negociations',
        'admin.b2b.negociations.fournisseur' => 'b2b_negociations',
        'admin.b2b.rfq.creer'                => 'b2b_negociations',
        'admin.b2b.negociation.proposer'     => 'b2b_negociations',
        'admin.b2b.negociation.stock'        => 'b2b_negociations',
        'admin.b2b.negociation.finaliser'    => 'b2b_negociations',
        'admin.b2b.achat.accepter'           => 'b2b_negociations',
        'admin.b2b.client.voir'              => 'b2b_negociations',
        'admin.b2b.client.message'           => 'b2b_negociations',
        'admin.b2b.client.proposer'          => 'b2b_negociations',
        'admin.b2b.client.commander'         => 'b2b_negociations',
        'admin.b2b.client.refuser'           => 'b2b_negociations',
        'admin.b2b.client.receptionner'      => 'b2b_negociations',
        'admin.b2b.fournisseur.voir'         => 'b2b_negociations',
        'admin.b2b.fournisseur.message'      => 'b2b_negociations',
        'admin.b2b.fournisseur.proposer'     => 'b2b_negociations',
        'admin.b2b.fournisseur.confirmer'    => 'b2b_negociations',
        'admin.b2b.fournisseur.refuser'      => 'b2b_negociations',
        'admin.b2b.fournisseur.livrer'       => 'b2b_negociations',

        // ── Tiers ──
        'admin.clients.index'         => 'tiers_clients',
        'admin.clients.noms_divers'   => 'tiers_clients',
        'admin.clients.creer'         => 'tiers_clients',
        'admin.clients.modifier'      => 'tiers_clients',
        'admin.clients.supprimer'     => 'tiers_clients',
        'admin.fournisseurs.index'    => 'tiers_fournisseurs',
        'admin.fournisseurs.creer'    => 'tiers_fournisseurs',
        'admin.fournisseurs.modifier' => 'tiers_fournisseurs',
        'admin.fournisseurs.supprimer' => 'tiers_fournisseurs',

        'admin.rapports.analyse_activite' => 'rapports_analyse',
        'admin.rapports.analyse_activite.pdf' => 'rapports_analyse',
        'admin.rapports.analyse_prix'     => 'rapports_analyse',

        // ── Import ──
        // **L'import ne figurait nulle part.** Il crée des comptes
        // utilisateurs, des articles, du stock d'ouverture et des
        // immobilisations : c'est le geste le plus lourd de l'application, et
        // il passait sans aucun contrôle d'habilitation.
        'admin.import.exemple'  => 'gestion_personnel',
        'admin.import.preview'  => 'gestion_personnel',
        'admin.import.importer' => 'gestion_personnel',

        // ── Paramètres de l'entreprise ──
        // Ils portent le NCC, le RCCM et le régime d'imposition : ce que la
        // plateforme lit sur chaque facture.
        'admin.entreprise.parametres'             => 'parametres_entreprise',
        'admin.entreprise.categories.modifier'    => 'parametres_entreprise',
        'admin.entreprise.categories.supprimer'   => 'parametres_entreprise',
        'admin.entreprise.parametres.enregistrer' => 'parametres_entreprise',
        'admin.entreprise.parametres.relever-fiche' => 'parametres_entreprise',
        'admin.entreprise.periodes.creer'         => 'comptabilite_globale',
        'admin.entreprise.periodes.cloturer'      => 'comptabilite_globale',
        'admin.entreprise.fne.tester_connexion'   => 'parametres_entreprise',
        'admin.entreprise.comptaflow.demander'    => 'comptabilite_globale',
        'admin.entreprise.comptaflow.sync_real'   => 'comptabilite_globale',
        // Le deversement de l'historique engage le dossier comptable : meme
        // droit que la synchronisation du referentiel.
        'admin.entreprise.comptaflow.deverser'    => 'comptabilite_globale',
        'admin.entreprise.comptaflow.exercices_anterieurs' => 'comptabilite_globale',

        // ── FNE ──
        // Les écrans fiscaux : la normalisation engage l'entreprise devant la
        // DGI, et l'achat de stickers engage sa trésorerie.
        'admin.fne.factures'            => 'fne_gestion',
        'admin.fne.factures.donnees'    => 'fne_gestion',
        'admin.fne.gestion'             => 'fne_gestion',
        'admin.stickers.index'          => 'stickers_commande',
        'admin.stickers.enregistrer'    => 'stickers_commande',
        'admin.stickers.annuler'        => 'stickers_commande',
        'admin.stickers.avis_vu' => 'stickers_commande',
        'admin.fne.gestion.donnees'     => 'fne_gestion',
        'admin.fne.situation'           => 'fne_gestion',
        'admin.fne.situation.donnees'   => 'fne_gestion',
        'admin.fne.rechercher'          => 'fne_gestion',
        'admin.fne.batch_normaliser'    => 'fne_gestion',
        'admin.fne.batch_status'        => 'fne_gestion',
        'admin.fne.schedule_batch'      => 'fne_gestion',
        'admin.fne.config'              => 'fne_gestion',
        'admin.fne.config.sauvegarder'  => 'fne_gestion',
        // Les pièces refusées par la plateforme se lisent avec les factures.
        'admin.fne.rejets'              => 'fne_gestion',
        'admin.fne.rejets.diagnostiquer'=> 'fne_gestion',
        'admin.fne.rejets.resoudre'     => 'fne_gestion',
        // Sauf « appliquer » et « corriger-maintenant », qui renomment ou
        // rattachent un point de vente. Les ranger avec les factures ouvrirait à
        // qui saisit des ventes une porte latérale vers le renommage des points
        // de vente de l'entreprise.
        'admin.fne.rejets.appliquer'          => 'gestion_pdv',
        'admin.fne.rejets.corriger_maintenant'=> 'gestion_pdv',
        'admin.fne.rejets.corriger_avec'      => 'gestion_pdv',
        'admin.fne.rejets.statut_scraping'    => 'fne_gestion',

        // ── Souscription ──
        'admin.souscription.index'       => 'parametres_entreprise',
        'admin.souscription.enregistrer' => 'parametres_entreprise',
    ];

    /**
     * Les routes ouvertes à tout utilisateur admis dans l'espace.
     *
     * Chacune porte sa raison : sans raison, elle n'a rien à faire ici.
     *
     * @var array<string, string>
     */
    public const OUVERTES = [
        'admin.mon_profil'            => 'Son propre profil : il n\'y a rien de plus à protéger.',
        'admin.mon_profil.enregistrer' => 'Idem — modifier ses propres coordonnées.',
        'admin.pdv.activer'           => 'Choisir le point de vente sur lequel on travaille (20/10/2026) : le contrôleur vérifie que le site est de l\'entreprise, et un membre affecté ne quitte pas le sien.',
        'admin.periods.switch'        => 'Choisir la période affichée ne donne accès à aucun écran de plus : chaque écran garde son propre contrôle.',
        'admin.onboarding.entreprise_nom' => 'Étape de la première configuration, avant qu\'aucune habilitation ne soit posée.',
        'admin.abonnement.choisir'    => 'Les offres d\'abonnement de sa propre entreprise, juste après l\'inscription (15/10/2026) : la route est réservée à l\'administrateur, délégués exclus (`admin.titulaire`).',
        'admin.abonnement.renouveler' => 'Renouveler l\'offre de sa propre entreprise (route réservée à l\'administrateur, délégués exclus).',
        'admin.abonnement.enregistrer' => 'Retenir l\'offre de sa propre entreprise ; ses limites viennent de l\'offre, jamais du formulaire.',
        'admin.abonnement.etat'       => 'Où en est l\'abonnement de sa propre entreprise (22/10/2026) : la fenêtre « En attente de confirmation » le lit pour se recharger ; ne rend qu\'un statut.',
        'admin.abonnement.confirmation_vue' => 'Marquer « Abonnement confirmé » comme lu, pour sa propre entreprise (22/10/2026).',
        'admin.visite.terminer'       => 'Fermer la visite guidée.',
        'admin.visite.reprendre'      => 'Rouvrir la visite guidée.',
        'admin.visite.rejouer'        => 'Rejouer la visite guidée.',
        'admin.produits.photo.voir'   => 'La photo d\'un article de son entreprise, servie quand `public/storage` n\'est pas posé. Le caissier voit ces images sur son écran de vente sans tenir le catalogue : exiger `catalogue_produits` rendrait 403 (Forbidden — accès interdit) sur chaque carte. Le contrôleur vérifie l\'appartenance à l\'entreprise, et l\'image ne dit rien que la carte ne montre déjà.',
        // Posée le 25/09/2026 pour servir les images là où l'hébergement
        // mutualisé répond 403 sur `public/storage`. Elle sert les logos, les
        // photos d'articles, les avatars et les visuels de la vitrine : ces
        // images s'affichent sur presque tous les écrans, y compris ceux d'un
        // caissier qui ne tient ni le catalogue ni les paramètres. Exiger une
        // habilitation rendrait 403 sur chaque image de chaque page.
        //
        // RÉSERVE, à traiter : contrairement à `admin.produits.photo.voir`
        // juste au-dessus, ce point d'entrée **ne vérifie l'appartenance à
        // aucune entreprise**. Le nom du fichier est tiré au hasard, ce qui le
        // rend difficile à deviner — mais un nom difficile à deviner n'est pas
        // un contrôle d'accès. Signalé au propriétaire le 02/10/2026.
        'admin.media'                 => 'Les images de l\'application — logos, photos d\'articles, avatars, vitrine — servies par l\'application quand le lien `public/storage` n\'est pas utilisable. Elles s\'affichent sur tous les écrans, de tous les rôles.',
    ];

    /**
     * Les routes qu'un second droit ouvre aussi.
     *
     * La facture qu'on vient d'établir s'imprime depuis l'écran de vente
     * (retour du 18/10/2026) : le vendeur qui n'a que « Nouvelle vente » doit
     * pouvoir remettre la pièce au client sans tenir la liste des factures.
     * Le contrôleur restreint alors l'accès **à ses propres ventes**.
     *
     * @var array<string, string>
     */
    public const AUSSI_OUVERTES_PAR = [
        'admin.ventes.imprimer'   => 'nouvelle_vente',
        'admin.ventes.ticket'     => 'nouvelle_vente',
        'admin.ventes.pdf'        => 'nouvelle_vente',
        'admin.ventes.ticket.pdf' => 'nouvelle_vente',
    ];

    /** Le droit requis, ou à défaut le second droit qui ouvre la route. */
    public static function autorise(\App\Modules\Authentification\Modeles\Utilisateur $utilisateur, string $nomRoute, string $cle): bool
    {
        if ($utilisateur->aHabilitation($cle)) {
            return true;
        }

        $second = self::AUSSI_OUVERTES_PAR[self::normaliser($nomRoute)] ?? null;

        return $second !== null && $utilisateur->aHabilitation($second);
    }

    /**
     * L'habilitation exigée par une route, ou `null` si la route est ouverte.
     *
     * @throws \RuntimeException si la route n'est classée nulle part
     */
    public static function pour(string $nomRoute): ?string
    {
        $normalisee = self::normaliser($nomRoute);

        if (array_key_exists($normalisee, self::PAR_ROUTE)) {
            return self::PAR_ROUTE[$normalisee];
        }

        if (array_key_exists($normalisee, self::OUVERTES)) {
            return null;
        }

        throw new \RuntimeException("Route non classée : {$normalisee}");
    }

    /**
     * Cet utilisateur peut-il ouvrir cette route ?
     *
     * La même réponse que `VerifierHabilitationRoute`, pour les menus : la
     * barre du caissier proposait « Mes factures », « Consulter stock » et
     * « Mes encaissements » à qui n'en avait pas l'habilitation, et chaque
     * clic finissait sur une page « Accès refusé » (recette du 08/10/2026).
     */
    /**
     * La page d'arrivée d'un utilisateur : la première qu'il a le droit
     * d'ouvrir (08/12/2026). Un caissier sans l'habilitation « Tableau de
     * bord » était envoyé sur son tableau de bord à la connexion, tombait sur
     * « Accès refusé », et « Retour à l'accueil » l'y renvoyait.
     */
    public static function accueil(?\App\Modules\Authentification\Modeles\Utilisateur $utilisateur): string
    {
        if (! $utilisateur) {
            return route('connexion');
        }
        if ($utilisateur->estSuperAdmin()) {
            return route('superadmin.tableau_de_bord');
        }
        $candidates = $utilisateur->estCaissier()
            ? ['caissier.tableau_de_bord', 'caissier.ventes.nouvelle', 'caissier.ventes.factures', 'caissier.passages.index',
               'caissier.ventes.brouillons', 'caissier.stock.index', 'caissier.tresorerie.encaissements', 'caissier.comptabilite.creances']
            : ['admin.tableau_de_bord'];
        foreach ($candidates as $nom) {
            if (\Illuminate\Support\Facades\Route::has($nom) && self::ouvre($utilisateur, $nom)) {
                return route($nom);
            }
        }

        return \Illuminate\Support\Facades\Route::has('admin.mon_profil') && ! $utilisateur->estCaissier()
            ? route('admin.mon_profil')
            : route($candidates[0]);
    }

    public static function ouvre(?\App\Modules\Authentification\Modeles\Utilisateur $utilisateur, string $nomRoute): bool
    {
        if (!$utilisateur) {
            return false;
        }

        if ($utilisateur->estSuperAdmin()) {
            return true;
        }

        // Une page retirée pour l'entreprise (Selflow sur mesure) ne s'ouvre
        // pas, même à l'administrateur.
        if ($utilisateur->estAdmin()) {
            $cle = self::estClassee($nomRoute) ? self::pour($nomRoute) : null;

            return $cle === null || $utilisateur->aHabilitation($cle);
        }

        if (!self::estClassee($nomRoute)) {
            return false;
        }

        $cle = self::pour($nomRoute);

        return $cle === null || self::autorise($utilisateur, $nomRoute, $cle);
    }

    /**
     * La route est-elle classée, d'une façon ou d'une autre ?
     */
    public static function estClassee(string $nomRoute): bool
    {
        $normalisee = self::normaliser($nomRoute);

        return array_key_exists($normalisee, self::PAR_ROUTE)
            || array_key_exists($normalisee, self::OUVERTES);
    }

    /**
     * L'écran web auquel chaque route de l'API mobile équivaut (17/12/2026).
     *
     * L'API ne vérifiait que le rôle : un délégué y faisait tout ce que
     * l'écran lui refuse. Chaque route d'API exige désormais le droit de son
     * écran. Une route d'API absente de cette table n'est classée nulle part,
     * et donc refusée à tout délégué.
     *
     * Le règlement d'une facture (`modifier_statut`) enregistre un
     * encaissement ou un décaissement : c'est l'écran des règlements.
     *
     * @var array<string, string>
     */
    public const API = [
        'api.admin.tableau_de_bord'             => 'admin.tableau_de_bord',
        'api.admin.ventes.donnees_formulaire'   => 'admin.ventes.nouvelle',
        'api.admin.ventes.enregistrer'          => 'admin.ventes.enregistrer',
        'api.admin.ventes.factures'             => 'admin.ventes.factures',
        'api.admin.ventes.devis'                => 'admin.ventes.factures',
        'api.admin.ventes.commandes'            => 'admin.ventes.factures',
        'api.admin.ventes.details'              => 'admin.ventes.factures.details',
        'api.admin.ventes.modifier_statut'      => 'admin.comptabilite.enregistrer_reglement',
        'api.admin.achats.donnees_formulaire'   => 'admin.achats.nouveau',
        'api.admin.achats.enregistrer'          => 'admin.achats.enregistrer',
        'api.admin.achats.factures'             => 'admin.achats.factures',
        'api.admin.achats.details'              => 'admin.achats.imprimer',
        'api.admin.achats.modifier_statut'      => 'admin.comptabilite.enregistrer_reglement',
        'api.admin.stock.index'                 => 'admin.stock.index',
        'api.admin.stock.mouvements'            => 'admin.stock.mouvements',
        'api.admin.tresorerie.encaissements'    => 'admin.tresorerie.encaissements',
        'api.admin.tresorerie.decaissements'    => 'admin.tresorerie.decaissements',
        'api.admin.tresorerie.journal'          => 'admin.tresorerie.journal',
        'api.admin.tresorerie.codes_journaux'   => 'admin.tresorerie.codes_journaux',
        'api.admin.tresorerie.creer_code_journal'     => 'admin.tresorerie.creer_code_journal',
        'api.admin.tresorerie.supprimer_code_journal' => 'admin.tresorerie.supprimer_code_journal',
        'api.admin.banques.creer'               => 'admin.banques.creer',
        'api.admin.pdv.index'                   => 'admin.pdv.index',
        'api.admin.pdv.creer'                   => 'admin.pdv.creer',
        'api.admin.pdv.activer'                 => 'admin.pdv.activer',
        'api.admin.pdv.activer_apercu'          => 'admin.pdv.activer_apercu',
        'api.admin.pdv.desactiver_apercu'       => 'admin.pdv.desactiver_apercu',
        'api.admin.personnel.index'             => 'admin.personnel.index',
        'api.admin.personnel.creer'             => 'admin.personnel.creer',
        'api.admin.personnel.details'           => 'admin.personnel.details',
        'api.admin.personnel.modifier'          => 'admin.personnel.modifier',
        'api.admin.personnel.statut'            => 'admin.personnel.statut',
        'api.admin.personnel.supprimer'         => 'admin.personnel.supprimer',
        'api.admin.produits.index'              => 'admin.produits.index',
        'api.admin.produits.creer'              => 'admin.produits.creer',
        'api.admin.produits.modifier'           => 'admin.produits.modifier',
        'api.admin.clients.index'               => 'admin.clients.index',
        'api.admin.clients.creer'               => 'admin.clients.creer',
        'api.admin.fournisseurs.index'          => 'admin.fournisseurs.index',
        'api.admin.fournisseurs.creer'          => 'admin.fournisseurs.creer',
        'api.admin.entreprise.parametres'       => 'admin.entreprise.parametres',
        'api.admin.entreprise.parametres.enregistrer' => 'admin.entreprise.parametres.enregistrer',
    ];

    /**
     * Les routes `caissier.` sont les mêmes écrans que les routes `admin.`,
     * et chaque route de l'API mobile équivaut à l'écran que `API` lui donne.
     */
    public static function normaliser(string $nomRoute): string
    {
        if (str_starts_with($nomRoute, 'api.')) {
            return self::API[$nomRoute] ?? $nomRoute;
        }

        return str_starts_with($nomRoute, 'caissier.')
            ? 'admin.' . substr($nomRoute, strlen('caissier.'))
            : $nomRoute;
    }
}
