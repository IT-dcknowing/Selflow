<?php

namespace Tests\Feature;

use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\JournalAudit;
use App\Modules\Admin\Modeles\PointDeVente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * 17/12/2026 : le client parle d'« EDEN 1 », renommé depuis. La recherche
 * le retrouve par la ville et par le journal, sans rien écrire.
 */
class ChercherPointDeVenteTest extends TestCase
{
    use RefreshDatabase;

    public function test_retrouve_un_point_de_vente_renomme_sans_rien_ecrire(): void
    {
        $e = Entreprise::create(['nom' => 'GLOIRE DISTRIBUSTION SARL 2', 'modules_actifs' => ['principal']]);
        $abengourou = PointDeVente::create(['entreprise_id' => $e->id, 'nom' => 'ABENGOUROU', 'ville' => 'Eden', 'commune' => 'EDEN 1']);
        PointDeVente::create(['entreprise_id' => $e->id, 'nom' => 'MBATTO', 'ville' => 'Mbatto', 'commune' => 'Centre']);
        JournalAudit::create([
            'entreprise_id' => $e->id, 'action' => 'modification', 'entite' => 'PointDeVente', 'entite_id' => $abengourou->id,
            'ancienne_valeur' => ['nom' => 'Eden-1'], 'nouvelle_valeur' => ['nom' => 'ABENGOUROU'], 'description' => 'Point de vente modifié',
        ]);
        $avant = PointDeVente::orderBy('id')->get()->toArray();

        $code = Artisan::call('selflow:chercher-point-de-vente', ['nom' => 'EDEN 1', '--entreprise' => (string) $e->id]);
        $sortie = Artisan::output();

        $this->assertSame(0, $code);
        $this->assertStringContainsString('lecture seule', $sortie);
        // Retrouvé par la commune, et par le renommage au journal.
        $this->assertMatchesRegularExpression('/ABENGOUROU\s*\|\s*Eden\s*\|\s*EDEN 1\s*\|\s*commune/', $sortie);
        $this->assertMatchesRegularExpression('/Eden-1\s*\|\s*ABENGOUROU/', $sortie);
        $this->assertStringContainsString('MBATTO', $sortie);

        $this->assertSame($avant, PointDeVente::orderBy('id')->get()->toArray());
    }

    public function test_nom_absent_partout(): void
    {
        $this->artisan('selflow:chercher-point-de-vente', ['nom' => 'NULLE PART'])
            ->assertSuccessful()
            ->expectsOutputToContain('Aucun.');
    }
}
