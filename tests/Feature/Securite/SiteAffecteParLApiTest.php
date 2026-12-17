<?php

namespace Tests\Feature\Securite;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\Securite\Concerns\DeuxEntreprisesCompletes;
use Tests\TestCase;

/**
 * Un membre affecté à un site ne change pas de site par l'API mobile
 * (17/12/2026).
 *
 * L'écran refusait déjà ; l'API `points-de-vente/activer/{pdv}` laissait un
 * responsable de point de vente retenir un autre site de l'entreprise, celui
 * que la connexion suivante rouvre.
 */
class SiteAffecteParLApiTest extends TestCase
{
    use RefreshDatabase;
    use DeuxEntreprisesCompletes;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Http::preventStrayRequests();
        $this->poserLesDeuxEntreprises();
    }

    private function jeton($compte): string
    {
        $jeton = Str::random(80);
        $compte->forceFill(['jeton_api' => hash('sha256', $jeton), 'jeton_api_expire_le' => now()->addDays(30)])->save();

        return $jeton;
    }

    public function test_le_responsable_affecte_ne_retient_pas_un_autre_site_par_l_api(): void
    {
        $responsable = $this->moi['responsable'];
        $this->withToken($this->jeton($responsable))
            ->postJson('/api/admin/points-de-vente/activer/' . $this->moi['site2']->getRouteKey())
            ->assertStatus(403);

        $this->assertNotSame($this->moi['site2']->id, (int) $responsable->fresh()->point_de_vente_actif_id);
    }

    public function test_le_responsable_affecte_active_bien_son_propre_site(): void
    {
        $responsable = $this->moi['responsable'];
        $this->withToken($this->jeton($responsable))
            ->postJson('/api/admin/points-de-vente/activer/' . $this->moi['site']->getRouteKey())
            ->assertOk();

        $this->assertSame($this->moi['site']->id, (int) $responsable->fresh()->point_de_vente_actif_id);
    }

    public function test_l_administrateur_choisit_toujours_son_site_par_l_api(): void
    {
        $admin = $this->moi['admin'];
        $this->withToken($this->jeton($admin))
            ->postJson('/api/admin/points-de-vente/activer/' . $this->moi['site2']->getRouteKey())
            ->assertOk();

        $this->assertSame($this->moi['site2']->id, (int) $admin->fresh()->point_de_vente_actif_id);
    }

    public function test_le_site_d_une_autre_entreprise_reste_refuse(): void
    {
        $admin = $this->moi['admin'];
        $this->withToken($this->jeton($admin))
            ->postJson('/api/admin/points-de-vente/activer/' . $this->lui['site']->getRouteKey())
            ->assertStatus(403);
    }
}
