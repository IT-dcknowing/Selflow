<?php

namespace App\Console\Commands;

use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\PointDeVente;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Retrouver un point de vente sous un ancien nom (17/12/2026).
 *
 * Le client parle d'« EDEN 1 » alors que l'entreprise n'a plus de point de
 * vente à ce nom : il a été renommé. La commande cherche le nom partout où il
 * peut être resté (nom, ville, commune, responsable du point de vente, journal
 * d'audit), et peut montrer les points de vente d'une entreprise avec leur
 * activité. Lecture seule : elle n'écrit rien.
 */
class ChercherPointDeVente extends Command
{
    protected $signature = 'selflow:chercher-point-de-vente
        {nom : Nom (ou ancien nom) du point de vente, par exemple "EDEN 1"}
        {--entreprise= : Identifiant de l\'entreprise dont on montre aussi tous les points de vente}';

    protected $description = 'Retrouve un point de vente par son nom ou un ancien nom (lecture seule)';

    public function handle(): int
    {
        $nom = trim((string) $this->argument('nom'));
        if ($nom === '') {
            $this->error('Précisez le nom cherché.');

            return self::FAILURE;
        }

        $this->line("Recherche de « {$nom} » — lecture seule, rien n'est modifié.");
        $this->newLine();

        $this->pointsDeVenteRessemblants($nom);
        $this->journal($nom);

        $entrepriseId = $this->option('entreprise');
        if ($entrepriseId !== null && $entrepriseId !== '') {
            $this->pointsDeVenteDeLEntreprise((int) $entrepriseId);
        }

        return self::SUCCESS;
    }

    private static function normal(?string $texte): string
    {
        // EDEN 1, Eden-1, ÉDEN1 : même nom. Lettres doublées ramenées à une.
        $t = preg_replace('/[^a-z0-9]/', '', mb_strtolower(Str::ascii((string) $texte)));

        return preg_replace('/(.)\1+/', '$1', $t);
    }

    private function pointsDeVenteRessemblants(string $nom): void
    {
        $cle = self::normal($nom);
        $champs = array_values(array_filter(['nom', 'ville', 'commune', 'responsable'], fn ($c) => Schema::hasColumn('points_de_vente', $c)));

        $trouves = PointDeVente::query()->orderBy('entreprise_id')->orderBy('id')->get()
            ->map(function ($site) use ($champs, $cle) {
                $ou = collect($champs)->filter(fn ($c) => $cle !== '' && str_contains(self::normal($site->{$c}), $cle))->values();

                return $ou->isEmpty() ? null : [$site, $ou->implode(', ')];
            })->filter()->values();

        $this->info('1. Points de vente dont le nom, la ville, la commune ou le responsable contient ce nom');
        if ($trouves->isEmpty()) {
            $this->line('   Aucun.');
            $this->newLine();

            return;
        }

        $noms = Entreprise::whereIn('id', $trouves->map(fn ($t) => $t[0]->entreprise_id)->unique())->pluck('nom', 'id');
        $this->table(
            ['Id entreprise', 'Entreprise', 'Id point de vente', 'Point de vente', 'Ville', 'Commune', 'Trouvé dans'],
            $trouves->map(fn ($t) => [
                $t[0]->entreprise_id, $noms[$t[0]->entreprise_id] ?? '?', $t[0]->id, $t[0]->nom,
                $t[0]->ville, $t[0]->commune, $t[1],
            ])->all()
        );
        $this->newLine();
    }

    private function journal(string $nom): void
    {
        $this->info('2. Journal d\'audit : lignes qui citent ce nom (renommage, création, suppression…)');
        if (! Schema::hasTable('journal_audit')) {
            $this->line('   Pas de journal d\'audit sur cette base.');
            $this->newLine();

            return;
        }

        // Le LIKE dégrossit, la comparaison normalisée tranche (accents, casse).
        $mots = preg_split('/[^\p{L}\p{N}]+/u', $nom, -1, PREG_SPLIT_NO_EMPTY);
        $premier = $mots[0] ?? $nom;
        $cle = self::normal($nom);

        $lignes = DB::table('journal_audit')
            ->where(function ($q) use ($premier) {
                foreach (['ancienne_valeur', 'nouvelle_valeur', 'description'] as $c) {
                    $q->orWhere($c, 'like', '%'.$premier.'%');
                }
            })
            ->orderBy('created_at')
            ->limit(500)
            ->get()
            ->filter(fn ($l) => str_contains(self::normal(($l->ancienne_valeur ?? '').' '.($l->nouvelle_valeur ?? '').' '.($l->description ?? '')), $cle))
            ->values();

        if ($lignes->isEmpty()) {
            $this->line('   Aucune ligne.');
            $this->newLine();

            return;
        }

        $nomDans = function (?string $json) {
            $v = json_decode((string) $json, true);

            return is_array($v) ? (string) ($v['nom'] ?? '') : '';
        };

        $this->table(
            ['Date', 'Id entreprise', 'Action', 'Entité', 'Id entité', 'Ancien nom', 'Nouveau nom', 'Description'],
            $lignes->map(fn ($l) => [
                $l->created_at, $l->entreprise_id, $l->action, $l->entite, $l->entite_id,
                $nomDans($l->ancienne_valeur), $nomDans($l->nouvelle_valeur),
                Str::limit((string) $l->description, 70),
            ])->all()
        );
        $this->newLine();
    }

    private function pointsDeVenteDeLEntreprise(int $entrepriseId): void
    {
        $entreprise = Entreprise::find($entrepriseId);
        if (! $entreprise) {
            $this->error("Aucune entreprise #{$entrepriseId}.");

            return;
        }

        $this->info("3. Tous les points de vente de l'entreprise #{$entreprise->id} {$entreprise->nom}");

        $sites = PointDeVente::where('entreprise_id', $entreprise->id)->orderBy('id')->get();
        if ($sites->isEmpty()) {
            $this->line('   Aucun.');

            return;
        }

        $mouvements = Schema::hasTable('mouvements_stock') ? 'mouvements_stock' : null;

        $this->table(
            ['Id', 'Point de vente', 'Ville', 'Commune', 'Statut', 'Créé le', 'Modifié le', 'Fiches de stock', 'Mouvements', 'Dernier mouvement'],
            $sites->map(function ($s) use ($mouvements) {
                $fiches = DB::table('stocks')->where('point_de_vente_id', $s->id)->count();
                $nb = $mouvements ? DB::table($mouvements)->where('point_de_vente_id', $s->id)->count() : '-';
                $dernier = $mouvements ? DB::table($mouvements)->where('point_de_vente_id', $s->id)->max('created_at') : '-';

                return [$s->id, $s->nom, $s->ville, $s->commune, $s->statut, $s->created_at, $s->updated_at, $fiches, $nb, $dernier ?? '-'];
            })->all()
        );
    }
}
