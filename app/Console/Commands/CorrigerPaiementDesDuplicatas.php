<?php

namespace App\Console\Commands;

use App\Jobs\NormaliserFactureFne;
use App\Modules\Admin\Controleurs\BrouillonVenteControleur;
use App\Modules\Admin\Controleurs\VenteControleur;
use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\Vente;
use App\Modules\Admin\Services\DuplicationPieceService;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;

/**
 * Correction ciblée (02/12/2026, propriétaire) : les factures nées des
 * duplicatas sont parties en caisse au lieu de la banque. Normalisées, elles
 * portent « Espèces » et un timbre de quittance qu'aucun client n'a dû.
 *
 * Pour chacune — hors les clients à garder — la commande :
 *   1. établit l'avoir total de la facture et le fait normaliser ;
 *   2. rétablit la même facture (mêmes lignes, même date, même mention),
 *      réglée par la banque « BQ » en chèque, et la fait normaliser.
 *
 *     php artisan selflow:corriger-paiement-duplicatas --entreprise="DC-KNOWING CGA"               (aperçu)
 *     php artisan selflow:corriger-paiement-duplicatas --entreprise="DC-KNOWING CGA" --appliquer
 *
 * Par défaut : factures normalisées réglées en espèces ou en caisse, créées
 * depuis le 30/11/2026, hors LA FABRIQUE SAS, AFRICA MOOV INTERNATIONAL et
 * B-HOME SARL. `--ids=12,15` prend exactement ces factures.
 */
