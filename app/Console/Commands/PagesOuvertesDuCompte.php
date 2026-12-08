<?php

namespace App\Console\Commands;

use App\Modules\Authentification\Modeles\Utilisateur;
use App\Modules\Authentification\Regles\Habilitations;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Route;

/**
 * « Accès non autorisé » : pourquoi ce compte est refusé (08/12/2026).
 * Ne modifie rien.
 *
 *     php artisan selflow:pages-ouvertes utilisateur@exemple.ci
 */
class PagesOuvertesDuCompte extends Command
{
    protected $signature = 'selflow:pages-ouvertes {email : adresse du compte}';

    protected $description = 'Rôle, point de vente, habilitations et pages ouvertes d\'un compte, sans rien modifier.';

    public function handle(): int
    {
        $u = Utilisateur::with(['entreprise', 'pointDeVente'])->whereRaw('LOWER(email) = ?', [mb_strtolower(trim((string) $this->argument('email')))])->first();
        if (! $u) {
            $this->error('Aucun compte avec cette adresse.');

            return self::FAILURE;
        }

        $habilitations = is_array($u->habilitations) ? $u->habilitations : [];
        $this->table(['', ''], [
            ['Compte', "#{$u->id} {$u->prenom} {$u->nom} <{$u->email}>"],
            ['Rôle / statut', $u->role . ' / ' . ($u->statut ?? '—')],
            ['Entreprise', $u->entreprise ? "#{$u->entreprise->id} {$u->entreprise->nom}" : 'AUCUNE'],
            ['Point de vente', $u->pointDeVente ? "#{$u->pointDeVente->id} {$u->pointDeVente->nom}"
                . ((int) $u->pointDeVente->entreprise_id !== (int) $u->entreprise_id ? '  ⚠ appartient à une AUTRE entreprise' : '') : 'AUCUN'],
            ['Habilitations (' . count($habilitations) . ')', $habilitations ? implode(', ', $habilitations) : 'AUCUNE'],
            ['Page d\'arrivée', Habilitations::accueil($u)],
        ]);

        if ($u->estAdmin() || $u->estSuperAdmin()) {
            $this->info('Administrateur : toutes les pages de son entreprise lui sont ouvertes (sauf celles retirées par le superadmin).');
        } else {
            $prefixe = $u->estCaissier() ? 'caissier.' : 'admin.';
            $lignes = collect(Route::getRoutes()->getRoutes())
                ->filter(fn ($r) => in_array('GET', $r->methods(), true) && str_starts_with((string) $r->getName(), $prefixe) && ! str_contains((string) $r->uri(), '{'))
                ->map(function ($r) use ($u) {
                    $nom = $r->getName();
                    if (! Habilitations::estClassee($nom)) {
                        return [$nom, '—', 'FERMÉE (non classée)'];
                    }
                    $cle = Habilitations::pour($nom);

                    return [$nom, $cle ?? 'libre', ($cle === null || Habilitations::autorise($u, $nom, $cle)) ? 'ouverte' : 'FERMÉE'];
                })->sortBy(0)->values()->all();
            $this->table(['Page', 'Habilitation exigée', 'Pour ce compte'], $lignes);
        }

        $journal = storage_path('logs/laravel.log');
        if (is_readable($journal)) {
            $refus = collect(preg_split('/\R/', (string) shell_exec('grep -a ' . escapeshellarg('[accès refusé] utilisateur #' . $u->id . ' ') . ' ' . escapeshellarg($journal) . ' | tail -n 10')))->filter()->values();
            $this->line($refus->isEmpty() ? 'Aucun refus noté au journal pour ce compte.' : "Derniers refus :\n" . $refus->implode("\n"));
        }

        return self::SUCCESS;
    }
}
