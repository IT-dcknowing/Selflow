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
    private const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    /**
     * Les mois écrits dans un libellé avancent avec la date (30/11/2026,
     * propriétaire) : « Honoraires d'octobre » sur une facture de novembre,
     * dupliquée en décembre, devient « Honoraires de novembre ». Une année
     * qui suit le mois avance aussi (« décembre 2026 » → « janvier 2027 »).
     * Les élisions suivent (« de octobre » → « d'octobre », et l'inverse).
     */
    public static function avancerLesMois(string $texte, int $decalage): string
    {
        if ($decalage === 0 || $texte === '') {
            return $texte;
        }
        $motif = '/\b(d\'|de |du mois d\'|du mois de )?(' . implode('|', self::MOIS) . ')(\s+(\d{4}))?\b/iu';

        return preg_replace_callback($motif, function ($m) use ($decalage) {
            $i = array_search(mb_strtolower($m[2]), self::MOIS, true);
            if ($i === false) {
                return $m[0];
            }
            $total = $i + $decalage;
            $annees = intdiv($total - (($total % 12 + 12) % 12), 12);
            $nouveau = self::MOIS[($total % 12 + 12) % 12];
            if (mb_substr($m[2], 0, 1) === mb_strtoupper(mb_substr($m[2], 0, 1))) {
                $nouveau = mb_strtoupper(mb_substr($nouveau, 0, 1)) . mb_substr($nouveau, 1);
            }
            $prefixe = $m[1] ?? '';
            if ($prefixe !== '') {
                $voyelle = in_array(mb_strtolower(mb_substr($nouveau, 0, 1)), ['a', 'o'], true);
                $base = str_starts_with(mb_strtolower($prefixe), 'du mois') ? 'du mois ' : '';
                $estMaj = ctype_upper(mb_substr($prefixe, 0, 1));
                $prefixe = $base . ($voyelle ? "d'" : 'de ');
                if ($estMaj) {
                    $prefixe = mb_strtoupper(mb_substr($prefixe, 0, 1)) . mb_substr($prefixe, 1);
                }
            }
            $annee = isset($m[4]) && $m[4] !== '' ? ' ' . ((int) $m[4] + $annees) : '';

            return $prefixe . $nouveau . $annee;
        }, $texte) ?? $texte;
    }

    private static function decalageEnMois($source, string $cible): int
    {
        if (! $source) {
            return 0;
        }
        $a = \Illuminate\Support\Carbon::parse($source);
        $b = \Illuminate\Support\Carbon::parse($cible);

        return ($b->year * 12 + $b->month) - ($a->year * 12 + $a->month);
    }

    public static function brouillonDeVente(Vente $vente, ?int $utilisateurId = null, ?string $date = null): BrouillonVente
    {
        $vente->loadMissing(['details.produit.taxes', 'details.taxes', 'taxesPersonnalisees', 'client:id,nom']);
        $pdv = $vente->point_de_vente_id;
        $decalage = self::decalageEnMois($vente->date_vente, $date ?? now()->toDateString());
        $panier = [];

        foreach ($vente->details as $d) {
            $qte = (float) $d->quantite;
            $pu = (float) $d->prix_unitaire;
            $remise = (float) $d->remise_taux;
            $p = $d->produit;

            // Un article du catalogue dont le nom porte un mois qui doit
            // avancer devient une ligne libre au nouveau libellé.
            if ($p && blank($d->libelle_virtuel) && self::avancerLesMois($p->nom, $decalage) !== $p->nom) {
                $d->libelle_virtuel = $p->nom;
            }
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
            $taux = $ht > 0 ? round((float) $d->montant_tva / $ht * 100) : (float) ($p->taux_tva ?? 0);
            $taux = in_array((float) $taux, [18.0, 9.0], true) ? (float) $taux : 0.0;
            $code = $taux === 18.0 ? 'TVA' : ($taux === 9.0 ? 'TVAB' : 'TVAD');
            $panier['v_' . $d->id] = [
                'nom' => self::avancerLesMois((string) ($d->libelle_virtuel ?: ($p->nom ?? 'Article')), $decalage), 'prix' => $pu, 'qte' => $qte,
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
        ], fn ($v) => $v !== null && $v !== '' && $v !== []);
        $donnees['panier'] = $panier;

        $total = collect($panier)->sum(fn ($l) => $l['prix'] * $l['qte'] * (1 - $l['remise_taux'] / 100));

        return BrouillonVente::create([
            'entreprise_id' => $vente->pointDeVente?->entreprise_id ?? auth()->user()?->entreprise_id,
            'point_de_vente_id' => $pdv,
            'utilisateur_id' => $utilisateurId ?? auth()->id() ?? $vente->utilisateur_id,
            'libelle' => mb_substr($vente->client->nom ?? 'Client de passage', 0, 250),
            'total' => round($total * (1 - (float) $vente->remise_taux / 100), 2),
            'lignes' => count($panier),
            'donnees' => $donnees,
        ]);
    }

    public static function brouillonDAchat(Achat $achat, ?int $utilisateurId = null, ?string $date = null): BrouillonAchat
    {
        $achat->loadMissing(['details.produit', 'fournisseur:id,nom']);
        $decalage = self::decalageEnMois($achat->date_achat, $date ?? now()->toDateString());
        $lignes = [];
        foreach ($achat->details as $d) {
            $libre = filled($d->libelle_virtuel) || ($d->produit && self::avancerLesMois($d->produit->nom, $decalage) !== $d->produit->nom);
            $lignes[] = array_filter([
                'produit_id' => $d->produit_id && ! $libre ? (string) $d->produit_id : '',
                'libelle_virtuel' => $libre ? self::avancerLesMois((string) ($d->libelle_virtuel ?: $d->produit?->nom), $decalage) : '',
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
        ], fn ($v) => $v !== null && $v !== '');
        $donnees['lignes'] = $lignes;

        $total = collect($lignes)->sum(fn ($l) => $l['prix_unitaire'] * $l['quantite'] * (1 - ($l['remise_taux'] ?? 0) / 100));

        return BrouillonAchat::create([
            'entreprise_id' => $achat->pointDeVente?->entreprise_id ?? $achat->entreprise_id ?? auth()->user()?->entreprise_id,
            'point_de_vente_id' => $achat->point_de_vente_id,
            'utilisateur_id' => $utilisateurId ?? auth()->id() ?? $achat->utilisateur_id,
            'libelle' => mb_substr($achat->fournisseur->nom ?? 'Fournisseur', 0, 250),
            'total' => round($total * (1 - (float) ($achat->remise_taux ?? 0) / 100), 2),
            'lignes' => count($lignes),
            'donnees' => $donnees,
        ]);
    }
}
