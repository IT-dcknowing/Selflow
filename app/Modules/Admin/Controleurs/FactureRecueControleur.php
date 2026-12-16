<?php

namespace App\Modules\Admin\Controleurs;

use App\Modules\Admin\Modeles\Achat;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Admin\Modeles\PortailFneFactureRecue;
use App\Modules\Admin\Services\EcritureFactureRecueService;
use App\Modules\Admin\Services\QrCodeFneService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * L'écran des factures que la DGI dit avoir reçues pour l'entreprise.
 *
 * ## Ce qu'il montre
 *
 * Le relevé du portail écrivait déjà, chaque heure, les pièces qu'un fournisseur
 * a certifiées au NCC de l'entreprise. **Personne ne pouvait les lire.** Une
 * facture certifiée par un fournisseur le mardi, rangée en base à 16 h, et rien
 * à l'écran : elle n'existait que dans une table.
 *
 * ## Ce qu'il ne fait pas, et c'est délibéré
 *
 * **Il ne crée aucun achat.** `rattacher()` pose un lien vers un achat qui
 * existe déjà ; il ne fabrique ni ligne d'achat ni mouvement de stock.
 *
 * **L'écriture, elle, suit la facture** depuis le 06/10/2026 — décision du
 * propriétaire : une facture fournisseur certifiée par la DGI passe au journal
 * des achats même sans achat en face (`EcritureFactureRecueService`). Chaque
 * geste ci-dessous qui change ce qui doit être porté — rattacher, détacher,
 * écarter, réintégrer — réaligne l'écriture : rattachée, c'est l'achat qui la
 * porte ; écartée, plus personne.
 *
 * **Il ne touche à rien de gelé.** `achats.numero_fne`, `achats.fne_*` veulent
 * dire « Selflow a émis cette pièce et la DGI l'a certifiée ». Une facture reçue
 * a été certifiée par le fournisseur : le lien vit dans
 * `portail_fne_factures_recues.achat_id`, jamais dans les colonnes d'émission.
 */
class FactureRecueControleur
{
    /*
     * `index()` et ses filtres vivaient ici : l'écran `/admin/achats/factures-recues`.
     *
     * Retiré le 25/09/2026. Il montrait ce que la section « Factures achat
     * DGI » de l'écran des factures d'achat porte désormais — toutes les pièces
     * relevées, rattachées, à rapprocher ou écartées —, avec les mêmes gestes.
     * Deux écrans pour une même liste laissaient des factures certifiées non
     * rapprochées pendant des semaines : personne n'ouvrait le second.
     *
     * **Les gestes, eux, sont restés** : `rattacher`, `detacher`, `ecarter`,
     * `reintegrer`, `affecter`, `imprimer` et `pdf` sont appelés depuis la
     * section, et c'est à eux que l'écran servait de porte.
     */

    /**
     * Rattache une facture du portail à un achat déjà saisi dans Selflow.
     *
     * L'achat doit exister : ce geste dit « cette pièce de la DGI est celle-là
     * chez moi », il ne la crée pas. Créer l'achat produirait des écritures
     * comptables sur la foi d'un fichier arrivé dans un dossier, et
     * doublonnerait très probablement une saisie déjà faite.
     */
    public function rattacher(PortailFneFactureRecue $facture): RedirectResponse
    {
        $this->siennes($facture);

        $propose = $facture->rapprochementPropose();
        $achat = $propose['achat'];

        // Pour un avoir fournisseur, parentReference n'est pas toujours
        // renseigné par le portail. L'utilisateur peut alors choisir l'achat
        // d'origine parmi ceux du même fournisseur. Le contrôle porte sur
        // l'entreprise ET le fournisseur : un identifiant envoyé à la main ne
        // peut jamais rattacher la pièce à un achat d'un autre tiers.
        if ($facture->subtype === 'refund' && request()->filled('achat_id')) {
            request()->validate([
                'achat_id' => ['required', 'integer'],
            ]);

            $fournisseur = $propose['fournisseur'];
            $achat = $fournisseur
                ? Achat::query()
                    ->whereKey((int) request('achat_id'))
                    ->where('fournisseur_id', $fournisseur->id)
                    ->where('etape', 'Facture')
                    ->where(fn ($q) => $q->whereNull('type_facture')->orWhereNotIn('type_facture', ['avoir', 'bapa']))
                    ->where(fn ($q) => $q->whereNull('statut')->orWhereNotIn('statut', ['Annulée', 'Annulé']))
                    ->whereHas('pointDeVente', fn ($q) => $q->where('entreprise_id', Auth::user()->entreprise_id))
                    ->first()
                : null;

            if (!$achat) {
                return back()->with('erreur', 'Achat invalide : choisissez une facture du fournisseur indiqué sur cet avoir.');
            }

            $propose['ecart_ttc'] = round((float) $achat->montant_ttc - (float) $facture->montant_ttc, 2);
        }

        if (!$achat instanceof Achat) {
            return back()->with('erreur',
                "Aucun achat correspondant n'a été identifié. Vérifiez le fournisseur et choisissez sa facture d'origine — le relevé ne crée pas d'achat."
            );
        }

        $facture->update([
            'achat_id'             => $achat->id,
            'statut_rapprochement' => PortailFneFactureRecue::RAPPROCHEE,
            // Le site vient de l'achat : c'est la même pièce, et la ranger
            // ailleurs ferait porter la charge par un établissement qui ne l'a
            // pas supportée. Il écrase une affectation antérieure — le
            // rattachement est une information plus sûre qu'un choix fait à
            // l'aveugle avant de savoir de quel achat il s'agissait.
            'point_de_vente_id'    => $achat->point_de_vente_id,
            'note_rapprochement'   => $propose['ecart_ttc']
                ? sprintf('Rattachée malgré un écart de %s F sur le TTC.', number_format((float) $propose['ecart_ttc'], 2, ',', ' '))
                : null,
        ]);

        // Un avoir fournisseur est déjà certifié : son rapprochement reste
        // documentaire et ne doit jamais créer/synchroniser une écriture.
        if ($facture->subtype !== 'refund') {
            EcritureFactureRecueService::synchroniser($facture->refresh());
        }

        $libelle = $facture->subtype === 'refund' ? 'Avoir fournisseur' : 'Facture';
        return back()->with('succes', "{$libelle} {$facture->reference} rapproché(e) de l'achat {$achat->numero_facture}.");
    }

