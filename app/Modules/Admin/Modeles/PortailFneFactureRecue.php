<?php

namespace App\Modules\Admin\Modeles;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Une pièce FNE relevée au portail pour le compte de l'entreprise : facture reçue d'un fournisseur ou document émis par l'entreprise.
 *
 * Ce n'est pas un achat : rien ici ne mouvemente un stock. Mais c'est une
 * **pièce comptable** depuis le 06/10/2026 — décision du propriétaire : une
 * facture fournisseur certifiée par la DGI passe au journal des achats, avec
 * sa TVA déductible, même quand aucun achat ne lui fait face. Voir
 * `EcritureFactureRecueService` ; `operation_id` désigne l'opération qui la
 * porte. Rattachée à un achat, c'est l'achat qui la porte, et elle se tait.
 */
class PortailFneFactureRecue extends Model
{
    protected $table = 'portail_fne_factures_recues';

    /** Le portail n'a pas encore été confronté à un achat de Selflow. */
    public const A_RAPPROCHER = 'a_rapprocher';

    /** Un achat de Selflow porte cette pièce. */
    public const RAPPROCHEE = 'rapprochee';

    /** Aucun fournisseur de Selflow ne porte le NCC de l'émetteur. */
    public const ORPHELINE = 'orpheline';

    /** Vue, et volontairement laissée de côté. */
    public const ECARTEE = 'ecartee';

    /**
     * Les sous-types que le portail emploie, et ce qu'ils veulent dire.
     *
     * `purchase_slip` est le bordereau d'achat de produits agricoles : il ne
     * porte aucune TVA. Le confondre avec une facture normale ferait déduire
     * une taxe qui n'a jamais été facturée.
     */
    public const SOUS_TYPES = [
        'normal'        => 'Facture normalisée',
        'purchase_slip' => "Bordereau d'achat",
        'refund'        => 'Avoir',
        'proforma'      => 'Proforma',
    ];

    protected $fillable = [
        'import_id',
        'entreprise_id',
        'point_de_vente_id',
        'login',
        'date_scraping',
        'reference',
        'fne_id',
        'token',
        'fichier_pdf',
        'type',
        'subtype',
        'liste_portail',
        'est_rne',
        'numero_rne',
        'date_facture',
        'emetteur_ncc',
        'emetteur_nom',
        'emetteur_id',
        'emetteur_rccm',
        'montant_ht',
        'remise',
        'montant_tva',
        'timbre_fiscal',
        'autres_taxes',
        'montant_ttc',
        'net_a_payer',
        'devise',
        'taux_change',
        'statut_portail',
        'moyen_paiement',
        'achat_id',
        'statut_rapprochement',
        'note_rapprochement',
        'contenu_brut',
    ];

    protected function casts(): array
    {
        return [
            'date_scraping' => 'date',
            'date_facture'  => 'datetime',
            'est_rne'       => 'boolean',
            'montant_ht'    => 'decimal:2',
            'remise'        => 'decimal:2',
            'montant_tva'   => 'decimal:2',
            'timbre_fiscal' => 'decimal:2',
            'autres_taxes'  => 'decimal:2',
            'montant_ttc'   => 'decimal:2',
            'net_a_payer'   => 'decimal:2',
            'taux_change'   => 'decimal:6',
            'contenu_brut'  => 'array',
        ];
    }

    public function import(): BelongsTo
    {
        return $this->belongsTo(PortailFneImport::class, 'import_id');
    }

    public function entreprise(): BelongsTo
    {
        return $this->belongsTo(Entreprise::class, 'entreprise_id');
    }

    public function achat(): BelongsTo
    {
        return $this->belongsTo(Achat::class, 'achat_id');
    }

    /**
     * Le site auquel cette charge a été affectée — par nous, jamais par le portail.
     *
     * Voir la migration `2026_09_07_000001` : le `clientPointOfSale` du relevé
     * décrit l'émetteur, pas nous.
     */
    public function pointDeVente(): BelongsTo
    {
        return $this->belongsTo(PointDeVente::class, 'point_de_vente_id');
    }

