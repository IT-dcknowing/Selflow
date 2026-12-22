<?php

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Modeles\Achat;
use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\PortailFneFactureRecue;
use App\Modules\Admin\Modeles\PortailFneFactureOrigine;
use App\Modules\Admin\Modeles\Vente;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * La facture d'origine d'un avoir, cherchée sur le portail FNE (16/12/2026).
 *
 * ## Le besoin
 *
 * Propriétaire : « l'avoir vient sur une facture d'origine… on cherche sa
 * facture d'abord ». Et : « lorsqu'on récupère les factures, c'est d'abord
 * les factures de l'année en cours… on peut faire une exception pour les
 * avoirs qui sont sur des factures d'une année antérieure… il ne faudrait pas
 * que ça crée un décalage ou un gonflement… c'est juste un rattachement ».
 *
 * ## L'ordre
 *
 * 1. Selflow (la vente ou l'achat existe déjà) ;
 * 2. le relevé de l'année (la facture attend, elle est intégrée d'abord) ;
 * 3. le portail, pour les années antérieures seulement : le robot va
 *    chercher ces seuls numéros (`origines.js`) et les dépose dans
 *    `portail-fne/origines/`. Ils sont gardés dans
 *    `portail_fne_factures_origines`, **pour la référence seule** : ni vente,
 *    ni achat, ni pièce du relevé, aucune écriture, aucun total. L'avoir
 *    s'intègre en son année, ses écritures normales, et sa raison nomme la
 *    facture d'origine et sa date ;
 * 4. en dernier recours, l'avoir s'intègre sans référence : le portail a
 *    répondu sans la facture, ou ne peut pas être interrogé (robot éteint,
 *    accès retiré, trois essais sans réponse dans la journée).
 */
class OriginesDesAvoirsService
{
    /** Le portail est interrogé : l'avoir attend. */
    public const DEMANDEE = 'demandee';

    /** Le portail a rendu la facture d'origine : elle est gardée en référence. */
    public const REFERENCE = 'reference';

    /** Le portail a répondu sans elle. */
    public const ABSENTE = 'absente';

    /** Le portail ne peut pas être interrogé. */
    public const IMPOSSIBLE = 'impossible';

    /** Lancements par login et par jour, au-delà desquels on n'attend plus. */
    private const ESSAIS_PAR_JOUR = 3;

    /**
     * Où en est la facture d'origine de cet avoir.
     *
     * Appelé quand elle n'est ni dans Selflow ni dans le relevé : importe ce
     * que le robot a déjà rapporté, puis dit s'il faut attendre, intégrer
     * l'origine arrivée, ou intégrer l'avoir seul.
     */
    public function chercherAuPortail(PortailFneFactureRecue $avoir, string $origine): string
    {
        $login = trim((string) $avoir->login);
        if ($origine === '' || $login === '' || ! self::tableEnPlace()) {
            return self::IMPOSSIBLE;
        }

        $this->importer($login);
        if ($this->reference($avoir, $origine)) {
            return self::REFERENCE;
        }

        $listing = $avoir->liste_portail === 'received' ? 'received' : 'issued';
        if ($this->repondueSansElle($login, $listing, $origine)) {
            return self::ABSENTE;
        }

        if ($this->enRoute($login)) {
            return self::DEMANDEE;
        }

        if (! ScraperPortailFneService::peutReleverLesOrigines($login)) {
            return self::IMPOSSIBLE;
        }

        $cle = 'portail-fne:origines-essais:' . strtoupper($login) . ':' . now()->format('Ymd');
        if ((int) Cache::get($cle, 0) >= self::ESSAIS_PAR_JOUR) {
            return self::IMPOSSIBLE;
        }
        Cache::put($cle, (int) Cache::get($cle, 0) + 1, now()->endOfDay());

        FileDuRobotService::ajouter($login, ['origines']);

        return self::DEMANDEE;
    }

    /** La facture d'origine gardée en référence, si le portail l'a rendue. */
    public function reference(PortailFneFactureRecue $avoir, string $origine): ?PortailFneFactureOrigine
    {
        if ($origine === '' || ! self::tableEnPlace()) {
            return null;
        }

        return PortailFneFactureOrigine::where('login', (string) $avoir->login)->where('reference', $origine)->first();
    }

    public static function tableEnPlace(): bool
    {
        return \App\Support\Structure::aTable('portail_fne_factures_origines');
    }

