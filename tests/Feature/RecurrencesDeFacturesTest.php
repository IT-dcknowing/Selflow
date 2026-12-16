<?php

namespace Tests\Feature;

use App\Modules\Admin\Modeles\BrouillonVente;
use App\Modules\Admin\Modeles\Client;
use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Admin\Modeles\Produit;
use App\Modules\Admin\Modeles\RecurrenceFacture;
use App\Modules\Admin\Modeles\Vente;
use App\Modules\Admin\Services\RecurrenceFactureService;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** 30/11/2026 : programmer la duplication d'une facture en brouillon. */
class RecurrencesDeFacturesTest extends TestCase
{
    use RefreshDatabase;

    private Entreprise $e;
    private PointDeVente $site;
    private Utilisateur $admin;
    private Client $client;
    private Produit $conseil;

    protected function setUp(): void
    {
        parent::setUp();
        $this->e = Entreprise::create(['nom' => 'Récurrences SARL', 'modules_actifs' => ['principal', 'ventes', 'achats', 'stock', 'produits', 'tiers']]);
        $this->site = PointDeVente::create(['entreprise_id' => $this->e->id, 'nom' => 'Siège', 'ville' => 'Abidjan', 'commune' => 'Cocody']);
        $this->conseil = Produit::create(['entreprise_id' => $this->e->id, 'reference' => 'HON-1', 'nom' => 'Honoraires mensuels', 'type' => 'service',
            'unite' => 'mois', 'prix_achat' => 0, 'prix_vente' => 150000, 'taux_tva' => 0]);
        $this->client = Client::create(['entreprise_id' => $this->e->id, 'nom' => 'Cabinet Yao']);
        $this->admin = Utilisateur::create(['nom' => 'A', 'prenom' => 'B', 'email' => 'rec@exemple.ci', 'password' => bcrypt('x-secret'),
            'role' => 'admin', 'statut' => 'actif', 'entreprise_id' => $this->e->id, 'point_de_vente_id' => $this->site->id]);
    }

    private function moi(): self
    {
        $this->actingAs($this->admin)->withSession(['point_de_vente_actif_id' => $this->site->id]);

        return $this;
    }

    private function facturer(string $date): Vente
    {
        $this->moi()->post(route('admin.ventes.enregistrer'), [
            'client_id' => $this->client->id, 'date_vente' => $date, 'mode_paiement' => 'Virement', 'etape' => 'Facture',
            'articles' => [['produit_id' => $this->conseil->id, 'quantite' => 1, 'unite' => 'mois']],
        ]);

        return Vente::latest('id')->firstOrFail();
    }

    public function test_programmer_creer_le_brouillon_a_la_date_et_avancer_au_mois_suivant(): void
    {
        $vente = $this->facturer(now()->toDateString());

        $this->moi()->post(route('admin.ventes.recurrences.enregistrer'), [
            'piece_id' => $vente->id, 'frequence' => 'mensuelle', 'prochaine_le' => now()->addDays(3)->toDateString(), 'libelle' => 'Honoraires',
        ])->assertSessionHas('succes');
        $r = RecurrenceFacture::firstOrFail();
        $this->assertSame(0, BrouillonVente::count(), 'Rien avant la date.');

        $this->travelTo(now()->addDays(3)->setTime(8, 0));
        $this->assertSame(1, RecurrenceFactureService::executer());

        $b = BrouillonVente::firstOrFail();
        $this->assertSame(now()->toDateString(), $b->donnees['date_vente']);
        $this->assertSame($this->client->id, $b->donnees['client_id']);
        $r->refresh();
        $this->assertSame(now()->addMonthNoOverflow()->toDateString(), $r->prochaine_le->toDateString(), 'La date est actualisée.');
        $this->assertSame(1, $r->generations);
        $this->assertSame(0, RecurrenceFactureService::executer(), 'Pas deux fois le même jour.');
    }

