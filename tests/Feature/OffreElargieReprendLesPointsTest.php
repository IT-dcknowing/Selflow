<?php

namespace Tests\Feature;

use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Admin\Modeles\PortailFneImport;
use App\Modules\Admin\Modeles\PortailFnePointFacturation;
use App\Modules\Admin\Regles\Abonnements;
use App\Modules\Admin\Services\PointsDeVentePortailService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 08/12/2026 (propriétaire) : une entreprise Business (3 points de vente)
 * déclare 5 points au portail ; le robot n'en crée que 3. Passée à une offre
 * supérieure, elle reçoit aussitôt les 2 manquants, sans attendre de relevé.
 */
class OffreElargieReprendLesPointsTest extends TestCase
{
    use RefreshDatabase;

    public function test_l_offre_superieure_cree_les_points_de_vente_manquants(): void
    {
        $e = Entreprise::create(['nom' => 'Cinq Sites SARL', 'ncc' => '2209999K', 'modules_actifs' => ['principal', 'ventes'],
            'quota_points_de_vente' => 3, 'plan_abonnement' => Abonnements::BUSINESS]);
        $import = PortailFneImport::create(['entreprise_id' => $e->id, 'login' => '2209999K', 'date_scraping' => '2026-12-08', 'type' => 'points',
            'fichier_nom' => '2209999K_20261208.xlsx', 'fichier_empreinte' => hash('sha256', 'cinq'), 'statut' => 'importe']);
        foreach (['SIEGE', 'YOPOUGON', 'COCODY', 'MARCORY', 'ABOBO'] as $i => $nom) {
            PortailFnePointFacturation::create(['import_id' => $import->id, 'entreprise_id' => $e->id, 'login' => '2209999K', 'date_scraping' => '2026-12-08',
                'nom' => $nom, 'outil' => 'Application FNE', 'statut' => '1', 'etablissement_id' => 'ETAB-1', 'cree_a' => '2026-07-30 10:38:4' . $i]);
        }

        app(PointsDeVentePortailService::class)->importer($e);
        $this->assertSame(3, PointDeVente::where('entreprise_id', $e->id)->count(), 'Business : 3 points.');

        Abonnements::appliquer($e->fresh(), Abonnements::PREMIUM);

        $this->assertSame(5, PointDeVente::where('entreprise_id', $e->id)->count(), 'Offre supérieure : les 2 points manquants sont créés.');
        $this->assertTrue(PointDeVente::where('entreprise_id', $e->id)->where('nom', 'ABOBO')->exists());
    }
}
