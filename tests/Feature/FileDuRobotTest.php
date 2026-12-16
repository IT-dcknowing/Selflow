<?php

namespace Tests\Feature;

use App\Modules\Admin\Services\FileDuRobotService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * 08/12/2026 : les relevés du portail passent en file, un par un, au lieu de
 * se disputer le navigateur et de renoncer au bout de 12 minutes.
 */
class FileDuRobotTest extends TestCase
{
    use RefreshDatabase;

    private string $verrou;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $base = rtrim((string) config('selflow.portail_fne.dossier_import', storage_path('app/portail-fne')), '/\\');
        @mkdir($base, 0775, true);
        $this->verrou = $base . '/navigateur.lock';
        @unlink($this->verrou);
    }

    protected function tearDown(): void
    {
        @unlink($this->verrou);
        parent::tearDown();
    }

    public function test_le_passage_met_chaque_releve_en_file_une_seule_fois(): void
    {
        FileDuRobotService::planifierLePassage(['1864699A', '2201234K']);
        FileDuRobotService::ajouter('1864699A');

        $this->assertCount(8, FileDuRobotService::file());
        $this->assertSame(['1864699A|fiche', '1864699A|ventes', '1864699A|achats', '1864699A|avoirs'], array_slice(FileDuRobotService::file(), 0, 4));
    }

    public function test_rien_ne_part_tant_que_le_navigateur_est_tenu(): void
    {
        FileDuRobotService::ajouter('1864699A');
        file_put_contents($this->verrou, json_encode(['pid' => getmypid(), 'script' => 'ventes']));

        $this->assertTrue(FileDuRobotService::navigateurOccupe());
        $this->assertNull(FileDuRobotService::avancer());
        $this->assertCount(4, FileDuRobotService::file(), 'La file attend : rien n\'est perdu.');
    }

    public function test_un_verrou_laisse_par_un_processus_mort_ne_bloque_pas(): void
    {
        file_put_contents($this->verrou, json_encode(['pid' => 999999, 'script' => 'achats']));

        $this->assertFalse(FileDuRobotService::navigateurOccupe());
    }
}