    /**
     * Le site que Selflow peut affecter seul, sans rien deviner.
     *
     * Deux cas, et deux seulement :
     *
     * 1. la facture est rattachée à un achat — le site est celui de l'achat,
     *    c'est la même pièce ;
     * 2. l'entreprise n'a qu'un point de vente — il n'y a rien à trancher.
     *
     * Hors de là, `null` : le choix revient à un utilisateur. Prendre le site
     * actif de celui qui regarde l'écran affecterait la même facture à des sites
     * différents selon qui la consulte, et une charge rangée sous le mauvais
     * établissement fausse le résultat par site sans que rien ne le signale.
     */
    public function siteEvident(): ?int
    {
        if ($this->achat_id) {
            return $this->achat?->point_de_vente_id;
        }

        if (!$this->entreprise_id) {
            return null;
        }

        $points = PointDeVente::where('entreprise_id', $this->entreprise_id)
            ->limit(2)
            ->pluck('id');

        return $points->count() === 1 ? (int) $points->first() : null;
    }

    public function lignes(): HasMany
    {
        return $this->hasMany(PortailFneFactureRecueLigne::class, 'facture_recue_id');
    }

    /**
     * La TVA de cette pièce est-elle déductible ?
     *
     * Un reçu normalisé n'en porte pas, un bordereau d'achat non plus — il
     * constate un achat auprès d'un tiers non immatriculé. Répondre « oui »
     * partout ferait déduire une taxe jamais facturée, ce qui est exactement
     * l'erreur que `ventilationAchat` a déjà corrigée du côté des BAPA.
     */
    public function tvaDeductible(): bool
    {
        return !$this->est_rne
            && $this->subtype !== 'purchase_slip'
            && (float) $this->montant_tva > 0;
    }

    /**
     * L'adresse où la DGI montre cette pièce.
     *
     * ## Pourquoi elle se construit au lieu de se lire
     *
     * Nos propres pièces certifiées reçoivent une adresse toute faite : la
     * réponse de certification met dans `token` l'URL complète, que
     * `fichier_fne_pdf_url` et `qr_code_data` recopient —
     * `…/fr/verification/01a05e78-6da1-7000-8346-e188ca934174`.
     *
     * Le relevé des factures **reçues** n'en donne pas : `/ws/invoices` rend un
     * `token` nu, l'identifiant seul (`01a06bf8-8e1a-7000-8650-7ae311524dfc`),
     * de même forme. C'est la même clé, sans le chemin. Faute de la reconstruire,
     * les boutons « Voir » et « Télécharger » restaient vides sur ces lignes —
     * alors que la pièce est consultable comme n'importe quelle autre.
     *
     * ## Ce que cela ne touche pas
     *
     * Rien ne part à la DGI : c'est un lien d'affichage, construit après coup à
     * partir de ce que la plateforme a déjà rendu. `FneService`,
     * `QrCodeFneService` et la colonne `qr_code_data` ne sont ni lus ni écrits.
     *
     * L'hôte vient de la même configuration que l'API — la vérification est
     * servie par le portail lui-même, à la racine plutôt que sous `/ws`.
     */
    public function urlDeVerification(): ?string
    {
        $token = trim((string) $this->token);

        if ($token === '') {
            return null;
        }

        // Le token peut déjà être une adresse : le portail n'a pas la même forme
        // partout, et le jour où `/ws/invoices` rendra l'URL complète, la
        // préfixer une seconde fois produirait un lien mort.
        if (str_starts_with($token, 'http://') || str_starts_with($token, 'https://')) {
            return $token;
        }

        // Test ou production selon l'accès FNE de l'entreprise (23/11/2026) :
        // une pièce certifiée en production ne se vérifie pas sur le test.
        $hote = \App\Modules\Admin\Services\AdressePortailFne::hote(
            \App\Modules\Admin\Services\AdressePortailFne::pourEntreprise($this->entreprise_id)
        );

        return $hote === '' ? null : "{$hote}/fr/verification/{$token}";
    }

