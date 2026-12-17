<?php

namespace Tests\Feature\Securite\Concerns;

use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Authentification\Modeles\Utilisateur;
use App\Modules\Authentification\Regles\Habilitations;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Le terrain des épreuves d'attaque (17/12/2026) : deux entreprises complètes,
 * la mienne (l'attaquant) et la sienne (la victime), chacune avec **une pièce
 * de chaque sorte** qu'une adresse de l'application peut désigner.
 *
 * Tout ce qui appartient à la victime porte le mot `VICTIME` suivi d'une
 * marque tirée au hasard : une réponse qui le contient a laissé fuir une
 * donnée d'autrui. Rien ne part vers l'extérieur — ni DGI, ni Comptaflow, ni
 * CGA : les épreuves qui se servent de ce terrain posent `Http::fake()` et
 * `preventStrayRequests()`.
 */
trait DeuxEntreprisesCompletes
{
    /** La marque de la victime : une réponse qui la porte a fuité. */
    protected string $marque;

    /** @var array<string, mixed> L'attaquant : entreprise, site, comptes, pièces. */
    protected array $moi = [];

    /** @var array<string, mixed> La victime. */
    protected array $lui = [];

    protected Utilisateur $superadmin;

    /** Les modules qu'une entreprise peut avoir : tous, pour ouvrir le plus de portes. */
    protected const MODULES = ['principal', 'ventes', 'achats', 'stock', 'production', 'produits', 'tiers',
        'points_de_vente', 'rapports', 'b2b', 'fne', 'comptabilite'];

    protected function poserLesDeuxEntreprises(): void
    {
        $this->marque = 'VICTIME' . strtoupper(Str::random(8));
        $this->moi = $this->uneEntrepriseComplete('ATTAQUANT', 'ATK');
        $this->lui = $this->uneEntrepriseComplete($this->marque, 'VIC');

        // Une négociation B2B entre la victime et un tiers : l'attaquant n'y
        // est pas partie.
        $tiers = $this->uneEntreprise('TIERS B2B ' . uniqid(), '2609999Z');
        foreach ([[&$this->moi, 'ATTAQUANT'], [&$this->lui, $this->marque]] as [&$monde, $nom]) {
            $monde['negociation'] = \App\Modules\Admin\Modeles\B2bNegotiation::forceCreate([
                'entreprise_client_id' => $monde['entreprise']->id, 'entreprise_fournisseur_id' => $tiers->id,
                'statut' => 'en_attente', 'produits_demandes' => [['nom' => 'B2B ' . $nom, 'quantite' => 1, 'prix_propose' => 1500]],
            ]);
        }
        unset($monde);

        $this->superadmin = Utilisateur::forceCreate([
            'nom' => 'Plateforme', 'prenom' => 'Super', 'email' => 'super' . uniqid() . '@exemple.ci',
            'password' => bcrypt('secret-de-test'), 'role' => 'superadmin', 'statut' => 'actif',
            'habilitations' => array_values(array_unique(array_values(
                (new \ReflectionClassConstant(\App\Modules\Authentification\Middleware\VerifierHabilitationRoute::class, 'SUPERADMIN'))->getValue()
            ))),
        ]);
    }

    protected function uneEntreprise(string $nom, string $ncc): Entreprise
    {
        $entreprise = Entreprise::create([
            'nom' => $nom, 'regime_imposition' => 'RNI', 'adresse' => 'Riviera II ' . $nom,
            'rccm' => 'CI-ABJ-2026-B-' . random_int(10000, 99999), 'ncc' => $ncc, 'gerant_fonction' => 'Gérant',
            'secteur_activite' => ['Commerce'], 'modules_actifs' => self::MODULES,
        ]);
        $entreprise->forceFill([
            'comptabilite_activee' => true,
            'attributions' => array_keys(Entreprise::ATTRIBUTIONS),
        ])->save();

        return $entreprise;
    }

    /** Toutes les habilitations du catalogue. */
    protected static function toutesLesHabilitations(): array
    {
        return collect(Habilitations::CATALOGUE)
            ->flatMap(fn ($groupe) => collect($groupe)->flatMap(fn ($droits) => array_keys($droits)))
            ->unique()->values()->all();
    }

    protected function unCompte(Entreprise $entreprise, PointDeVente $site, string $role, string $etiquette, array $habilitations = []): Utilisateur
    {
        return Utilisateur::forceCreate([
            'nom' => $etiquette, 'prenom' => ucfirst($role), 'email' => strtolower($role . uniqid()) . '@exemple.ci',
            'password' => bcrypt('secret-de-test'), 'role' => $role, 'statut' => 'actif',
            'entreprise_id' => $entreprise->id, 'point_de_vente_id' => $site->id,
            'habilitations' => $habilitations,
        ]);
    }

    /** @return array<string, mixed> */
    protected function uneEntrepriseComplete(string $nom, string $prefixe): array
    {
        $e = $this->uneEntreprise($nom, $prefixe === 'VIC' ? '2608888V' : '2607777A');
        \App\Modules\Admin\Modeles\EspaceSurMesure::create(['entreprise_id' => $e->id, 'actif' => false,
            'sous_domaine' => strtolower($prefixe) . $e->id, 'modules' => array_keys(\App\Modules\Admin\Modeles\EspaceSurMesure::MODULES)]);

        $site = PointDeVente::create(['entreprise_id' => $e->id, 'nom' => 'Site ' . $nom, 'ville' => 'Abidjan', 'commune' => 'Marcory']);
        $site2 = PointDeVente::create(['entreprise_id' => $e->id, 'nom' => 'Annexe ' . $nom, 'ville' => 'Abidjan', 'commune' => 'Cocody']);

        $m = ['entreprise' => $e, 'site' => $site, 'site2' => $site2];
        $m['admin'] = $this->unCompte($e, $site, 'admin', $nom);
        $m['caissier'] = $this->unCompte($e, $site, 'caissier', $nom, self::toutesLesHabilitations());
        $m['caissier_nu'] = $this->unCompte($e, $site, 'caissier', $nom . ' NU');
        $m['delegue'] = $this->unCompte($e, $site, 'admin_secondaire', $nom . ' DELEGUE');
        $m['responsable'] = $this->unCompte($e, $site, 'responsable_pdv', $nom . ' RESP');

        $now = now();
        $today = $now->toDateString();
        $num = $prefixe . '-' . Str::upper(Str::random(5));

        $m['categorie'] = \App\Modules\Admin\Modeles\Categorie::forceCreate(['entreprise_id' => $e->id, 'nom' => 'Famille ' . $nom, 'prefixe' => $prefixe]);
        $m['client'] = \App\Modules\Admin\Modeles\Client::forceCreate(['entreprise_id' => $e->id, 'nom' => 'Client ' . $nom, 'email' => strtolower($prefixe) . '@client.ci', 'telephone' => '0700000000']);
        $m['fournisseur'] = \App\Modules\Admin\Modeles\Fournisseur::forceCreate(['entreprise_id' => $e->id, 'nom' => 'Fournisseur ' . $nom, 'ncc' => '2602222G']);
        $m['produit'] = \App\Modules\Admin\Modeles\Produit::forceCreate(['entreprise_id' => $e->id, 'reference' => $prefixe . '-001', 'nom' => 'Article ' . $nom,
            'type' => 'produit', 'unite' => 'pièce', 'prix_achat' => 1000.5, 'prix_vente' => 2500.75, 'taux_tva' => 18, 'categorie_id' => $m['categorie']->id]);
        DB::table('stocks')->insert(['produit_id' => $m['produit']->id, 'point_de_vente_id' => $site->id, 'quantite_disponible' => 50, 'stock_minimum' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $m['detail'] = \App\Modules\Admin\Modeles\ProduitDetailLibre::forceCreate(['produit_id' => $m['produit']->id, 'titre' => 'Détail ' . $nom, 'description' => 'Description ' . $nom]);

        $vente = ['point_de_vente_id' => $site->id, 'client_id' => $m['client']->id, 'date_vente' => $today,
            'mode_paiement' => 'Espèces', 'montant_ht' => 10000.25, 'montant_tva' => 1800.05, 'montant_ttc' => 11800.3,
            'utilisateur_id' => $m['admin']->id];
        $m['vente'] = \App\Modules\Admin\Modeles\Vente::forceCreate($vente + ['numero_facture' => 'FAC-' . $num, 'etape' => 'Facture', 'statut' => 'Payé', 'type_facture' => 'vente']);
        DB::table('vente_details')->insert(['vente_id' => $m['vente']->id, 'produit_id' => $m['produit']->id, 'quantite' => 4, 'prix_unitaire' => 2500.06,
            'montant_tva' => 1800.05, 'montant_ttc' => 11800.3, 'created_at' => $now, 'updated_at' => $now]);
        $m['devis'] = \App\Modules\Admin\Modeles\Vente::forceCreate($vente + ['numero_facture' => 'DEV-' . $num, 'etape' => 'Devis', 'statut' => 'En attente', 'type_facture' => 'vente']);
        $m['avoir'] = \App\Modules\Admin\Modeles\Vente::forceCreate($vente + ['numero_facture' => 'AV-' . $num, 'etape' => 'Facture', 'statut' => 'Confirmé', 'type_facture' => 'avoir',
            'parent_id' => $m['vente']->id, 'raison_avoir' => 'Retour ' . $nom]);

        $m['achat'] = \App\Modules\Admin\Modeles\Achat::forceCreate(['point_de_vente_id' => $site->id, 'fournisseur_id' => $m['fournisseur']->id,
            'numero_facture' => 'ACH-' . $num, 'date_achat' => $today, 'mode_paiement' => 'Espèces', 'montant_ht' => 5000.5,
            'montant_tva' => 900.09, 'montant_ttc' => 5900.59, 'statut' => 'En attente', 'etape' => 'Commande', 'utilisateur_id' => $m['admin']->id]);
        DB::table('achat_details')->insert(['achat_id' => $m['achat']->id, 'produit_id' => $m['produit']->id, 'quantite' => 2, 'prix_unitaire' => 2500.25,
            'montant_tva' => 900.09, 'montant_ttc' => 5900.59, 'created_at' => $now, 'updated_at' => $now]);

        $m['bl'] = \App\Modules\Admin\Modeles\BonLivraison::forceCreate(['numero_bl' => 'BL-' . $num, 'vente_id' => $m['devis']->id,
            'point_de_vente_id' => $site->id, 'client_id' => $m['client']->id, 'created_by' => $m['admin']->id, 'date_livraison' => $today, 'statut' => 'en_preparation']);

        $m['passage'] = \App\Modules\Admin\Modeles\Passage::forceCreate(['entreprise_id' => $e->id, 'point_de_vente_id' => $site->id,
            'client_id' => $m['client']->id, 'statut' => 'ouvert', 'notes' => 'Passage ' . $nom, 'utilisateur_id' => $m['admin']->id]);
        $m['intervenant'] = \App\Modules\Admin\Modeles\Intervenant::forceCreate(['entreprise_id' => $e->id, 'nom' => 'Intervenant ' . $nom, 'actif' => true]);
        $m['ligne'] = \App\Modules\Admin\Modeles\PassageLigne::forceCreate(['passage_id' => $m['passage']->id, 'produit_id' => $m['produit']->id,
            'libelle' => 'Ligne ' . $nom, 'quantite' => 1, 'prix_unitaire' => 2500.75]);

        $import = \App\Modules\Admin\Modeles\PortailFneImport::forceCreate(['entreprise_id' => $e->id, 'login' => $prefixe, 'date_scraping' => $today,
            'type' => 'factures_recues', 'fichier_nom' => $prefixe . '.xlsx', 'fichier_empreinte' => hash('sha256', $num)]);
        $m['facture_recue'] = \App\Modules\Admin\Modeles\PortailFneFactureRecue::forceCreate(['import_id' => $import->id, 'entreprise_id' => $e->id,
            'login' => $prefixe, 'date_scraping' => $today, 'reference' => 'FR-' . $num, 'emetteur_nom' => 'Émetteur ' . $nom, 'emetteur_ncc' => '2602222G',
            'montant_ht' => 1000.5, 'montant_tva' => 180.09, 'montant_ttc' => 1180.59, 'date_facture' => $today, 'point_de_vente_id' => $site->id]);
        $m['rejet'] = \App\Modules\Admin\Modeles\FneRejet::forceCreate(['entreprise_id' => $e->id, 'piece_type' => 'vente', 'piece_id' => $m['vente']->id,
            'numero_piece' => $m['vente']->numero_facture, 'message' => 'Rejet ' . $nom, 'statut' => 'ouvert', 'cause' => 'dgi']);

        $brouillon = ['entreprise_id' => $e->id, 'point_de_vente_id' => $site->id, 'utilisateur_id' => $m['admin']->id, 'libelle' => 'Brouillon ' . $nom,
            'total' => 1000.5, 'lignes' => 1, 'donnees' => ['client_nom' => 'Brouillon ' . $nom]];
        $m['brouillon_vente'] = \App\Modules\Admin\Modeles\BrouillonVente::forceCreate($brouillon);
        $m['brouillon_achat'] = \App\Modules\Admin\Modeles\BrouillonAchat::forceCreate($brouillon);

        $m['code'] = \App\Modules\Admin\Modeles\CodeJournal::forceCreate(['entreprise_id' => $e->id, 'type' => 'banque', 'code' => 'BQ' . $prefixe, 'intitule' => 'Banque ' . $nom, 'compte' => '521100']);
        $m['recurrence'] = \App\Modules\Admin\Modeles\RecurrenceFacture::forceCreate(['entreprise_id' => $e->id, 'nature' => 'vente', 'piece_id' => $m['vente']->id,
            'libelle' => 'Récurrence ' . $nom, 'frequence' => 'mensuelle', 'prochaine_le' => $now->copy()->addMonth()->toDateString(), 'active' => true]);
        $m['ordre'] = \App\Modules\Admin\Modeles\OrdreProduction::forceCreate(['entreprise_id' => $e->id, 'point_de_vente_id' => $site->id,
            'produit_fini_id' => $m['produit']->id, 'code_ordre' => 'OP-' . $num, 'quantite_cible' => 3, 'statut' => 'brouillon', 'date_production' => $today]);
        $m['lot'] = \App\Modules\Admin\Modeles\DuplicationLot::forceCreate(['entreprise_id' => $e->id, 'nature' => 'vente', 'du' => $today, 'au' => $today,
            'executer_le' => $now->copy()->addDay()->toDateString(), 'libelle' => 'Lot ' . $nom, 'statut' => 'planifie']);
        $m['fiche'] = \App\Modules\Admin\Modeles\FicheTechnique::forceCreate(['entreprise_id' => $e->id, 'produit_fini_id' => $m['produit']->id, 'description' => 'Fiche ' . $nom]);
        $m['sticker'] = \App\Modules\Admin\Modeles\DemandeSticker::forceCreate(['uuid' => (string) Str::uuid(), 'entreprise_id' => $e->id, 'point_de_vente_id' => $site->id,
            'utilisateur_id' => $m['admin']->id, 'quantite' => 100, 'prix_unitaire' => 50, 'montant_estime' => 5000, 'statut' => 'en_attente', 'commentaire' => 'Stickers ' . $nom]);
        $m['bien'] = \App\Modules\Admin\Modeles\Immobilisation::forceCreate(['entreprise_id' => $e->id, 'point_de_vente_id' => $site->id, 'code' => 'IMM-' . $num,
            'libelle' => 'Bien ' . $nom, 'compte_immobilisation' => '244100', 'compte_amortissement' => '284410', 'compte_dotation' => '681300',
            'date_acquisition' => $today, 'date_mise_en_service' => $today, 'valeur_acquisition' => 1200000.5, 'duree_mois' => 36, 'mode' => 'lineaire', 'statut' => 'en_service']);
        $m['dotation'] = \App\Modules\Admin\Modeles\DotationAmortissement::forceCreate(['immobilisation_id' => $m['bien']->id, 'entreprise_id' => $e->id,
            'annee' => (int) $now->year, 'date_debut' => $now->copy()->startOfYear()->toDateString(), 'date_fin' => $now->copy()->endOfYear()->toDateString(),
            'base_amortissable' => 1200000.5, 'dotation' => 400000, 'cumul' => 400000, 'valeur_nette' => 800000.5]);
        $m['transfert'] = \App\Modules\Admin\Modeles\TransfertStock::forceCreate(['produit_id' => $m['produit']->id, 'point_de_vente_source_id' => $site->id,
            'point_de_vente_destination_id' => $site2->id, 'quantite' => 2, 'statut' => 'en_attente', 'demandeur_id' => $m['admin']->id, 'note' => 'Transfert ' . $nom]);
        $m['solde'] = \App\Modules\Admin\Modeles\SoldeInitial::forceCreate(['entreprise_id' => $e->id, 'type' => 'client', 'tiers_id' => $m['client']->id,
            'montant' => 3000.5, 'date_solde' => $today, 'reference' => 'SI-' . $num, 'libelle' => 'Solde ' . $nom, 'point_de_vente_id' => $site->id]);
        $m['proposition'] = \App\Modules\Admin\Modeles\PropositionStock::forceCreate(['entreprise_id' => $e->id, 'point_de_vente_id' => $site->id,
            'produit_id' => $m['produit']->id, 'sens' => 'sortie', 'quantite' => 1, 'origine' => 'vente', 'reference' => 'PS-' . $num, 'statut' => 'en_attente']);
        $m['demande_exercices'] = \App\Modules\Admin\Modeles\DemandeExercicesAnterieurs::forceCreate(['entreprise_id' => $e->id,
            'annees_demandees' => [(int) $now->year - 1], 'statut' => 'en_attente', 'demandee_par' => $m['admin']->id]);
        $m['consignation'] = \App\Modules\Admin\Modeles\Consignation::forceCreate(['entreprise_id' => $e->id, 'point_de_vente_id' => $site->id, 'sens' => 'client',
            'client_id' => $m['client']->id, 'produit_id' => $m['produit']->id, 'designation' => 'Consigne ' . $nom, 'quantite' => 2, 'prix_consigne' => 500,
            'montant' => 1000, 'date_consignation' => $today, 'statut' => 'en_cours']);
        $m['compte'] = \App\Modules\Admin\Modeles\PlanComptable::forceCreate(['entreprise_id' => $e->id, 'numero' => '411' . random_int(100, 999), 'libelle' => 'Compte ' . $nom]);
        $m['periode'] = \App\Modules\Admin\Modeles\Periode::forceCreate(['entreprise_id' => $e->id, 'nom' => 'Exercice ' . $nom,
            'date_debut' => $now->copy()->startOfYear()->toDateString(), 'date_fin' => $now->copy()->endOfYear()->toDateString(), 'est_active' => false, 'est_cloture' => false]);
        $m['lettrage'] = \App\Modules\Admin\Modeles\Lettrage::forceCreate(['entreprise_id' => $e->id, 'code' => 'L' . $prefixe, 'date_lettrage' => $today]);
        $m['paiement'] = \App\Modules\Admin\Modeles\PaiementAbonnement::forceCreate(['uuid' => (string) Str::uuid(), 'entreprise_id' => $e->id,
            'utilisateur_id' => $m['admin']->id, 'offre' => 'standard', 'montant' => 15000, 'operateur_paiement' => 'wave', 'reference_paiement' => 'PAY-' . $num, 'statut' => 'en_attente']);
        $m['notification'] = (string) Str::uuid();
        DB::table('notifications')->insert(['id' => $m['notification'], 'type' => 'App\\Notifications\\Essai', 'notifiable_type' => Utilisateur::class,
            'notifiable_id' => $m['admin']->id, 'data' => json_encode(['message' => 'Notification ' . $nom]), 'created_at' => $now, 'updated_at' => $now]);

        return $m;
    }

    /**
     * La valeur à mettre dans un paramètre d'adresse pour viser une pièce du
     * monde donné. Résolue par le type attendu par le contrôleur, puis par le
     * nom du paramètre.
     */
    protected function valeurDuParametre(Route $route, string $nom, array $monde): mixed
    {
        $types = [];
        try {
            foreach ($route->signatureParameters() as $p) {
                $types[$p->getName()] = $p->getType() ? (string) $p->getType() : null;
            }
        } catch (\Throwable) {
        }
        $type = ltrim((string) ($types[$nom] ?? ''), '?');
        $base = class_basename($type);

        $parClasse = [
            'Vente' => 'vente', 'Achat' => 'achat', 'B2bNegotiation' => 'negociation', 'Passage' => 'passage', 'Produit' => 'produit',
            'PortailFneFactureRecue' => 'facture_recue', 'FneRejet' => 'rejet', 'BrouillonVente' => 'brouillon_vente', 'BrouillonAchat' => 'brouillon_achat',
            'BonLivraison' => 'bl', 'PointDeVente' => 'site', 'CodeJournal' => 'code', 'RecurrenceFacture' => 'recurrence', 'OrdreProduction' => 'ordre',
            'DuplicationLot' => 'lot', 'PassageLigne' => 'ligne', 'FicheTechnique' => 'fiche', 'DemandeSticker' => 'sticker', 'Immobilisation' => 'bien',
            'TransfertStock' => 'transfert', 'SoldeInitial' => 'solde', 'PropositionStock' => 'proposition', 'Fournisseur' => 'fournisseur',
            'DemandeExercicesAnterieurs' => 'demande_exercices', 'Consignation' => 'consignation', 'PlanComptable' => 'compte', 'Client' => 'client',
            'Categorie' => 'categorie', 'Periode' => 'periode', 'Lettrage' => 'lettrage', 'Intervenant' => 'intervenant',
            'DotationAmortissement' => 'dotation', 'ProduitDetailLibre' => 'detail', 'PaiementAbonnement' => 'paiement', 'Entreprise' => 'entreprise',
        ];

        if ($base === 'Utilisateur') {
            // Le personnel visé : le caissier de ce monde ; un administrateur
            // pour les écrans de la plateforme.
            return $nom === 'utilisateur' ? $monde['admin']->getRouteKey() : $monde['caissier']->getRouteKey();
        }
        if (isset($parClasse[$base], $monde[$parClasse[$base]])) {
            $modele = $monde[$parClasse[$base]];

            return $modele instanceof \Illuminate\Database\Eloquent\Model ? $modele->getRouteKey() : $modele;
        }

        // Un paramètre borné par la route (`whereIn`) prend sa première
        // valeur permise : toute autre ne trouve pas la route.
        $contrainte = $route->wheres[$nom] ?? null;
        if (is_string($contrainte) && preg_match('/^[\w-]+(\|[\w-]+)+$/', $contrainte)) {
            return explode('|', $contrainte)[$nom === 'format' ? array_search('excel', explode('|', $contrainte), true) ?: 0 : 0];
        }

        return match ($nom) {
            'id' => $monde['client']->id,
            'type' => str_contains((string) $route->getName(), 'releve_tiers') ? 'client' : 'clients',
            'format' => 'excel',
            'etape' => 1,
            'rang' => 0,
            'notification' => $monde['notification'],
            'dossier' => 'produits',
            'fichier' => 'inexistant.png',
            'espace' => $monde['entreprise']->id,
            'ip' => '10.0.0.9',
            'token' => 'jeton-invente',
            'page' => 'accueil',
            'action' => 'verifier',
            'code' => 'commerce',
            'cle' => 'analyse-activite',
            'path' => 'inexistant.txt',
            default => 1,
        };
    }

    /**
     * Un corps plausible : assez de champs pour franchir la plupart des
     * validations, afin que ce soit bien la garde d'appartenance qui réponde.
     */
    protected function corpsPlausible(array $lui): array
    {
        return [
            'motif' => 'Essai d\'attaque', 'raison' => 'Essai', 'raison_avoir' => 'Essai', 'message' => 'Essai', 'note' => 'Essai',
            'nom' => 'Pirate', 'prenom' => 'Pirate', 'libelle' => 'Pirate', 'intitule' => 'Pirate', 'titre' => 'Pirate', 'description' => 'Pirate',
            'email' => 'pirate@exemple.ci', 'telephone' => '0102030405', 'adresse' => 'Ailleurs',
            'quantite' => 1, 'prix_unitaire' => 1, 'montant' => 1, 'montant_paye' => 1, 'prix_vente' => 1, 'prix_achat' => 1,
            'date' => now()->toDateString(), 'date_vente' => now()->toDateString(), 'date_achat' => now()->toDateString(),
            'date_livraison' => now()->toDateString(), 'statut' => 'Payé', 'etape' => 'Facture', 'mode_paiement' => 'Espèces',
            'role' => 'caissier', 'actif' => 1, 'type' => 'banque', 'code' => 'ZZ', 'compte' => '411000', 'numero' => '411999',
            'reference' => 'PIRATE', 'frequence' => 'mensuelle', 'prochaine_le' => now()->addMonth()->toDateString(),
            'prix_cession' => 1, 'date_sortie' => now()->toDateString(),
            'articles' => [['produit_id' => $lui['produit']->id, 'quantite' => 1, 'prix_unitaire' => 1]],
            'lignes' => [['produit_id' => $lui['produit']->id, 'quantite' => 1, 'prix_unitaire' => 1]],
            'produits' => [['produit_id' => $lui['produit']->id, 'quantite' => 1, 'prix' => 1]],
            'quantites' => [1], 'proposition' => 1, 'prix_final' => 1,
            'achat_id' => $lui['achat']->id, 'vente_id' => $lui['vente']->id, 'client_id' => $lui['client']->id,
            'fournisseur_id' => $lui['fournisseur']->id, 'produit_id' => $lui['produit']->id,
            'compte_comptable' => '411100', 'ville' => 'Abidjan', 'commune' => 'Cocody', 'prefixe' => 'ZZ',
            'point_de_vente_id' => $lui['site']->id, 'point_de_vente_ids' => [$lui['site']->id], 'taux_tva' => 18, 'code_tva' => 'TVA',
            'unite' => 'pièce', 'prix' => [1], 'statut_action' => 'proposer', 'details' => [['titre' => 'Pirate', 'description' => 'Pirate']],
            'ingredients' => [['produit_id' => $lui['produit']->id, 'quantite' => 1]], 'compte_immobilisation' => '244100',
            'compte_amortissement' => '284410', 'compte_dotation' => '681300', 'valeur_acquisition' => 1, 'duree_mois' => 12,
            'date_acquisition' => now()->toDateString(), 'date_mise_en_service' => now()->toDateString(),
            'base_facturation' => 'livree', 'heure_arrivee' => '10:00', 'heure_depart' => '09:00', 'receptionnaire_nom' => 'Pirate',
            'adresse_livraison' => 'Ailleurs', 'livreur_type' => 'interne', 'items' => [['produit_id' => $lui['produit']->id, 'quantite' => 1, 'prix_unitaire' => 1]],
        ];
    }

    /** L'adresse d'une route, ses paramètres remplis avec les pièces du monde donné. */
    protected function adresse(Route $route, array $monde): string
    {
        $uri = $route->uri();
        foreach ($route->parameterNames() as $nom) {
            $valeur = rawurlencode((string) $this->valeurDuParametre($route, $nom, $monde));
            $uri = preg_replace('/\{' . $nom . '\??\}/', $valeur, $uri);
        }

        return '/' . ltrim($uri, '/');
    }

    /**
     * Une empreinte de toute la base, journaux exceptés : une attaque qui a
     * changé quoi que ce soit la fait bouger.
     *
     * @return array<string, string> table => empreinte
     */
    protected function empreinteDeLaBase(): array
    {
        static $journaux = ['sessions', 'cache', 'cache_locks', 'jobs', 'failed_jobs', 'job_batches', 'migrations',
            'journal_activites', 'journaux_activite', 'visites', 'traces', 'pannes', 'audit_logs', 'journal_actions',
            'temps_affichage', 'personal_access_tokens', 'password_reset_tokens'];

        $empreintes = [];
        foreach (DB::select("select name from sqlite_master where type = 'table' and name not like 'sqlite_%'") as $t) {
            if (in_array($t->name, $journaux, true) || str_contains($t->name, 'journal') || str_contains($t->name, 'trace')
                || str_contains($t->name, 'visite') || str_contains($t->name, 'audit')) {
                continue;
            }
            $lignes = DB::table($t->name)->get()->map(fn ($l) => (array) $l)->all();
            $empreintes[$t->name] = md5(serialize($lignes));
        }

        return $empreintes;
    }

    /**
     * L'empreinte de ce qui touche la victime : toute ligne, dans toute table,
     * qui la désigne par une de ses colonnes de rattachement (entreprise,
     * site, client, fournisseur, article, pièce). Une ligne neuve de
     * l'attaquant qui pointe sur le client ou l'article de la victime la fait
     * bouger aussi.
     *
     * @return array<string, string>
     */
    protected function empreinteDeLaVictime(array $monde): array
    {
        $e = $monde['entreprise']->id;
        $ids = [
            'entreprise_id' => [$e], 'entreprise_client_id' => [$e], 'entreprise_fournisseur_id' => [$e],
            'point_de_vente_id' => [$monde['site']->id, $monde['site2']->id],
            'point_de_vente_source_id' => [$monde['site']->id, $monde['site2']->id],
            'point_de_vente_destination_id' => [$monde['site']->id, $monde['site2']->id],
            'client_id' => [$monde['client']->id], 'fournisseur_id' => [$monde['fournisseur']->id],
            'produit_id' => [$monde['produit']->id], 'produit_fini_id' => [$monde['produit']->id],
            'vente_id' => [$monde['vente']->id, $monde['devis']->id, $monde['avoir']->id], 'achat_id' => [$monde['achat']->id],
            'categorie_id' => [$monde['categorie']->id], 'passage_id' => [$monde['passage']->id],
            'immobilisation_id' => [$monde['bien']->id],
        ];
        $parId = [
            'entreprises' => [$e], 'points_de_vente' => [$monde['site']->id, $monde['site2']->id],
            'clients' => [$monde['client']->id], 'fournisseurs' => [$monde['fournisseur']->id], 'produits' => [$monde['produit']->id],
            'ventes' => [$monde['vente']->id, $monde['devis']->id, $monde['avoir']->id], 'achats' => [$monde['achat']->id],
            'utilisateurs' => collect(['admin', 'caissier', 'caissier_nu', 'delegue', 'responsable'])->map(fn ($k) => $monde[$k]->id)->all(),
        ];

        $empreintes = [];
        foreach (DB::select("select name from sqlite_master where type = 'table' and name not like 'sqlite_%'") as $t) {
            $table = $t->name;
            if (str_contains($table, 'journal') || str_contains($table, 'trace') || str_contains($table, 'visite')
                || str_contains($table, 'audit') || in_array($table, ['sessions', 'cache', 'jobs', 'pannes', 'migrations'], true)) {
                continue;
            }
            $colonnes = array_column(DB::select("PRAGMA table_info(\"{$table}\")"), 'name');
            $requete = DB::table($table);
            $filtre = false;
            $requete->where(function ($q) use ($colonnes, $ids, $parId, $table, &$filtre) {
                foreach ($ids as $colonne => $valeurs) {
                    if (in_array($colonne, $colonnes, true)) {
                        $q->orWhereIn($colonne, $valeurs);
                        $filtre = true;
                    }
                }
                if (isset($parId[$table])) {
                    $q->orWhereIn('id', $parId[$table]);
                    $filtre = true;
                }
            });
            if (! $filtre) {
                continue;
            }
            $lignes = $requete->get()->map(fn ($l) => (array) $l)->all();
            // Les colonnes de passage (dernière connexion, jeton de l'attaquant)
            // ne disent rien de la victime.
            $lignes = array_map(fn ($l) => array_diff_key($l, array_flip(['derniere_connexion', 'derniere_activite_le', 'remember_token'])), $lignes);
            $empreintes[$table] = md5(serialize($lignes));
        }

        return $empreintes;
    }

    /** @return string[] Les tables qui ont bougé entre deux empreintes. */
    protected function tablesChangees(array $avant, array $apres): array
    {
        $changees = [];
        foreach ($apres as $table => $empreinte) {
            if (($avant[$table] ?? null) !== $empreinte) {
                $changees[] = $table;
            }
        }

        return $changees;
    }

    /** Une route que ces épreuves ne doivent jamais appeler. */
    protected static function horsDePortee(Route $route): ?string
    {
        $nom = (string) $route->getName();
        $tout = strtolower($route->uri() . ' ' . $nom . ' ' . (is_string($route->getAction('uses')) ? $route->getAction('uses') : ''));

        return match (true) {
            str_contains($tout, 'cga') => 'CGA : hors périmètre (consigne du propriétaire)',
            str_contains($tout, 'google') || $nom === 'auth.callback' => 'Google : appel extérieur',
            default => null,
        };
    }

    /** La session ouverte comme le ferait la connexion : sur le site du compte. */
    protected function connecter(Utilisateur $compte): static
    {
        // Une session neuve à chaque appel : l'aperçu d'un site activé par une
        // route précédente mettrait toutes les suivantes en lecture seule.
        $this->flushSession();
        app('auth')->forgetGuards();
        $this->actingAs($compte);
        if ($compte->point_de_vente_id) {
            $this->withSession(['point_de_vente_actif_id' => $compte->point_de_vente_id]);
        }

        return $this;
    }
}
