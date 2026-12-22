<?php

namespace App\Modules\Admin\Services;

use App\Mail\EnvoiCourriel;
use App\Mail\NouvellesFacturesFne;
use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\FneCredential;
use App\Modules\Admin\Modeles\GroupeEntreprises;
use App\Modules\Admin\Modeles\PortailFneFactureRecue;
use App\Modules\Admin\Modeles\PortailFneImport;
use App\Modules\Admin\Modeles\Vente;
use App\Modules\Authentification\Modeles\Utilisateur;
use App\Support\Structure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Le courriel « nouvelles factures FNE » aux administrateurs (propriétaire,
 * 22/12/2026).
 *
 * ## La règle
 *
 * - Un courriel par entreprise et par passage programmé du robot
 *   (`PORTAIL_FNE_PASSAGES`), une fois ses relevés finis et rangés.
 * - Rien de nouveau : pas de courriel. Ce qui arrive entre deux passages
 *   (« Actualiser ») attend le passage suivant.
 * - Une ancienne facture ne s'annonce pas : seules comptent celles dont la
 *   date est postérieure au premier relevé de factures de l'entreprise, le
 *   moment où sa FNE a été branchée sur Selflow (voir `depuis()`).
 *
 * ## Jamais deux fois
 *
 * La ligne `portail_fne_annonces` (entreprise, passage) est unique, et chaque
 * pièce annoncée porte `courriel_annonce_le`. Les deux s'écrivent AVANT
 * l'envoi : interrompue au milieu, l'annonce se perd, elle ne se répète pas.
 * Si aucun courriel n'a pu partir, les pièces sont rendues au passage suivant.
 *
 * ## La copie de test
 *
 * Éteint par défaut : seul `PORTAIL_FNE_COURRIELS=true` dans le `.env` envoie.
 * Même allumé, rien ne part d'une adresse de développement (`selflow-dev…`).
 * Éteint, les passages continuent d'être marqués sans rien envoyer : allumer
 * plus tard n'annonce pas le retard.
 */
class AnnonceFacturesFneService
{
    /** Le temps que le passage mette ses relevés en file. */
    private const DEBUT_MINUTES = 5;

    /** Un relevé déposé est rangé dans les cinq minutes ; on en laisse dix. */
    private const RANGEMENT_MINUTES = 10;

    /** Au-delà, on n'attend plus un robot en panne : on annonce ce qui est là. */
    private const ATTENTE_MAX_HEURES = 4;

    private const TYPES_DE_RELEVE = ['ventes', 'achats', 'avoirs'];

    public static function enPlace(): bool
    {
        return Structure::aTable('portail_fne_annonces')
            && Structure::aColonne('portail_fne_factures_recues', 'courriel_annonce_le');
    }

    /** Pourquoi rien ne part, ou null si les courriels sont allumés. */
    public static function motifEteint(): ?string
    {
        if (! config('selflow.portail_fne.courriels.actif')) {
            return 'PORTAIL_FNE_COURRIELS n\'est pas à true dans le .env';
        }

        $hote = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        if ($hote === '' || $hote === 'localhost' || filter_var($hote, FILTER_VALIDATE_IP)
            || preg_match('/(^|[.-])(dev|test|preprod|staging|local)([.-]|$)/', $hote)) {
            return "copie de test ou poste local (APP_URL : {$hote})";
        }

        return null;
    }

    /** Le dernier passage programmé, déjà commencé à cette heure. */
    public static function passageCourant(?Carbon $maintenant = null): ?Carbon
    {
        $maintenant ??= now();

        return self::heures()
            ->flatMap(fn (string $h) => [
                $maintenant->copy()->setTimeFromTimeString($h),
                $maintenant->copy()->subDay()->setTimeFromTimeString($h),
            ])
            ->filter(fn (Carbon $p) => $p->lte($maintenant))
            ->sortBy(fn (Carbon $p) => $p->getTimestamp())
            ->last();
    }