    /**
     * Le chemin sur disque du PDF que la DGI sert pour cette pièce.
     *
     * `fichier_pdf` porte un nom relatif au dossier d'import, jamais un chemin
     * absolu : le dossier se déplace d'un poste à l'autre — il est réglé par
     * `PORTAIL_FNE_DOSSIER_IMPORT` — et un chemin absolu écrit en base le
     * 8 septembre serait faux le jour du déménagement.
     *
     * Rend `null` dès que le fichier n'est plus là : l'écran doit pouvoir
     * retomber sur la reconstruction plutôt que de servir une page blanche.
     */
    public function cheminDuPdf(): ?string
    {
        $nom = trim((string) $this->fichier_pdf);

        if ($nom === '') {
            return null;
        }

        // `basename` et non le nom tel quel : la colonne est écrite par
        // l'import, mais une valeur portant « ../ » ferait servir n'importe quel
        // fichier du disque par la route qui lit ceci.
        $chemin = rtrim((string) config('selflow.portail_fne.dossier_import'), "/\\")
            . DIRECTORY_SEPARATOR . 'achats'
            . DIRECTORY_SEPARATOR . 'pdf'
            . DIRECTORY_SEPARATOR . basename($nom);

        return is_file($chemin) ? $chemin : null;
    }

    /** Le document de la DGI est-il sur le disque ? */
    public function pdfDisponible(): bool
    {
        return $this->cheminDuPdf() !== null;
    }

    public function libelleDuSousType(): string
    {
        return self::SOUS_TYPES[$this->subtype] ?? ($this->subtype ?: '—');
    }

    /**
     * Le fournisseur de Selflow qui porte le NCC de l'émetteur, s'il existe.
     *
     * Par le NCC seul, jamais par le nom : deux raisons sociales se ressemblent,
     * deux NCC non. Le NCC est comparé sans espaces ni ponctuation, parce qu'il
     * s'écrit « 1864699 A » ici et « 1864699A » au portail.
     */
    public function fournisseurProbable(): ?Fournisseur
    {
        $ncc = self::nccComparable($this->emetteur_ncc);

        if ($ncc === '') {
            return null;
        }

        return Fournisseur::query()
            ->when($this->entreprise_id, fn ($q) => $q->where('entreprise_id', $this->entreprise_id))
            ->get()
            ->first(fn (Fournisseur $f) => self::nccComparable($f->ncc) === $ncc);
    }

    /**
     * L'achat de Selflow qui pourrait être cette pièce, et l'écart s'il y en a un.
     *
     * On ne rapproche rien : on montre. Un montant qui diffère de ce que la DGI
     * détient vaut de l'argent, et c'est à un humain de trancher lequel des deux
     * a raison.
     *
     * @return array{fournisseur: Fournisseur|null, achat: Achat|null, ecart_ttc: float|null}
     */
    public function rapprochementPropose(): array
    {
        $fournisseur = $this->fournisseurProbable();

        $achat = null;

        if ($fournisseur && $this->subtype === 'refund') {
            // Un avoir fournisseur corrige une facture antérieure : sa date
            // n'est pas celle de la facture d'origine. parentReference prime.
            $contenu = is_array($this->contenu_brut) ? $this->contenu_brut : [];
            $referenceOrigine = trim((string) (
                $contenu['parentReference']
                ?? $contenu['numero_facture_initiale']
                ?? ($contenu['invoice']['parentReference'] ?? '')
            ));

            if ($referenceOrigine !== '') {
                $achat = Achat::query()
                    ->where('fournisseur_id', $fournisseur->id)
                    ->where(function ($q) {
                        $q->whereNull('type_facture')
                          ->orWhereNotIn('type_facture', ['avoir', 'bapa']);
                    })
                    ->where(function ($q) use ($referenceOrigine) {
                        $q->where('numero_fne', $referenceOrigine)
                          ->orWhere('numero_facture', $referenceOrigine);
                    })
                    ->first();
            }
        } elseif ($fournisseur) {
            // Un achat déjà rattaché à une autre pièce n'est plus libre
            // (16/12/2026) : un fournisseur qui envoie dix factures le même
            // jour les voyait toutes rattachées au premier achat, et neuf
            // disparaissaient de l'intégration. À montant égal d'abord.
            $achats = Achat::query()
                ->where('fournisseur_id', $fournisseur->id)
                ->whereDate('date_achat', $this->date_facture?->toDateString() ?? '1970-01-01')
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('portail_fne_factures_recues as deja')
                    ->whereColumn('deja.achat_id', 'achats.id')
                    ->when($this->id, fn ($q) => $q->where('deja.id', '!=', $this->id)))
                ->orderBy('id')
                ->get();
            $achat = $achats->first(fn (Achat $a) => abs((float) $a->montant_ttc - (float) $this->montant_ttc) < 0.01)
                ?? $achats->first();
        }

