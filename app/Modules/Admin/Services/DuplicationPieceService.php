<?php

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Modeles\Achat;
use App\Modules\Admin\Modeles\BrouillonAchat;
use App\Modules\Admin\Modeles\BrouillonVente;
use App\Modules\Admin\Modeles\Produit;
use App\Modules\Admin\Modeles\Vente;

/**
 * Le duplicata d'une facture (30/11/2026, propriétaire) : la pièce devient
 * un brouillon où tout est repris — client, articles, quantités, prix,
 * remises, TVA, taxes, mode de paiement — à la date du jour. Le bouton
 * « Dupliquer » l'ouvre aussitôt dans l'écran de saisie ; les récurrences
 * en créent à date fixe.
 */
class DuplicationPieceService
{
    public static function brouillonDeVente(Vente $vente, ?int $utilisateurId = null, ?string $date = null): BrouillonVente
    {
        $vente->loadMissing(['details.produit.taxes', 'details.taxes', 'taxesPersonnalisees', 'client:id,nom']);
        $pdv = $vente->point_de_vente_id;
        $panier = [];

        foreach ($vente->details as $d) {
            $qte = (float) $d->quantite;
            $pu = (float) $d->prix_unitaire;
            $remise = (float) $d->remise_taux;
            $p = $d->produit;

            if ($p && blank($d->libelle_virtuel)) {
                $cle = (string) $p->id;
                if (isset($panier[$cle]) && (float) $panier[$cle]['prix'] === $pu) {
                    $panier[$cle]['qte'] += $qte;
                    continue;
                }
                $panier[$cle] = [
                    'nom' => $p->nom, 'prix' => $pu, 'qte' => $qte,
                    'stock' => (float) $p->stockActuel($pdv), 'stock_minimum' => (float) $p->stock_minimum,
                    'unite' => $d->unite ?: ($p->unite ?: 'Unité'), 'tva' => (float) $p->taux_tva,
                    'remise_taux' => $remise, 'code_tva' => $p->code_tva,
                    'taxes' => $p->taxes->map(fn ($t) => ['nom' => $t->nom, 'taux' => (float) $t->taux])->values()->all(),
                    'isVirtual' => false, 'suitLeStock' => $p->estStockable(),
                    'intervenant_id' => $d->intervenant_id,
                ];
                continue;
            }

            $ht = $qte * $pu * (1 - $remise / 100);
            $taux = $ht > 0 ? round((float) $d->montant_tva / $ht * 100) : 0.0;
            $taux = in_array((float) $taux, [18.0, 9.0], true) ? (float) $taux : 0.0;
            $code = $taux === 18.0 ? 'TVA' : ($taux === 9.0 ? 'TVAB' : 'TVAD');
            $panier['v_' . $d->id] = [
                'nom' => $d->libelle_virtuel ?: ($p->nom ?? 'Article'), 'prix' => $pu, 'qte' => $qte,
                'stock' => 99999, 'stock_minimum' => 0, 'unite' => $d->unite ?: 'Unité', 'tva' => $taux,
                'remise_taux' => $remise, 'code_tva' => $code,
                'taxes' => $d->taxes->map(fn ($t) => ['nom' => $t->nom, 'taux' => (float) $t->taux])->values()->all(),
                'isVirtual' => true, 'ajouter_catalogue' => false,
                'intervenant_id' => $d->intervenant_id,
            ];
        }

        $donnees = array_filter([
            'client_id' => $vente->client_id,
            'date_vente' => $date ?? now()->toDateString(),
            'mode_paiement' => $vente->mode_paiement,
            'moyen_bancaire' => $vente->moyen_bancaire,
            'remise_taux' => (float) $vente->remise_taux,
            'type_piece' => $vente->type_piece,
            'etape' => 'Facture',
            'taxes_ttc' => $vente->taxesPersonnalisees->map(fn ($t) => ['nom' => $t->nom, 'taux' => (float) $t->taux])->values()->all(),
            'duplicata_de' => $vente->numero_facture,
        ], fn ($v) => $v !== null && $v !== '' && $v !== []);
        $donnees['panier'] = $panier;

        $total = collect($panier)->sum(fn ($l) => $l['prix'] * $l['qte'] * (1 - $l['remise_taux'] / 100));

        return BrouillonVente::create([
            'entreprise_id' => $vente->pointDeVente?->entreprise_id ?? auth()->user()?->entreprise_id,
            'point_de_vente_id' => $pdv,
            'utilisateur_id' => $utilisateurId ?? auth()->id() ?? $vente->utilisateur_id,
            'libelle' => mb_substr(($vente->client->nom ?? 'Client de passage') . ' (duplicata de ' . $vente->numero_facture . ')', 0, 250),
            'total' => round($total * (1 - (float) $vente->remise_taux / 100), 2),
            'lignes' => count($panier),
            'donnees' => $donnees,
        ]);
    }

    public static function brouillonDAchat(Achat $achat, ?int $utilisateurId = null, ?string $date = null): BrouillonAchat
    {
        $achat->loadMissing(['details.produit', 'fournisseur:id,nom']);
        $lignes = [];
        foreach ($achat->details as $d) {
            $lignes[] = array_filter([
                'produit_id' => $d->produit_id && blank($d->libelle_virtuel) ? (string) $d->produit_id : '',
                'libelle_virtuel' => $d->libelle_virtuel ?: '',
                'unite' => $d->unite ?: ($d->produit->unite ?? 'Unité'),
                'quantite' => (float) $d->quantite,
                'prix_unitaire' => (float) $d->prix_unitaire,
                'remise_taux' => (float) ($d->remise_taux ?? 0),
            ], fn ($v) => $v !== null);
        }

        $donnees = array_filter([
            'fournisseur_id' => $achat->fournisseur_id,
            'date_achat' => $date ?? now()->toDateString(),
            'mode_paiement' => $achat->mode_paiement,
            'remise_taux' => (float) ($achat->remise_taux ?? 0),
            'type_facture' => in_array($achat->type_facture, ['facture', 'standard', null], true) ? $achat->type_facture : null,
            'duplicata_de' => $achat->numero_facture,
        ], fn ($v) => $v !== null && $v !== '');
        $donnees['lignes'] = $lignes;

        $total = collect($lignes)->sum(fn ($l) => $l['prix_unitaire'] * $l['quantite'] * (1 - ($l['remise_taux'] ?? 0) / 100));

        return BrouillonAchat::create([
            'entreprise_id' => $achat->pointDeVente?->entreprise_id ?? $achat->entreprise_id ?? auth()->user()?->entreprise_id,
            'point_de_vente_id' => $achat->point_de_vente_id,
            'utilisateur_id' => $utilisateurId ?? auth()->id() ?? $achat->utilisateur_id,
            'libelle' => mb_substr(($achat->fournisseur->nom ?? 'Fournisseur') . ' (duplicata de ' . $achat->numero_facture . ')', 0, 250),
            'total' => round($total * (1 - (float) ($achat->remise_taux ?? 0) / 100), 2),
            'lignes' => count($lignes),
            'donnees' => $donnees,
        ]);
    }
}
