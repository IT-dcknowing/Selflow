<?php

namespace Tests\Feature;

use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\FneCredential;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Admin\Modeles\Produit;
use App\Modules\Authentification\Modeles\Utilisateur;
use App\Modules\Authentification\Regles\Habilitations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 14/12/2026 (HEIBN) : « l'entreprise a disparu, les produits entrés aussi ».
 * La clé réelle re-enregistrée purgeait les vraies données ; l'enquête dit ce
 * qui est arrivé à une entreprise.
 */
class DisparitionEntrepriseTest extends TestCase
{
    use RefreshDatabase;

    private function superadmin(): Utilisateur
    {
        return Utilisateur::create(['nom' => 'S', 'prenom' => 'A', 'email' => 'sa' . uniqid() . '@exemple.ci', 'password' => bcrypt('secret-sa'),
            'role' => 'superadmin', 'statut' => 'actif', 'habilitations' => Habilitations::PLATEFORME]);
    }

    public function test_la_cle_reelle_re_enregistree_ne_purge_plus_les_donnees_de_production(): void
    {
        $e = Entreprise::create(['nom' => 'HEIBN', 'modules_actifs' => ['principal', 'ventes', 'produits']]);
        PointDeVente::create(['entreprise_id' => $e->id, 'nom' => 'GLOIRE', 'ville' => 'Abengourou', 'commune' => 'Abengourou']);
        FneCredential::create(['entreprise_id' => $e->id, 'cle_reelle' => 'cle-production-1', 'statut' => 'validee']);
        Produit::create(['entreprise_id' => $e->id, 'reference' => 'VO-00016', 'nom' => 'BABINE 10KG', 'type' => 'marchandise', 'unite' => 'carton',
            'prix_achat' => 17000, 'prix_vente' => 19000, 'taux_tva' => 0]);

        $this->actingAs($this->superadmin())->post(route('superadmin.fne.cle_reelle', $e), ['cle_reelle' => 'cle-production-2', 'mot_de_passe' => 'secret-sa'])
            ->assertSessionHas('success');

        $this->assertSame(1, Produit::where('entreprise_id', $e->id)->count(), 'Déjà en production : rien n\'est effacé.');
    }

    public function test_l_enquete_retrouve_une_entreprise_en_corbeille_et_dit_par_qui(): void
    {
        $sa = $this->superadmin();
        $e = Entreprise::create(['nom' => 'HEIBN', 'modules_actifs' => ['principal']]);
        $e->forceFill(['corbeille_le' => now()->subDay(), 'corbeille_par' => $sa->id])->save();

        $this->artisan('selflow:enquete-entreprise', ['recherche' => 'HEIBN'])
            ->expectsOutputToContain('OUI — depuis le')
            ->assertSuccessful();
    }

    public function test_une_entreprise_renommee_se_retrouve_par_son_ancien_nom(): void
    {
        $e = Entreprise::create(['nom' => 'HEIBN', 'modules_actifs' => ['principal']]);
        $admin = Utilisateur::create(['nom' => 'N', 'prenom' => 'G', 'email' => 'nguessan@exemple.ci', 'password' => bcrypt('x'),
            'role' => 'admin', 'statut' => 'actif', 'entreprise_id' => $e->id]);
        $this->actingAs($admin);
        $e->update(['nom' => 'GLOIRE DISTRIBUSTION SARL 2']);

        $this->assertContains($e->id, Entreprise::idsParAncienNom('HEIBN'));
        $this->actingAs($this->superadmin())->get(route('superadmin.utilisateurs', ['recherche_entreprise' => 'HEIBN']))
            ->assertOk()->assertSee('nguessan@exemple.ci');
        $this->artisan('selflow:enquete-entreprise', ['recherche' => 'HEIBN'])->expectsOutputToContain('GLOIRE DISTRIBUSTION SARL 2')->assertSuccessful();
    }
}