    /** Détache, sans rien perdre : la pièce du portail retourne à rapprocher. */
    public function detacher(PortailFneFactureRecue $facture): RedirectResponse
    {
        $this->siennes($facture);

        $facture->update([
            'achat_id'             => null,
            'note_rapprochement'   => null,
            'statut_rapprochement' => $facture->emetteur_ncc
                ? PortailFneFactureRecue::A_RAPPROCHER
                : PortailFneFactureRecue::ORPHELINE,
        ]);

        if ($facture->subtype !== 'refund') {
            EcritureFactureRecueService::synchroniser($facture->refresh());
        }

        return back()->with('succes', "Pièce {$facture->reference} détachée.");
    }

    /**
     * Affiche la facture reçue comme un document, et non comme une ligne.
     *
     * ## Pourquoi
     *
     * Les boutons « Voir » et « Télécharger » ne menaient qu'à la page de
     * vérification de la DGI — utile pour authentifier, inutile pour lire :
     * c'est une application cliente, hors de Selflow, et rien n'en reste au
     * dossier. Demandé par le propriétaire du projet le 07/09/2026 : voir la
     * pièce comme on voit les autres.
     *
     * ## Ce que le document est, et ce qu'il n'est pas
     *
     * Une **copie reconstituée d'après le relevé**, pas la pièce originale. Le
     * fournisseur l'a établie, la DGI l'a certifiée ; Selflow n'a que ce que le
     * portail lui a communiqué. La vue le dit en tête, et le code QR y encode
     * l'adresse de vérification de la DGI — jamais une signature de Selflow.
     *
     * D'où une vue rangée hors de `Vues/factures/`, dossier gelé qui porte les
     * documents que Selflow émet : sous ce gabarit, la copie se donnerait pour
     * l'original.
     */
    public function imprimer(PortailFneFactureRecue $facture): View|RedirectResponse
    {
        $this->siennes($facture);

        $facture->load(['lignes', 'pointDeVente', 'achat']);

        // Les modèles d'achat, comme ceux des ventes (30/11/2026, propriétaire :
        // « uniformiser ») : intégrée, la pièce s'imprime par son achat ; pas
        // encore, par une reproduction non enregistrée sous les mêmes modèles.
        if ($facture->achat) {
            return redirect()->route('admin.achats.imprimer', $facture->achat);
        }
        if (request()->query('ancien') !== '1') {
            return view('admin::factures.achat', ['achat' => $this->reproduction($facture), 'dejaPaye' => 0, 'banques' => collect(), 'factureRecue' => $facture]);
        }

        return view('admin::fne.facture-recue-impression', [
            'facture'    => $facture,
            'entreprise' => Auth::user()->entreprise,
            // Le service est gelé : on l'appelle, on ne le touche pas. Il
            // encode un jeton en image, ce qui est exactement l'usage prévu.
            'qr'         => QrCodeFneService::imageDeVerification($facture->urlDeVerification(), 110),
        ]);
    }

