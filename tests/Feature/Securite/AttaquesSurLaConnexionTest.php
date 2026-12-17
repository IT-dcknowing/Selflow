<?php

namespace Tests\Feature\Securite;

use App\Modules\Admin\Modeles\JournalAudit;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Feature\Securite\Concerns\DeuxEntreprisesCompletes;
use Tests\TestCase;

/**
 * La porte d'entrée (17/12/2026) : connexion à l'écran et par l'API mobile,
 * jeton de l'application, réinitialisation du mot de passe.
 */
class AttaquesSurLaConnexionTest extends TestCase
{
    use RefreshDatabase;
    use DeuxEntreprisesCompletes;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Http::preventStrayRequests();
        Queue::fake();
        Mail::fake();
        $this->poserLesDeuxEntreprises();
        // Mot de passe connu du compte que l'on attaque.
        $this->moi['admin']->forceFill(['password' => Hash::make('Bon-mot-de-passe-1')])->save();
    }

    private function jeton(Utilisateur $compte, $echeance = null): string
    {
        $jeton = Str::random(80);
        $compte->forceFill(['jeton_api' => hash('sha256', $jeton), 'jeton_api_expire_le' => $echeance ?? now()->addDays(30)])->save();

        return $jeton;
    }

    // ── Session ─────────────────────────────────────────────────────────

    public function test_la_session_change_d_identifiant_a_la_connexion(): void
    {
        // Fixation de session : l'identifiant connu avant la connexion ne
        // doit plus valoir après.
        $this->get('/connexion')->assertOk();
        $avant = session()->getId();

        $this->post('/connexion', ['email' => $this->moi['admin']->email, 'password' => 'Bon-mot-de-passe-1'])->assertRedirect();

        $this->assertAuthenticatedAs($this->moi['admin']);
        $this->assertNotSame($avant, session()->getId());
    }

    // ── Force brute ─────────────────────────────────────────────────────

    public function test_apres_cinq_echecs_le_bon_mot_de_passe_ne_suffit_plus(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/connexion', ['email' => $this->moi['admin']->email, 'password' => 'faux-' . $i]);
        }

        $this->post('/connexion', ['email' => $this->moi['admin']->email, 'password' => 'Bon-mot-de-passe-1'])
            ->assertSessionHasErrors('connexion_erreur');
        $this->assertGuest();
    }

    public function test_l_api_mobile_bloque_apres_cinq_echecs(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/connexion', ['email' => $this->moi['admin']->email, 'password' => 'faux-' . $i])->assertStatus(401);
        }

        $this->postJson('/api/connexion', ['email' => $this->moi['admin']->email, 'password' => 'Bon-mot-de-passe-1'])->assertStatus(429);
        $this->assertNull($this->moi['admin']->fresh()->jeton_api);
    }

    public function test_un_meme_poste_qui_essaie_de_nombreuses_adresses_est_arrete(): void
    {
        // Un mot de passe courant essayé sur vingt comptes : chaque adresse
        // reste sous ses cinq essais, c'est le poste qui doit être arrêté.
        for ($i = 0; $i < 20; $i++) {
            $this->post('/connexion', ['email' => "inconnu{$i}@exemple.ci", 'password' => 'Motdepasse2026']);
        }

        $this->post('/connexion', ['email' => $this->moi['admin']->email, 'password' => 'Bon-mot-de-passe-1'])
            ->assertSessionHasErrors('connexion_erreur');
        $this->assertGuest();

        $this->postJson('/api/connexion', ['email' => $this->moi['admin']->email, 'password' => 'Bon-mot-de-passe-1'])->assertStatus(429);
    }

    public function test_un_autre_poste_n_est_pas_arrete_par_le_premier(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->post('/connexion', ['email' => "inconnu{$i}@exemple.ci", 'password' => 'Motdepasse2026']);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.20.30.40'])
            ->post('/connexion', ['email' => $this->moi['admin']->email, 'password' => 'Bon-mot-de-passe-1'])
            ->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($this->moi['admin']);
    }

    public function test_quelques_erreurs_de_frappe_n_empechent_pas_d_entrer(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->post('/connexion', ['email' => $this->moi['admin']->email, 'password' => 'presque-' . $i]);
        }

        $this->post('/connexion', ['email' => $this->moi['admin']->email, 'password' => 'Bon-mot-de-passe-1'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($this->moi['admin']);
    }

    // ── Jeton de l'application mobile ───────────────────────────────────

    public function test_un_jeton_expire_est_refuse_et_efface(): void
    {
        $jeton = $this->jeton($this->moi['admin'], now()->subMinute());

        $this->withToken($jeton)->getJson('/api/admin/points-de-vente')->assertUnauthorized();
        $this->assertNull($this->moi['admin']->fresh()->jeton_api);
    }

    public function test_un_jeton_rendu_a_la_deconnexion_ne_sert_plus(): void
    {
        $jeton = $this->jeton($this->moi['admin']);
        $this->withToken($jeton)->getJson('/api/admin/points-de-vente')->assertOk();

        $this->withToken($jeton)->postJson('/api/deconnexion')->assertOk();
        app('auth')->forgetGuards();

        $this->withToken($jeton)->getJson('/api/admin/points-de-vente')->assertUnauthorized();
    }

    public function test_le_jeton_d_un_compte_suspendu_ne_sert_plus(): void
    {
        $jeton = $this->jeton($this->moi['caissier']);
        $this->moi['caissier']->forceFill(['statut' => 'inactif'])->save();

        $this->withToken($jeton)->getJson('/api/admin/points-de-vente')->assertUnauthorized();
    }

    public function test_un_jeton_qui_n_est_pas_un_jeton_bearer_est_refuse(): void
    {
        $this->getJson('/api/admin/points-de-vente', ['Authorization' => 'Basic ' . base64_encode('a:b')])->assertUnauthorized();
        $this->getJson('/api/admin/points-de-vente?api_token=' . hash('sha256', 'x'))->assertUnauthorized();
        // L'empreinte stockée en base n'ouvre rien : il faut le jeton lui-même.
        $jeton = $this->jeton($this->moi['admin']);
        $this->withToken(hash('sha256', $jeton))->getJson('/api/admin/points-de-vente')->assertUnauthorized();
    }

    // ── Mot de passe repris ─────────────────────────────────────────────

    public function test_la_reinitialisation_ferme_le_jeton_mobile_et_le_souvenir(): void
    {
        $compte = $this->moi['admin'];
        $jeton = $this->jeton($compte);
        $compte->forceFill(['remember_token' => 'souvenir-de-l-intrus'])->save();
        DB::table('password_reset_tokens')->insert(['email' => $compte->email, 'token' => Hash::make('lien-recu'), 'created_at' => now()]);

        $this->post('/mot-de-passe/reinitialiser', [
            'token' => 'lien-recu', 'email' => $compte->email,
            'password' => 'Nouveau-secret-2026', 'password_confirmation' => 'Nouveau-secret-2026',
        ])->assertRedirect(route('connexion'));

        $this->assertTrue(Hash::check('Nouveau-secret-2026', $compte->fresh()->password));
        $this->assertNull($compte->fresh()->jeton_api);
        $this->assertNotSame('souvenir-de-l-intrus', $compte->fresh()->remember_token);
        $this->withToken($jeton)->getJson('/api/admin/points-de-vente')->assertUnauthorized();
    }

    public function test_un_lien_de_reinitialisation_invente_ne_change_rien(): void
    {
        $compte = $this->moi['admin'];
        DB::table('password_reset_tokens')->insert(['email' => $compte->email, 'token' => Hash::make('lien-recu'), 'created_at' => now()]);

        $this->post('/mot-de-passe/reinitialiser', [
            'token' => 'lien-devine', 'email' => $compte->email,
            'password' => 'Pirate-2026-xx', 'password_confirmation' => 'Pirate-2026-xx',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('Bon-mot-de-passe-1', $compte->fresh()->password));
    }

    public function test_un_mot_de_passe_redonne_par_l_administrateur_ferme_le_jeton_du_membre(): void
    {
        $membre = $this->moi['caissier'];
        $jeton = $this->jeton($membre);

        $this->connecter($this->moi['admin'])
            ->put(route('admin.personnel.modifier', $membre), [
                'nom' => $membre->nom, 'prenom' => $membre->prenom, 'email' => $membre->email,
                'password' => 'Redonne-2026', 'role' => 'caissier', 'point_de_vente_id' => $this->moi['site']->id,
                'habilitations' => $membre->habilitations,
            ])->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('Redonne-2026', $membre->fresh()->password));
        $this->assertNull($membre->fresh()->jeton_api);
        app('auth')->forgetGuards();
        $this->withToken($jeton)->getJson('/api/admin/points-de-vente')->assertUnauthorized();
    }

    public function test_le_journal_ne_garde_aucune_empreinte_de_mot_de_passe(): void
    {
        $membre = $this->moi['caissier'];

        $this->connecter($this->moi['admin'])
            ->put(route('admin.personnel.modifier', $membre), [
                'nom' => $membre->nom, 'prenom' => $membre->prenom, 'email' => $membre->email,
                'password' => 'Redonne-2026', 'role' => 'caissier', 'point_de_vente_id' => $this->moi['site']->id,
            ])->assertSessionHasNoErrors();

        $ligne = JournalAudit::where('action', 'modification_personnel')->latest('id')->firstOrFail();
        $brut = (string) DB::table('journal_audit')->where('id', $ligne->id)->value('ancienne_valeur')
            . (string) DB::table('journal_audit')->where('id', $ligne->id)->value('nouvelle_valeur');
        $this->assertStringNotContainsString('$2y$', $brut, 'Aucune empreinte de mot de passe au journal.');
        $this->assertSame('(masqué)', $ligne->nouvelle_valeur['password'] ?? null, 'Le journal garde que le mot de passe a changé.');
        $this->assertSame($membre->nom, $ligne->nouvelle_valeur['nom'] ?? null, 'Le reste du journal est intact.');
    }
}