    /** @return Collection<int, string> les heures des passages, « 13:00 » */
    public static function heures(): Collection
    {
        return collect(explode(',', (string) config('selflow.portail_fne.scraper.passages', '01:00,13:00,20:00')))
            ->map(fn ($h) => trim($h))
            ->filter(fn ($h) => preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', $h) === 1)
            ->unique()->values();
    }

    /**
     * Annoncer ce que le dernier passage a rapporté, entreprise par
     * entreprise. Une entreprise dont les relevés ne sont pas finis attend le
     * prochain appel ; une panne chez l'une n'arrête pas les autres.
     *
     * @return array<int, array<string, mixed>> les entreprises traitées
     */
    public function annoncer(): array
    {
        $passage = self::passageCourant();
        if (! config('selflow.portail_fne.scraper.actif') || $passage === null || ! self::enPlace()
            || now()->lt($passage->copy()->addMinutes(self::DEBUT_MINUTES))) {
            return [];
        }

        $traitees = [];
        $dejaVues = DB::table('portail_fne_annonces')->where('passage', $passage)->pluck('entreprise_id');

        foreach (self::entreprisesConcernees()->diff($dejaVues) as $id) {
            try {
                $resultat = Cache::lock('annonce-factures-fne:' . $id, 300)
                    ->get(fn () => $this->annoncerPour((int) $id, $passage));
                if (is_array($resultat)) {
                    $traitees[] = $resultat;
                }
            } catch (\Throwable $e) {
                Log::error("[portail FNE] annonce par courriel, entreprise n° {$id} : " . $e->getMessage());
            }
        }

        return $traitees;
    }

    /** Celles dont le robot relève les factures, et celles qui ont des pièces non annoncées. */
    private static function entreprisesConcernees(): Collection
    {
        return FneCredential::query()->where('telechargement_actif', true)
            ->whereNotNull('entreprise_id')->pluck('entreprise_id')
            ->merge(PortailFneFactureRecue::query()->whereNull('courriel_annonce_le')
                ->whereNotNull('entreprise_id')->distinct()->pluck('entreprise_id'))
            ->map(fn ($id) => (int) $id)->unique()->sort()->values();
    }

    /** @return array<string, mixed>|null null tant que les relevés ne sont pas finis */
    private function annoncerPour(int $entrepriseId, Carbon $passage): ?array
    {
        $entreprise = Entreprise::find($entrepriseId);
        if (! $entreprise || ! self::relevesFinis($entrepriseId, $passage)) {
            return null;
        }

        // Une seule lecture pour compter et pour marquer : une pièce arrivée
        // entre deux requêtes serait annoncée deux fois, ou jamais.
        $pasAnnoncees = self::pasAnnoncees($entreprise);
        $nouvelles = $this->nouvelles($entreprise, $pasAnnoncees);
        $nombres = self::compter($nouvelles);
        $total = array_sum($nombres);
        $destinataires = $total > 0 ? self::destinataires($entreprise) : collect();
        $statut = match (true) {
            self::motifEteint() !== null => 'muet',
            $total === 0                 => 'rien',
            $destinataires->isEmpty()    => 'sans_destinataire',
            default                      => 'en_cours',
        };

        // Tout s'écrit avant le premier envoi. La clé unique arrête un second
        // processus arrivé sur le même passage.
        $annonce = DB::transaction(function () use ($entrepriseId, $passage, $statut, $nombres, $pasAnnoncees) {
            $id = DB::table('portail_fne_annonces')->insertGetId($nombres + [
                'entreprise_id' => $entrepriseId, 'passage' => $passage, 'statut' => $statut,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            self::marquer($pasAnnoncees->pluck('id'), now());

            return $id;
        });

        $envoyes = 0;
        if ($statut === 'en_cours') {
            foreach ($destinataires as $destinataire) {
                $envoyes += EnvoiCourriel::envoyer($destinataire->email,
                    new NouvellesFacturesFne($entreprise, $destinataire, $nombres, $passage)) ? 1 : 0;
            }

            $statut = $envoyes > 0 ? 'envoye' : 'echec';
            if ($envoyes === 0) {
                // Aucun courriel parti : le passage suivant les annoncera.
                self::marquer($nouvelles->pluck('id'), null);
            }
            DB::table('portail_fne_annonces')->where('id', $annonce)->update([
                'statut' => $statut, 'envoyes' => $envoyes,
                'non_partis' => $destinataires->count() - $envoyes, 'updated_at' => now(),
            ]);
        }

        if ($statut === 'sans_destinataire') {
            Log::warning("[portail FNE] {$total} nouvelle(s) facture(s) pour {$entreprise->nom} (n° {$entrepriseId}), mais aucun administrateur actif avec une adresse valide.");
        }

        return ['entreprise' => $entreprise->nom, 'statut' => $statut, 'total' => $total, 'envoyes' => $envoyes];
    }

    private static function marquer(Collection $ids, ?Carbon $quand): void
    {
        // Sans toucher `updated_at` : la pièce, elle, n'a pas changé.
        foreach ($ids->chunk(500) as $lot) {
            DB::table('portail_fne_factures_recues')->whereIn('id', $lot->all())->update(['courriel_annonce_le' => $quand]);
        }
    }

    /**
     * Les relevés de ce passage sont-ils finis et rangés pour l'entreprise ?
     */
    public static function relevesFinis(int $entrepriseId, Carbon $passage): bool
    {
        if (now()->gte($passage->copy()->addHours(self::ATTENTE_MAX_HEURES))) {
            return true;
        }

        $logins = FneCredential::query()->where('entreprise_id', $entrepriseId)->where('telechargement_actif', true)
            ->whereNotNull('ncc_associe')->pluck('ncc_associe')
            ->map(fn ($l) => strtoupper(trim((string) $l)))->filter()->unique();
        $file = FileDuRobotService::file();
        $base = rtrim((string) config('selflow.portail_fne.dossier_import'), '/\\');

        foreach ($logins as $login) {
            foreach (['fiche', ...self::TYPES_DE_RELEVE] as $type) {
                if (in_array($login . '|' . $type, $file, true)) {
                    return false;
                }
            }

            foreach ([ScraperPortailFneService::verrouVentes($login), ScraperPortailFneService::verrouAchats($login),
                ScraperPortailFneService::verrouAvoirs($login)] as $verrou) {
                if (! empty(ScraperPortailFneService::etatProcessus($verrou)['en_cours'])) {
                    return false;
                }
            }

            foreach (self::TYPES_DE_RELEVE as $type) {
                foreach (glob("{$base}/{$type}/{$login}_*.json") ?: [] as $fichier) {
                    if ((int) @filemtime($fichier) > now()->subMinutes(self::RANGEMENT_MINUTES)->getTimestamp()) {
                        return false;
                    }
                }
            }
        }

        // Un gros relevé encore en train d'être rangé (voir RangeLeReleveParPaquets).
        return ! PortailFneImport::query()->where('entreprise_id', $entrepriseId)
            ->where('statut', PortailFneImport::STATUT_ERREUR)
            ->where('message', 'like', 'Lecture interrompue%')
            ->where('updated_at', '>', now()->subMinutes(30))
            ->exists();
    }

    /**
     * Depuis quand les factures de l'entreprise comptent : son premier relevé
     * de factures. Ce relevé rapporte toute l'année en cours, et ce qui est
     * daté d'avant lui est ancien. La création de l'entreprise ne suffit pas :
     * on peut utiliser Selflow des mois avant d'y brancher sa FNE. Elle sert
     * de plancher, pour un relevé rattaché après coup à une entreprise neuve.
     */
    public static function depuis(Entreprise $entreprise): ?Carbon
    {
        $premier = PortailFneImport::query()->where('entreprise_id', $entreprise->id)
            ->whereIn('type', self::TYPES_DE_RELEVE)->min('created_at');
        if ($premier === null) {
            return null;
        }
        $premier = Carbon::parse($premier);

        return $entreprise->created_at && $entreprise->created_at->gt($premier)
            ? Carbon::parse($entreprise->created_at) : $premier;
    }

    /** Toutes les pièces sans annonce, anciennes comprises, sans leur contenu. */
    private static function pasAnnoncees(Entreprise $entreprise): Collection
    {
        return PortailFneFactureRecue::query()
            ->where('entreprise_id', $entreprise->id)
            ->whereNull('courriel_annonce_le')
            ->orderBy('id')
            ->get(['id', 'reference', 'liste_portail', 'subtype', 'date_facture', 'emetteur_ncc', 'statut_rapprochement']);
    }

    /**
     * Les pièces que le prochain courriel compterait. Lecture seule.
     *
     * Écartées : les anciennes, celles que l'utilisateur a mises de côté, nos
     * propres bordereaux d'achat revenus par le relevé, et les ventes que
     * Selflow connaît déjà — établies ici, elles ne sont pas une nouvelle.
     */
    public function nouvelles(Entreprise $entreprise, ?Collection $pasAnnoncees = null): Collection
    {
        $depuis = self::depuis($entreprise);
        if ($depuis === null) {
            return collect();
        }

        $pieces = ($pasAnnoncees ?? self::pasAnnoncees($entreprise))->filter(fn ($p) => $p->date_facture !== null
            && $p->date_facture->gte($depuis)
            && in_array($p->liste_portail, [PortailFneFactureRecue::LISTE_EMISES, 'received'], true)
            && in_array($p->subtype, ['normal', 'refund'], true)
            && $p->statut_rapprochement !== PortailFneFactureRecue::ECARTEE);

        $ncc = EntreprisePortailFne::comparable($entreprise->ncc);
        $emises = $pieces->where('liste_portail', PortailFneFactureRecue::LISTE_EMISES)->pluck('reference')->filter();
        $connues = $emises->chunk(500)
            ->flatMap(fn ($lot) => Vente::query()->whereIn('numero_fne', $lot->all())->pluck('numero_fne'))
            ->flip();

        return $pieces->reject(fn ($p) => $p->liste_portail === 'received'
            ? $ncc !== '' && EntreprisePortailFne::comparable($p->emetteur_ncc) === $ncc
            : isset($connues[$p->reference]))
            ->unique(fn ($p) => $p->reference ?: '#' . $p->id)
            ->values();
    }

    /** @return array{achats: int, ventes: int, avoirs_recus: int, avoirs_emis: int} */
    public static function compter(Collection $pieces): array
    {
        $n = $pieces->countBy(fn ($p) => $p->liste_portail . '|' . $p->subtype);

        return [
            'achats'       => (int) $n->get('received|normal', 0),
            'ventes'       => (int) $n->get('issued|normal', 0),
            'avoirs_recus' => (int) $n->get('received|refund', 0),
            'avoirs_emis'  => (int) $n->get('issued|refund', 0),
        ];
    }

    /**
     * Les administrateurs actifs de l'entreprise, et ceux qu'un groupe
     * d'entreprises autorise à y entrer : « Changer d'entreprise » déplace
     * leur compte, et l'entreprise quittée n'aurait plus personne à prévenir.
     * Une adresse ne reçoit qu'un courriel par entreprise.
     */
    public static function destinataires(Entreprise $entreprise): Collection
    {
        if ($entreprise->estEnCorbeille() || in_array($entreprise->statut, ['bloque', 'en_attente'], true)) {
            return collect();
        }

        $duGroupe = GroupeEntreprises::disponible()
            ? GroupeEntreprises::query()->where('actif', true)
                ->whereHas('entreprises', fn ($q) => $q->whereKey($entreprise->id))
                ->with('utilisateurs')->get()->flatMap(fn ($g) => $g->utilisateurs)
                ->filter(fn (Utilisateur $u) => GroupeEntreprises::entreprisesAccessibles($u)->contains('id', $entreprise->id))
            : collect();

        return Utilisateur::query()->where('entreprise_id', $entreprise->id)->where('role', 'admin')->orderBy('id')->get()
            ->concat($duGroupe)
            ->filter(fn (Utilisateur $u) => $u->role === 'admin' && in_array($u->statut, ['actif', null], true)
                && filter_var(trim((string) $u->email), FILTER_VALIDATE_EMAIL))
            ->unique(fn (Utilisateur $u) => mb_strtolower(trim((string) $u->email)))
            ->values();
    }
}
