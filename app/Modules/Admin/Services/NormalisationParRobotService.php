<?php

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\FneCredential;
use App\Modules\Admin\Modeles\NormalisationRobot;
use App\Modules\Admin\Modeles\PortailFneFactureRecue;
use App\Modules\Admin\Modeles\Vente;
use Illuminate\Support\Facades\Log;

/**
 * La normalisation par le robot (30/11/2026, propriétaire, exception n° 3 de
 * la règle FNE) : pour une entreprise qui n'a pas de clé d'API mais dont les
 * accès au portail FNE sont confiés à Selflow, le robot saisit la facture
 * dans le formulaire « Générer la facture » du portail.
 *
 * `FneService` n'est pas touché : ce chemin est à côté. Selflow prépare la
 * facture champ par champ, dans les termes du formulaire du portail ; le
 * robot (`SCRAPER-PORTAIL-FNE/normaliser.js`) la saisit, compare le total
 * affiché par le portail à celui de Selflow et s'arrête s'il diffère ; en mode
 * « sauvegarder » (par défaut) il ne fait que sauvegarder, en mode « generer »
 * il fait certifier. La vente n'est marquée normalisée qu'avec la référence
 * rendue par le portail.
 */
class NormalisationParRobotService
{
    /**
     * Le bordereau d'achat (BAPA) confié au robot (01/12/2026) : le vendeur
     * (producteur), les articles, le paiement, et le total attendu.
     */
    public static function demanderBapa(\App\Modules\Admin\Modeles\Achat $achat, ?int $utilisateurId = null): NormalisationRobot
    {
        $achat->loadMissing(['pointDeVente.entreprise', 'fournisseur', 'details.produit']);
        $entreprise = $achat->pointDeVente->entreprise;
        $acces = self::accesPour($entreprise);
        if (! $acces) {
            throw new \DomainException('La normalisation de cette entreprise passe par l\'API.');
        }
        if ($achat->normalise || filled($achat->numero_fne)) {
            throw new \DomainException('Ce bordereau est déjà certifié.');
        }
        if (NormalisationRobot::where('achat_id', $achat->id)->where('statut', 'en_attente')->exists()) {
            throw new \DomainException('Ce bordereau est déjà confié au robot.');
        }

        $login = strtoupper(trim((string) $acces->ncc_associe));
        $demande = NormalisationRobot::create([
            'entreprise_id' => $entreprise->id, 'achat_id' => $achat->id, 'document' => 'bapa', 'login' => $login,
            'mode' => $acces->mode_normalisation_robot === 'generer' ? 'generer' : 'sauvegarder',
            'portail' => self::portail($acces), 'statut' => 'en_attente', 'utilisateur_id' => $utilisateurId,
        ]);

        $ht = 0.0;
        $articles = [];
        foreach ($achat->details as $d) {
            $base = (float) $d->quantite * (float) $d->prix_unitaire * (1 - (float) $d->remise_taux / 100);
            $ht += $base;
            $articles[] = [
                'quantite' => (float) $d->quantite, 'reference' => (string) ($d->produit->reference ?? $d->reference_produit ?? ''),
                'designation' => (string) ($d->libelle_virtuel ?: ($d->produit->nom ?? 'Article')), 'unite' => (string) ($d->unite ?: 'Unité'),
                'pu_ht' => (float) $d->prix_unitaire, 'remise' => (float) $d->remise_taux,
                // Le bordereau ne porte aucune TVA (règle FNE gelée).
                'code_tva' => 'TVAD', 'taux_tva' => 0.0, 'autres_taxes' => [], 'total_ht' => round($base, 2),
            ];
        }
        $vendeur = $achat->fournisseur;
        $formulaire = [
            'demande_id' => $demande->id, 'document' => 'bapa', 'achat_id' => $achat->id, 'numero_selflow' => $achat->numero_facture,
            'login' => $login, 'mode' => $demande->mode, 'portail' => $demande->portail,
            'mode_paiement' => self::modePaiementTexte((string) $achat->mode_paiement, $achat->moyen_bancaire),
            'rne' => (bool) $achat->est_rne, 'numero_rne' => $achat->numero_rne,
            'client' => [
                'nom' => (string) ($vendeur->nom ?? $achat->fournisseur_nom_bapa ?? 'Producteur'),
                'telephone' => (string) ($vendeur->telephone ?? ''), 'email' => (string) ($vendeur->email ?? ''), 'ncc' => (string) ($vendeur->ncc ?? ''),
            ],
            'autres_mentions' => (string) ($achat->autres_mentions ?? ''), 'pied_de_page' => (string) ($achat->pied_de_page ?? ''),
            'articles' => $articles, 'remise' => (float) ($achat->remise_taux ?? 0), 'taxes_ttc' => [],
            'attendu' => ['total_ht' => round($ht, 2), 'total_tva' => 0.0, 'total_ttc' => round((float) $achat->montant_ttc, 2), 'autres_taxes' => 0.0],
        ];
        file_put_contents(self::dossier('demandes/' . self::file($login, $demande->portail)) . '/' . $demande->id . '.json', json_encode($formulaire, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        return $demande;
    }

    /** À la place de l'API pour un bordereau : rend vrai quand le robot prend la relève. */
    public static function aLaPlaceDeLApiAchat(\App\Modules\Admin\Modeles\Achat $achat): bool
    {
        $achat->loadMissing('pointDeVente.entreprise');
        if (! self::routeRobot($achat->pointDeVente?->entreprise)) {
            return false;
        }
        try {
            $demande = self::demanderBapa($achat, auth()->id());
            NormalisationParRobotService::lancer($demande);
        } catch (\DomainException $e) {
            Log::info('[normalisation robot] ' . $achat->numero_facture . ' : ' . $e->getMessage());
        }

        return true;
    }

    /** Les modes de paiement du portail. */
    public const MODES = [
        'especes' => 'Espèces', 'carte' => 'Carte bancaire', 'cheque' => 'Chèque', 'mobile' => 'Mobile money',
        'virement' => 'Virement', 'terme' => 'À terme',
    ];

    /**
     * Le portail où le robot normalise pour cette entreprise : « test » par
     * défaut (01/12/2026), « production » une fois choisi dans Gestion FNE.
     */
    public static function portail(?FneCredential $acces = null): string
    {
        $choix = $acces && \App\Support\Structure::aColonne('fne_credentials', 'portail_normalisation_robot')
            ? $acces->portail_normalisation_robot
            : config('selflow.portail_fne.normalisation_robot.portail');

        return $choix === 'production' ? 'production' : 'test';
    }

    public static function actif(): bool
    {
        return (bool) config('selflow.portail_fne.normalisation_robot.actif')
            && \App\Support\Structure::aTable('normalisations_robot');
    }

    /**
     * Les accès portail de l'entreprise si SA route de normalisation est le
     * robot (01/12/2026) : choisie dans Gestion FNE, téléchargement activé,
     * NCC et mot de passe du portail confiés. La route « api » reste celle
     * par défaut ; l'une coupe l'autre.
     */
    public static function accesPour(?Entreprise $entreprise): ?FneCredential
    {
        if (! $entreprise || ! self::actif()) {
            return null;
        }
        $acces = $entreprise->fneCredential;
        if (! $acces || ! \App\Support\Structure::aColonne('fne_credentials', 'route_normalisation')
            || $acces->route_normalisation !== 'robot'
            || ! $acces->telechargement_actif || blank($acces->acces_mot_de_passe) || blank($acces->ncc_associe)) {
            return null;
        }

        return $acces;
    }

    /** La route de l'entreprise est-elle le robot ? */
    public static function routeRobot(?Entreprise $entreprise): bool
    {
        return self::accesPour($entreprise) !== null;
    }

    /**
     * À appeler là où une vente partirait à l'API : si la route de son
     * entreprise est le robot, la vente part au robot à la place, et l'API
     * n'est pas appelée. Rend vrai quand le robot a pris la relève.
     */
    public static function aLaPlaceDeLApi(Vente $vente): bool
    {
        $vente->loadMissing('pointDeVente.entreprise');
        $entreprise = $vente->pointDeVente?->entreprise;
        if (! self::routeRobot($entreprise)) {
            return false;
        }
        try {
            if (! NormalisationRobot::where('vente_id', $vente->id)->where('statut', 'en_attente')->exists()
                && ! $vente->normalise && blank($vente->numero_fne)) {
                $demande = self::demander($vente, auth()->id());
                NormalisationParRobotService::lancer($demande);
            }
        } catch (\DomainException $e) {
            Log::info('[normalisation robot] ' . $vente->numero_facture . ' : ' . $e->getMessage());
        }

        return true;
    }

    public static function refus(Vente $vente): ?string
    {
        return match (true) {
            (bool) $vente->normalise || filled($vente->numero_fne) => 'Cette facture est déjà certifiée.',
            $vente->etape !== 'Facture' => 'Seule une facture se normalise.',
            $vente->estAnnulee() => 'Une facture annulée ne se normalise pas.',
            // L'avoir client (01/12/2026) s'établit sur le portail depuis la
            // facture d'origine certifiée : sans elle, il n'a rien à corriger.
            $vente->type_facture === 'avoir' && blank($vente->parent?->numero_fne) => 'L\'avoir corrige une facture qui n\'est pas encore certifiée : normalisez d\'abord la facture d\'origine.',
            NormalisationRobot::where('vente_id', $vente->id)->where('statut', 'en_attente')->exists() => 'Cette facture est déjà confiée au robot.',
            default => null,
        };
    }

    /** Dépose la demande pour le robot et la note en attente. */
    public static function demander(Vente $vente, ?int $utilisateurId = null): NormalisationRobot
    {
        $vente->loadMissing(['pointDeVente.entreprise', 'client', 'details.produit', 'details.taxes', 'taxesPersonnalisees', 'parent']);
        $entreprise = $vente->pointDeVente->entreprise;
        $acces = self::accesPour($entreprise);
        if (! $acces) {
            throw new \DomainException('La normalisation de cette entreprise passe par l\'API : la route « robot » se choisit dans Superadmin › Gestion FNE (téléchargement activé).');
        }
        if ($raison = self::refus($vente)) {
            throw new \DomainException($raison);
        }

        $login = strtoupper(trim((string) $acces->ncc_associe));
        // Le geste choisi pour l'entreprise dans Gestion FNE (01/12/2026) :
        // enregistrer sur la FNE (défaut) ou normaliser directement.
        $mode = \App\Support\Structure::aColonne('fne_credentials', 'mode_normalisation_robot')
            ? ($acces->mode_normalisation_robot === 'generer' ? 'generer' : 'sauvegarder')
            : (config('selflow.portail_fne.normalisation_robot.mode') === 'sauvegarder' ? 'sauvegarder' : 'generer');
        // Le portail de l'entreprise, test par défaut.
        $demande = NormalisationRobot::create(array_filter([
            'entreprise_id' => $entreprise->id, 'vente_id' => $vente->id, 'login' => $login, 'mode' => $mode,
            'portail' => \App\Support\Structure::aColonne('normalisations_robot', 'portail') ? self::portail($acces) : null,
            'statut' => 'en_attente', 'utilisateur_id' => $utilisateurId,
            'document' => \App\Support\Structure::aColonne('normalisations_robot', 'document') ? ($vente->type_facture === 'avoir' ? 'avoir' : 'facture') : null,
        ], fn ($v) => $v !== null));

        $dossier = self::dossier('demandes/' . self::file($login, $demande->portail));
        file_put_contents($dossier . '/' . $demande->id . '.json', json_encode(self::formulaire($vente, $demande), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        return $demande;
    }

    /** La facture dans les termes du formulaire « Générer la facture » du portail. */
    public static function formulaire(Vente $vente, NormalisationRobot $demande): array
    {
        $client = $vente->client;
        $ht = 0.0;
        $articles = [];
        foreach ($vente->details as $d) {
            $base = (float) $d->quantite * (float) $d->prix_unitaire * (1 - (float) $d->remise_taux / 100);
            $ht += $base;
            $taux = $base > 0 ? round((float) $d->montant_tva / $base * 100) : (float) ($d->produit->taux_tva ?? 0);
            $code = $d->produit?->code_tva ?: ($taux >= 17.5 ? 'TVA' : ($taux >= 8.5 ? 'TVAB' : 'TVAD'));
            $articles[] = [
                'quantite'     => (float) $d->quantite,
                'reference'    => (string) ($d->produit->reference ?? $d->reference_produit ?? ''),
                'designation'  => (string) ($d->libelle_virtuel ?: ($d->produit->nom ?? 'Article')),
                'unite'        => (string) ($d->unite ?: 'Unité'),
                'pu_ht'        => (float) $d->prix_unitaire,
                'remise'       => (float) $d->remise_taux,
                'code_tva'     => $code,
                'taux_tva'     => (float) $taux,
                'autres_taxes' => $d->taxes->map(fn ($t) => ['nom' => $t->nom, 'taux' => (float) $t->taux])->values()->all(),
                'total_ht'     => round($base, 2),
            ];
        }

        return [
            'demande_id'     => $demande->id,
            'document'       => $vente->type_facture === 'avoir' ? 'avoir' : 'facture',
            // L'avoir : la facture certifiée qu'il corrige, et sa raison.
            'facture_origine' => $vente->type_facture === 'avoir' ? (string) ($vente->parent?->numero_fne ?? '') : null,
            'raison'         => $vente->type_facture === 'avoir' ? (string) ($vente->raison_avoir ?? '') : null,
            'vente_id'       => $vente->id,
            'numero_selflow' => $vente->numero_facture,
            'login'          => $demande->login,
            'mode'           => $demande->mode,
            'portail'        => $demande->portail ?? 'test',
            'type_facture'   => 'Vente',
            'mode_paiement'  => self::modePaiement($vente),
            'type_facturation' => self::typeFacturation($vente),
            'rne'            => (bool) $vente->est_rne,
            'numero_rne'     => $vente->numero_rne,
            'client'         => [
                'nom'       => (string) ($client->nom ?? 'Client divers'),
                'telephone' => (string) ($client->telephone ?? ''),
                'email'     => (string) ($client->email ?? ''),
                'ncc'       => (string) ($client->ncc ?? ''),
            ],
            'autres_mentions' => (string) ($vente->autres_mentions ?? ''),
            'pied_de_page'   => (string) ($vente->pied_de_page ?? ''),
            'articles'       => $articles,
            'remise'         => (float) $vente->remise_taux,
            'taxes_ttc'      => $vente->taxesPersonnalisees->map(fn ($t) => ['nom' => $t->nom, 'taux' => (float) $t->taux])->values()->all(),
            // Ce que le portail doit afficher : le robot s'arrête si son total diffère.
            'attendu'        => [
                'total_ht'    => round($ht, 2),
                'total_tva'   => round((float) $vente->montant_tva, 2),
                'total_ttc'   => round((float) $vente->montant_ttc, 2),
                'autres_taxes' => round((float) $vente->montant_autres_taxes, 2),
            ],
        ];
    }

    public static function modePaiement(Vente $vente): string
    {
        return self::modePaiementTexte((string) $vente->mode_paiement, $vente->moyen_bancaire);
    }

    public static function modePaiementTexte(string $modeSelflow, ?string $moyen): string
    {
        $mode = mb_strtolower($modeSelflow);

        return match (true) {
            str_starts_with($mode, 'crédit') || str_starts_with($mode, 'credit') => self::MODES['terme'],
            str_starts_with($mode, 'mobile') => self::MODES['mobile'],
            str_starts_with($mode, 'banque') => match ((string) $moyen) {
                'carte' => self::MODES['carte'], 'cheque' => self::MODES['cheque'], default => self::MODES['virement'],
            },
            default => self::MODES['especes'],
        };
    }

    public static function typeFacturation(Vente $vente): string
    {
        $type = strtoupper((string) ($vente->client->type_facturation ?? ''));
        if (in_array($type, ['B2B', 'B2C', 'B2F', 'B2G'], true)) {
            return $type;
        }

        return filled($vente->client->ncc ?? null) ? 'B2B' : 'B2C';
    }

    /** Lit les résultats déposés par le robot ; rend le nombre traité. */
    public static function importerResultats(): int
    {
        if (! \App\Support\Structure::aTable('normalisations_robot')) {
            return 0;
        }
        $n = 0;
        foreach (glob(self::dossier('resultats') . '/*.json') ?: [] as $fichier) {
            try {
                $r = json_decode((string) file_get_contents($fichier), true) ?: [];
                $demande = NormalisationRobot::find((int) ($r['demande_id'] ?? 0));
                if ($demande) {
                    self::enregistrerResultat($demande, $r);
                    $n++;
                }
                @rename($fichier, self::dossier('resultats/traites') . '/' . basename($fichier));
            } catch (\Throwable $e) {
                Log::warning('[normalisation robot] résultat illisible ' . basename($fichier) . ' : ' . $e->getMessage());
            }
        }

        return $n;
    }

    public static function enregistrerResultat(NormalisationRobot $demande, array $r): void
    {
        $statut = in_array($r['statut'] ?? null, ['sauvegardee', 'generee', 'echec'], true) ? $r['statut'] : 'echec';
        $reference = trim((string) ($r['reference'] ?? '')) ?: null;
        if ($statut === 'generee' && ! $reference) {
            $statut = 'echec';
            $r['message'] = 'Le portail a été validé mais aucune référence FNE n\'a été lue : vérifier sur le portail avant de relancer.';
        }

        $demande->update([
            'statut' => $statut, 'message' => mb_substr((string) ($r['message'] ?? ''), 0, 2000) ?: null,
            'reference' => $reference, 'capture' => $r['capture'] ?? null, 'ecarts' => $r['ecarts'] ?? null, 'traitee_le' => now(),
        ]);

        // Certifiée sur le portail de TEST : comme avec la clé de test de
        // l'API, la facture revient dans Selflow normalisée (01/12/2026,
        // propriétaire) ; le passage en production purge ces données de test.

        if ($statut === 'generee' && $demande->achat_id) {
            // Le bordereau certifié par le portail (exception n° 3).
            $achat = \App\Modules\Admin\Modeles\Achat::withoutGlobalScopes()->find($demande->achat_id);
            if ($achat && ! $achat->normalise) {
                $achat->forceFill(['normalise' => true, 'numero_fne' => $reference])->save();
            }

            return;
        }

        if ($statut === 'generee') {
            // La vente certifiée par le portail (exception n° 3) : la référence,
            // et le lien de vérification dès que le relevé apporte le jeton.
            $vente = Vente::withoutGlobalScopes()->find($demande->vente_id);
            if ($vente && ! $vente->normalise) {
                $releve = PortailFneFactureRecue::where('entreprise_id', $demande->entreprise_id)->where('reference', $reference)->first();
                $vente->forceFill(array_filter([
                    'normalise'    => true,
                    'numero_fne'   => $reference,
                    'qr_code_data' => $releve?->urlDeVerification() ?? ($r['lien_verification'] ?? null),
                    'fne_certifie_at' => now(),
                ], fn ($v) => $v !== null))->save();
            }
        }
    }

    /** Complète le lien de vérification des ventes certifiées par le robot, quand le relevé l'apporte. */
    public static function completerLesLiens(): int
    {
        if (! \App\Support\Structure::aTable('normalisations_robot')) {
            return 0;
        }
        $n = 0;
        NormalisationRobot::where('statut', 'generee')->whereNotNull('reference')->get()->each(function (NormalisationRobot $d) use (&$n) {
            $vente = Vente::withoutGlobalScopes()->find($d->vente_id);
            if (! $vente || filled($vente->qr_code_data)) {
                return;
            }
            $lien = PortailFneFactureRecue::where('entreprise_id', $d->entreprise_id)->where('reference', $d->reference)->first()?->urlDeVerification();
            if ($lien) {
                $vente->forceFill(['qr_code_data' => $lien])->save();
                $n++;
            }
        });

        return $n;
    }

    public static function dossier(string $sous): string
    {
        $base = rtrim((string) config('selflow.portail_fne.dossier_import', storage_path('app/portail-fne')), '/\\');
        $chemin = $base . '/normalisations/' . $sous;
        if (! is_dir($chemin)) {
            @mkdir($chemin, 0775, true);
        }

        return $chemin;
    }

    /** Au-delà, une demande sans réponse est en échec (02/12/2026 : 20 à 30 min d'attente). */
    public const DELAI_SANS_REPONSE_MINUTES = 10;

    /**
     * Les demandes que le robot n'a pas rendues : passées en échec, avec la
     * raison quand on la connaît, et retirées de la file pour qu'une relance
     * ne les envoie jamais deux fois.
     */
    public static function surveiller(?string $raison = null, ?string $login = null, bool $immediat = false, ?string $portail = null): int
    {
        if (! \App\Support\Structure::aTable('normalisations_robot')) {
            return 0;
        }
        $limite = now()->subMinutes(self::DELAI_SANS_REPONSE_MINUTES);
        $n = 0;
        NormalisationRobot::where('statut', 'en_attente')
            ->when($login, fn ($q) => $q->where('login', $login))
            ->when($portail, fn ($q) => $q->where(fn ($p) => $portail === 'test' ? $p->where('portail', 'test')->orWhereNull('portail') : $p->where('portail', $portail)))
            ->when(! $immediat, fn ($q) => $q->where('created_at', '<=', $limite))
            ->orderBy('id')->each(function (NormalisationRobot $d) use ($raison, &$n) {
                $file = self::file($d->login, $d->portail);
                $enFile = self::dossier('demandes/' . $file) . '/' . $d->id . '.json';
                $prise = is_file(self::dossier('demandes/' . $file . '/traitees') . '/' . $d->id . '.json');
                if (is_file($enFile)) {
                    @rename($enFile, self::dossier('demandes/' . $file . '/traitees') . '/' . $d->id . '.json');
                }
                $message = $raison
                    ? 'Robot non lancé : ' . $raison . '.'
                    : (! $prise && filled($d->message) ? $d->message . ' Sans réponse après ' . self::DELAI_SANS_REPONSE_MINUTES . ' min.' : null)
                    ?? ($prise
                        ? 'Le robot a pris la pièce mais n\'a rendu aucun résultat en ' . self::DELAI_SANS_REPONSE_MINUTES . ' min (arrêt pendant la saisie). Relancez, ou normalisez par l\'API.'
                        : 'Le robot n\'a pas répondu en ' . self::DELAI_SANS_REPONSE_MINUTES . ' min (non démarré sur le serveur). Relancez, ou normalisez par l\'API.');
                $d->forceFill(['statut' => 'echec', 'message' => $message, 'traitee_le' => now()])->save();
                $n++;
            });

        return $n;
    }

    /** Lance le robot pour cette demande ; s'il ne peut pas partir, la pièce le dit aussitôt. */
    public static function lancer(NormalisationRobot $demande): bool
    {
        if (ScraperPortailFneService::lancerNormalisation($demande->login, $demande->portail ?: 'test', (int) $demande->entreprise_id)) {
            return true;
        }
        $raison = ScraperPortailFneService::$raisonNonLancement;
        if ($raison && ScraperPortailFneService::$nonLancementDefinitif) {
            self::surveiller($raison, $demande->login, true, $demande->portail ?: 'test');
        } elseif ($raison) {
            // La cause peut se lever (robot rallumé) : la pièce attend, avec
            // sa raison, jusqu'au délai de surveillance.
            $demande->forceFill(['message' => 'Robot non lancé : ' . $raison . '.'])->save();
        }

        return false;
    }

    /**
     * La file d'un login sur un portail (02/12/2026) : un même NCC peut servir
     * une entreprise de test et une entreprise de production (n° 10 et n° 29
     * pour 1864699A). Une seule file mêlait leurs demandes, parties toutes au
     * portail et avec le mot de passe de la plus récemment modifiée.
     * Production : `<NCC>` (inchangé) ; test : `<NCC>_TEST`.
     */
    public static function file(string $login, ?string $portail): string
    {
        $login = strtoupper(trim($login));

        return ($portail ?: 'test') === 'production' ? $login : $login . '_TEST';
    }
}
