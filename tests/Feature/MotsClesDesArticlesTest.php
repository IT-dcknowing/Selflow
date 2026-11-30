<?php

namespace Tests\Feature;

use App\Modules\Admin\Modeles\Referentiel\Famille;
use App\Modules\Admin\Modeles\Referentiel\MotCle;
use App\Modules\Admin\Services\ClassementParReferentielService as Classement;
use App\Modules\Authentification\Modeles\Utilisateur;
use Database\Seeders\ReferentielSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** 30/11/2026 : les mots et libellés désignent la famille, le secteur, le domaine et le type. */
class MotsClesDesArticlesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ReferentielSeeder::class);
        Classement::oublier();
    }

    public function test_honoraire_est_un_service_et_vetement_une_marchandise_du_commerce(): void
    {
        $h = Classement::familleDe('Honoraires mission novembre');
        $this->assertSame('service', Classement::typeProduit($h));
        $this->assertSame('Professions libérales', $h->profil->categorie->nom);

        $v = Classement::familleDe('Vente de vêtements enfants');
        $this->assertSame('marchandise', Classement::typeProduit($v));
        $this->assertSame('Commerce', $v->profil->categorie->nom);
        $this->assertSame('Prêt-à-porter', $v->nom);
    }

    public function test_le_mot_le_plus_long_l_emporte_et_le_referentiel_est_enrichi(): void
    {
        $this->assertSame('Formations sécurité', Classement::familleDe('Formation incendie du personnel')->nom);
        $this->assertSame('Formations', Classement::familleDe('Formation Excel avancé')->nom);
        $this->assertSame('hse_sst', Classement::familleDe('CONSEIL SST VIP 2 2026')->profil->code, 'Le secteur SST ajouté au référentiel.');
        $this->assertGreaterThan(300, MotCle::count());
    }

    public function test_le_superadmin_ajoute_un_mot_et_teste_un_libelle(): void
    {
        $super = Utilisateur::create(['nom' => 'S', 'prenom' => 'A', 'email' => 'mots@exemple.ci', 'password' => bcrypt('x-secret-de-test'),
            'role' => 'superadmin', 'habilitations' => \App\Modules\Authentification\Regles\Habilitations::PLATEFORME]);
        $famille = Famille::whereHas('profil', fn ($q) => $q->where('code', 'nettoyage'))->where('code', 'PRE')->firstOrFail();

        $this->actingAs($super)->post(route('superadmin.mots_cles.ajouter'), ['mots' => 'Balayage, lavage de vitres', 'famille_id' => $famille->id])
            ->assertSessionHas('success');
        $this->assertSame('superadmin', MotCle::where('mot', 'lavage de vitres')->value('source'));

        $this->actingAs($super)->get(route('superadmin.mots_cles.index', ['essai' => 'Lavage de vitres du siège']))->assertOk()
            ->assertSee('Nettoyage et entretien')->assertSee('Service / prestation');

        // Un nouveau chargement du référentiel ne reprend pas un mot ajouté.
        $this->seed(ReferentielSeeder::class);
        $this->assertSame('superadmin', MotCle::where('mot', 'lavage de vitres')->value('source'));
    }
}
