<?php

namespace Tests\Feature;

use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * La page « Utilisateurs » du superadministrateur ne touche qu'aux comptes
 * d'entreprise (17/12/2026).
 *
 * Un superadministrateur qui n'avait que la gestion des entreprises pouvait y
 * donner le rôle superadmin et tous les droits, ou changer le mot de passe du
 * superadministrateur principal.
 */
class SuperadminPageUtilisateursTest extends TestCase
{
    use RefreshDatabase;

    private Utilisateur $gestionnaire;
    private Utilisateur $principal;
    private Utilisateur $caissier;

    protected function setUp(): void
    {
        parent::setUp();

        $entreprise = Entreprise::create(['nom' => 'Quincaillerie du plateau']);

        $this->principal = Utilisateur::create([
            'nom' => 'Plateforme', 'prenom' => 'Principal', 'email' => 'principal@selflow.ci',
            'password' => Hash::make('mot-de-passe-principal'), 'role' => 'superadmin', 'statut' => 'actif',
            'habilitations' => ['tableau_de_bord_superadmin', 'gestion_entreprises', 'administration_interne'],
        ]);
        $this->gestionnaire = Utilisateur::create([
            'nom' => 'Support', 'prenom' => 'S', 'email' => 'support@selflow.ci',
            'password' => Hash::make('secret-de-test'), 'role' => 'superadmin', 'statut' => 'actif',
            'habilitations' => ['tableau_de_bord_superadmin', 'gestion_entreprises'],
        ]);
        $this->caissier = Utilisateur::create([
            'nom' => 'Koné', 'prenom' => 'Awa', 'email' => 'awa@exemple.ci',
            'password' => Hash::make('secret-de-test'), 'role' => 'caissier', 'statut' => 'actif',
            'entreprise_id' => $entreprise->id,
        ]);
    }

    public function test_un_compte_superadmin_ne_se_modifie_pas_ici(): void
    {
        $ancien = $this->principal->password;

        $this->actingAs($this->gestionnaire)->put(route('superadmin.utilisateurs.modifier', $this->principal), [
            'role' => 'admin', 'statut' => 'inactif', 'password' => 'pris-par-le-support',
        ])->assertNotFound();

        $frais = $this->principal->fresh();
        $this->assertSame($ancien, $frais->password);
        $this->assertSame('superadmin', $frais->role);
        $this->assertSame('actif', $frais->statut);
    }

    public function test_personne_n_est_promu_superadmin_ici(): void
    {
        $this->actingAs($this->gestionnaire)->put(route('superadmin.utilisateurs.modifier', $this->caissier), [
            'role' => 'superadmin', 'statut' => 'actif',
            'habilitations' => ['gestion_entreprises', 'administration_interne', 'gestion_fne'],
        ])->assertSessionHasErrors('role');

        $this->assertSame('caissier', $this->caissier->fresh()->role);
    }

    public function test_la_liste_ne_montre_pas_les_comptes_de_la_plateforme(): void
    {
        $page = $this->actingAs($this->gestionnaire)->get(route('superadmin.utilisateurs'))->assertOk()->getContent();

        $this->assertStringContainsString('awa@exemple.ci', $page);
        $this->assertStringNotContainsString('principal@selflow.ci', $page);
    }

    public function test_un_compte_d_entreprise_se_modifie_toujours(): void
    {
        $this->actingAs($this->gestionnaire)->put(route('superadmin.utilisateurs.modifier', $this->caissier), [
            'role' => 'responsable_pdv', 'statut' => 'actif',
        ])->assertSessionHas('succes');

        $this->assertSame('responsable_pdv', $this->caissier->fresh()->role);
    }
}
