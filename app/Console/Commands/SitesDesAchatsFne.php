<?php

namespace App\Console\Commands;

use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Admin\Modeles\PortailFneFactureRecue;
use App\Modules\Admin\Services\IntegrationFacturePortailService;
use App\Modules\Admin\Services\SiteDUneFactureRecueService;
use Illuminate\Console\Command;

/**
 * Ce que la règle du 22/12/2026 donne sur les factures d'achat du portail FNE.
 *
 * Lecture seule. Pour chaque entreprise à plusieurs points de vente : où
 * iraient les pièces en attente et pourquoi ; combien d'achats déjà intégrés
 * iraient ailleurs (rien n'est déplacé : le stock et les écritures suivraient) ;
 * et ce que les fournisseurs écrivent vraiment dans leurs textes libres, seul
 * endroit où le portail peut porter un point de livraison.
 */
class SitesDesAchatsFne extends Command
{
    protected $signature = 'portail-fne:sites-des-achats
        {entreprise? : Identifiant de l\'entreprise ; toutes celles à plusieurs points de vente sinon}
        {--exemples=5 : Nombre d\'exemples montrés par rubrique}';

    protected $description = 'Constat du point de vente des factures d\'achat FNE : en attente, déjà intégrées, textes libres (lecture seule)';

    private const TEXTES = ['commercialMessage', 'description', 'footer', 'clientSellerName', 'clientCompanyName'];

    public function handle(IntegrationFacturePortailService $integration, SiteDUneFactureRecueService $regle): int
    {
        $this->line("Lecture seule : rien n'est modifié.");
        $exemples = max(0, (int) $this->option('exemples'));

        $entreprises = Entreprise::query()
            ->when($this->argument('entreprise'), fn ($q, $id) => $q->whereKey((int) $id))
            ->whereIn('id', PortailFneFactureRecue::query()->where('liste_portail', 'received')->distinct()->pluck('entreprise_id')->filter())
            ->orderBy('id')->get();

        $vues = 0;
        foreach ($entreprises as $entreprise) {
            $sites = PointDeVente::where('entreprise_id', $entreprise->id)->orderBy('id')->get();
            if ($sites->count() < 2 && ! $this->argument('entreprise')) {
                continue;
            }
            $vues++;
            $this->uneEntreprise($entreprise, $sites, $integration, $regle, $exemples);
            $integration->oublierLaMemoire();
        }

        if ($vues === 0) {
            $this->info('Aucune entreprise à plusieurs points de vente n\'a de facture d\'achat relevée au portail.');
        }

        return self::SUCCESS;
    }

    private function uneEntreprise(Entreprise $entreprise, $sites, IntegrationFacturePortailService $integration, SiteDUneFactureRecueService $regle, int $exemples): void
    {
        $siege = $regle->siege($sites, (string) $entreprise->nom);
        $this->newLine();
        $this->info("{$entreprise->nom} (n° {$entreprise->id})");
        $this->line('  Points de vente : ' . $sites->pluck('nom')->implode(', '));
        $this->line('  Siège reconnu : ' . ($siege?->nom ?? 'AUCUN (les factures sans point de livraison resteront à choisir à la main)'));

        $attente = array_fill_keys([SiteDUneFactureRecueService::LIVRAISON, SiteDUneFactureRecueService::SIEGE,
            SiteDUneFactureRecueService::UNIQUE, SiteDUneFactureRecueService::CHOISI, SiteDUneFactureRecueService::ORIGINE, SiteDUneFactureRecueService::AUCUN], 0);
        $integrees = $ailleursLivraison = $ailleursSiege = 0;
        $lues = $textes = $deplacables = [];

        PortailFneFactureRecue::query()->with(['lignes', 'achat:id,point_de_vente_id,numero_facture'])
            ->where('entreprise_id', $entreprise->id)->where('liste_portail', 'received')
            ->whereIn('subtype', ['normal', 'refund'])
            ->chunkById(200, function ($pieces) use ($entreprise, $sites, $integration, $regle, $exemples, &$attente, &$integrees, &$ailleursLivraison, &$ailleursSiege, &$lues, &$textes, &$deplacables) {
                foreach ($pieces as $piece) {
                    $brut = (array) ($piece->contenu_brut ?? []);
                    $designations = $piece->lignes->pluck('designation')->all();
                    foreach (self::TEXTES as $champ) {
                        $valeur = trim((string) (is_scalar($brut[$champ] ?? null) ? $brut[$champ] : ''));
                        if ($valeur !== '') {
                            $textes[$champ]['pieces'] = ($textes[$champ]['pieces'] ?? 0) + 1;
                            if (count($textes[$champ]['valeurs'] ?? []) < $exemples) {
                                $textes[$champ]['valeurs'][mb_substr((string) preg_replace('/\s+/u', ' ', $valeur), 0, 140)] = true;
                            }
                        }
                    }
                    foreach ($regle->livraisons($brut, $designations) as $lieu) {
                        $lues[$lieu] = ($lues[$lieu] ?? 0) + 1;
                    }

                    if ($piece->achat_id) {
                        $integrees++;
                        $avis = $regle->decider($sites, $brut, $designations, (string) $entreprise->nom);
                        if ($piece->subtype === 'normal' && $avis['site'] && $piece->achat && (int) $avis['site']->id !== (int) $piece->achat->point_de_vente_id) {
                            $avis['code'] === SiteDUneFactureRecueService::LIVRAISON ? $ailleursLivraison++ : $ailleursSiege++;
                            if (count($deplacables) < $exemples) {
                                $actuel = $sites->firstWhere('id', (int) $piece->achat->point_de_vente_id)?->nom ?? '?';
                                $deplacables[] = "{$piece->reference} ({$piece->achat->numero_facture}) : {$actuel} -> {$avis['site']->nom}, {$avis['raison']}";
                            }
                        }
                    } elseif (! in_array($piece->statut_rapprochement, [PortailFneFactureRecue::RAPPROCHEE, PortailFneFactureRecue::ECARTEE], true)) {
                        $attente[$integration->siteDeLAchat($piece, $entreprise, $piece->subtype === 'refund')['code']]++;
                    }
                }
            });

        $this->line('  En attente : ' . array_sum($attente));
        foreach (['livraison' => 'par le point de livraison', 'siege' => 'au siège', 'unique' => 'au seul point de vente', 'choisi' => 'déjà affectées', 'origine' => "avec leur facture d'origine", 'aucun' => 'à choisir à la main'] as $code => $libelle) {
            if ($attente[$code] > 0) {
                $this->line("    {$attente[$code]} {$libelle}");
            }
        }
        $this->line("  Déjà intégrées : {$integrees}, dont " . ($ailleursLivraison + $ailleursSiege) . " que la règle mettrait ailleurs ({$ailleursLivraison} par le point de livraison, {$ailleursSiege} au siège). Rien n'est déplacé.");
        foreach ($deplacables as $exemple) {
            $this->line('    ' . $exemple);
        }

        arsort($lues);
        $this->line('  Points de livraison lus : ' . ($lues === [] ? 'aucun' : count($lues)));
        foreach (array_slice($lues, 0, $exemples * 2, true) as $lieu => $nombre) {
            $this->line("    « {$lieu} » : {$nombre}");
        }
        $this->line('  Textes libres des fournisseurs :' . ($textes === [] ? ' aucun' : ''));
        foreach ($textes as $champ => $t) {
            $this->line("    {$champ} : {$t['pieces']} pièce(s)");
            foreach (array_keys($t['valeurs'] ?? []) as $valeur) {
                $this->line("      - {$valeur}");
            }
        }
    }
}
