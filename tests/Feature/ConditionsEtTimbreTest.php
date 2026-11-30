<?php

namespace Tests\Feature;

use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\JournalAudit;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Authentification\Modeles\Utilisateur;
use App\Support\Conditions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 30/11/2026 (propriétaire) : conditions acceptées par tous avant d'accéder ;
 * le timbre de quittance toujours actif.
 */
class ConditionsEtTimbreTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): Utilisateur
    {
        $e = Entreprise::create(['nom' => 'Conditions SARL', 'modules_actifs' => ['principal', 'ventes']]);
        $site = PointDeVente::create(['entreprise_id' => $e->id, 'nom' => 'S', 'ville' => 'Abidjan', 'commune' => 'P']);

        return Utilisateur::create(['nom' => 'A', 'prenom' => 'B', 'email' => 'cond@exemple.ci', 'password' => bcrypt('x-secret'),
            'role' => 'admin', 'statut' => 'actif', 'entreprise_id' => $e->id, 'point_de_vente_id' => $site->id]);
    }

    public function test_les_conditions_mises_a_jour_sont_annoncees_par_un_message_sans_bloquer(): void
    {
        config(['selflow.conditions_obligatoires' => true]);
        $admin = $this->admin();

        // 30/11/2026 : plus de page à part ; un message dans l'application.
        $this->actingAs($admin)->get(route('admin.ventes.nouvelle'))->assertOk()
            ->assertSee("Nos conditions d'utilisation ont été mises à jour", false);

        $this->post(route('conditions.accepter'), ['accepte' => '1'])->assertRedirect();
        $this->assertSame(Conditions::VERSION, $admin->fresh()->conditions_version);
        $this->assertTrue(JournalAudit::where('action', 'acceptation_conditions')->where('utilisateur_id', $admin->id)->exists());

        $this->actingAs($admin->fresh())->get(route('admin.ventes.nouvelle'))->assertOk()
            ->assertDontSee("Nos conditions d'utilisation ont été mises à jour", false);
    }

    public function test_le_timbre_suit_la_normalisation_activee(): void
    {
        $e = Entreprise::create(['nom' => 'Timbre SARL']);
        $this->assertFalse((bool) $e->fresh()->timbre_quittance, 'Sans normalisation : décoché par défaut.');

        $acces = \App\Modules\Admin\Modeles\FneCredential::create(['entreprise_id' => $e->id, 'ncc_associe' => '2196217J', 'telechargement_actif' => true]);
        $this->assertFalse((bool) $e->fresh()->timbre_quittance, 'Des accès au portail ne suffisent pas.');

        $acces->update(['cle_test' => 'cle-de-test']);
        $this->assertTrue((bool) $e->fresh()->timbre_quittance, 'La normalisation activée active le timbre.');

        $import = \App\Modules\Admin\Modeles\PortailFneImport::create(['entreprise_id' => $e->id, 'login' => '2196217J', 'date_scraping' => now()->toDateString(),
            'type' => \App\Modules\Admin\Modeles\PortailFneImport::TYPE_FICHE, 'fichier_nom' => 'f.json', 'fichier_empreinte' => 'x', 'statut' => 'importe']);
        \App\Modules\Admin\Modeles\PortailFneFiche::forceCreate(['import_id' => $import->id, 'entreprise_id' => $e->id, 'login' => '2196217J',
            'date_scraping' => now()->toDateString(), 'timbre_quittance' => false, 'telephone' => '0102030405']);

        \App\Modules\Admin\Services\SynchronisationPortailFneService::reprendre($e->fresh());
        $this->assertTrue((bool) $e->fresh()->timbre_quittance, 'Décoché au portail, il reste actif quand la normalisation est activée.');
        $this->assertSame('0102030405', $e->fresh()->telephone);
    }
}