class CorrigerPaiementDesDuplicatas extends Command
{
    protected $signature = 'selflow:corriger-paiement-duplicatas
        {--entreprise= : nom de l\'entreprise (ou son numéro)}
        {--depuis=2026-11-30 : factures créées à partir de cette date}
        {--garder=LA FABRIQUE,AFRICA MOOV,B-HOME : clients à ne pas toucher, séparés par des virgules}
        {--ids= : numéros (id) des factures à corriger, à la place de la recherche}
        {--numeros= : numéros de facture (VTE-301126-093,...) à corriger, à la place de la recherche}
        {--cheque : rétablir en Banque / chèque non payé au lieu de « À terme »}
        {--moyen=cheque : moyen bancaire avec --cheque (cheque, virement, carte)}
        {--appliquer : établir les avoirs et les nouvelles factures}';

    protected $description = 'Avoir + nouvelle facture en banque pour les duplicatas partis en caisse.';

    public function handle(): int
    {
        $entreprise = $this->entreprise();
        if (! $entreprise) {
            return self::FAILURE;
        }

        $candidates = $this->candidates($entreprise);
        if ($candidates->isEmpty()) {
            $this->warn('Aucune facture à corriger.');

            return self::SUCCESS;
        }

        $f = fn ($n) => $n === null ? '—' : number_format((float) $n, 0, ',', ' ');
        $this->table(['id', 'N° facture', 'N° FNE', 'Client', 'HT', 'TVA', 'TTC', 'TTC DGI', 'Timbre DGI', 'Mode Selflow', 'Avoir DGI possible'], $candidates->map(fn (Vente $v) => [
            $v->id, $v->numero_facture, $v->numero_fne, mb_strimwidth($v->client?->nom ?? 'Passage', 0, 28, '…'),
            $f($v->montant_ht), $f($v->montant_tva), $f($v->montant_ttc), $f($v->fne_montant_ttc), $f($v->fne_timbre_fiscal),
            $v->mode_paiement . ($v->moyen_bancaire ? ' / ' . $v->moyen_bancaire : ''),
            ! self::totalConforme($v) ? 'NON (recaler le total d\'abord)' : (self::avoirCertifiable($v) ? 'oui' : 'NON (identifiants FNE absents)'),
        ])->all());
        $route = $entreprise->fneCredential?->route_normalisation ?? 'api';
        $this->line('Route de normalisation de l\'entreprise : ' . strtoupper($route) . ($route === 'robot' ? ' — à repasser sur API avant --appliquer.' : '.'));
        $this->info($candidates->count() . ' facture(s) : avoir puis nouvelle facture '
            . (! $this->option('cheque') ? '« À terme » (Crédit, non payée).' : 'en banque (' . $this->option('moyen') . '), non payée.'));

        if (! $this->option('appliquer')) {
            $this->line('Aperçu seulement. Relancez avec --appliquer pour corriger.');

            return self::SUCCESS;
        }

        // Le robot rend la main plus tard : la nouvelle facture partirait sans
        // que l'avoir soit certifié. Les corrections passent par l'API.
        if ($route === 'robot') {
            $this->error("L'entreprise normalise par le robot : passez-la sur API (Superadmin › FNE) puis relancez. Rien n'est fait.");

            return self::FAILURE;
        }

        $admin = Utilisateur::where('entreprise_id', $entreprise->id)->where('role', 'admin')->orderBy('id')->first()
            ?? Utilisateur::where('entreprise_id', $entreprise->id)->orderBy('id')->first();
        if (! $admin) {
            $this->error("Aucun utilisateur dans l'entreprise : rien n'est fait.");

            return self::FAILURE;
        }
        Auth::setUser($admin);
        if (! request()->hasSession()) {
            $session = app('session')->driver();
            $session->start();
            request()->setLaravelSession($session);
        }

        // 02/12/2026 (propriétaire) : la facture rétablie est réglée par
        // banque, en chèque, mais rien n'est encaissé — elle reste due
        // (statut Crédit) jusqu'au règlement réel. Par défaut « À terme »
        // (Crédit, `deferred` à la DGI) — préférence du propriétaire ;
        // `--cheque` la rétablit en Banque / chèque non payé.
        $paiement = ! $this->option('cheque')
            ? ['mode_paiement' => 'Crédit']
            : array_filter(DuplicationPieceService::paiementDe('Banque', (string) $this->option('moyen'), (int) $entreprise->id)) + ['montant_paye' => '0'];
        if ($this->option('cheque') && empty($paiement['banque_id'])) {
            $this->error("L'entreprise n'a aucune banque au plan comptable : rien n'est fait.");

            return self::FAILURE;
        }

        $resultats = [];
        foreach ($candidates as $facture) {
            $resultats[] = $this->corriger($facture, $paiement, (int) $admin->id);
        }

        $this->table(['Facture', 'Avoir', 'Avoir DGI', 'Nouvelle facture', 'Facture DGI', 'Remarque'], $resultats);

        return self::SUCCESS;
    }

    /** @return array<int, string> */
    private function corriger(Vente $facture, array $paiement, int $utilisateurId): array
    {
        // L'avoir reprend l'en-tête : il doit d'abord être juste.
        if (! self::totalConforme($facture)) {
            return [$facture->numero_facture, '—', '—', '—', '—', 'ignorée : total différent de ses lignes — lancez d\'abord selflow:recaler-totaux-ventes'];
        }

        // 0. L'avoir ne se certifie que si la facture porte ses identifiants
        // FNE : sans eux, rien n'est touché.
        if (! self::avoirCertifiable($facture)) {
            return [$facture->numero_facture, '—', '—', '—', '—', 'ignorée : identifiants FNE absents, l\'avoir ne pourrait pas être certifié'];
        }

        // 1. L'avoir total, normalisé.
        try {
            $avoirId = VenteControleur::etablirUnAvoirTotal($facture, 'Mode de paiement erroné (espèces au lieu de banque) : facture rétablie');
        } catch (\Throwable $e) {
            return [$facture->numero_facture, '—', '—', '—', '—', 'avoir impossible : ' . $e->getMessage()];
        }
        $avoir = Vente::withoutGlobalScopes()->find($avoirId);
        $this->normaliser($avoir);
        $avoir->refresh();
        // Pas de nouvelle facture tant que l'ancienne n'est pas annulée chez la DGI.
        if (! $avoir->normalise) {
            return [$facture->numero_facture, $avoir->numero_facture, 'NON certifié', '—', '—',
                'facture non rétablie : l\'avoir n\'a pas été certifié (voir FNE › Rejets), relancez après correction'];
        }

        // 2. La même facture, réglée par la banque.
        $brouillon = DuplicationPieceService::brouillonDeVente($facture, $utilisateurId, $facture->date_vente?->toDateString(), 0);
        $donnees = (array) $brouillon->donnees;
        unset($donnees['mobile_money_journal_id'], $donnees['reference_paiement'], $donnees['banque_id'], $donnees['moyen_bancaire'], $donnees['montant_paye']);
        $donnees = array_merge($donnees, $paiement);
        $brouillon->update(['donnees' => $donnees]);

        [$nouvelle, $erreur] = app(BrouillonVenteControleur::class)->facturerUn($brouillon);
        if (! $nouvelle) {
            return [$facture->numero_facture, $avoir->numero_facture, $avoir->normalise ? ($avoir->numero_fne ?: 'oui') : 'non',
                '—', '—', 'facture non rétablie : ' . $erreur . ' (le brouillon n° ' . $brouillon->id . ' reste à facturer)'];
        }
        // Même montant que la facture annulée, ou rien ne part à la DGI.
        if (abs((float) $nouvelle->montant_ttc - (float) $facture->montant_ttc) > 1) {
            return [$facture->numero_facture, $avoir->numero_facture, $avoir->numero_fne ?: 'oui', $nouvelle->numero_facture, 'NON envoyée',
                sprintf('TTC %s F au lieu de %s F : vérifiez la facture avant de la normaliser', number_format((float) $nouvelle->montant_ttc, 0, ',', ' '), number_format((float) $facture->montant_ttc, 0, ',', ' '))];
        }
        $this->normaliser($nouvelle);
        $nouvelle->refresh();

        return [
            $facture->numero_facture,
            $avoir->numero_facture,
            $avoir->normalise ? ($avoir->numero_fne ?: 'oui') : 'en attente',
            $nouvelle->numero_facture . ' (' . $nouvelle->mode_paiement . ')',
            $nouvelle->normalise ? ($nouvelle->numero_fne ?: 'oui') : 'en attente',
            '',
        ];
    }

    private function normaliser(Vente $vente): void
    {
        $vente->refresh();
        if ($vente->normalise) {
            return;
        }
        try {
            NormaliserFactureFne::dispatchSync($vente);
        } catch (\Throwable $e) {
            $this->warn($vente->numero_facture . ' : ' . $e->getMessage());
        }
    }

    private function candidates(Entreprise $entreprise)
    {
        $requete = Vente::withoutGlobalScopes()->with(['client', 'details', 'pointDeVente.entreprise'])
            ->whereHas('pointDeVente', fn ($q) => $q->where('entreprise_id', $entreprise->id))
            ->where('etape', 'Facture')
            ->where(fn ($q) => $q->whereNull('type_facture')->orWhere('type_facture', '!=', 'avoir'));

        if (filled($this->option('ids'))) {
            $ids = array_map('intval', array_filter(explode(',', (string) $this->option('ids'))));

            return $requete->whereIn('id', $ids)->orderBy('id')->get();
        }
        if (filled($this->option('numeros'))) {
            $numeros = array_values(array_filter(array_map('trim', explode(',', (string) $this->option('numeros')))));

            return $requete->whereIn('numero_facture', $numeros)->orderBy('id')->get();
        }

        $garder = collect(explode(',', (string) $this->option('garder')))->map(fn ($n) => self::cle($n))->filter()->values();

        return $requete->where('normalise', true)
            ->where(fn ($q) => $q->whereNull('archived')->orWhere('archived', false))
            ->where('created_at', '>=', $this->option('depuis'))
            // Partie en espèces À LA DGI : soit la vente l'est dans Selflow,
            // soit la DGI a retenu un timbre — elle ne le fait que sur des
            // espèces. C'est le cas des duplicatas « Banque : … » du 30/11,
            // certifiés « Espèces » avant la correction de FneService.
            ->where(fn ($q) => $q->where('mode_paiement', 'like', 'Esp%')->orWhere('mode_paiement', 'like', 'Caisse%')
                ->orWhere('fne_timbre_fiscal', '>', 0))
            ->orderBy('id')->get()
            ->reject(fn (Vente $v) => $garder->contains(fn ($g) => str_contains(self::cle($v->client?->nom ?? ''), $g)))
            // Déjà avoirée : rien à refaire.
            ->filter(fn (Vente $v) => $v->resteAAvoirer() + Vente::TOLERANCE_AVOIR >= (float) $v->montant_ttc)
            ->values();
    }

    private static function cle(string $texte): string
    {
        return preg_replace('/[^A-Z0-9]/', '', mb_strtoupper(\Illuminate\Support\Str::ascii(trim($texte))));
    }

    private function entreprise(): ?Entreprise
    {
        $saisie = trim((string) $this->option('entreprise'));
        if ($saisie === '') {
            $this->error('Précisez --entreprise="NOM".');

            return null;
        }
        $trouvees = ctype_digit($saisie)
            ? Entreprise::whereKey((int) $saisie)->get(['id', 'nom'])
            : Entreprise::whereRaw('LOWER(TRIM(nom)) = ?', [mb_strtolower($saisie)])->get(['id', 'nom']);
        if ($trouvees->isEmpty() && ! ctype_digit($saisie)) {
            $trouvees = Entreprise::where('nom', 'like', '%' . $saisie . '%')->get(['id', 'nom']);
        }
        if ($trouvees->count() !== 1) {
            $this->error($trouvees->isEmpty() ? "Aucune entreprise ne s'appelle « {$saisie} »." : "Plusieurs entreprises correspondent à « {$saisie} » : précisez le nom.");

            return null;
        }
        $this->info('Entreprise : ' . $trouvees->first()->nom);

        return Entreprise::find($trouvees->first()->id);
    }

    /** L'avoir passe par le remboursement FNE : il lui faut l'identifiant de la facture et de chaque ligne. */
    private static function avoirCertifiable(Vente $v): bool
    {
        return filled($v->fne_invoice_id) && $v->details->isNotEmpty()
            && $v->details->every(fn ($d) => filled($d->fne_invoice_item_id));
    }

    private static function totalConforme(Vente $v): bool
    {
        $t = RecalerTotauxDesVentes::totauxDesLignes($v);

        return $t === null || (abs($t['tva'] - (float) $v->montant_tva) <= 1 && abs($t['ttc'] - (float) $v->montant_ttc) <= 1);
    }
}
