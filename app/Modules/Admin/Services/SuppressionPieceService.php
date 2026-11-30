<?php

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Modeles\Achat;
use App\Modules\Admin\Modeles\JournalAudit;
use App\Modules\Admin\Modeles\TresorerieJournal;
use App\Modules\Admin\Modeles\Vente;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Supprimer une facture saisie par erreur (30/11/2026, propriétaire), par
 * l'administrateur de l'entreprise seulement.
 *
 * Rien n'est effacé sans être défait : le stock et la comptabilité sont
 * contre-passés (le journal garde la trace, Comptaflow la reçoit), les
 * règlements de trésorerie de la pièce sont retirés, puis la pièce et ses
 * lignes disparaissent. Le journal d'audit dit qui, quand, quoi.
 *
 * Une pièce certifiée par la DGI ne se supprime jamais : elle se corrige par
 * un avoir. Une pièce qui a reçu un avoir non plus.
 */
class SuppressionPieceService
{
    /** @return string|null la raison du refus, ou null si la pièce peut partir */
    public static function refusVente(Vente $vente): ?string
    {
        return match (true) {
            (bool) $vente->normalise || filled($vente->numero_fne) => 'Cette pièce est certifiée par la DGI : elle ne se supprime pas, elle se corrige par un avoir.',
            Vente::where('parent_id', $vente->id)->exists() => 'Cette facture a reçu un avoir : supprimez d\'abord l\'avoir, ou corrigez par avoir.',
            method_exists($vente, 'estConverti') && $vente->estConverti() => 'Ce document a été converti en une autre pièce : il ne peut pas être supprimé.',
            default => null,
        };
    }

    public static function refusAchat(Achat $achat): ?string
    {
        return match (true) {
            (bool) ($achat->normalise ?? false) => 'Cette pièce est certifiée par la DGI : elle ne se supprime pas.',
            Achat::where('parent_id', $achat->id)->exists() => 'Cet achat a reçu un avoir : il ne peut pas être supprimé.',
            default => null,
        };
    }

    public static function supprimerVente(Vente $vente): void
    {
        $entrepriseId = (int) $vente->pointDeVente->entreprise_id;
        $resume = self::resume('Vente', $vente->numero_facture, (float) $vente->montant_ttc, $vente->client?->nom);

        DB::transaction(function () use ($vente, $entrepriseId) {
            StockService::contrePasserLaPiece($vente, ['reference' => $vente->numero_facture]);
            $avoir = $vente->type_facture === 'avoir';
            ComptabiliteService::contrePasserLaPiece($entrepriseId, (string) $vente->numero_facture,
                $avoir ? ['AvoirVente', 'ReglementVente'] : ['FactureVente', 'ReglementVente'],
                ComptabiliteService::TYPE_CONTRE_PASSATION_VENTE);
            TresorerieJournal::withoutGlobalScopes()->deLEntreprise($entrepriseId)
                ->where('reference_document', $vente->numero_facture)->delete();
            if (\App\Support\Structure::aTable('propositions_stock')) {
                DB::table('propositions_stock')->where('vente_id', $vente->id)->where('statut', 'proposee')->delete();
            }
            $vente->details()->delete();
            $vente->delete();
        });

        self::tracer($entrepriseId, 'suppression_facture_vente', 'Vente', $vente->id, $resume);
    }

    public static function supprimerAchat(Achat $achat): void
    {
        $entrepriseId = (int) $achat->pointDeVente->entreprise_id;
        $resume = self::resume('Achat', $achat->numero_facture, (float) $achat->montant_ttc, $achat->fournisseur?->nom);

        DB::transaction(function () use ($achat, $entrepriseId) {
            StockService::contrePasserLaPiece($achat, ['reference' => $achat->numero_facture]);
            $avoir = $achat->type_facture === 'avoir';
            ComptabiliteService::contrePasserLaPiece($entrepriseId, (string) $achat->numero_facture,
                $avoir ? ['AvoirAchat', 'ReglementAchat'] : ['FactureAchat', 'ReglementAchat'],
                ComptabiliteService::TYPE_CONTRE_PASSATION_ACHAT);
            TresorerieJournal::withoutGlobalScopes()->deLEntreprise($entrepriseId)
                ->where('reference_document', $achat->numero_facture)->delete();
            // Une facture du portail rapprochée de cet achat redevient à intégrer.
            if (\App\Support\Structure::aColonne('portail_fne_factures_recues', 'achat_id')) {
                DB::table('portail_fne_factures_recues')->where('achat_id', $achat->id)
                    ->update(['achat_id' => null, 'statut_rapprochement' => \App\Modules\Admin\Modeles\PortailFneFactureRecue::A_RAPPROCHER, 'note_rapprochement' => 'Achat supprimé : à intégrer de nouveau.']);
            }
            $achat->details()->delete();
            $achat->delete();
        });

        self::tracer($entrepriseId, 'suppression_facture_achat', 'Achat', $achat->id, $resume);
    }

    private static function resume(string $nature, ?string $numero, float $ttc, ?string $tiers): string
    {
        return ($nature === 'Vente' ? 'Facture de vente ' : 'Facture d\'achat ') . $numero . ' supprimée — '
            . number_format($ttc, 0, ',', ' ') . ' F' . ($tiers ? ' — ' . $tiers : '')
            . ' (stock et écritures contre-passés, règlements retirés).';
    }

    private static function tracer(int $entrepriseId, string $action, string $entite, int $id, string $resume): void
    {
        try {
            JournalAudit::create(array_filter([
                'utilisateur_id'  => Auth::id(),
                'entreprise_id'   => $entrepriseId,
                'action'          => $action,
                'entite'          => $entite,
                'entite_id'       => $id,
                'nouvelle_valeur' => ['description' => $resume],
                'description'     => \App\Support\Structure::aColonne('journal_audit', 'description') ? $resume : null,
                'adresse_ip'      => request()?->ip(),
            ], fn ($v) => $v !== null));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Journal de suppression non écrit : ' . $e->getMessage());
        }
    }
}