    /**
     * Les numéros des factures d'origine à demander au portail, pour ce login :
     * celles des avoirs en attente qui ne sont ni dans Selflow ni dans le
     * relevé. Lu au moment du lancement, pour ne rien demander de trop.
     *
     * @return array{issued: array<int, string>, received: array<int, string>, du: string, au: string}
     */
    public function manquantes(string $login): array
    {
        $vide = ['issued' => [], 'received' => [], 'du' => $this->plancher(), 'au' => $this->finDesAnneesAnterieures()];
        $entreprise = EntreprisePortailFne::pour($login);
        if (! $entreprise) {
            return $vide;
        }

        $avoirs = PortailFneFactureRecue::query()
            ->where('entreprise_id', $entreprise->id)
            ->where('subtype', 'refund')
            ->whereIn('liste_portail', [PortailFneFactureRecue::LISTE_EMISES, 'received'])
            ->whereNull('achat_id')
            ->where(fn ($q) => $q->whereNull('statut_rapprochement')
                ->orWhereNotIn('statut_rapprochement', [PortailFneFactureRecue::RAPPROCHEE, PortailFneFactureRecue::ECARTEE]))
            ->get(['id', 'liste_portail', 'contenu_brut', 'date_facture']);

        $voulues = ['issued' => [], 'received' => []];
        foreach ($avoirs as $avoir) {
            $origine = self::origineDe($avoir);
            if ($origine === '') {
                continue;
            }
            $listing = $avoir->liste_portail === 'received' ? 'received' : 'issued';
            $voulues[$listing][$origine] = true;
        }

        // Ce que Selflow, le relevé ou les références ont déjà n'est pas redemandé.
        $toutes = array_keys($voulues['issued'] + $voulues['received']);
        $deja = PortailFneFactureRecue::where('entreprise_id', $entreprise->id)
            ->where('subtype', 'normal')
            ->whereIn('reference', $toutes)
            ->pluck('reference')->flip();
        if (self::tableEnPlace()) {
            $deja = $deja->union(PortailFneFactureOrigine::where('login', $login)->whereIn('reference', $toutes)->pluck('reference')->flip());
        }
        $ventes = Vente::whereIn('numero_fne', array_keys($voulues['issued']))
            ->whereHas('pointDeVente', fn ($q) => $q->where('entreprise_id', $entreprise->id))
            ->pluck('numero_fne')->flip();
        $achats = Achat::whereIn('numero_facture_fournisseur', array_keys($voulues['received']))
            ->whereHas('pointDeVente', fn ($q) => $q->where('entreprise_id', $entreprise->id))
            ->pluck('numero_facture_fournisseur')->flip();

        $garder = fn (array $refs, $selflow) => array_values(array_filter(
            array_keys($refs),
            fn ($r) => ! isset($deja[$r]) && ! isset($selflow[$r])
        ));

        return [
            'issued'   => array_slice($garder($voulues['issued'], $ventes), 0, 200),
            'received' => array_slice($garder($voulues['received'], $achats), 0, 200),
            'du'       => $this->plancher(),
            'au'       => $this->finDesAnneesAnterieures(),
        ];
    }

    /**
     * Le portail n'est interrogé que sur les années antérieures : celles de
     * l'année en cours arrivent par le relevé, et nulle part ailleurs.
     */
    private function finDesAnneesAnterieures(): string
    {
        return now()->subYear()->endOfYear()->toDateString();
    }

    /**
     * Garde en référence les factures d'origine que le robot a rapportées.
     *
     * Elles ne vont PAS dans le relevé (16/12/2026) : rangées comme les
     * autres, elles devenaient des ventes et des achats de 2025, avec leurs
     * écritures. Ici, une ligne dans `portail_fne_factures_origines`, que
     * rien d'autre ne lit. Lire deux fois un fichier ne double rien (clé
     * login + numéro). Quand un fichier nouveau arrive, les avoirs qui
     * l'attendaient sont relancés.
     *
     * @return int le nombre de fichiers nouveaux lus
     */
    public function importer(?string $login = null): int
    {
        $dossier = self::dossier();
        if (! is_dir($dossier) || ! self::tableEnPlace()) {
            return 0;
        }

        $login = trim((string) $login);
        $fichiers = glob($dossier . DIRECTORY_SEPARATOR . ($login !== '' ? $login . '_' : '') . '*.json') ?: [];
        sort($fichiers);

        $lues = (array) Cache::get(self::LUES, []);
        $nouveaux = 0;
        $entreprises = [];
        foreach ($fichiers as $chemin) {
            $empreinte = hash_file('sha256', $chemin);
            if (isset($lues[$empreinte])) {
                continue;
            }
            $lues[$empreinte] = true;

            $contenu = json_decode((string) file_get_contents($chemin), true);
            $loginDuFichier = is_array($contenu) ? trim((string) ($contenu['login'] ?? '')) : '';
            if ($loginDuFichier === '' || ! is_array($contenu['factures'] ?? null)) {
                Log::warning('[portail FNE] origines : fichier illisible, écarté — ' . basename($chemin));

                continue;
            }

            $entreprise = EntreprisePortailFne::pour($loginDuFichier);
            foreach (array_filter($contenu['factures'], 'is_array') as $f) {
                $reference = trim((string) ($f['reference'] ?? ''));
                if ($reference === '' || ($f['subtype'] ?? null) !== 'normal') {
                    continue;
                }
                $recue = ($f['listing_source'] ?? null) === 'received';
                // Le tiers : le fournisseur d'une facture reçue, le client d'une facture émise.
                $tiers = $recue ? (array) ($f['company'] ?? []) : [];
                PortailFneFactureOrigine::updateOrCreate(
                    ['login' => $loginDuFichier, 'reference' => $reference],
                    [
                        'entreprise_id' => $entreprise?->id,
                        'liste_portail' => $recue ? 'received' : 'issued',
                        'date_facture'  => $this->date($f['date'] ?? null),
                        'montant_ht'    => round((float) ($f['totalBeforeTaxes'] ?? 0), 2),
                        'montant_tva'   => round((float) ($f['totalTaxes'] ?? 0), 2),
                        'montant_ttc'   => round((float) ($f['totalAfterTaxes'] ?? $f['totalDue'] ?? 0), 2),
                        'tiers_nom'     => $recue ? ($tiers['name'] ?? null) : ($f['clientCompanyName'] ?? null),
                        'tiers_ncc'     => $recue ? ($tiers['ncc'] ?? null) : ($f['clientNcc'] ?? null),
                        'contenu_brut'  => $recue ? array_diff_key($f, ['company' => true]) + ['company' => array_intersect_key($tiers, array_flip(['id', 'name', 'ncc']))] : $f,
                    ]
                );
            }

            Log::info(sprintf('[portail FNE] origines[%s] : %d facture(s) d\'origine gardée(s) en référence.', $loginDuFichier, count($contenu['factures'])));
            $nouveaux++;
            if ($entreprise) {
                $entreprises[$entreprise->id] = $entreprise;
            }
        }
        Cache::forever(self::LUES, $lues);

        foreach ($entreprises as $entreprise) {
            $this->relancerLesAvoirsQuiAttendent($entreprise);
        }

        return $nouveaux;
    }

