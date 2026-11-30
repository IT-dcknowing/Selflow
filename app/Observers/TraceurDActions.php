<?php

namespace App\Observers;

use App\Modules\Admin\Modeles\JournalAudit;
use App\Support\Structure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * La traçabilité des actions, entreprise par entreprise (30/11/2026,
 * propriétaire : « création, modification, mise à jour, suppression, une
 * description brève et précise, par entreprise et par utilisateur »).
 *
 * Écoute les modèles qui portent l'activité d'une entreprise et écrit une
 * ligne au journal d'audit : qui, quand (date et heure), quoi, et une phrase
 * lisible (« Article « Riz 25 kg » modifié : prix de vente 15 000 → 16 000 »).
 * Ne fait jamais échouer l'action qu'elle observe.
 */
class TraceurDActions
{
    /** @var array<class-string, string> */
    public const NOMS = [
        \App\Modules\Admin\Modeles\Vente::class              => 'Pièce de vente',
        \App\Modules\Admin\Modeles\Achat::class              => 'Pièce d\'achat',
        \App\Modules\Admin\Modeles\Produit::class            => 'Article',
        \App\Modules\Admin\Modeles\Client::class             => 'Client',
        \App\Modules\Admin\Modeles\Fournisseur::class        => 'Fournisseur',
        \App\Modules\Admin\Modeles\TresorerieJournal::class  => 'Mouvement de trésorerie',
        \App\Modules\Admin\Modeles\PointDeVente::class       => 'Point de vente',
        \App\Modules\Admin\Modeles\Categorie::class          => 'Catégorie',
        \App\Modules\Authentification\Modeles\Utilisateur::class => 'Utilisateur',
        \App\Modules\Admin\Modeles\Entreprise::class         => 'Fiche de l\'entreprise',
    ];

    /** Jamais écrits au journal. */
    private const CACHES = ['password', 'remember_token', 'updated_at', 'created_at', 'cle_reelle', 'cle_test',
        'acces_mot_de_passe', 'comptaflow_sync_key', 'qr_code_data', 'contenu_brut', 'two_factor_secret', 'derniere_activite',
        'connecte_le', 'last_login_at', 'preferences', 'habilitations'];

    public function created(Model $m): void
    {
        $this->ecrire($m, 'creation', $this->nom($m) . ' créé' . $this->accord($m) . $this->complement($m));
    }

    public function updated(Model $m): void
    {
        $changes = array_diff_key($m->getChanges(), array_flip(self::CACHES));
        if ($changes === []) {
            return;
        }
        $details = [];
        foreach (array_slice($changes, 0, 5, true) as $champ => $apres) {
            $details[] = str_replace('_', ' ', $champ) . ' : ' . $this->court($m->getOriginal($champ)) . ' → ' . $this->court($apres);
        }
        $plus = count($changes) > 5 ? ' (+' . (count($changes) - 5) . ' autres)' : '';
        $this->ecrire($m, 'modification', $this->nom($m) . ' modifié' . $this->accord($m) . ' : ' . implode(' ; ', $details) . $plus);
    }

    public function deleted(Model $m): void
    {
        $this->ecrire($m, 'suppression', $this->nom($m) . ' supprimé' . $this->accord($m) . $this->complement($m));
    }

    private function ecrire(Model $m, string $verbe, string $description): void
    {
        try {
            if (!Structure::aTable('journal_audit')) {
                return;
            }
            $user = Auth::user();
            // Les actions d'une personne : le robot et les commandes ont
            // leurs propres journaux (sinon chaque import noierait la page).
            if (!$user) {
                return;
            }
            $assistance = is_array(session()->get('incarnation')) ? (session('incarnation')['superadmin_email'] ?? null) : null;
            JournalAudit::create(array_filter([
                'utilisateur_id'    => $user?->id,
                'entreprise_id'     => $this->entreprise($m) ?? $user?->entreprise_id,
                'action'            => $verbe . '_' . strtolower(class_basename($m)),
                'entite'            => class_basename($m),
                'entite_id'         => is_numeric($m->getKey()) ? (int) $m->getKey() : null,
                'description'       => Structure::aColonne('journal_audit', 'description')
                    ? mb_substr($description . ($assistance ? ' [assistance : ' . $assistance . ']' : ''), 0, 500) : null,
                'nouvelle_valeur'   => ['description' => mb_substr($description, 0, 500)],
                'adresse_ip'        => request()?->ip(),
                'point_de_vente_id' => $m->getAttribute('point_de_vente_id') ?? $user?->point_de_vente_id,
            ], fn ($v) => $v !== null));
        } catch (\Throwable $e) {
            // La traçabilité ne doit jamais gêner l'action.
        }
    }

    private function entreprise(Model $m): ?int
    {
        if ($m instanceof \App\Modules\Admin\Modeles\Entreprise) {
            return (int) $m->getKey();
        }
        if ($id = $m->getAttribute('entreprise_id')) {
            return (int) $id;
        }
        if ($pdv = $m->getAttribute('point_de_vente_id')) {
            return (int) \App\Modules\Admin\Modeles\PointDeVente::withoutGlobalScopes()->whereKey($pdv)->value('entreprise_id') ?: null;
        }

        return null;
    }

    private function nom(Model $m): string
    {
        $libelle = self::NOMS[get_class($m)] ?? class_basename($m);
        $ident = $m->getAttribute('numero_facture') ?? $m->getAttribute('nom') ?? $m->getAttribute('libelle') ?? $m->getAttribute('email') ?? $m->getKey();
        $prenom = $m->getAttribute('prenom');

        return $libelle . ' « ' . trim(($prenom ? $prenom . ' ' : '') . $ident) . ' »';
    }

    private function accord(Model $m): string
    {
        return in_array(get_class($m), [\App\Modules\Admin\Modeles\Vente::class, \App\Modules\Admin\Modeles\Achat::class,
            \App\Modules\Admin\Modeles\Categorie::class, \App\Modules\Admin\Modeles\Entreprise::class], true) ? 'e' : '';
    }

    private function complement(Model $m): string
    {
        $morceaux = [];
        if (($ttc = $m->getAttribute('montant_ttc')) !== null) {
            $morceaux[] = number_format((float) $ttc, 0, ',', ' ') . ' F';
        }
        if (($entree = $m->getAttribute('montant_entree')) > 0) {
            $morceaux[] = 'entrée ' . number_format((float) $entree, 0, ',', ' ') . ' F';
        }
        if (($sortie = $m->getAttribute('montant_sortie')) > 0) {
            $morceaux[] = 'sortie ' . number_format((float) $sortie, 0, ',', ' ') . ' F';
        }
        if ($ref = $m->getAttribute('reference_document')) {
            $morceaux[] = 'pièce ' . $ref;
        }

        return $morceaux ? ' — ' . implode(', ', $morceaux) : '';
    }

    private function court(mixed $v): string
    {
        if (is_bool($v)) {
            return $v ? 'oui' : 'non';
        }
        if ($v === null || $v === '') {
            return '(vide)';
        }
        if (is_array($v) || is_object($v)) {
            $v = json_encode($v, JSON_UNESCAPED_UNICODE);
        }

        return mb_strimwidth((string) $v, 0, 60, '…');
    }
}