    public function test_plusieurs_programmations_modifier_supprimer_et_filtrer(): void
    {
        $vente = $this->facturer(now()->toDateString());
        foreach (['mensuelle', 'annuelle'] as $f) {
            $this->moi()->post(route('admin.ventes.recurrences.enregistrer'), ['piece_id' => $vente->id, 'frequence' => $f, 'prochaine_le' => now()->addWeek()->toDateString()]);
        }
        $this->assertSame(2, RecurrenceFacture::count());
        [$a, $b] = RecurrenceFacture::orderBy('id')->get()->all();

        $this->moi()->put(route('admin.ventes.recurrences.modifier', $a), [
            'frequence' => 'trimestrielle', 'prochaine_le' => now()->addDays(10)->toDateString(), 'active' => '0', 'libelle' => 'Trimestre',
        ])->assertSessionHas('succes');
        $this->assertSame('trimestrielle', $a->fresh()->frequence);
        $this->assertFalse($a->fresh()->active);

        $this->moi()->get(route('admin.ventes.recurrences', ['statut' => 'active']))->assertOk()
            ->assertSee('Chaque année')->assertDontSee('Trimestre');
        $this->moi()->get(route('admin.ventes.recurrences', ['q' => 'cabinet yao']))->assertOk()->assertSee('Cabinet Yao');

        $this->moi()->delete(route('admin.ventes.recurrences.supprimer', $b))->assertSessionHas('succes');
        $this->assertSame(1, RecurrenceFacture::count());
    }

    public function test_une_programmation_unique_s_arrete_apres_son_passage(): void
    {
        $vente = $this->facturer(now()->toDateString());
        $this->moi()->post(route('admin.ventes.recurrences.enregistrer'), ['piece_id' => $vente->id, 'frequence' => 'unique', 'prochaine_le' => now()->toDateString()]);

        $this->assertSame(1, BrouillonVente::count(), 'Prévue aujourd\'hui : créée tout de suite.');
        $this->assertFalse(RecurrenceFacture::firstOrFail()->active);
    }

    public function test_les_factures_les_plus_recurrentes_sont_proposees(): void
    {
        foreach ([3, 2, 1] as $mois) {
            $this->facturer(now()->subMonths($mois)->toDateString());
        }
        $liste = RecurrenceFactureService::lesPlusRecurrentes($this->e->id, 'vente');
        $this->assertCount(1, $liste);
        $this->assertSame(3, $liste[0]->nombre);
        $this->assertSame('Cabinet Yao', $liste[0]->tiers);

        $this->moi()->get(route('admin.ventes.recurrences'))->assertOk()->assertSee('3×');
        $this->moi()->get(route('admin.achats.recurrences'))->assertOk()->assertSee("Récurrences d'achat");
    }

    /** 30/11/2026 : « duplique toutes les factures de novembre en brouillon », tout de suite ou programmé. */
    public function test_dupliquer_toutes_les_factures_d_un_mois_en_brouillon(): void
    {
        foreach (['2026-11-03', '2026-11-20', '2026-10-15'] as $d) {
            $this->facturer($d);
        }

        $this->moi()->post(route('admin.ventes.duplication_lot'), [
            'du' => '2026-11-01', 'au' => '2026-11-30', 'executer_le' => now()->toDateString(), 'date_brouillons' => '2026-12-01',
        ])->assertSessionHas('succes');
        $this->assertSame(2, BrouillonVente::count(), 'Les deux factures de novembre, pas celle d\'octobre.');
        $this->assertSame('2026-12-01', BrouillonVente::first()->donnees['date_vente']);

        // Programmée : rien avant la date, tout à la date.
        $this->moi()->post(route('admin.ventes.duplication_lot'), [
            'du' => '2026-10-01', 'au' => '2026-10-31', 'executer_le' => now()->addDays(5)->toDateString(),
        ])->assertSessionHas('succes');
        $this->assertSame(2, BrouillonVente::count());
        $this->travelTo(now()->addDays(5)->setTime(9, 0));
        $this->artisan('selflow:recurrences')->assertSuccessful();
        $this->assertSame(3, BrouillonVente::count());

        $this->moi()->get(route('admin.ventes.recurrences'))->assertOk()->assertSee('brouillon(s) créé(s)');
    }