    /** Les fichiers déjà lus (leur empreinte). Perdue, une relecture ne double rien. */
    private const LUES = 'portail-fne:origines-lues';

    private function date(mixed $valeur): ?\Carbon\CarbonImmutable
    {
        try {
            return $valeur ? \Carbon\CarbonImmutable::parse((string) $valeur) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** Le dossier où le robot dépose les factures d'origine. */
    public static function dossier(): string
    {
        return rtrim((string) config('selflow.portail_fne.dossier_import', storage_path('app/portail-fne')), '/\\')
            . DIRECTORY_SEPARATOR . 'origines';
    }

    /** Le numéro de la facture d'origine d'un avoir du portail. */
    public static function origineDe(PortailFneFactureRecue $avoir): string
    {
        $brut = is_array($avoir->contenu_brut) ? $avoir->contenu_brut : [];

        return trim((string) ($brut['parentReference'] ?? $brut['numero_facture_initiale'] ?? ($brut['invoice']['parentReference'] ?? '')));
    }

    private function plancher(): string
    {
        $plancher = (string) config('selflow.portail_fne.scraper.origines_depuis', '2025-01-01');

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $plancher) ? $plancher : '2025-01-01';
    }

    /**
     * Le portail a-t-il déjà répondu sans cette facture ? Un fichier de
     * factures d'origine dit ce qui a été demandé et ce qui est revenu.
     */
    private function repondueSansElle(string $login, string $listing, string $origine): bool
    {
        foreach (glob(self::dossier() . DIRECTORY_SEPARATOR . $login . '_*.json') ?: [] as $chemin) {
            $contenu = json_decode((string) @file_get_contents($chemin), true);
            if (! is_array($contenu) || ! is_array($contenu['factures'] ?? null)) {
                continue;
            }
            $demandees = (array) ($contenu['references_demandees'][$listing] ?? []);
            if (! in_array($origine, $demandees, true)) {
                continue;
            }
            $rendues = array_column(array_filter($contenu['factures'], 'is_array'), 'reference');
            if (! in_array($origine, $rendues, true)) {
                return true;
            }
        }

        return false;
    }

    /** Une recherche est en file, ou le robot y est (ou se remet d'un échec). */
    private function enRoute(string $login): bool
    {
        if (in_array(strtoupper($login) . '|origines', FileDuRobotService::file(), true)) {
            return true;
        }

        $etat = ScraperPortailFneService::etatProcessus(ScraperPortailFneService::verrouOrigines($login));
        if ($etat === null) {
            return false;
        }

        return ! empty($etat['en_cours']) || (int) ($etat['exit_code'] ?? 0) !== 0;
    }

    /**
     * Les avoirs mis en attente par un « Tout intégrer » repartent seuls quand
     * leurs factures d'origine arrivent (ou quand le portail a répondu).
     */
    private function relancerLesAvoirsQuiAttendent(Entreprise $entreprise): void
    {
        $etat = IntegrationPortailEnArrierePlan::etat($entreprise->id);
        if (! $etat || empty($etat['attente']) || in_array($etat['etat'] ?? null, ['en_attente', 'en_cours'], true)) {
            return;
        }

        app(IntegrationPortailEnArrierePlan::class)->demander($entreprise, (int) ($etat['utilisateur'] ?? 0), (bool) ($etat['reconnus'] ?? false), $etat['nature'] ?? null);
        ArtisanEnArrierePlan::lancer('integration-portail', ['portail-fne:integrer-demandes --secondes=1200'], 21);
    }
}
