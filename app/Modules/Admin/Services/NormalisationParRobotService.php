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
    /** Les modes de paiement du portail. */
    public const MODES = [
        'especes' => 'Espèces', 'carte' => 'Carte bancaire', 'cheque' => 'Chèque', 'mobile' => 'Mobile money',
        'virement' => 'Virement', 'terme' => 'À terme',
    ];

    public static function actif(): bool
    {
        return (bool) config('selflow.portail_fne.normalisation_robot.actif')
            && \App\Support\Structure::aTable('normalisations_robot');
    }

    /** Les accès portail de l'entreprise, si le robot peut normaliser pour elle (pas de clé d'API, accès confiés). */
    public static function accesPour(?Entreprise $entreprise): ?FneCredential
    {
        if (! $entreprise || ! self::actif()) {
            return null;
        }
        $acces = $entreprise->fneCredential;
        if (! $acces || filled($acces->cleActive()) || blank($acces->acces_mot_de_passe) || blank($acces->ncc_associe) || ! $acces->telechargement_actif) {
            return null;
        }

        return $acces;
    }

    public static function refus(Vente $vente): ?string
    {
        return match (true) {
            (bool) $vente->normalise || filled($vente->numero_fne) => 'Cette facture est déjà certifiée.',
            $vente->etape !== 'Facture' => 'Seule une facture se normalise.',
            $vente->estAnnulee() => 'Une facture annulée ne se normalise pas.',
            $vente->type_facture === 'avoir' => 'Le robot ne saisit pas encore les avoirs.',
            NormalisationRobot::where('vente_id', $vente->id)->whereIn('statut', ['en_attente', 'generee'])->exists() => 'Cette facture est déjà confiée au robot.',
            default => null,
        };
    }

    /** Dépose la demande pour le robot et la note en attente. */
    public static function demander(Vente $vente, ?int $utilisateurId = null): NormalisationRobot
    {
        $vente->loadMissing(['pointDeVente.entreprise', 'client', 'details.produit', 'details.taxes', 'taxesPersonnalisees']);
        $entreprise = $vente->pointDeVente->entreprise;
        $acces = self::accesPour($entreprise);
        if (! $acces) {
            throw new \DomainException('Le robot ne peut pas normaliser pour cette entreprise (accès au portail non confiés, ou clé d\'API présente).');
        }
        if ($raison = self::refus($vente)) {
            throw new \DomainException($raison);
        }

        $login = strtoupper(trim((string) $acces->ncc_associe));
        $mode = config('selflow.portail_fne.normalisation_robot.mode') === 'generer' ? 'generer' : 'sauvegarder';
        $demande = NormalisationRobot::create([
            'entreprise_id' => $entreprise->id, 'vente_id' => $vente->id, 'login' => $login, 'mode' => $mode,
            'statut' => 'en_attente', 'utilisateur_id' => $utilisateurId,
        ]);

        $dossier = self::dossier('demandes/' . $login);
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
            'vente_id'       => $vente->id,
            'numero_selflow' => $vente->numero_facture,
            'login'          => $demande->login,
            'mode'           => $demande->mode,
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
        $mode = mb_strtolower((string) $vente->mode_paiement);

        return match (true) {
            str_starts_with($mode, 'crédit') || str_starts_with($mode, 'credit') => self::MODES['terme'],
            str_starts_with($mode, 'mobile') => self::MODES['mobile'],
            str_starts_with($mode, 'banque') => match ((string) $vente->moyen_bancaire) {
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
}
