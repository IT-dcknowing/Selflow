<?php

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Modeles\Achat;
use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\PortailFneFactureRecue;
use App\Modules\Admin\Modeles\PortailFneImport;
use App\Modules\Admin\Modeles\Vente;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * La facture d'origine d'un avoir, cherchée sur le portail FNE (16/12/2026).
 *
 * ## Le besoin
 *
 * Propriétaire : « l'avoir vient sur une facture d'origine. Donc on recherche
 * sa facture d'abord… tout vient de la FNE. » Le relevé ne remonte que
 * l'année en cours : l'avoir de 2026 d'une facture de 2025 ne trouvait sa
 * facture ni dans Selflow ni dans le relevé, et s'intégrait seul.
 *
 * ## L'ordre
 *
 * 1. Selflow (la vente ou l'achat existe déjà) ;
 * 2. le relevé déjà importé (la facture attend, elle est intégrée d'abord) ;
 * 3. le portail : le robot va chercher ces seules factures, d'après leur
 *    numéro (`origines.js`), et les dépose dans `portail-fne/origines/`.
 *    L'avoir attend ; il s'y rattache dès qu'elles arrivent ;
 * 4. en dernier recours, l'avoir s'intègre seul : le portail a répondu sans
 *    la facture, ou ne peut pas être interrogé (robot éteint, accès retiré,
 *    trois essais sans réponse dans la journée).
 *
 * Le dépôt est la mémoire : un fichier dit quelles factures ont été demandées
 * et lesquelles le portail a rendues. Rien n'est ajouté en base.
 */
class OriginesDesAvoirsService
{
    /** Le portail est interrogé : l'avoir attend. */
    public const DEMANDEE = 'demandee';

    /** La facture d'origine est arrivée dans le relevé. */
    public const TROUVEE = 'trouvee';

    /** Le portail a répondu sans elle. */
    public const ABSENTE = 'absente';

    /** Le portail ne peut pas être interrogé. */
    public const IMPOSSIBLE = 'impossible';

    public const TYPE_IMPORT = 'origines';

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
        if ($origine === '' || $login === '') {
            return self::IMPOSSIBLE;
        }

        $this->importer($login);
        if ($this->dansLeReleve($avoir, $origine)) {
            return self::TROUVEE;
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

    /**
     * Les numéros des factures d'origine à demander au portail, pour ce login :
     * celles des avoirs en attente qui ne sont ni dans Selflow ni dans le
     * relevé. Lu au moment du lancement, pour ne rien demander de trop.
     *
     * @return array{issued: array<int, string>, received: array<int, string>, du: string, au: string}
     */
    public function manquantes(string $login): array
    {
        $vide = ['issued' => [], 'received' => [], 'du' => $this->plancher(), 'au' => now()->toDateString()];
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
        $au = null;
        foreach ($avoirs as $avoir) {
            $origine = self::origineDe($avoir);
            if ($origine === '') {
                continue;
            }
            $listing = $avoir->liste_portail === 'received' ? 'received' : 'issued';
            $voulues[$listing][$origine] = true;
            $date = $avoir->date_facture?->toDateString();
            if ($date && ($au === null || $date > $au)) {
                $au = $date;
            }
        }

        // Ce que Selflow ou le relevé ont déjà n'est pas redemandé.
        $deja = PortailFneFactureRecue::where('entreprise_id', $entreprise->id)
            ->where('subtype', 'normal')
            ->whereIn('reference', array_keys($voulues['issued'] + $voulues['received']))
            ->pluck('reference')->flip();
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
            'au'       => $au ?? now()->toDateString(),
        ];
    }

    /**
     * Range dans le relevé les factures d'origine que le robot a rapportées.
     *
     * Chaque fichier n'est lu qu'une fois (son empreinte). Les factures
     * passent par le rangement des relevés de ventes et d'achats, comme
     * celles de l'année. Quand un fichier nouveau arrive, les avoirs qui
     * l'attendaient sont relancés.
     *
     * @return int le nombre de fichiers lus
     */
    public function importer(?string $login = null): int
    {
        $dossier = self::dossier();
        if (! is_dir($dossier)) {
            return 0;
        }

        $login = trim((string) $login);
        $fichiers = glob($dossier . DIRECTORY_SEPARATOR . ($login !== '' ? $login . '_' : '') . '*.json') ?: [];
        sort($fichiers);

        $lus = 0;
        $entreprises = [];
        foreach ($fichiers as $chemin) {
            $empreinte = hash_file('sha256', $chemin);
            if (PortailFneImport::where('fichier_empreinte', $empreinte)->exists()) {
                continue;
            }

            $contenu = json_decode((string) file_get_contents($chemin), true);
            $loginDuFichier = is_array($contenu) ? trim((string) ($contenu['login'] ?? '')) : '';
            if ($loginDuFichier === '' || ! is_array($contenu['factures'] ?? null)) {
                Log::warning('[portail FNE] origines : fichier illisible, écarté — ' . basename($chemin));
                PortailFneImport::create([
                    'login' => $loginDuFichier ?: '?', 'date_scraping' => now()->toDateString(), 'type' => self::TYPE_IMPORT,
                    'fichier_nom' => basename($chemin), 'fichier_empreinte' => $empreinte,
                    'statut' => PortailFneImport::STATUT_ERREUR, 'message' => 'Fichier des factures d\'origine illisible.',
                ]);

                continue;
            }

            $entreprise = EntreprisePortailFne::pour($loginDuFichier);
            $factures = array_values(array_filter($contenu['factures'], 'is_array'));

            DB::transaction(function () use ($chemin, $empreinte, $loginDuFichier, $entreprise, $factures) {
                $import = PortailFneImport::create([
                    'entreprise_id'     => $entreprise?->id,
                    'login'             => $loginDuFichier,
                    'date_scraping'     => now()->toDateString(),
                    'type'              => self::TYPE_IMPORT,
                    'fichier_nom'       => basename($chemin),
                    'fichier_empreinte' => $empreinte,
                    'statut'            => PortailFneImport::STATUT_IMPORTE,
                    'importe_at'        => now(),
                    'lignes_importees'  => count($factures),
                ]);

                $emises = array_values(array_filter($factures, fn ($f) => ($f['listing_source'] ?? null) === 'issued' && ($f['subtype'] ?? null) === 'normal'));
                $recues = array_values(array_filter($factures, fn ($f) => ($f['listing_source'] ?? null) === 'received' && ($f['subtype'] ?? null) === 'normal'));
                if ($emises !== []) {
                    app(ImportFacturesEmisesService::class)->rangerLesFacturesEmises($import, $emises);
                }
                if ($recues !== []) {
                    app(ImportFacturesRecuesService::class)->rangerLesFactures($import, $recues);
                }
            });

            Log::info(sprintf('[portail FNE] origines[%s] : %d facture(s) d\'origine rapportée(s) par le portail.', $loginDuFichier, count($factures)));
            $lus++;
            if ($entreprise) {
                $entreprises[$entreprise->id] = $entreprise;
            }
        }

        foreach ($entreprises as $entreprise) {
            $this->relancerLesAvoirsQuiAttendent($entreprise);
        }

        return $lus;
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

    private function dansLeReleve(PortailFneFactureRecue $avoir, string $origine): bool
    {
        return PortailFneFactureRecue::where('entreprise_id', $avoir->entreprise_id)
            ->where('reference', $origine)
            ->where('subtype', 'normal')
            ->exists();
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

        app(IntegrationPortailEnArrierePlan::class)->demander($entreprise, (int) ($etat['utilisateur'] ?? 0), (bool) ($etat['reconnus'] ?? false));
        ArtisanEnArrierePlan::lancer('integration-portail', ['portail-fne:integrer-demandes --secondes=1200'], 21);
    }
}
