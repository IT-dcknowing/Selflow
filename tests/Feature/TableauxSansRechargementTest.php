<?php

namespace Tests\Feature;

use App\Http\Middleware\EntetesDesTableaux;
use App\Modules\Admin\Modeles\Client;
use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\EspaceSurMesure;
use App\Modules\Admin\Modeles\Fournisseur;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Admin\Modeles\PortailFneFactureRecue;
use App\Modules\Admin\Modeles\PortailFneImport;
use App\Modules\Admin\Modeles\TresorerieJournal;
use App\Modules\Admin\Modeles\Vente;
use App\Modules\Authentification\Modeles\Utilisateur;
use App\Modules\Authentification\Regles\Habilitations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Retour du propriétaire (22/12/2026) : « quand on filtre, ça doit filtrer sur
 * tous les éléments », et passer d'une page à l'autre ne recharge plus l'écran.
 */
class TableauxSansRechargementTest extends TestCase
{
    use RefreshDatabase;

    private Entreprise $entreprise;
    private PointDeVente $site;
    private Utilisateur $admin;
    private Utilisateur $superadmin;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->entreprise, $this->site, $this->admin] = $this->uneEntreprise('Tableaux SARL', 'tableaux', '2601111A');
        $this->superadmin = Utilisateur::create([
            'nom' => 'S', 'prenom' => 'A', 'email' => 'super-tableaux@selflow.ci', 'password' => bcrypt('x'),
            'role' => 'superadmin', 'statut' => 'actif', 'habilitations' => Habilitations::PLATEFORME,
        ]);
    }

    /** @return array{0: Entreprise, 1: PointDeVente, 2: Utilisateur} */
    private function uneEntreprise(string $nom, string $cle, string $ncc): array
    {
        $entreprise = Entreprise::create([
            'nom' => $nom, 'regime_imposition' => 'RNI', 'adresse' => 'Plateau', 'rccm' => 'CI-ABJ-2026-B-' . $cle, 'ncc' => $ncc,
            'modules_actifs' => Entreprise::TOUS_LES_MODULES,
        ]);
        $entreprise->forceFill(['attributions' => array_keys(Entreprise::ATTRIBUTIONS), 'comptabilite_activee' => true])->save();
        $site = PointDeVente::create(['entreprise_id' => $entreprise->id, 'nom' => 'Siège ' . $cle, 'ville' => 'Abidjan', 'commune' => 'Plateau']);
        $admin = Utilisateur::create([
            'nom' => 'A', 'prenom' => 'B', 'email' => $cle . '@exemple.ci', 'password' => bcrypt('x'), 'role' => 'admin',
            'statut' => 'actif', 'entreprise_id' => $entreprise->id, 'point_de_vente_id' => $site->id,
        ]);

        return [$entreprise->fresh(), $site, $admin];
    }

    private function moi(): self
    {
        $this->actingAs($this->admin->fresh())->withSession(['point_de_vente_actif_id' => $this->site->id]);

        return $this;
    }

    private function vendre(string $numero, float $ttc, array $plus = []): Vente
    {
        $vente = new Vente();
        $vente->forceFill($plus + [
            'point_de_vente_id' => $this->site->id, 'utilisateur_id' => $this->admin->id, 'numero_facture' => $numero,
            'date_vente' => now()->toDateString(), 'etape' => 'Facture', 'statut' => 'Payé', 'mode_paiement' => 'Espèces',
            'montant_ht' => $ttc, 'montant_tva' => 0, 'montant_ttc' => $ttc, 'archived' => false, 'normalise' => false,
        ])->save();

        return $vente;
    }

    /** @return string[] les noms des zones, dans l'ordre alphabétique */
    private static function zones(string $html): array
    {
        preg_match_all('/data-tableau="([a-z_-]+)"/', $html, $m);
        $noms = $m[1];
        sort($noms);

        return $noms;
    }

    /**
     * Chaque écran répond, garde les mêmes zones sous un filtre qui ne trouve
     * rien, et rend ces mêmes zones, sans le menu, à la demande du script. Une
     * zone qui manquerait dans l'un des cas ramènerait le rechargement complet.
     */
    private function verifierLesEcrans(array $ecrans): void
    {
        $fautes = [];
        foreach ($ecrans as [$route, $parametres, $filtre]) {
            $page = $this->get(route($route, $parametres));
            if ($page->status() !== 200) {
                $fautes[] = $route . ' : réponse ' . $page->status() . ' ' . ($page->exception?->getMessage() ?? $page->headers->get('Location'));
                continue;
            }
            $attendues = self::zones($page->getContent());
            if ($attendues === [] || count($attendues) !== count(array_unique($attendues))) {
                $fautes[] = $route . ' : zones absentes ou en double (' . implode(', ', $attendues) . ')';
            }
            foreach ([$parametres, $filtre + $parametres] as $cas) {
                $partiel = $this->get(route($route, $cas), [EntetesDesTableaux::ENTETE => '1']);
                $html = (string) $partiel->getContent();
                if ($partiel->status() !== 200) {
                    $fautes[] = $route . ' (tableau seul) : réponse ' . $partiel->status() . ' ' . ($partiel->exception?->getMessage() ?? '');
                } elseif (self::zones($html) !== $attendues) {
                    $fautes[] = $route . ' : zones ' . implode(', ', self::zones($html)) . ' au lieu de ' . implode(', ', $attendues);
                } elseif (str_contains($html, 'window.selflowTableaux =')) {
                    $fautes[] = $route . ' : le gabarit entier est revenu';
                }
            }
        }

        $this->assertSame([], $fautes, implode("\n", $fautes));
    }

    public function test_tous_les_ecrans_de_l_entreprise_rendent_leurs_tableaux_seuls(): void
    {
        foreach (range(1, 21) as $i) {
            Client::create(['entreprise_id' => $this->entreprise->id, 'nom' => 'Client ' . $i]);
            Fournisseur::create(['entreprise_id' => $this->entreprise->id, 'nom' => 'Fournisseur ' . $i]);
            $this->vendre('VTE-' . $i, 1000);
        }
        $rien = 'introuvable-xyz';

        $this->moi()->verifierLesEcrans([
            ['admin.ventes.factures', [], ['recherche' => $rien]],
            ['admin.ventes.factures', ['etape' => 'Devis'], ['recherche' => $rien]],
            ['admin.ventes.factures', ['type' => 'avoir'], ['recherche' => $rien]],
            ['admin.ventes.factures', ['etape' => 'Bon de livraison'], ['statut' => 'livre']],
            ['admin.achats.factures', [], ['recherche' => $rien]],
            ['admin.achats.factures', ['etape' => 'Facture', 'section' => 'bapa'], ['recherche' => $rien]],
            ['admin.achats.factures', ['etape' => 'Facture', 'section' => 'dgi'], ['recherche' => $rien]],
            ['admin.achats.factures', ['etape' => 'Facture', 'section' => 'avoirs_fournisseur'], ['statut' => 'ecartees']],
            ['admin.ventes.recurrences', [], ['q' => $rien]],
            ['admin.achats.recurrences', [], ['q' => $rien]],
            ['admin.ventes.portail_fne.index', [], ['nature' => 'achat']],
            ['admin.clients.index', [], ['search' => $rien]],
            ['admin.clients.noms_divers', [], ['q' => $rien]],
            ['admin.fournisseurs.index', [], ['search' => $rien]],
            ['admin.produits.index', [], ['q' => $rien]],
            ['admin.stock.index', [], ['point_de_vente_id' => 'tout']],
            ['admin.stock.mouvements', [], ['section' => 'rebuts']],
            ['admin.stock.receptions', [], []],
            ['admin.stock.livraisons', [], []],
            ['admin.stock.transferts.index', [], []],
            ['admin.consignations.index', [], ['etat' => 'closes']],
            ['admin.tresorerie.journal', [], ['mode_paiement' => $rien]],
            ['admin.tresorerie.encaissements', [], []],
            ['admin.tresorerie.decaissements', [], []],
            ['admin.comptabilite.globale', [], ['search' => $rien]],
            ['admin.comptabilite.globale', ['mode' => 'ecritures'], ['search' => $rien]],
            ['admin.comptabilite.plan_comptable', [], ['libelle' => $rien]],
            ['admin.comptabilite.balance', [], ['filtre_mois' => '1']],
            ['admin.comptabilite.grand_livre', [], ['filtre_mois' => '1']],
            ['admin.comptabilite.analytique', [], ['filtre_mois' => '1']],
            ['admin.immobilisations.index', [], ['recherche' => $rien]],
            ['admin.production.fiches_techniques.index', [], ['recherche' => $rien]],
            ['admin.production.ordres.index', [], ['recherche' => $rien]],
            ['admin.rapports.analyse_prix', [], ['recherche' => $rien]],
            ['admin.b2b.negociations.client', [], ['tab' => 'commandes']],
            ['admin.b2b.negociations.fournisseur', [], ['tab' => 'commandes']],
            ['admin.stickers.index', [], []],
            ['admin.fne.rejets', [], ['cause' => 'dgi']],
        ]);
    }

    public function test_les_ecrans_des_prestataires_rendent_leurs_tableaux_seuls(): void
    {
        EspaceSurMesure::create(['entreprise_id' => $this->entreprise->id, 'actif' => true, 'sous_domaine' => 'tableaux',
            'modules' => ['connexion', 'prestataires', 'passages']]);

        $this->moi()->verifierLesEcrans([
            ['admin.passages.index', [], ['q' => 'introuvable-xyz']],
            ['admin.intervenants.index', [], ['du' => '2020-01-01', 'au' => '2020-01-31']],
            ['admin.prestataires_externes.index', [], ['du' => '2020-01-01', 'au' => '2020-01-31']],
        ]);
    }

    public function test_tous_les_ecrans_du_superadmin_rendent_leurs_tableaux_seuls(): void
    {
        $rien = 'introuvable-xyz';

        $this->actingAs($this->superadmin)->verifierLesEcrans([
            ['superadmin.entreprises', [], ['pdv' => $rien]],
            ['superadmin.utilisateurs', [], ['recherche_utilisateur' => $rien]],
            ['superadmin.admins.index', [], ['search' => $rien]],
            ['superadmin.corbeille', [], []],
            ['superadmin.attributions.index', [], ['q' => $rien]],
            ['superadmin.exercices_anterieurs.index', [], []],
            ['superadmin.paiements.index', ['vue' => 'paiements'], ['statut' => 'recu']],
            ['superadmin.pannes.index', [], ['onglet' => 'corrigees']],
            ['superadmin.switch.index', [], ['q' => $rien]],
            ['superadmin.stickers.index', [], ['statut' => 'recue']],
            ['superadmin.identites.index', [], ['q' => $rien]],
            ['superadmin.mots_cles.index', [], ['q' => $rien]],
            ['superadmin.referentiel.index', [], ['recherche' => $rien]],
            ['superadmin.temps_affichage', [], ['jours' => 30]],
            ['superadmin.tracabilite.audit', [], ['action' => $rien]],
            ['superadmin.tracabilite.ip', ['ip' => '10.0.0.1'], []],
        ]);
    }

    public function test_la_reponse_du_tableau_seul_ne_se_garde_pas_en_memoire(): void
    {
        $page = $this->moi()->get(route('admin.clients.index'))->assertOk();
        $this->assertStringContainsString(EntetesDesTableaux::ENTETE, (string) $page->headers->get('Vary'));
        $page->assertSee('window.selflowTableaux =', false);

        $partiel = $this->get(route('admin.clients.index'), [EntetesDesTableaux::ENTETE => '1'])->assertOk();
        $this->assertStringContainsString('no-store', (string) $partiel->headers->get('Cache-Control'));
        $this->assertLessThan(strlen($page->getContent()), strlen($partiel->getContent()));
    }

    /** La recherche porte sur toutes les fiches, et la page 2 la garde. */
    public function test_la_recherche_des_clients_porte_sur_toutes_les_pages_et_les_deux_listes(): void
    {
        foreach (range(1, 40) as $i) {
            Client::create(['entreprise_id' => $this->entreprise->id, 'nom' => sprintf('Boutique %02d', $i)]);
        }
        foreach (range(1, 17) as $i) {
            Client::create(['entreprise_id' => $this->entreprise->id, 'nom' => sprintf('Zadi %02d', $i)]);
        }
        $this->entreprise->forceFill(['comptaflow_sync_key' => 'cle-de-test'])->save();
        foreach (['ComptaFlow Zadi', 'ComptaFlow Autre'] as $nom) {
            (new Client())->forceFill(['entreprise_id' => $this->entreprise->id, 'nom' => $nom, 'source' => 'comptaflow'])->save();
        }

        $page1 = $this->moi()->get(route('admin.clients.index', ['search' => 'Zadi']))->assertOk();
        $clients = $page1->viewData('clients');
        $this->assertSame(17, $clients->total());
        $this->assertStringContainsString('search=Zadi', $clients->url(2));
        $page1->assertSee('ComptaFlow Zadi')->assertDontSee('ComptaFlow Autre');

        $page2 = $this->get(route('admin.clients.index', ['search' => 'Zadi', 'page_local' => 2]))->assertOk()->viewData('clients');
        $this->assertSame(['Zadi 16', 'Zadi 17'], $page2->pluck('nom')->all());
    }

    /** Des lignes nées à la même seconde ne se répètent pas d'une page à l'autre. */
    public function test_aucune_facture_ne_se_repete_ni_ne_manque_entre_les_pages(): void
    {
        $this->freezeTime();
        foreach (range(1, 45) as $i) {
            $this->vendre(sprintf('VTE-%03d', $i), 100);
        }

        $vues = collect([1, 2, 3])->flatMap(fn ($p) => $this->moi()
            ->get(route('admin.ventes.factures', ['page' => $p]))->assertOk()->viewData('ventes')->pluck('numero_facture'));

        $this->assertCount(45, $vues);
        $this->assertCount(45, $vues->unique());
    }

    /** Les totaux du haut suivent la recherche, sur toutes les pages et au centime. */
    public function test_les_totaux_des_ventes_suivent_le_filtre_sans_arrondi(): void
    {
        foreach (range(1, 25) as $i) {
            $this->vendre('ALPHA-' . $i, 100.50);
        }
        $this->vendre('BETA-1', 999);

        $page = $this->moi()->get(route('admin.ventes.factures', ['recherche' => 'ALPHA']))->assertOk();
        $ventes = collect($page->viewData('kpiFactures'))->firstWhere('libelle', 'Ventes');

        $this->assertSame(25, $ventes['nombre']);
        $this->assertEqualsWithDelta(2512.50, $ventes['montant'], 0.001);
        $page->assertSee('2 512,50 F');
    }

    /** La bannière compte les factures du portail que Selflow n'a pas encore. */
    public function test_la_banniere_compte_les_factures_du_portail_a_integrer(): void
    {
        $import = PortailFneImport::create([
            'entreprise_id' => $this->entreprise->id, 'login' => $this->entreprise->ncc, 'date_scraping' => now()->toDateString(),
            'type' => 'ventes', 'fichier_nom' => 'ventes.json', 'fichier_empreinte' => hash('sha256', 'ventes'),
            'statut' => PortailFneImport::STATUT_IMPORTE, 'dernier_releve_le' => now()->toDateString(),
        ]);
        foreach (['FNE-1', 'FNE-2', 'FNE-3'] as $reference) {
            (new PortailFneFactureRecue())->forceFill([
                'import_id' => $import->id,
                'entreprise_id' => $this->entreprise->id, 'login' => $this->entreprise->ncc, 'reference' => $reference,
                'type' => 'invoice', 'subtype' => 'normal', 'liste_portail' => 'issued', 'date_facture' => now(),
                'date_scraping' => now()->toDateString(), 'montant_ht' => 100, 'montant_ttc' => 118,
                'statut_rapprochement' => PortailFneFactureRecue::A_RAPPROCHER,
            ])->save();
        }
        $this->vendre('VTE-FNE', 118, ['numero_fne' => 'FNE-2', 'normalise' => true]);

        $this->assertSame(2, $this->moi()->get(route('admin.ventes.factures'))->assertOk()->viewData('aIntegrer'));
    }

    /** Le site écrit dans l'adresse ne donne pas le journal d'une autre entreprise. */
    public function test_le_journal_de_tresorerie_ne_montre_pas_une_autre_entreprise(): void
    {
        [, $siteVoisin] = $this->uneEntreprise('Voisine SARL', 'voisine', '2602222B');
        (new TresorerieJournal())->forceFill([
            'point_de_vente_id' => $siteVoisin->id, 'type_operation' => 'recette', 'date_operation' => now()->toDateString(),
            'libelle' => 'Recette de la voisine', 'reference_document' => 'VOI-1', 'mode_paiement' => 'Caisse',
            'montant_entree' => 5000, 'montant_sortie' => 0,
        ])->save();

        $page = $this->moi()->get(route('admin.tresorerie.journal', ['point_de_vente_id' => $siteVoisin->id]))->assertOk();
        $page->assertDontSee('Recette de la voisine');
        $this->assertEquals(0, $page->viewData('totalEntrees'));
    }

    /** L'export du superadmin suit le filtre « point de vente » de l'écran. */
    public function test_l_export_des_entreprises_suit_le_point_de_vente(): void
    {
        $this->uneEntreprise('Voisine SARL', 'voisine', '2602222B');
        $page = $this->actingAs($this->superadmin)->get(route('superadmin.entreprises', ['pdv' => 'voisine']))->assertOk();

        $this->assertSame(1, $page->viewData('entreprises')->total());
        $this->assertMatchesRegularExpression('/href="[^"]*export[^"]*pdv=voisine/', $page->getContent());
    }

    /** Le registre FNE totalise tout le résultat, et non la page affichée. */
    public function test_le_registre_fne_totalise_toutes_les_pages(): void
    {
        foreach (range(1, 23) as $i) {
            $this->vendre('CERT-' . $i, 10.25, ['normalise' => true, 'numero_fne' => 'N-' . $i]);
        }

        $reponse = $this->moi()->getJson(route('admin.fne.factures.donnees', ['flux' => 'ventes', 'categorie' => 'emis', 'page' => 2]))->assertOk();
        $this->assertCount(3, $reponse->json('documents'));
        $this->assertEqualsWithDelta(235.75, $reponse->json('totaux.ttc'), 0.001);
    }

    /** Une facture hors des trois cents dernières se trouve par la recherche. */
    public function test_la_recherche_d_une_facture_a_programmer_porte_sur_toutes(): void
    {
        $this->vendre('ANCIENNE-1', 77, ['date_vente' => now()->subMonths(2)->toDateString()]);
        foreach (range(1, 3) as $i) {
            $this->vendre('RECENTE-' . $i, 10);
        }

        $trouvees = $this->moi()->get(route('admin.ventes.recurrences', ['chercher_piece' => 'ANCIENNE']))->assertOk()->viewData('factures');
        $this->assertSame(['ANCIENNE-1'], $trouvees->pluck('numero_facture')->all());
    }
}
