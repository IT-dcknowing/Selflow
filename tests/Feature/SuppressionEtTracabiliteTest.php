<?php

namespace Tests\Feature;

use App\Modules\Admin\Modeles\Client;
use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\JournalAudit;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Admin\Modeles\Produit;
use App\Modules\Admin\Modeles\Stock;
use App\Modules\Admin\Modeles\TresorerieJournal;
use App\Modules\Admin\Modeles\Vente;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** 30/11/2026 : supprimer une facture d'erreur (admin) ; chaque action tracée. */
class SuppressionEtTracabiliteTest extends TestCase
{
    use RefreshDatabase;

    private Entreprise $e;
    private PointDeVente $site;
    private Produit $riz;
    private Client $client;
    private Utilisateur $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->e = Entreprise::create(['nom' => 'Boutique Trace', 'modules_actifs' => ['principal', 'ventes', 'stock', 'produits', 'tiers']]);
        $this->site = PointDeVente::create(['entreprise_id' => $this->e->id, 'nom' => 'Siège', 'ville' => 'Abidjan', 'commune' => 'Abobo']);
        $this->riz = Produit::create(['entreprise_id' => $this->e->id, 'reference' => 'RIZ-1', 'nom' => 'Riz 25 kg', 'type' => 'marchandise',
            'unite' => 'sac', 'prix_achat' => 8750, 'prix_vente' => 9500, 'taux_tva' => 0]);
        Stock::updateOrCreate(['produit_id' => $this->riz->id, 'point_de_vente_id' => $this->site->id], ['quantite_disponible' => 10, 'stock_minimum' => 1]);
        $this->client = Client::create(['entreprise_id' => $this->e->id, 'nom' => 'Kouassi']);
        $this->admin = Utilisateur::create(['nom' => 'Admin', 'prenom' => 'Awa', 'email' => 'trace-admin@exemple.ci', 'password' => bcrypt('x-secret-de-test'),
            'role' => 'admin', 'entreprise_id' => $this->e->id, 'point_de_vente_id' => $this->site->id]);
    }

    private function vendre(): Vente
    {
        $this->actingAs($this->admin)->withSession(['point_de_vente_actif_id' => $this->site->id])->post(route('admin.ventes.enregistrer'), [
            'client_id' => $this->client->id, 'date_vente' => now()->toDateString(), 'mode_paiement' => 'Espèces', 'etape' => 'Facture',
            'articles' => [['produit_id' => $this->riz->id, 'quantite' => 2, 'unite' => 'sac']],
        ]);

        return Vente::where('point_de_vente_id', $this->site->id)->latest('id')->firstOrFail();
    }

    public function test_l_admin_supprime_une_facture_d_erreur_et_tout_est_defait(): void
    {
        $vente = $this->vente = $this->vendre();
        $this->assertEquals(8, (float) Stock::where('produit_id', $this->riz->id)->value('quantite_disponible'));

        $this->actingAs($this->admin)->withSession(['point_de_vente_actif_id' => $this->site->id])
            ->delete(route('admin.ventes.supprimer_facture', $vente))->assertSessionHas('succes');

        $this->assertNull(Vente::find($vente->id));
        $this->assertEquals(10, (float) Stock::where('produit_id', $this->riz->id)->value('quantite_disponible'), 'Le stock revient.');
        $this->assertFalse(TresorerieJournal::withoutGlobalScopes()->where('reference_document', $vente->numero_facture)->exists());
        // 30/11/2026 : plus de mouvement ni d'écriture pour la pièce supprimée.
        $this->assertSame(0, \App\Modules\Admin\Modeles\MouvementStock::where('piece_id', $vente->id)->where('piece_type', $vente->getMorphClass())->count());
        $this->assertSame(0, \App\Modules\Admin\Modeles\Operation::withoutGlobalScopes()->where('reference_document', $vente->numero_facture)->count());
        $this->assertTrue(JournalAudit::where('action', 'suppression_facture_vente')->where('entreprise_id', $this->e->id)
            ->where('utilisateur_id', $this->admin->id)->exists());
    }

    public function test_une_facture_certifiee_ne_se_supprime_pas(): void
    {
        $vente = $this->vendre();
        $vente->forceFill(['normalise' => true, 'numero_fne' => '1234567A26000000001'])->saveQuietly();

        $this->actingAs($this->admin)->withSession(['point_de_vente_actif_id' => $this->site->id])
            ->delete(route('admin.ventes.supprimer_facture', $vente))->assertSessionHas('erreur');
        $this->assertNotNull(Vente::find($vente->id));
    }

    public function test_chaque_creation_et_modification_est_tracee_avec_une_description(): void
    {
        $this->actingAs($this->admin);
        $this->riz->update(['prix_vente' => 9900]);

        $ligne = JournalAudit::where('action', 'modification_produit')->where('entreprise_id', $this->e->id)->latest('id')->first();
        $this->assertNotNull($ligne);
        $this->assertSame($this->admin->id, $ligne->utilisateur_id);
        $this->assertStringContainsString('Article « Riz 25 kg » modifié : prix vente : 9500', $ligne->description);
        $this->assertStringContainsString('→ 9900', $ligne->description);
    }

    /** 30/11/2026 : vider les ventes (superadmin) emporte écritures et mouvements, le stock revient ; les produits se vident aussi. */
    public function test_le_nettoyage_superadmin_vide_les_ventes_avec_leurs_ecritures_puis_les_produits(): void
    {
        $vente = $this->vendre();
        $this->assertTrue(\App\Modules\Admin\Modeles\Operation::withoutGlobalScopes()->where('reference_document', $vente->numero_facture)->exists());

        $sa = Utilisateur::create(['nom' => 'S', 'prenom' => 'A', 'email' => 'sa-nettoie@exemple.ci', 'password' => bcrypt('x-secret'),
            'role' => 'superadmin', 'habilitations' => \App\Modules\Authentification\Regles\Habilitations::PLATEFORME]);
        $this->actingAs($sa)->post(route('superadmin.nettoyage.executer'), [
            'entreprise_id' => $this->e->id, 'cible' => 'ventes', 'etat' => 'tous', 'action' => 'purger',
            'confirmation' => $this->e->nom, 'confirmer' => '1',
        ])->assertSessionHas('succes', fn ($m) => str_starts_with($m, '1 élément(s) traité(s).'));

        $this->assertNull(Vente::find($vente->id));
        $this->assertFalse(\App\Modules\Admin\Modeles\Operation::withoutGlobalScopes()->where('reference_document', $vente->numero_facture)->exists());
        $this->assertSame(0, \App\Modules\Admin\Modeles\MouvementStock::where('produit_id', $this->riz->id)->count());
        $this->assertEquals(10, (float) Stock::where('produit_id', $this->riz->id)->value('quantite_disponible'));

        $this->actingAs($sa)->post(route('superadmin.nettoyage.executer'), [
            'entreprise_id' => $this->e->id, 'cible' => 'produits', 'etat' => 'tous', 'action' => 'purger',
            'confirmation' => $this->e->nom, 'confirmer' => '1',
        ])->assertSessionHas('succes');
        $this->assertNull(Produit::find($this->riz->id));
        $this->assertFalse(Stock::where('produit_id', $this->riz->id)->exists());
    }
}
