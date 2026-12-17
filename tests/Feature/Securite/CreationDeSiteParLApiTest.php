<?php

namespace Tests\Feature\Securite;

use App\Modules\Admin\Modeles\PointDeVente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\Securite\Concerns\DeuxEntreprisesCompletes;
use Tests\TestCase;

/**
 * La création d'un point de vente par l'API mobile (17/12/2026).
 *
 * L'écran refusait déjà un doublon ; l'API créait sans ce contrôle et tombait
 * en erreur 500 sur l'index unique du nom (et sur la commune omise).
 */
class CreationDeSiteParLApiTest extends TestCase
{
    use RefreshDatabase;
    use DeuxEntreprisesCompletes;

    private string $jeton;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Http::preventStrayRequests();
        $this->poserLesDeuxEntreprises();
        $this->moi['entreprise']->forceFill(['quota_points_de_vente' => 10])->save();
        $this->jeton = Str::random(80);
        $this->moi['admin']->forceFill(['jeton_api' => hash('sha256', $this->jeton), 'jeton_api_expire_le' => now()->addDays(30)])->save();
    }

    public function test_un_nom_deja_pris_est_refuse_sans_erreur_500(): void
    {
        $avant = PointDeVente::where('entreprise_id', $this->moi['entreprise']->id)->count();

        $this->withToken($this->jeton)
            ->postJson('/api/admin/points-de-vente', ['nom' => mb_strtoupper($this->moi['site']->nom), 'ville' => 'Abidjan'])
            ->assertStatus(422)
            ->assertJsonPath('statut', 'erreur');

        $this->assertSame($avant, PointDeVente::where('entreprise_id', $this->moi['entreprise']->id)->count());
    }

    public function test_un_nouveau_site_se_cree_meme_sans_commune(): void
    {
        $this->withToken($this->jeton)
            ->postJson('/api/admin/points-de-vente', ['nom' => 'Boutique de Yopougon', 'ville' => 'Abidjan'])
            ->assertStatus(201)
            ->assertJsonPath('point_de_vente.nom', 'Boutique de Yopougon');

        $this->assertTrue(PointDeVente::where('entreprise_id', $this->moi['entreprise']->id)->where('nom', 'Boutique de Yopougon')->exists());
    }

    public function test_le_meme_nom_reste_libre_pour_une_autre_entreprise(): void
    {
        $this->withToken($this->jeton)
            ->postJson('/api/admin/points-de-vente', ['nom' => $this->lui['site']->nom, 'ville' => 'Abidjan'])
            ->assertStatus(201);
    }
}
