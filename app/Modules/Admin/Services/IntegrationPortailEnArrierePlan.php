<?php

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Modeles\Entreprise;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * « Tout intégrer » sans tenir la page ouverte (23/11/2026).
 *
 * La boucle tournait dans le navigateur : quitter la page, changer
 * d'entreprise ou revenir au superadmin l'arrêtait, et la page restait
 * occupée tant qu'elle tournait. La demande est maintenant notée ici ; le
 * planificateur du serveur (chaque minute) l'exécute par lots, et la page,
 * quand on y revient, affiche où en est le travail.
 */
class IntegrationPortailEnArrierePlan
{
    private const CLE = 'integration_portail_';
    private const DEMANDES = 'integration_portail_demandes';

    /** Le dernier lot n'a rien fait : un autre tournait pour la même entreprise. */
    private bool $occupe = false;

    public function __construct(private IntegrationFacturePortailService $service)
    {
    }

    public static function etat(int $entrepriseId): ?array
    {
        return Cache::get(self::CLE . $entrepriseId);
    }

    public function demander(Entreprise $entreprise, int $utilisateurId, bool $reconnus, ?string $nature = null): array
    {
        $etat = self::etat($entreprise->id);
        if ($etat && in_array($etat['etat'], ['en_attente', 'en_cours'], true)) {
            return $etat;
        }

        // Une seule section (22/12/2026), ou toutes.
        $nature = isset(IntegrationFacturePortailService::LIBELLES[$nature ?? '']) ? $nature : null;

        // Le rapprochement avec ce que Selflow connaît se fait ici, une fois,
        // et non à chaque lot (16/12/2026).
        $etat = [
            'etat' => 'en_attente', 'reconnus' => $reconnus, 'nature' => $nature,
            'section' => $nature ? IntegrationFacturePortailService::LIBELLES[$nature] : null, 'utilisateur' => $utilisateurId,
            'faites' => 0, 'deja' => 0, 'a_la_main' => [], 'motifs' => [], 'attente' => [],
            'restantes' => $this->candidates($entreprise, [], $reconnus, true, $nature)->count(),
            'demande_le' => now()->toIso8601String(), 'maj_le' => now()->toIso8601String(),
        ];
        Cache::put(self::CLE . $entreprise->id, $etat, now()->addDay());
        Cache::forever(self::DEMANDES, array_values(array_unique(array_merge((array) Cache::get(self::DEMANDES, []), [$entreprise->id]))));

        return $etat;
    }

    /**
     * Un lot pour une entreprise ; rend l'état à jour.
     *
     * Un seul lot à la fois par entreprise (16/12/2026) : le processus du
     * serveur, le clic « Tout intégrer » et la page qui suit la progression
     * lançaient chacun leurs lots, sur les mêmes pièces, en même temps. Ils
     * s'attendaient l'un l'autre, et le second trouvait la pièce « déjà dans
     * Selflow » : elle partait « à compléter à la main ».
     */
    public function lot(Entreprise $entreprise, int $taille = 20): ?array
    {
        $verrou = Cache::lock('integration-portail-lot:' . $entreprise->id, 300);
        $this->occupe = ! $verrou->get();
        if ($this->occupe) {
            return self::etat($entreprise->id);
        }

        try {
            return $this->unLot($entreprise, $taille);
        } finally {
            $verrou->release();
        }
    }

