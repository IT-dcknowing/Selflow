<?php

namespace Tests\Feature;

use App\Mail\CompteSelflowOuvert;
use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Authentification\Controleurs\DefinitionMotDePasseControleur;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Le courriel d'ouverture d'un compte créé par un tiers (18/12/2026) :
 * un bouton « Définir mon mot de passe », jamais « celui que vous a remis la
 * personne qui a créé votre compte ». Le lien ne sert qu'une fois.
 */
class DefinitionMotDePasseTest extends TestCase
{
    use RefreshDatabase;

    private function compte(bool $doitChanger = true): Utilisateur
    {
        $entreprise = Entreprise::create(['nom' => 'Quincaillerie du Plateau']);
        $u = Utilisateur::create([
            'entreprise_id' => $entreprise->id, 'nom' => 'Kone', 'prenom' => 'Awa',
            'email' => 'awa@quincaillerie.ci', 'password' => bcrypt('provisoire-123'),
            'role' => 'admin', 'statut' => 'actif',
        ]);
        $u->forceFill(['doit_changer_password' => $doitChanger])->save();

        return $u;
    }

    private function relatif(string $lien): string
    {
        return (string) preg_replace('#^https?://[^/]+#', '', $lien);
    }

    public function test_le_courriel_d_un_compte_cree_par_un_tiers_propose_de_definir_son_mot_de_passe(): void
    {
        $rendu = (new CompteSelflowOuvert($this->compte(), true))->render();

        $this->assertStringContainsString('Définir mon mot de passe', $rendu);
        $this->assertStringContainsString('/compte/mot-de-passe/', $rendu);
        $this->assertStringNotContainsString('remis', $rendu);
        $this->assertStringNotContainsString('la personne qui a créé', $rendu);
        $this->assertStringNotContainsString('provisoire-123', $rendu);
        $this->assertSame(1, substr_count($rendu, 'Quincaillerie du Plateau'));
    }

    public function test_le_courriel_d_une_inscription_validee_rappelle_le_mot_de_passe_choisi(): void
    {
        $rendu = (new CompteSelflowOuvert($this->compte(false), false))->render();

        $this->assertStringContainsString('Celui choisi lors de votre inscription', $rendu);
        $this->assertStringNotContainsString('Définir mon mot de passe', $rendu);
    }

    public function test_le_lien_permet_de_choisir_son_mot_de_passe_une_seule_fois(): void
    {
        $u = $this->compte();
        $lien = $this->relatif(DefinitionMotDePasseControleur::lien($u));

        $this->get($lien)->assertOk()->assertSee('Définir votre mot de passe');

        $this->post($lien, ['password' => 'mon-secret-1', 'password_confirmation' => 'mon-secret-1'])
            ->assertRedirect(route('connexion'));

        $u->refresh();
        $this->assertTrue(Hash::check('mon-secret-1', $u->password));
        $this->assertFalse((bool) $u->doit_changer_password);

        // Déjà servi : le mot de passe a changé, l'empreinte ne correspond plus.
        $this->get($lien)->assertRedirect(route('password.request'));
        $this->post($lien, ['password' => 'autre-secret', 'password_confirmation' => 'autre-secret'])
            ->assertRedirect(route('password.request'));
        $this->assertTrue(Hash::check('mon-secret-1', $u->fresh()->password));
    }

    public function test_un_lien_altere_ou_expire_est_refuse(): void
    {
        $u = $this->compte();
        $lien = $this->relatif(DefinitionMotDePasseControleur::lien($u));

        $this->get($lien . 'x')->assertRedirect(route('password.request'));

        $this->travel(DefinitionMotDePasseControleur::VALIDITE_JOURS + 1)->days();
        $this->get($lien)->assertRedirect(route('password.request'));
    }
}
