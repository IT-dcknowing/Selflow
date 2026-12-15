<?php

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Modeles\Client;
use App\Modules\Admin\Modeles\EcritureComptable;
use App\Modules\Admin\Modeles\Fournisseur;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Corriger le numéro d'un tiers, ou son compte général, **jusque dans les
 * écritures déjà passées** (15/12/2026, propriétaire du projet).
 *
 * « Tout intégrer » crée les clients et les fournisseurs des factures du
 * portail avant que les contacts aient été déversés : leurs numéros sont
 * parfois à reprendre. Jusqu'ici, corriger une fiche ne valait que pour
 * l'avenir — le numéro de tiers ne se modifiait même pas — et les écritures
 * anciennes restaient sur l'ancien numéro.
 *
 * Les factures n'ont rien à réécrire : une vente ou un achat pointe vers la
 * fiche (`client_id`, `fournisseur_id`) et affiche donc la fiche corrigée.
 * Ce sont les écritures qui recopient les numéros :
 *
 * | Colonne | Ce qui change |
 * |---|---|
 * | `compte_tiers` | l'ancien numéro de tiers → le nouveau |
 * | `compte_debit` / `compte_credit` | l'ancien compte général → le nouveau, **sur les seules lignes de ce tiers** |
 *
 * Le compte de la ligne de TVA, de vente ou de banque ne bouge pas : seule
 * la ligne qui porte le tiers est touchée.
 *
 * Ce qui a déjà été déversé dans Comptaflow y reste sous l'ancien numéro :
 * le nombre en est rendu, pour que l'écran le dise.
 */
class ReportCompteDeTiersService
{
    /**
     * Le nouveau numéro saisi, validé et normalisé. Null : on ne le change pas.
     */
    public static function numeroSaisi(Model $tiers, mixed $saisi): ?string
    {
        $numero = strtoupper(preg_replace('/\s+/', '', (string) $saisi));

        if ($numero === '' || $numero === (string) $tiers->numero_tiers) {
            return null;
        }

        $divers = $tiers instanceof Client ? Client::NUMERO_DIVERS : Fournisseur::NUMERO_DIVERS;
        if ((string) $tiers->numero_tiers === $divers) {
            throw ValidationException::withMessages(['numero_tiers' => 'Le numéro de la fiche « divers » ne se modifie pas.']);
        }

        validator(['numero_tiers' => $numero], [
            'numero_tiers' => ['string', 'max:20', 'regex:/^[A-Z0-9]+$/', 'not_in:' . $divers,
                Rule::unique($tiers->getTable(), 'numero_tiers')->where('entreprise_id', $tiers->entreprise_id)->ignore($tiers->id)],
        ], [
            'numero_tiers.regex'  => 'Le numéro de tiers ne contient que des lettres et des chiffres, sans espace.',
            'numero_tiers.max'    => 'Le numéro de tiers tient en 20 caractères au plus.',
            'numero_tiers.unique' => 'Ce numéro de tiers est déjà porté par une autre fiche.',
            'numero_tiers.not_in' => 'Ce numéro est réservé à la fiche « divers ».',
        ])->validate();

        return $numero;
    }

    /**
     * Reporte sur les écritures passées. À appeler **après** la mise à jour de
     * la fiche, dans la même transaction.
     *
     * @return array{ecritures: int, deja_deversees: int}
     */
    public static function reporter(int $entrepriseId, ?string $ancienNumero, ?string $nouveauNumero, ?string $ancienCompte, ?string $nouveauCompte): array
    {
        $ancienNumero = $ancienNumero ?: null;
        $nouveauNumero = $nouveauNumero ?: $ancienNumero;
        $bilan = ['ecritures' => 0, 'deja_deversees' => 0];

        if (! $ancienNumero || ! $nouveauNumero) {
            // Sans numéro de tiers, rien ne dit quelles lignes sont les siennes.
            return $bilan;
        }

        $numeroChange = $nouveauNumero !== $ancienNumero;
        $compteChange = $ancienCompte && $nouveauCompte && $ancienCompte !== $nouveauCompte;
        if (! $numeroChange && ! $compteChange) {
            return $bilan;
        }

        $lignes = fn () => EcritureComptable::query()
            ->where('entreprise_id', $entrepriseId)
            ->where('compte_tiers', $ancienNumero);

        $ids = $lignes()->when(! $numeroChange, fn ($q) => $q->where(fn ($w) => $w
            ->where('compte_debit', $ancienCompte)->orWhere('compte_credit', $ancienCompte)))
            ->pluck('id');

        if ($ids->isEmpty()) {
            return $bilan;
        }

        $bilan['ecritures'] = $ids->count();
        $bilan['deja_deversees'] = EcritureComptable::whereIn('id', $ids)->where('comptaflow_sync_status', 'synced')->count();

        DB::transaction(function () use ($ids, $compteChange, $ancienCompte, $nouveauCompte, $numeroChange, $nouveauNumero) {
            foreach ($ids->chunk(500) as $paquet) {
                if ($compteChange) {
                    EcritureComptable::whereIn('id', $paquet)->where('compte_debit', $ancienCompte)->update(['compte_debit' => $nouveauCompte]);
                    EcritureComptable::whereIn('id', $paquet)->where('compte_credit', $ancienCompte)->update(['compte_credit' => $nouveauCompte]);
                }
                if ($numeroChange) {
                    EcritureComptable::whereIn('id', $paquet)->update(['compte_tiers' => $nouveauNumero]);
                }
            }
        });

        return $bilan;
    }

    /** La phrase ajoutée au message de succès. */
    public static function phrase(array $bilan): string
    {
        if (($bilan['ecritures'] ?? 0) === 0) {
            return '';
        }

        $texte = " {$bilan['ecritures']} écriture(s) déjà passée(s) reprise(s) avec le nouveau numéro.";
        if (($bilan['deja_deversees'] ?? 0) > 0) {
            $texte .= " {$bilan['deja_deversees']} avaient déjà été envoyée(s) à Comptaflow : là-bas, elles restent sous l'ancien numéro, à corriger dans le plan de tiers.";
        }

        return $texte;
    }
}