    private function unLot(Entreprise $entreprise, int $taille): ?array
    {
        $etat = self::etat($entreprise->id);
        if (! $etat || $etat['etat'] === 'termine') {
            // Plus rien à faire pour elle : elle sort de la liste des demandes.
            Cache::forever(self::DEMANDES, array_values(array_diff((array) Cache::get(self::DEMANDES, []), [$entreprise->id])));

            return $etat;
        }

        $etat['etat'] = 'en_cours';
        $etat['deja'] ??= 0;
        $etat['motifs'] ??= [];
        $etat['attente'] ??= [];
        // Une liste légère (numéros et natures), et les seules pièces du lot
        // lues en entier (16/12/2026) : chaque lot relisait les 6 556 pièces,
        // leurs lignes et deux requêtes par pièce reçue.
        $candidates = $this->candidates($entreprise, array_merge($etat['a_la_main'], $etat['attente']), $etat['reconnus'], false, $etat['nature'] ?? null);
        $lot = $this->service->completes($candidates->take($taille));
        $this->service->oublierLaMemoire();
        $this->service->limiterA($etat['nature'] ?? null);
        $traitees = 0;
        foreach ($lot as $facture) {
            $traitees++;
            try {
                $this->service->integrer($facture, $entreprise, (int) $etat['utilisateur']);
                $etat['faites']++;
            } catch (PieceDejaDansSelflow $e) {
                // Déjà saisie : on la rapproche de ce qui existe, elle sort
                // de la liste. Sinon (saisie ailleurs), elle reste à voir.
                if ($this->service->rapprocherCeQueSelflowConnait($entreprise, [$facture->id]) > 0
                    || $this->service->dejaRangee($facture)) {
                    $etat['deja']++;
                } else {
                    $this->aLaMain($etat, $facture, $e->getMessage());
                }
            } catch (OrigineDemandeeAuPortail $e) {
                // L'avoir attend sa facture d'origine, que le robot va chercher
                // sur le portail : rien à faire à la main (16/12/2026). Il
                // repart seul quand elle arrive.
                $etat['attente'][] = $facture->id;
            } catch (\DomainException $e) {
                $this->aLaMain($etat, $facture, $e->getMessage());
            } catch (\Throwable $e) {
                Log::error('[portail FNE] intégration impossible de ' . $facture->reference . ' : ' . $e->getMessage());
                $this->aLaMain($etat, $facture, 'Erreur : ' . $e->getMessage());
            }
        }

        $this->service->limiterA(null);

        $etat['restantes'] = max(0, $candidates->count() - $traitees);
        $etat['maj_le'] = now()->toIso8601String();
        if ($etat['restantes'] === 0) {
            $etat['etat'] = 'termine';
            Cache::forever(self::DEMANDES, array_values(array_diff((array) Cache::get(self::DEMANDES, []), [$entreprise->id])));
        }
        Cache::put(self::CLE . $entreprise->id, $etat, now()->addDay());

        return $etat;
    }

    /** Le passage du planificateur : toutes les demandes, pendant au plus ~25 s (le serveur reste disponible pour les pages). */
    public function traiterLesDemandes(int $secondes = 25): void
    {
        $fin = microtime(true) + $secondes;
        foreach ((array) Cache::get(self::DEMANDES, []) as $id) {
            $entreprise = Entreprise::find($id);
            if (! $entreprise) {
                Cache::forever(self::DEMANDES, array_values(array_diff((array) Cache::get(self::DEMANDES, []), [$id])));

                continue;
            }
            do {
                $etat = $this->lot($entreprise, 50);
                if ($this->occupe) {
                    // Un lot tourne déjà ailleurs : on attend qu'il finisse.
                    usleep(500_000);
                }
            } while ($etat && $etat['etat'] !== 'termine' && microtime(true) < $fin);
            if (microtime(true) >= $fin) {
                return;
            }
        }
    }

    /**
     * Une pièce laissée à compléter à la main, avec la raison (16/12/2026) :
     * « 3 à compléter à la main » ne disait pas pourquoi.
     */
    private function aLaMain(array &$etat, $facture, string $motif): void
    {
        $etat['a_la_main'][] = $facture->id;
        $motif = mb_substr($motif, 0, 240);
        Log::info('[portail FNE] à compléter à la main : ' . $facture->reference . ' : ' . $motif);
        if (count($etat['motifs']) < 30) {
            $etat['motifs'][$facture->id] = $motif;
        }
    }

    public static function oublier(int $entrepriseId): void
    {
        Cache::forget(self::CLE . $entrepriseId);
    }

    private function candidates(Entreprise $entreprise, array $ecartees, bool $reconnus, bool $rapprocher, ?string $nature = null)
    {
        $ecartees = array_flip($ecartees);
        $candidates = $this->service->enAttente($entreprise, $rapprocher)
            ->reject(fn ($f) => isset($ecartees[$f->id])
                || ($nature !== null && IntegrationFacturePortailService::nature($f) !== $nature))
            ->values();

        return $reconnus ? $this->service->filtrerReconnus($entreprise, $candidates) : $candidates;
    }
}
