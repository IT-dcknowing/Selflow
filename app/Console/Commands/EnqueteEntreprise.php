<?php

namespace App\Console\Commands;

use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\JournalAudit;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * « L'entreprise a disparu, ses produits aussi » (14/12/2026, HEIBN).
 *
 * Retrouve une entreprise par son nom, son numéro ou l'adresse d'un de ses
 * comptes — corbeille comprise — et dit ce qui lui est arrivé : mise en
 * corbeille (qui, quand), purge des données de test, nettoyage, effacement.
 * Ne modifie rien.
 *
 *     php artisan selflow:enquete-entreprise HEIBN
 *     php artisan selflow:enquete-entreprise 28
 *     php artisan selflow:enquete-entreprise nguessan@achillekoffi.com
 */
class EnqueteEntreprise extends Command
{
    protected $signature = 'selflow:enquete-entreprise {recherche : nom, numéro ou adresse d\'un compte}';

    protected $description = 'Retrouve une entreprise (corbeille comprise) et dit ce qui lui est arrivé, sans rien modifier.';

    public function handle(): int
    {
        $r = trim((string) $this->argument('recherche'));
        $ids = collect();

        if (ctype_digit($r)) {
            $ids->push((int) $r);
        } elseif (str_contains($r, '@')) {
            $u = Utilisateur::query()->whereRaw('LOWER(email) = ?', [mb_strtolower($r)])
                ->when(Schema::hasColumn('utilisateurs', 'email_avant_corbeille'), fn ($q) => $q->orWhereRaw('LOWER(email_avant_corbeille) = ?', [mb_strtolower($r)]))
                ->first();
            $this->line($u ? "Compte #{$u->id} {$u->email} — entreprise #{$u->entreprise_id}, statut {$u->statut}" : 'Aucun compte avec cette adresse (même avant corbeille).');
            if ($u?->entreprise_id) {
                $ids->push((int) $u->entreprise_id);
            }
        } else {
            $ids = $ids->merge(Entreprise::withoutGlobalScopes()->where('nom', 'like', '%' . $r . '%')->pluck('id'));
        }

        // Une entreprise effacée laisse ses traces au journal d'audit.
        if (! ctype_digit($r) && ! str_contains($r, '@')) {
            $ids = $ids->merge(JournalAudit::where('entite', 'Entreprise')->where(function ($q) use ($r) {
                $q->where('nouvelle_valeur', 'like', '%' . $r . '%')->orWhere('ancienne_valeur', 'like', '%' . $r . '%')->orWhere('description', 'like', '%' . $r . '%');
            })->pluck('entite_id'));
        }
        $ids = $ids->filter()->unique()->values();

        if ($ids->isEmpty()) {
            $this->warn("Aucune entreprise ni trace pour « {$r} ». Essayez avec l'adresse d'un de ses comptes, ou son numéro.");

            return self::SUCCESS;
        }

        foreach ($ids as $id) {
            $this->rapport((int) $id);
        }

        return self::SUCCESS;
    }

    private function rapport(int $id): void
    {
        $this->newLine();
        $e = Entreprise::withoutGlobalScopes()->find($id);
        if (! $e) {
            $this->error("Entreprise #{$id} : EFFACÉE DÉFINITIVEMENT (n'existe plus en base).");
        } else {
            $par = $e->corbeille_par ? Utilisateur::find($e->corbeille_par) : null;
            $this->table(['', ''], [
                ['Entreprise', "#{$e->id} {$e->nom}"],
                ['Statut', $e->statut ?? '—'],
                ['Renommages', JournalAudit::where('action', 'modification_entreprise')->where('entite_id', $id)
                    ->where(fn ($q) => $q->where('description', 'like', '%nom : %')->orWhere('nouvelle_valeur', 'like', '%nom : %'))
                    ->orderBy('created_at')->get()
                    ->map(fn ($a) => $a->created_at?->format('d/m/Y H:i') . ' par ' . (optional(Utilisateur::find($a->utilisateur_id))->email ?? '#' . $a->utilisateur_id)
                        . ' — ' . (preg_match('/nom : ([^;]+)/u', (string) ($a->description ?? ($a->nouvelle_valeur['description'] ?? '')), $m) ? trim($m[1]) : '?'))
                    ->implode("\n") ?: 'aucun'],
                ['Corbeille', $e->corbeille_le ? 'OUI — depuis le ' . $e->corbeille_le->format('d/m/Y H:i') . ' par ' . ($par?->email ?? '#' . $e->corbeille_par)
                    . ' (effacement définitif dans ' . $e->joursAvantEffacement() . ' jour(s))' : 'non'],
                ['Créée le', $e->created_at?->format('d/m/Y H:i') ?? '—'],
                ['Comptes', Utilisateur::where('entreprise_id', $id)->count() . ' (' . Utilisateur::where('entreprise_id', $id)->where('statut', 'actif')->count() . ' actifs)'],
                ['Points de vente', DB::table('points_de_vente')->where('entreprise_id', $id)->pluck('nom')->implode(', ') ?: 'aucun'],
                ['Produits', DB::table('produits')->where('entreprise_id', $id)->count() . ' (dont archivés : ' . DB::table('produits')->where('entreprise_id', $id)->where('statut', 'archive')->count() . ')'],
                ['Ventes / achats', $this->pieces('ventes', $id) . ' / ' . $this->pieces('achats', $id)],
                ['Mouvements de stock', $this->pieces('mouvements_stock', $id)],
            ]);
        }

        $actions = JournalAudit::where(function ($q) use ($id) {
            $q->where(fn ($w) => $w->where('entite', 'Entreprise')->where('entite_id', $id))
              ->orWhere(fn ($w) => $w->where('entreprise_id', $id)->where(fn ($a) => $a->where('action', 'like', '%purge%')
                  ->orWhere('action', 'like', '%corbeille%')->orWhere('action', 'like', '%suppression%')->orWhere('action', 'like', '%nettoyage%')));
        })->orderByDesc('created_at')->limit(30)->get();

        $this->line('Journal d\'audit (le plus récent d\'abord) :');
        $this->table(['Date', 'Action', 'Par', 'Détail'], $actions->map(fn ($a) => [
            $a->created_at?->format('d/m/Y H:i'), $a->action,
            optional(Utilisateur::find($a->utilisateur_id))->email ?? ('#' . $a->utilisateur_id),
            mb_strimwidth(json_encode($a->nouvelle_valeur ?? $a->description, JSON_UNESCAPED_UNICODE), 0, 90, '…'),
        ])->all() ?: [['—', 'aucune action notée', '', '']]);

        $journal = storage_path('logs/laravel.log');
        if (is_readable($journal)) {
            $motif = "entreprise #{$id}";
            $traces = collect(preg_split('/\R/', (string) shell_exec('grep -a -i ' . escapeshellarg($motif) . ' ' . escapeshellarg($journal)
                . ' | grep -a -i "purg\|corbeille\|supprim\|effac\|nettoy" | tail -n 10')))->filter()->values();
            $this->line($traces->isEmpty() ? 'Journal applicatif : aucune purge, corbeille ou suppression notée.' : "Journal applicatif :\n" . $traces->implode("\n"));
        }
    }

    private function pieces(string $table, int $id): int
    {
        if (! Schema::hasTable($table)) {
            return 0;
        }

        return DB::table($table)->whereIn('point_de_vente_id', DB::table('points_de_vente')->where('entreprise_id', $id)->pluck('id'))->count();
    }
}