    /**
     * Sert le document que la DGI détient pour cette pièce.
     *
     * ## Pourquoi il ne suffisait pas de mettre un lien
     *
     * Demandé par le propriétaire du projet le 08/09/2026 : *« que cette facture
     * s'affiche aussi directement sans passer par le bouton exporter »*. Le
     * bouton en question est celui du **portail** : lire une facture reçue
     * voulait dire s'y connecter et l'exporter à la main.
     *
     * Le PDF ne peut pas être un lien vers la DGI : la plateforme ne le sert
     * qu'à une session authentifiée, et personne n'ouvrira une session par
     * facture. C'est donc le scraper qui le rapporte, une fois, dans la session
     * qu'il ouvre déjà — et cette action sert le fichier local.
     *
     * ## Ce qu'elle protège
     *
     * Le dossier d'import est hors de `public/` : ces pièces portent des données
     * fiscales nominatives, et une URL devinée ne doit pas les rendre. Le
     * fichier passe donc par ici, après `siennes()` — une facture d'une autre
     * entreprise ne se lit pas, pas même en connaissant son identifiant.
     *
     * `inline` et non `attachment` : la demande est de **voir**, pas de
     * télécharger. Le navigateur affiche, et l'utilisateur enregistre s'il veut.
     */
    public function pdf(PortailFneFactureRecue $facture): BinaryFileResponse|RedirectResponse
    {
        $this->siennes($facture);

        $chemin = $facture->cheminDuPdf();

        // Le scraper n'a rien rapporté pour cette pièce — les relevés antérieurs
        // au 08/09/2026 sont dans ce cas. On renvoie vers la reconstruction
        // plutôt que de rendre 404 : l'utilisateur veut lire la facture, et
        // Selflow sait la lui montrer, même si ce n'est pas le document original.
        if ($chemin === null) {
            return redirect()
                ->route('admin.achats.factures_recues.imprimer', $facture)
                ->with('info', "Le document de la DGI n'a pas encore été rapporté pour cette "
                    . 'pièce ; voici ce que Selflow a reconstitué du relevé.');
        }

        return response()->file($chemin, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $facture->reference . '.pdf"',
        ]);
    }

    /**
     * Range une facture reçue sous un point de vente.
     *
     * ## Pourquoi ce geste existe
     *
     * Demandé par le propriétaire du projet le 07/09/2026 : une facture d'achat
     * appartient à un site, comme toute autre pièce. Le portail ne le dit pas —
     * son `clientPointOfSale` décrit l'émetteur, le champ voisin
     * `clientEstablishment` valant « CIAN SIEGE » sur le relevé du 07/09, le nom
     * du fournisseur et non le nôtre. C'est donc une décision, et elle se prend
     * ici.
     *
     * L'import l'a déjà prise quand l'entreprise n'a qu'un site, et
     * `rattacher()` la prend quand la facture rejoint un achat. Cette action
     * sert le reste : plusieurs sites, et pas encore d'achat en face.
     */
    public function affecter(PortailFneFactureRecue $facture): RedirectResponse
    {
        $this->siennes($facture);

        // Le site doit appartenir à l'entreprise de l'utilisateur. Sans cette
        // vérification, un identifiant forgé rangerait la charge d'une
        // entreprise sous l'établissement d'une autre.
        $site = PointDeVente::where('entreprise_id', Auth::user()->entreprise_id)
            ->find(request('point_de_vente_id'));

        if (!$site) {
            return back()->with('erreur', "Ce point de vente n'existe pas dans votre entreprise.");
        }

        $facture->update(['point_de_vente_id' => $site->id]);

        return back()->with('succes', "Facture {$facture->reference} affectée à {$site->nom}.");
    }

    /**
     * Écarte une facture qu'on ne veut pas rapprocher.
     *
     * Elle n'est pas supprimée : le portail la redéposera au prochain relevé, et
     * une pièce écartée qui revient chaque jour dans « à rapprocher » finirait
     * par masquer celles qui comptent.
     */
    public function ecarter(PortailFneFactureRecue $facture): RedirectResponse
    {
        $this->siennes($facture);

        $facture->update([
            'statut_rapprochement' => PortailFneFactureRecue::ECARTEE,
            'note_rapprochement'   => trim((string) request('motif')) ?: null,
        ]);

        EcritureFactureRecueService::synchroniser($facture->refresh());

        return back()->with('succes', "Facture {$facture->reference} écartée.");
    }

    /**
     * Remet dans la liste une facture qu'on avait écartée.
     *
     * ## Pourquoi ce geste manquait
     *
     * Écarter tenait à un clic sur une icône, sans confirmation, et **rien ne
     * permettait de revenir** : « Détacher » ne s'affiche que pour une pièce
     * rattachée à un achat, et l'écran ne proposait rien d'autre. Le 07/09/2026,
     * la seule facture réelle du dossier a disparu de tous les écrans de cette
     * façon, et il a fallu la base pour comprendre pourquoi.
     *
     * Une porte à sens unique sur une pièce fiscale que la DGI détient n'est pas
     * acceptable : la charge cesse d'être visible sans cesser d'exister.
     */
    public function reintegrer(PortailFneFactureRecue $facture): RedirectResponse
    {
        $this->siennes($facture);

        // Le statut d'origine, et non « à rapprocher » d'office : sans NCC
        // d'émetteur, aucun fournisseur ne peut être retrouvé, et la pièce est
        // orpheline — la présenter comme rapprochable serait mentir.
        $facture->update([
            'statut_rapprochement' => $facture->emetteur_ncc
                ? PortailFneFactureRecue::A_RAPPROCHER
                : PortailFneFactureRecue::ORPHELINE,
            'note_rapprochement'   => null,
        ]);

        EcritureFactureRecueService::synchroniser($facture->refresh());

        return back()->with('succes', "Facture {$facture->reference} remise dans la liste.");
    }

    /**
     * La facture appartient-elle à l'entreprise de l'utilisateur ?
     *
     * Même règle que partout ailleurs dans l'application : une pièce référencée
     * par identifiant doit appartenir à l'entreprise connectée. Une facture
     * fiscale lue par une autre entreprise ne se répare pas.
     */
    /**
     * Un achat non enregistré qui reproduit la pièce reçue, pour les modèles
     * d'impression des achats. Rien n'est écrit en base.
     */
    private function reproduction(PortailFneFactureRecue $facture): Achat
    {
        $entreprise = Auth::user()->entreprise;
        $site = $facture->pointDeVente ?? PointDeVente::where('entreprise_id', $entreprise->id)->orderBy('id')->first() ?? new PointDeVente(['nom' => $entreprise->nom]);
        $site->setRelation('entreprise', $entreprise);

        $fournisseur = \App\Modules\Admin\Modeles\Fournisseur::where('entreprise_id', $entreprise->id)
            ->whereRaw('UPPER(TRIM(ncc)) = ?', [PortailFneFactureRecue::nccComparable($facture->emetteur_ncc)])
            ->first() ?? new \App\Modules\Admin\Modeles\Fournisseur(['nom' => $facture->emetteur_nom ?: 'Fournisseur', 'ncc' => $facture->emetteur_ncc]);

        $totaux = $facture->totaux();
        $modes = ['cash' => 'Espèces', 'mobile-money' => 'Mobile Money', 'mobilemoney' => 'Mobile Money', 'card' => 'Banque', 'transfer' => 'Banque', 'check' => 'Banque', 'deferred' => 'Crédit'];

        $achat = new Achat();
        $achat->forceFill([
            'numero_facture' => $facture->reference,
            'numero_facture_fournisseur' => $facture->reference,
            'date_achat' => $facture->date_facture ?? now(),
            'etape' => 'Facture',
            'type_facture' => $facture->subtype === 'refund' ? 'avoir' : 'normale',
            'mode_paiement' => $modes[strtolower(trim((string) $facture->moyen_paiement))] ?? ($facture->moyen_paiement ?: 'Crédit'),
            'statut' => 'Reçue',
            'montant_ht' => $totaux['ht'],
            'montant_tva' => $totaux['tva'],
            'montant_ttc' => $totaux['ttc'],
            'normalise' => true,
            'numero_fne' => $facture->reference,
            'qr_code_data' => $facture->urlDeVerification(),
            // Le timbre que la pièce porte, pour l'affichage seulement.
            'fne_timbre_fiscal' => (float) $facture->timbre_fiscal > 0 ? (float) $facture->timbre_fiscal : null,
        ]);
        $achat->setRelation('pointDeVente', $site);
        $achat->setRelation('fournisseur', $fournisseur);
        $achat->setRelation('parent', null);
        $achat->setRelation('details', $facture->lignes->values()->map(function ($l, $i) {
            $d = new \App\Modules\Admin\Modeles\AchatDetail();
            $d->forceFill([
                'id' => $i + 1, 'libelle_virtuel' => $l->designation ?: 'Article', 'reference_produit' => $l->reference_article,
                'quantite' => (float) $l->quantite, 'unite' => $l->unite ?: 'Unité', 'prix_unitaire' => (float) $l->prix_unitaire,
                'remise_taux' => (float) ($l->remise ?? 0),
            ]);
            $d->setRelation('produit', null);

            return $d;
        }));

        return $achat;
    }

    private function siennes(PortailFneFactureRecue $facture): void
    {
        abort_unless($facture->entreprise_id === Auth::user()->entreprise_id, 404);
    }
}
