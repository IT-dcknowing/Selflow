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
 * L'inscription par Google (17/12/2026) : le nom de l'entreprise est demandé
 * avant de créer l'espace et avant tout courriel. Plusieurs comptes au nom
 * provisoire (créés avant cette étape) peuvent coexister. Le deuxième compte se heurtait au premier :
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

    public function test_l_inscription_google_demande_le_nom_avant_de_creer_quoi_que_ce_soit(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $this->retourDeGoogle('premier@exemple.ci', 'Awa Kone');

        $this->get(route('auth.google.callback'))
            ->assertRedirect(route('inscription.google.entreprise'));

        // Rien de créé, aucun courriel tant que le nom n'est pas donné.
        $this->assertSame(0, Entreprise::count());
        $this->assertSame(0, Utilisateur::count());
        \Illuminate\Support\Facades\Mail::assertNothingSent();

        $this->get(route('inscription.google.entreprise'))
            ->assertOk()->assertSee('premier@exemple.ci')->assertDontSee('PENDING');

        // Le nom ne crée rien : on passe au choix du pack.
        $this->post(route('inscription.google.entreprise.enregistrer'), [
            'nom_entreprise' => 'Boulangerie  du Plateau', 'conditions' => '1',
        ])->assertRedirect(route('inscription.google.pack'));
        $this->assertSame(0, Entreprise::count());
        \Illuminate\Support\Facades\Mail::assertNothingSent();

        $this->get(route('inscription.google.pack'))->assertOk()->assertSee('Boulangerie du Plateau');

        $this->post(route('inscription.google.pack.enregistrer'), ['offre' => 'BUSINESS', 'mois' => 3])
            ->assertRedirect(route('connexion'))
            ->assertSessionHas('inscription_en_attente', fn ($m) => str_contains($m, 'Boulangerie du Plateau') && str_contains($m, 'en cours de validation'));

        $entreprise = Entreprise::sole();
        $this->assertSame('Boulangerie du Plateau', $entreprise->nom);
        $this->assertSame('en_attente', $entreprise->statut);
        $this->assertSame('BUSINESS', $entreprise->abonnement_demande);
        $admin = Utilisateur::sole();
        $this->assertSame('premier@exemple.ci', $admin->email);
        $this->assertSame('en_attente', $admin->statut);

        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\InscriptionRecue::class, function ($mail) {
            $rendu = $mail->render();

            return $mail->hasTo('premier@exemple.ci') && $mail->viaGoogle
                && str_contains(mb_strtolower($rendu), 'en cours de validation') && ! str_contains($rendu, 'PENDING')
                && str_contains($rendu, 'Boulangerie du Plateau') && str_contains($rendu, 'Business, 3 mois');
        });
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\AlerteSuperadminCourriel::class,
            fn ($mail) => str_contains($mail->envelope()->subject, 'Boulangerie du Plateau')
                && str_contains($mail->render(), 'Business, 3 mois')
                && ! str_contains($mail->render(), 'PENDING'));
    }

    public function test_l_etape_du_nom_refuse_un_nom_deja_pris_et_les_conditions_non_acceptees(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        Entreprise::create(['nom' => 'Axenova']);
        $this->retourDeGoogle('second@exemple.ci', 'Yao Kouame');
        $this->get(route('auth.google.callback'));

        $this->post(route('inscription.google.entreprise.enregistrer'), ['nom_entreprise' => ' AXENOVA ', 'conditions' => '1'])
            ->assertSessionHasErrors('nom_entreprise');
        $this->post(route('inscription.google.entreprise.enregistrer'), ['nom_entreprise' => 'Quincaillerie Yao'])
            ->assertSessionHasErrors('conditions');

        $this->assertSame(1, Entreprise::count());
        \Illuminate\Support\Facades\Mail::assertNothingSent();
    }

    public function test_sans_retour_de_google_l_etape_du_nom_renvoie_a_l_inscription(): void
    {
        $this->get(route('inscription.google.entreprise'))->assertRedirect(route('inscription'));
        $this->post(route('inscription.google.entreprise.enregistrer'), ['nom_entreprise' => 'X', 'conditions' => '1'])
            ->assertRedirect(route('inscription'));
        $this->assertSame(0, Entreprise::count());
    }

    public function test_le_pack_est_obligatoire_et_le_nom_doit_preceder(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $this->retourDeGoogle('trois@exemple.ci', 'Ama Diallo');
        $this->get(route('auth.google.callback'));

        // Pas de nom encore : retour à l'étape 1.
        $this->get(route('inscription.google.pack'))->assertRedirect(route('inscription.google.entreprise'));

        $this->post(route('inscription.google.entreprise.enregistrer'), ['nom_entreprise' => 'Atelier Ama', 'conditions' => '1']);
        $this->post(route('inscription.google.pack.enregistrer'), ['offre' => ''])->assertSessionHasErrors('offre');

        $this->assertSame(0, Entreprise::count());
        \Illuminate\Support\Facades\Mail::assertNothingSent();
    }

    public function test_plusieurs_entreprises_au_nom_provisoire_coexistent(): void
    {
        // Les comptes Google créés avant cette étape gardent le nom provisoire.
        Entreprise::create(['nom' => Entreprise::NOM_PROVISOIRE]);
        Entreprise::create(['nom' => Entreprise::NOM_PROVISOIRE]);

        $this->assertSame(2, Entreprise::whereNull('nom_normalise')->where('nom', Entreprise::NOM_PROVISOIRE)->count());
    }

    public function test_le_courriel_d_ouverture_ne_montre_jamais_le_nom_provisoire(): void
    {
        $entreprise = Entreprise::create(['nom' => Entreprise::NOM_PROVISOIRE]);
        $admin = Utilisateur::create([
            'entreprise_id' => $entreprise->id, 'nom' => 'K', 'prenom' => 'Awa',
            'email' => 'awa@exemple.ci', 'password' => bcrypt('secret-de-test'),
            'role' => 'admin', 'statut' => 'actif',
        ]);
        $admin->forceFill(['avatar_path' => 'https://lh3.googleusercontent.com/a/exemple'])->save();

        $rendu = (new \App\Mail\CompteSelflowOuvert($admin, false))->render();
        $this->assertStringNotContainsString('PENDING', $rendu);
        $this->assertStringContainsString('Se connecter avec Google', $rendu);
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