    /** 30/11/2026 : « Honoraires d'octobre » sur une facture de novembre, dupliquée en décembre → « Honoraires de novembre ». */
    public function test_le_mois_du_libelle_avance_avec_la_date_du_duplicata(): void
    {
        $this->moi()->post(route('admin.ventes.enregistrer'), [
            'client_id' => $this->client->id, 'date_vente' => '2026-11-05', 'mode_paiement' => 'Virement', 'etape' => 'Facture',
            'articles' => [['libelle_virtuel' => "Honoraires d'octobre 2026", 'quantite' => 1, 'prix_unitaire' => 150000, 'ajouter_catalogue' => '0']],
        ]);
        $vente = Vente::latest('id')->firstOrFail();

        $b = \App\Modules\Admin\Services\DuplicationPieceService::brouillonDeVente($vente, null, '2026-12-01');
        $this->assertSame('Honoraires de novembre 2026', collect($b->donnees['panier'])->first()['nom']);

        // La duplication en lot fait de même.
        $this->moi()->post(route('admin.ventes.duplication_lot'), [
            'du' => '2026-11-01', 'au' => '2026-11-30', 'executer_le' => now()->toDateString(), 'date_brouillons' => '2027-01-03',
        ])->assertSessionHas('succes');
        $this->assertSame('Honoraires de décembre 2026', collect(BrouillonVente::latest('id')->first()->donnees['panier'])->first()['nom']);
    }

    /** 30/11/2026 (capture) : factures d'octobre en lot, sans date des brouillons, exécutées le 30/11 : tous les mois avancent. */
    public function test_le_lot_d_octobre_execute_en_novembre_avance_tous_les_libelles(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-30 18:40'));
        foreach (["Honoraire d'assistance du mois d'octobre 2026", 'HONORAIRES OCTOBRE 2026', 'Loyer oct. 2026', 'Prestation 10/2026'] as $i => $libelle) {
            $this->moi()->post(route('admin.ventes.enregistrer'), [
                'client_id' => $this->client->id, 'date_vente' => '2026-10-' . (10 + $i), 'mode_paiement' => 'Virement', 'etape' => 'Facture',
                'articles' => [['libelle_virtuel' => $libelle, 'quantite' => 1, 'prix_unitaire' => 1000, 'ajouter_catalogue' => '0']],
            ]);
        }
        $this->moi()->post(route('admin.ventes.duplication_lot'), [
            'du' => '2026-10-01', 'au' => '2026-10-31', 'executer_le' => '2026-11-30',
        ])->assertSessionHas('succes');

        $libelles = BrouillonVente::all()->map(fn ($b) => collect($b->donnees['panier'])->first()['nom'])->sort()->values()->all();
        $this->assertSame(["HONORAIRES NOVEMBRE 2026", "Honoraire d'assistance du mois de novembre 2026", 'Loyer nov. 2026', 'Prestation 11/2026'], $libelles);
    }

    /** Correction ciblée des brouillons créés avant la mise à jour : tout passe au mois de leur date. */
    public function test_la_commande_met_les_brouillons_existants_au_mois_de_leur_date(): void
    {
        $b = BrouillonVente::create(['entreprise_id' => $this->e->id, 'point_de_vente_id' => $this->site->id, 'libelle' => 'B-HOME SARL', 'total' => 204082, 'lignes' => 1,
            'donnees' => ['date_vente' => '2026-11-30', 'panier' => ['v_1' => ['nom' => "Honoraire d'assistance du mois d'octobre 2026", 'prix' => 204082, 'qte' => 1, 'isVirtual' => true]]]]);
        $deja = BrouillonVente::create(['entreprise_id' => $this->e->id, 'point_de_vente_id' => $this->site->id, 'libelle' => 'X', 'total' => 1, 'lignes' => 1,
            'donnees' => ['date_vente' => '2026-11-30', 'panier' => ['v_1' => ['nom' => 'Honoraires de novembre 2026', 'prix' => 1, 'qte' => 1, 'isVirtual' => true]]]]);

        $this->artisan('selflow:corriger-mois-brouillons')->assertSuccessful();
        $this->assertStringContainsString('octobre', $b->fresh()->donnees['panier']['v_1']['nom'], 'Aperçu : rien n\'est écrit.');

        $this->artisan('selflow:corriger-mois-brouillons', ['--entreprise' => 'Récurrences SARL', '--appliquer' => true])->assertSuccessful();
        $this->assertSame("Honoraire d'assistance du mois de novembre 2026", $b->fresh()->donnees['panier']['v_1']['nom']);
        $this->assertSame('Honoraires de novembre 2026', $deja->fresh()->donnees['panier']['v_1']['nom']);
    }
}