        return [
            'fournisseur' => $fournisseur,
            'achat'       => $achat,
            'ecart_ttc'   => $achat ? round((float) $achat->montant_ttc - (float) $this->montant_ttc, 2) : null,
        ];
    }

    /**
     * HT, TVA et TTC de la pièce (30/11/2026). Le relevé n'apporte pas
     * toujours les totaux d'en-tête d'une facture reçue : l'achat intégré et
     * l'onglet DGI affichaient alors 0 F. À défaut, ils se recalculent sur les
     * lignes (quantité × prix, remise, taux de TVA de la ligne).
     *
     * @return array{ht: float, tva: float, ttc: float}
     */
    public function totaux(): array
    {
        if ((float) $this->montant_ttc > 0 || (float) $this->montant_ht > 0) {
            $ht = (float) $this->montant_ht;
            $tva = (float) $this->montant_tva;

            return ['ht' => $ht, 'tva' => $tva, 'ttc' => (float) $this->montant_ttc > 0 ? (float) $this->montant_ttc : $ht + $tva];
        }

        $ht = 0.0;
        $tva = 0.0;
        foreach ($this->lignes as $l) {
            $base = round((float) $l->quantite * (float) $l->prix_unitaire * (1 - (float) ($l->remise ?? 0) / 100), 2);
            $taux = 0.0;
            foreach ((array) $l->taxes as $t) {
                if (is_array($t) && str_starts_with(strtoupper((string) ($t['shortName'] ?? '')), 'TVA')) {
                    $taux = (float) ($t['amount'] ?? 0);
                    break;
                }
            }
            $ht += $base;
            $tva += round($base * $taux / 100, 2);
        }

        return ['ht' => round($ht, 2), 'tva' => round($tva, 2), 'ttc' => round($ht + $tva + (float) $this->autres_taxes, 2)];
    }

    /** Le NCC débarrassé de ce qui ne l'identifie pas. */
    public static function nccComparable(?string $ncc): string
    {
        return preg_replace('/[^0-9A-Z]/', '', strtoupper((string) $ncc));
    }

    /** La liste « émises » du portail : factures et avoirs établis par l'entreprise. */
    public const LISTE_EMISES = 'issued';

    /**
     * Les pièces reçues de fournisseurs. Tous les documents du listing
     * `issued` (factures et avoirs émis) restent hors de cette liste.
     */
    public function scopeRecues($requete)
    {
        return $requete->where(fn ($q) => $q->whereNull('liste_portail')->orWhere('liste_portail', '!=', self::LISTE_EMISES));
    }

    public function estUnAvoirEmis(): bool
    {
        return $this->liste_portail === self::LISTE_EMISES
            && $this->subtype === 'refund';
    }
}
