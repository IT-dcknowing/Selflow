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
    protected $signature = 'selflow:pages-ouvertes {email? : adresse du compte} {--entreprise= : tous les comptes d\'une entreprise (nom ou numéro)}';

    protected $description = 'Rôle, point de vente, habilitations et pages ouvertes d\'un compte, sans rien modifier.';

    public function handle(): int
    {
        if (filled($this->option('entreprise'))) {
            return $this->parEntreprise((string) $this->option('entreprise'));
        }
        if (blank($this->argument('email'))) {
            $this->error('Donnez une adresse, ou --entreprise="NOM".');

            return self::FAILURE;
        }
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

    /** Chaque compte de l'entreprise : peut-il entrer, et où arrive-t-il ? */
    private function parEntreprise(string $saisie): int
    {
        $e = ctype_digit($saisie) ? \App\Modules\Admin\Modeles\Entreprise::find((int) $saisie)
            : (\App\Modules\Admin\Modeles\Entreprise::whereRaw('LOWER(TRIM(nom)) = ?', [mb_strtolower(trim($saisie))])->first()
                ?? \App\Modules\Admin\Modeles\Entreprise::where('nom', 'like', '%' . trim($saisie) . '%')->first());
        if (! $e) {
            $this->error('Entreprise introuvable.');

            return self::FAILURE;
        }
        $this->info("Entreprise #{$e->id} {$e->nom} — statut " . ($e->statut ?? '—'));
        $lignes = Utilisateur::with('pointDeVente')->where('entreprise_id', $e->id)->orderBy('role')->orderBy('nom')->get()->map(function (Utilisateur $u) use ($e) {
            $accueil = Habilitations::accueil($u);
            $nomAccueil = optional(app('router')->getRoutes()->match(\Illuminate\Http\Request::create($accueil)))->getName();
            $ouverte = $u->estAdmin() || ($nomAccueil && Habilitations::estClassee($nomAccueil)
                && (($cle = Habilitations::pour($nomAccueil)) === null || Habilitations::autorise($u, $nomAccueil, $cle)));
            $pdv = $u->pointDeVente ? $u->pointDeVente->nom . ((int) $u->pointDeVente->entreprise_id !== (int) $e->id ? ' ⚠ autre entreprise' : '') : '—';

            return [$u->email, $u->role, $u->statut ?? '—', $pdv, $u->estAdmin() ? 'toutes' : count((array) ($u->habilitations ?? [])),
                $nomAccueil ?? $accueil, $ouverte ? 'oui' : 'NON — rien ne lui est ouvert'];
        })->all();
        $this->table(['Compte', 'Rôle', 'Statut', 'Point de vente', 'Habilitations', 'Page d\'arrivée', 'Peut entrer'], $lignes);

        return self::SUCCESS;
    }
}
