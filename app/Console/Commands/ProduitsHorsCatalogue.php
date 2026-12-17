<?php

namespace App\Console\Commands;

use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Admin\Modeles\Produit;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Des articles présents en stock, en inventaire ou dans les entrées d'un point
 * de vente, mais absents de son catalogue — retour du 17/12/2026
 * (LA GLOIRE DISTRIBUTION 2, sites MBATTO et EDEN 1).
 *
 * Le catalogue d'un site montre `Produit::actifs()->visiblesAuSite($site)`.
 * L'inventaire, le stock et l'écran d'entrée montrent
 * `visiblesEnStock()->visiblesAuSite($site)`, qui garde aussi l'article
 * **archivé** tant qu'il porte une quantité. La commande rejoue exactement la
 * requête du catalogue, puis cherche ce que le site porte et qu'elle ne rend
 * pas : fiche de stock avec quantité, ou mouvements sur le site. Chaque
 * article trouvé reçoit sa cause.
 *
 * Elle relève aussi les codes de l'entreprise : référence vide ou en double,
 * fiche référencée sans N° de site, N° de site en double.
 *
 * Sans `--appliquer`, rien n'est écrit (simulation). Avec `--appliquer`, et
 * seulement pour l'entreprise désignée :
 *
 * - archivé qui porte encore une quantité : remis au catalogue (`actif`) ;
 * - fiche du site non référencée : référencée, et numérotée si besoin ;
 * - mouvements sur le site sans fiche : fiche créée, quantité et CUMP repris
 *   tels quels du dernier mouvement du site ;
 * - référence vide : générée ; référence en double : le plus ancien article
 *   garde la sienne, les autres en reçoivent une nouvelle ;
 * - N° de site manquant ou en double : numéro suivant du site.
 *
 * Les quantités, les CUMP et les prix existants ne sont jamais modifiés ni
 * arrondis. Un article d'une autre entreprise, ou supprimé, est seulement
 * signalé.
 *
 *   php artisan selflow:produits-hors-catalogue 28
 *   php artisan selflow:produits-hors-catalogue 28 --site=MBATTO --site="EDEN 1"
 *   php artisan selflow:produits-hors-catalogue 28 --site=MBATTO --site="EDEN 1" --appliquer
 */
