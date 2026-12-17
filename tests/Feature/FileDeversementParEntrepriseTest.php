<?php

namespace Tests\Feature;

use App\Jobs\DeverserOperationComptaflow;
use App\Jobs\MettreEnFileDeversementComptaflow;
use App\Jobs\NormaliserFactureFne;
use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\Operation;
use App\Modules\Admin\Services\DeversementHistoriqueService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ANO-SF-04 (cahier de tests du 17/12/2026) : « tâche en attente depuis
 * 42048 min ». L'âge de la file se lisait sur toute la table `jobs`, toutes
 * entreprises et tous types de tâches confondus.
 */
class FileDeversementParEntrepriseTest extends TestCase
{
    use RefreshDatabase;

    private Entreprise $mienne;
    private Entreprise $autre;

    protected function setUp(): void
    {
        parent::setUp();
        config(['queue.default' => 'database']);
        $this->mienne = Entreprise::create(['nom' => 'MIENNE']);
        $this->autre = Entreprise::create(['nom' => 'AUTRE']);
    }

    private function operation(Entreprise $entreprise): Operation
    {
        return Operation::forceCreate(['entreprise_id' => $entreprise->id, 'date_operation' => now()->toDateString(),
            'type_operation' => 'OD', 'code_journal' => 'OD', 'numero_saisie' => 'OD-' . uniqid()]);
    }

    /** La dernière tâche ajoutée à la file, vieillie de `$minutes`. */
    private function vieillir(int $minutes): void
    {
        $id = DB::table('jobs')->max('id');
        DB::table('jobs')->where('id', $id)->update([
            'created_at' => now()->subMinutes($minutes)->timestamp,
            'available_at' => now()->subMinutes($minutes)->timestamp,
        ]);
    }

    public function test_les_taches_d_une_autre_entreprise_ou_d_un_autre_type_ne_comptent_pas(): void
    {
        // Une tâche FNE oubliée depuis un mois, et un déversement d'une autre
        // entreprise vieux de trois semaines : rien de cela n'est à « nous ».
        DB::table('jobs')->insert(['queue' => 'default', 'attempts' => 0,
            'payload' => json_encode(['displayName' => NormaliserFactureFne::class, 'data' => ['command' => 'x']]),
            'available_at' => now()->subMinutes(42048)->timestamp, 'created_at' => now()->subMinutes(42048)->timestamp]);
        MettreEnFileDeversementComptaflow::dispatch($this->autre->id);
        $this->vieillir(30000);
        DeverserOperationComptaflow::dispatch($this->operation($this->autre)->id);
        $this->vieillir(20000);

        $etat = DeversementHistoriqueService::etatDeLaFile($this->mienne);
        $this->assertSame(0, $etat['en_attente']);
        $this->assertNull($etat['plus_ancienne_minutes']);
        $this->assertFalse($etat['bloquee']);

        // Ses propres tâches : l'âge est celui de la plus ancienne des siennes.
        DeverserOperationComptaflow::dispatch($this->operation($this->mienne)->id);
        $this->vieillir(12);
        MettreEnFileDeversementComptaflow::dispatch($this->mienne->id);
        $this->vieillir(3);

        $etat = DeversementHistoriqueService::etatDeLaFile($this->mienne);
        $this->assertSame(2, $etat['en_attente']);
        $this->assertSame(12, $etat['plus_ancienne_minutes']);
        $this->assertTrue($etat['bloquee']);

        // L'autre entreprise voit les siennes, pas les nôtres.
        $autre = DeversementHistoriqueService::etatDeLaFile($this->autre);
        $this->assertSame(2, $autre['en_attente']);
        $this->assertSame(30000, $autre['plus_ancienne_minutes']);

        // Rien n'a été retiré de la file.
        $this->assertSame(5, DB::table('jobs')->count());
    }

    public function test_l_etat_du_deversement_ne_montre_plus_l_age_d_une_tache_etrangere(): void
    {
        DB::table('jobs')->insert(['queue' => 'default', 'attempts' => 0,
            'payload' => json_encode(['displayName' => NormaliserFactureFne::class, 'data' => ['command' => 'x']]),
            'available_at' => now()->subMinutes(42048)->timestamp, 'created_at' => now()->subMinutes(42048)->timestamp]);

        $file = DeversementHistoriqueService::etat($this->mienne)['file'];
        $this->assertFalse($file['bloquee']);
        $this->assertNull($file['plus_ancienne_minutes']);
    }
}
