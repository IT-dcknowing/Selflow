<?php

namespace Tests\Feature;

use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as UtilisateurGoogle;
use Mockery;
use Tests\TestCase;

/**
 * Plusieurs inscriptions Google peuvent attendre leur nom d'entreprise en
 * même temps (17/12/2026). Le deuxième compte se heurtait au premier :
 * « Duplicate entry '[pending_onboarding]' for key
 * 'entreprises_nom_normalise_unique' ». Aucun appel ne part vers Google.
 */
class InscriptionGoogleNomProvisoireTest extends TestCase
{
    use RefreshDatabase;

    private function retourDeGoogle(string $email, string $nom): void
    {
        $compte = (new UtilisateurGoogle())->map(['id' => md5($email), 'name' => $nom, 'email' => $email]);

        $pilote = Mockery::mock(\Laravel\Socialite\Two\GoogleProvider::class);
        $pilote->shouldReceive('user')->andReturn($compte);
        Socialite::shouldReceive('driver')->with('google')->andReturn($pilote);
    }

    public function test_deux_inscriptions_google_coexistent_avec_le_nom_provisoire(): void
    {
        $this->retourDeGoogle('premier@exemple.ci', 'Awa Kone');
        $this->get(route('auth.google.callback'))->assertSessionHasNoErrors();

        $this->retourDeGoogle('second@exemple.ci', 'Yao Kouame');
        $this->get(route('auth.google.callback'))->assertSessionHasNoErrors();

        $provisoires = Entreprise::where('nom', Entreprise::NOM_PROVISOIRE)->get();
        $this->assertCount(2, $provisoires);
        $this->assertTrue($provisoires->every(fn ($e) => $e->nom_normalise === null));
        $this->assertSame(2, Utilisateur::whereIn('email', ['premier@exemple.ci', 'second@exemple.ci'])->count());
    }

    public function test_le_vrai_nom_reprend_la_regle_d_unicite(): void
    {
        Entreprise::create(['nom' => 'Axenova']);
        $entreprise = Entreprise::create(['nom' => Entreprise::NOM_PROVISOIRE]);
        $admin = Utilisateur::create([
            'entreprise_id' => $entreprise->id, 'nom' => 'K', 'prenom' => 'A',
            'email' => 'admin@exemple.ci', 'password' => bcrypt('secret-de-test'),
            'role' => 'admin', 'statut' => 'actif',
        ]);

        // Nom déjà pris : refus propre, pas d'erreur SQL.
        $this->actingAs($admin)
            ->post(route('admin.onboarding.entreprise_nom'), ['nom_entreprise' => '  axenova '])
            ->assertSessionHasErrors('nom_entreprise');
        $this->assertSame(Entreprise::NOM_PROVISOIRE, $entreprise->fresh()->nom);

        // Nom libre : accepté et normalisé.
        $this->actingAs($admin)
            ->post(route('admin.onboarding.entreprise_nom'), ['nom_entreprise' => 'Boulangerie  du Plateau'])
            ->assertSessionHasNoErrors();
        $this->assertSame('boulangerie du plateau', $entreprise->fresh()->nom_normalise);
    }

    public function test_le_nom_provisoire_ne_peut_pas_etre_choisi_comme_nom(): void
    {
        $entreprise = Entreprise::create(['nom' => Entreprise::NOM_PROVISOIRE]);
        $admin = Utilisateur::create([
            'entreprise_id' => $entreprise->id, 'nom' => 'K', 'prenom' => 'A',
            'email' => 'admin2@exemple.ci', 'password' => bcrypt('secret-de-test'),
            'role' => 'admin', 'statut' => 'actif',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.onboarding.entreprise_nom'), ['nom_entreprise' => '[PENDING_ONBOARDING]'])
            ->assertSessionHasErrors('nom_entreprise');
    }
}