class ProduitsHorsCatalogue extends Command
{
    protected $signature = 'selflow:produits-hors-catalogue
                            {entreprise : identifiant ou nom de l\'entreprise}
                            {--site=* : identifiant ou nom du point de vente (plusieurs possibles ; tous par défaut)}
                            {--appliquer : écrire les corrections (sans cette option : simulation, rien n\'est modifié)}';

    protected $description = 'Articles en stock, en inventaire ou en entrée absents du catalogue d\'un site, et codes à corriger : constat, puis correction (--appliquer).';

    private const CAUSES = [
        'archive'          => 'Archivé, mais porte encore du stock',
        'statut_inconnu'   => 'Statut ni actif ni archivé',
        'dereference'      => 'Fiche du site non référencée',
        'sans_fiche'       => 'Mouvements sur le site, sans fiche de stock',
        'autre_entreprise' => 'Article d\'une autre entreprise',
        'supprime'         => 'Article supprimé (mouvements orphelins)',
        'autre'            => 'Cause non reconnue',
    ];

    private bool $appliquer = false;

    private bool $aNumero = false;

    /** Prochain N° libre par site, tenu en mémoire : la simulation n'écrit rien. */
    private array $prochainNumero = [];

    public function handle(): int
    {
        $this->appliquer = (bool) $this->option('appliquer');
        $this->aNumero = Schema::hasColumn('stocks', 'numero_produit');

        $entreprise = $this->trouverEntreprise(trim((string) $this->argument('entreprise')));
        if (! $entreprise) {
            return self::FAILURE;
        }

        $sites = $this->trouverSites($entreprise, (array) $this->option('site'));
        if ($sites === null) {
            return self::FAILURE;
        }

        $this->info("Entreprise #{$entreprise->id} {$entreprise->nom}");
        $this->line($this->appliquer
            ? 'Mode CORRECTION : les corrections ci-dessous sont écrites.'
            : 'Mode SIMULATION : rien n\'est modifié. Relancer avec --appliquer pour corriger.');
        $this->newLine();

        $totalCatalogue = 0;
        $totalCodes = 0;

        // Tout ou rien : une correction interrompue ne laisse rien à moitié.
        DB::transaction(function () use ($entreprise, $sites, &$totalCatalogue, &$totalCodes) {
            foreach ($sites as $site) {
                $totalCatalogue += $this->traiterSite($entreprise, $site);
            }

            $totalCodes += $this->traiterReferences($entreprise);
            foreach ($sites as $site) {
                $totalCodes += $this->traiterNumerosDuSite($site);
            }
        });

        $this->newLine();
        $verbe = $this->appliquer ? 'corrigé(s)' : 'à corriger';
        $this->info("Bilan : {$totalCatalogue} article(s) absent(s) du catalogue, {$totalCodes} code(s) {$verbe}.");
        if (! $this->appliquer && ($totalCatalogue + $totalCodes) > 0) {
            $this->line('Relancer la même commande avec --appliquer pour écrire les corrections.');
        }

        return self::SUCCESS;
    }

    // ─── Articles absents du catalogue ───────────────────────────────────

    private function traiterSite(Entreprise $entreprise, PointDeVente $site): int
    {
        // 1. Exactement ce que le catalogue du site affiche.
        $auCatalogue = Produit::where('entreprise_id', $entreprise->id)
            ->actifs()
            ->visiblesAuSite($site->id)
            ->pluck('id')
            ->flip();

        // 2. Ce que le site porte : une fiche avec quantité, ou des mouvements.
        $fiches = DB::table('stocks')
            ->where('point_de_vente_id', $site->id)
            ->get()
            ->keyBy('produit_id');

        $mouvements = DB::table('mouvements_stock')
            ->where('point_de_vente_id', $site->id)
            ->select('produit_id', DB::raw('COUNT(*) as nombre'), DB::raw('MAX(id) as dernier_id'), DB::raw('MAX(created_at) as dernier_le'))
            ->groupBy('produit_id')
            ->get()
            ->keyBy('produit_id');

        $presents = $fiches->filter(fn ($f) => (float) $f->quantite_disponible != 0)->keys()
            ->merge($mouvements->keys())
            ->unique()
            ->reject(fn ($id) => $auCatalogue->has($id))
            ->values();

        $produits = DB::table('produits')->whereIn('id', $presents->all())->get()->keyBy('id');

        // Stock de l'article sur tous les sites de l'entreprise : un archivé
        // n'apparaît en inventaire et en entrée que s'il en reste quelque part.
        $sitesEntreprise = DB::table('points_de_vente')->where('entreprise_id', $entreprise->id)->pluck('id');
        $stockEntreprise = DB::table('stocks')
            ->whereIn('produit_id', $presents->all())
            ->whereIn('point_de_vente_id', $sitesEntreprise->all())
            ->where('quantite_disponible', '!=', 0)
            ->pluck('produit_id')
            ->flip();

        $lignes = [];
        $nombre = 0;

        foreach ($presents as $produitId) {
            $produit = $produits->get($produitId);
            $fiche = $fiches->get($produitId);
            $mvt = $mouvements->get($produitId);

            $cause = $this->cause($entreprise, $produit, $fiche, $mvt, $stockEntreprise->has($produitId));
            if ($cause === null) {
                // Archivé sans stock nulle part : ni l'inventaire ni l'entrée ne
                // le montrent ; archivé volontairement, il reste rangé.
                continue;
            }

            $correction = $this->corriger($cause, $produit, $fiche, $mvt, $site);
            $nombre++;
            $lignes[] = [
                $produitId,
                $produit->reference ?? '—',
                $fiche->numero_produit ?? '—',
                $produit->nom ?? '(article supprimé)',
                $produit->statut ?? '—',
                $fiche ? (string) $fiche->quantite_disponible : 'pas de fiche',
                $fiche ? ((bool) $fiche->reference ? 'oui' : 'non') : '—',
                $mvt ? "{$mvt->nombre} (dernier {$mvt->dernier_le})" : '0',
                self::CAUSES[$cause],
                $correction,
            ];
        }

        $this->info("Point de vente #{$site->id} {$site->nom} — {$auCatalogue->count()} article(s) au catalogue, {$nombre} absent(s) du catalogue");

        if ($lignes === []) {
            $this->line('  Aucun article du stock, de l\'inventaire ou des entrées n\'est absent du catalogue.');
            $this->newLine();

            return 0;
        }

        $this->table(
            ['Id', 'Référence', 'N° site', 'Article', 'Statut', 'Qté sur le site', 'Référencé au site', 'Mouvements', 'Cause', $this->appliquer ? 'Correction faite' : 'Correction prévue'],
            $lignes
        );
        $this->newLine();

        return $nombre;
    }

    private function cause(Entreprise $entreprise, ?object $produit, ?object $fiche, ?object $mvt, bool $enStockDansLEntreprise): ?string
    {
        if (! $produit) {
            return 'supprime';
        }
        if ((int) $produit->entreprise_id !== (int) $entreprise->id) {
            return 'autre_entreprise';
        }
        if ($produit->statut === 'archive') {
            return $enStockDansLEntreprise ? 'archive' : null;
        }
        if ($produit->statut !== 'actif') {
            return 'statut_inconnu';
        }
        if ($fiche && ! (bool) $fiche->reference) {
            return 'dereference';
        }
        if (! $fiche && $mvt) {
            return 'sans_fiche';
        }

        return 'autre';
    }

    private function corriger(string $cause, ?object $produit, ?object $fiche, ?object $mvt, PointDeVente $site): string
    {
        switch ($cause) {
            case 'archive':
            case 'statut_inconnu':
                if ($this->appliquer) {
                    DB::table('produits')->where('id', $produit->id)->update(['statut' => 'actif', 'updated_at' => now()]);
                }

                return 'remis au catalogue (actif)' . $this->rattacherAuSite($fiche, $mvt, $produit, $site);

            case 'dereference':
            case 'sans_fiche':
                return ltrim($this->rattacherAuSite($fiche, $mvt, $produit, $site), ' ,');

            default:
                return 'aucune : à examiner (envoyer cette sortie)';
        }
    }

    /** La fiche du site, référencée : référencer l'existante, ou la créer d'après les mouvements. */
    private function rattacherAuSite(?object $fiche, ?object $mvt, object $produit, PointDeVente $site): string
    {
        if ($fiche) {
            return (bool) $fiche->reference ? '' : $this->referencer($fiche, $site);
        }
        if (! $mvt) {
            return '';
        }

        // Quantité et CUMP repris tels quels du dernier mouvement du site.
        $dernier = DB::table('mouvements_stock')->where('id', $mvt->dernier_id)->first();
        $quantite = $dernier->stock_apres ?? 0;
        $cump = $dernier->cump_apres ?? 0;
        $numero = $this->aNumero ? $this->numeroSuivant($site->id) : null;

        if ($this->appliquer) {
            $ligne = [
                'produit_id'          => $produit->id,
                'point_de_vente_id'   => $site->id,
                'quantite_disponible' => $quantite,
                'cump'                => $cump,
                'stock_minimum'       => 5,
                'stock_maximum'       => 100,
                'reference'           => true,
                'created_at'          => now(),
                'updated_at'          => now(),
            ];
            if ($this->aNumero) {
                $ligne['numero_produit'] = $numero;
            }
            DB::table('stocks')->insert($ligne);
        }

        return ", fiche créée au site, quantité {$quantite} (dernier mouvement)" . ($numero ? ", N° {$numero}" : '');
    }

    private function numeroSuivant(int $siteId): int
    {
        if (! isset($this->prochainNumero[$siteId])) {
            $this->prochainNumero[$siteId] = ((int) DB::table('stocks')->where('point_de_vente_id', $siteId)->max('numero_produit')) + 1;
        }

        return $this->prochainNumero[$siteId]++;
    }

    /** Référence la fiche du site et lui donne un N° s'il en manque. */
    private function referencer(object $fiche, PointDeVente $site): string
    {
        $numero = ($this->aNumero && empty($fiche->numero_produit)) ? $this->numeroSuivant($site->id) : null;

        if ($this->appliquer) {
            $maj = ['reference' => true, 'updated_at' => now()];
            if ($numero) {
                $maj['numero_produit'] = $numero;
            }
            DB::table('stocks')->where('id', $fiche->id)->update($maj);
        }

        return ', référencé au site' . ($numero ? ", N° {$numero}" : '');
    }

    // ─── Codes ───────────────────────────────────────────────────────────

    /** Références d'article vides ou en double dans l'entreprise. */
    private function traiterReferences(Entreprise $entreprise): int
    {
        $produits = DB::table('produits')
            ->where('entreprise_id', $entreprise->id)
            ->orderBy('id')
            ->get(['id', 'nom', 'reference', 'categorie_id', 'statut']);

        $lignes = [];
        $vues = [];

        foreach ($produits as $p) {
            $cle = mb_strtoupper(trim((string) $p->reference));
            $motif = null;
            if ($cle === '') {
                $motif = 'référence vide';
            } elseif (isset($vues[$cle])) {
                $motif = "même référence que l'article #{$vues[$cle]}";
            } else {
                $vues[$cle] = $p->id;
            }

            if ($motif === null) {
                continue;
            }

            $nouvelle = $this->nouvelleReference($entreprise->id, $p->categorie_id, $vues);
            $vues[mb_strtoupper($nouvelle)] = $p->id;

            if ($this->appliquer) {
                DB::table('produits')->where('id', $p->id)->update(['reference' => $nouvelle, 'updated_at' => now()]);
            }

            $lignes[] = [$p->id, $p->nom, $p->statut, $p->reference ?? '—', $motif, $nouvelle];
        }

        $this->info('Références des articles de l\'entreprise — ' . count($lignes) . ' à corriger');
        if ($lignes === []) {
            $this->line('  Aucune référence vide ni en double.');
            $this->newLine();

            return 0;
        }

        $this->table(['Id', 'Article', 'Statut', 'Référence actuelle', 'Motif', $this->appliquer ? 'Nouvelle référence' : 'Référence prévue'], $lignes);
        $this->newLine();

        return count($lignes);
    }

    /**
     * Une référence libre, sur le modèle de `Produit::genererReference()`,
     * qui tient compte aussi de celles déjà prévues dans cette passe (la
     * simulation n'écrit rien, la base ne les connaît donc pas encore).
     */
    private function nouvelleReference(int $entrepriseId, $categorieId, array $prises): string
    {
        $prefixe = 'PROD';
        if ($categorieId) {
            $p = DB::table('categories')->where('id', $categorieId)->value('prefixe');
            if (trim((string) $p) !== '') {
                $prefixe = strtoupper(trim((string) $p));
            }
        }

        $sequence = DB::table('produits')->where('entreprise_id', $entrepriseId)->where('categorie_id', $categorieId)->count() + 1;

        do {
            $reference = $prefixe . '-' . str_pad((string) $sequence, 5, '0', STR_PAD_LEFT);
            $prise = isset($prises[mb_strtoupper($reference)])
                || DB::table('produits')->where('entreprise_id', $entrepriseId)->where('reference', $reference)->exists();
            $sequence++;
        } while ($prise);

        return $reference;
    }

    /** N° de site manquant sur une fiche référencée, ou en double sur le site. */
    private function traiterNumerosDuSite(PointDeVente $site): int
    {
        if (! $this->aNumero) {
            return 0;
        }

        $fiches = DB::table('stocks')
            ->join('produits', 'produits.id', '=', 'stocks.produit_id')
            ->where('stocks.point_de_vente_id', $site->id)
            ->where('stocks.reference', true)
            ->orderBy('stocks.id')
            ->get(['stocks.id', 'stocks.numero_produit', 'produits.id as produit_id', 'produits.nom']);

        $vus = [];
        $lignes = [];

        foreach ($fiches as $f) {
            $motif = null;
            if (empty($f->numero_produit)) {
                $motif = 'sans N°';
            } elseif (isset($vus[(int) $f->numero_produit])) {
                $motif = "N° déjà pris par l'article #{$vus[(int) $f->numero_produit]}";
            } else {
                $vus[(int) $f->numero_produit] = $f->produit_id;
            }

            if ($motif === null) {
                continue;
            }

            $nouveau = $this->numeroSuivant($site->id);
            if ($this->appliquer) {
                DB::table('stocks')->where('id', $f->id)->update(['numero_produit' => $nouveau, 'updated_at' => now()]);
            }
            $lignes[] = [$f->produit_id, $f->nom, $f->numero_produit ?? '—', $motif, $nouveau];
        }

        $this->info("N° des articles au point de vente #{$site->id} {$site->nom} — " . count($lignes) . ' à corriger');
        if ($lignes === []) {
            $this->line('  Aucun N° manquant ni en double.');
            $this->newLine();

            return 0;
        }

        $this->table(['Id', 'Article', 'N° actuel', 'Motif', $this->appliquer ? 'Nouveau N°' : 'N° prévu'], $lignes);
        $this->newLine();

        return count($lignes);
    }

    // ─── Recherche de l'entreprise et des sites ──────────────────────────

    private function trouverEntreprise(string $cle): ?Entreprise
    {
        if ($cle === '') {
            $this->error('Précisez l\'entreprise (identifiant ou nom).');

            return null;
        }

        if (ctype_digit($cle)) {
            $e = Entreprise::find((int) $cle);
            if (! $e) {
                $this->error("Aucune entreprise #{$cle}.");
            }

            return $e;
        }

        $exacte = Entreprise::whereRaw('LOWER(TRIM(nom)) = ?', [mb_strtolower($cle)])->get();
        if ($exacte->count() === 1) {
            return $exacte->first();
        }

        // Un nom approché : « LA GLOIRE DISTRIBUTION 2 » peut être enregistré
        // « GLOIRE DISTRIBUSTION SARL 2 ». On liste, on ne devine pas.
        $mots = collect(preg_split('/\s+/', mb_strtolower($cle)))
            ->filter(fn ($m) => mb_strlen($m) >= 4 && ! in_array($m, ['sarl', 'distribution'], true));
        $candidates = $exacte->isNotEmpty() ? $exacte : Entreprise::query()
            ->where(function ($q) use ($mots, $cle) {
                $q->where('nom', 'like', '%' . $cle . '%');
                foreach ($mots as $m) {
                    $q->orWhereRaw('LOWER(nom) like ?', ['%' . $m . '%']);
                }
            })
            ->orderBy('id')
            ->limit(20)
            ->get();

        if ($candidates->count() === 1 && $exacte->isEmpty() && str_contains(mb_strtolower($candidates->first()->nom), mb_strtolower($cle))) {
            return $candidates->first();
        }

        $this->error("Entreprise « {$cle} » : pas de correspondance unique. Relancez avec l'identifiant.");
        $this->listerEntreprises($candidates);

        return null;
    }

    private function listerEntreprises(Collection $entreprises): void
    {
        if ($entreprises->isEmpty()) {
            return;
        }
        $this->table(['Id', 'Entreprise', 'Points de vente'], $entreprises->map(fn ($e) => [
            $e->id,
            $e->nom,
            PointDeVente::where('entreprise_id', $e->id)->orderBy('nom')->pluck('nom')->implode(', '),
        ])->all());
    }

    /** @return Collection<int, PointDeVente>|null */
    private function trouverSites(Entreprise $entreprise, array $saisies): ?Collection
    {
        $tous = PointDeVente::where('entreprise_id', $entreprise->id)->orderBy('nom')->get();

        if ($tous->isEmpty()) {
            $this->error('Cette entreprise n\'a aucun point de vente.');

            return null;
        }

        $saisies = array_values(array_filter(array_map('trim', $saisies), fn ($s) => $s !== ''));
        if ($saisies === []) {
            return $tous;
        }

        $normal = fn ($t) => preg_replace('/[^a-z0-9]/', '', mb_strtolower(\Illuminate\Support\Str::ascii((string) $t)));
        // MBATO / MBATTO : une lettre doublée près.
        $simple = fn ($t) => preg_replace('/(.)\1+/', '$1', $normal($t));
        $correspond = fn ($site, string $saisie) => ctype_digit($saisie)
            ? (int) $site->id === (int) $saisie
            : (str_contains($normal($site->nom), $normal($saisie)) || str_contains($simple($site->nom), $simple($saisie)));

        $retenus = collect();
        $introuvables = [];
        foreach ($saisies as $saisie) {
            $trouves = $tous->filter(fn ($s) => $correspond($s, $saisie));
            if ($trouves->isEmpty()) {
                $introuvables[] = $saisie;
            }
            $retenus = $retenus->merge($trouves);
        }

        if ($introuvables !== []) {
            $this->warn('Introuvable dans cette entreprise : '.implode(', ', $introuvables).'. Ses points de vente :');
            $this->table(['Id', 'Point de vente'], $tous->map(fn ($s) => [$s->id, $s->nom])->all());

            // 17/12/2026 : EDEN 1 n'était pas dans l'entreprise annoncée.
            // On montre où ce nom existe, sans rien traiter ailleurs.
            $ailleurs = PointDeVente::where('entreprise_id', '!=', $entreprise->id)->orderBy('entreprise_id')->get()
                ->filter(fn ($s) => collect($introuvables)->contains(fn ($saisie) => $correspond($s, $saisie)));
            if ($ailleurs->isEmpty()) {
                $this->warn('Aucune autre entreprise n\'a de point de vente à ce nom.');
            } else {
                $noms = Entreprise::whereIn('id', $ailleurs->pluck('entreprise_id')->unique())->pluck('nom', 'id');
                $this->warn('Ce nom existe dans d\'autres entreprises (non traitées ici) :');
                $this->table(['Id entreprise', 'Entreprise', 'Id point de vente', 'Point de vente'], $ailleurs->map(fn ($s) => [
                    $s->entreprise_id, $noms[$s->entreprise_id] ?? '?', $s->id, $s->nom,
                ])->values()->all());
            }
            $this->newLine();
        }

        if ($retenus->isEmpty()) {
            $this->error('Aucun des points de vente demandés n\'est dans cette entreprise.');

            return null;
        }

        return $retenus->unique('id')->values();
    }
}
