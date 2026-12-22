<?php

namespace App\Modules\Admin\Services;

/**
 * Le point de vente d'une facture d'achat reçue du portail FNE.
 *
 * Règle du propriétaire (22/12/2026, précisée le même jour) :
 *
 * 1. l'entreprise n'a qu'un point de vente : la facture y va ;
 * 2. elle en a plusieurs, et la facture porte un point de livraison qui
 *    concorde avec l'un d'eux : la facture y va ;
 * 3. aucune indication, ou une indication qui ne concorde pas sûrement avec
 *    un seul point de vente : l'utilisateur choisit, dans la fenêtre ouverte à
 *    l'intégration. Le siège, s'il y en a un, y est proposé, jamais imposé
 *    (« nous ne savons pas le point précis… affectés manuellement, c'est
 *    mieux ainsi »).
 *
 * ## Où se lit le point de livraison
 *
 * Le référentiel de la DGI n'a pas de champ « point de livraison ».
 * `clientPointOfSale` et `clientEstablishment` décrivent l'ÉMETTEUR (07/09/2026)
 * et ne sont jamais lus ici. Reste ce que le fournisseur écrit en clair dans
 * ses textes libres (message commercial, description, pied de page) ou dans
 * une ligne d'article. Un lieu n'est retenu que s'il est annoncé comme une
 * livraison (« Point de livraison : … », « Livré à … ») : l'adresse du
 * fournisseur, souvent en pied de page, ne doit pas passer pour la nôtre.
 *
 * Rien n'est écrit en base, rien ne part à la DGI.
 */
class SiteDUneFactureRecueService
{
    public const CHOISI    = 'choisi';
    public const UNIQUE    = 'unique';
    public const ORIGINE   = 'origine';
    public const LIVRAISON = 'livraison';
    /** À choisir par l'utilisateur ; le siège est proposé. */
    public const SIEGE     = 'siege';
    /** À choisir par l'utilisateur ; rien à proposer. */
    public const AUCUN     = 'aucun';

    /** Le point de vente n'est pas sûr : c'est à l'utilisateur de le dire. */
    public static function aChoisir(?string $code): bool
    {
        return in_array($code, [self::SIEGE, self::AUCUN], true);
    }

    /** Décrivent l'émetteur, l'identité des tiers ou la taxe : jamais une livraison. */
    private const CHAMPS_IGNORES = [
        'company', 'clientPointOfSale', 'clientEstablishment', 'clientTerminal',
        'taxes', 'customTaxes', 'token', 'reference', 'parentReference',
    ];

    /** Mots qui ne distinguent aucun point de vente. */
    private const MOTS_VIDES = ['PDV', 'POINT', 'DE', 'VENTE', 'FACTURATION', 'DU', 'DES', 'LA', 'LE', 'LES', 'L', 'D', 'AU', 'AUX', 'A', 'EN', 'ET', 'SUR', 'NOTRE', 'VOTRE'];

    /** Mots qui nomment un genre de lieu, pas un lieu. */
    private const MOTS_DE_LIEU = ['MAGASIN', 'BOUTIQUE', 'DEPOT', 'AGENCE', 'SITE', 'SUCCURSALE', 'SHOWROOM', 'ATELIER', 'GARAGE', 'ENTREPOT', 'PRINCIPAL', 'PRINCIPALE', 'CENTRAL', 'CENTRE', 'SECONDAIRE', 'SOCIAL', 'COMMUNE', 'QUARTIER', 'VILLE', 'ZONE'];

    /** Une phrase commerciale (« livraison gratuite partout »), pas une destination. */
    private const MOTS_COMMERCIAUX = ['GRATUITE', 'GRATUIT', 'OFFERTE', 'OFFERT', 'DOMICILE', 'PARTOUT', 'TOUT', 'TOUTE', 'TOUTES', 'TOUS', 'RAPIDE', 'EXPRESS', 'SOUS', 'POSSIBLE', 'ASSUREE', 'NOS', 'NOTRE', 'DISPONIBLE',
        // « Paiement à la livraison soit en espèces soit par chèque » (NEYD, 22/12/2026).
        'SOIT', 'ESPECE', 'ESPECES', 'CHEQUE', 'COMPTANT'];

    private const ABREVIATIONS = [
        'YOP' => 'YOPOUGON', 'TREICH' => 'TREICHVILLE', 'KOUM' => 'KOUMASSI', 'ABJ' => 'ABIDJAN', 'BKE' => 'BOUAKE',
        'ST' => 'SAINT', 'STE' => 'SAINTE', 'SIEGES' => 'SIEGE', 'MAG' => 'MAGASIN', 'BTQ' => 'BOUTIQUE', 'BOUT' => 'BOUTIQUE',
    ];

    /**
     * @param  iterable<object{id: int, nom: string|null, ville: string|null, commune: string|null}>  $sites
     * @param  array<string, mixed>  $brut  le contenu du portail
     * @param  array<int, string|null>  $designations  les lignes de la facture
     * @return array{site: object|null, code: string, raison: string}
     */
    public function decider(iterable $sites, array $brut, array $designations = [], string $entreprise = ''): array
    {
        $sites = is_array($sites) ? array_values($sites) : iterator_to_array($sites, false);

        if ($sites === []) {
            return $this->reponse(null, self::AUCUN, "l'entreprise n'a aucun point de vente");
        }
        if (count($sites) === 1) {
            return $this->reponse($sites[0], self::UNIQUE, "le seul point de vente de l'entreprise");
        }

        $livraisons = $this->livraisons($brut, $designations);
        $lue = $livraisons === [] ? '' : '« ' . mb_substr(implode(' / ', $livraisons), 0, 120) . ' »';
        $site = $this->concordance($livraisons, $sites, $entreprise);
        if ($site) {
            return $this->reponse($site, self::LIVRAISON, "livraison {$lue} lue sur la facture");
        }

        $pourquoi = $lue === ''
            ? 'aucun point de livraison sur la facture'
            : "livraison {$lue} sans correspondance sûre avec un point de vente";
        $siege = $this->siege($sites, $entreprise);

        return $this->reponse($siege, $siege ? self::SIEGE : self::AUCUN, $pourquoi);
    }

    /**
     * Le point de vente siège : celui dont le nom porte le mot « siège »
     * (« Siège », « FACTURATION SIEGE »). Selflow n'a pas d'autre marque du
     * siège. De plusieurs, celui qui s'appelle « Siège » tout court, puis
     * celui qui ne dit rien d'autre ; sinon aucun.
     */
    public function siege(iterable $sites, string $entreprise = ''): ?object
    {
        $nomEntreprise = $this->mots($entreprise);
        $trouves = $seuls = $exacts = [];
        foreach ($sites as $site) {
            $mots = $this->mots((string) $site->nom);
            if (! in_array('SIEGE', $mots, true)) {
                continue;
            }
            $trouves[] = $site;
            if (array_diff($mots, ['SIEGE'], self::MOTS_VIDES, self::MOTS_DE_LIEU, $nomEntreprise) === []) {
                $seuls[] = $site;
            }
            if ($mots === ['SIEGE']) {
                $exacts[] = $site;
            }
        }

        return match (true) {
            count($trouves) === 1 => $trouves[0],
            count($exacts) === 1  => $exacts[0],
            count($seuls) === 1   => $seuls[0],
            default               => null,
        };
    }

    /**
     * Les lieux que la facture annonce comme livraison, tels qu'écrits.
     *
     * @return array<int, string>
     */
    public function livraisons(array $brut, array $designations = []): array
    {
        $trouvees = [];
        foreach ($this->champsDeLivraison($brut) as $valeur) {
            $trouvees[] = $this->propre($valeur);
        }
        foreach (array_merge($this->textes($brut), array_values(array_filter($designations, 'is_string'))) as $texte) {
            foreach ($this->livraisonsDuTexte($texte) as $lieu) {
                $trouvees[] = $lieu;
            }
        }

        // Le même lieu lu deux fois (l'article et sa ligne) n'en fait qu'un.
        $uniques = [];
        foreach ($trouvees as $lieu) {
            $cle = implode(' ', $this->mots($lieu));
            if ($cle !== '') {
                $uniques[$cle] ??= $lieu;
            }
        }

        return array_values($uniques);
    }

    /** Un champ que le portail nommerait lui-même « livraison » ou « delivery ». */
    private function champsDeLivraison(array $brut): array
    {
        $valeurs = [];
        foreach ($brut as $cle => $valeur) {
            if (in_array($cle, self::CHAMPS_IGNORES, true)) {
                continue;
            }
            $nomme = is_string($cle) && preg_match('/deliver|livraison|shipping|shipto/i', $cle) && ! preg_match('/date|time|fee|cost|amount|status|frais|note|number|id$/i', $cle);
            if (is_array($valeur)) {
                $valeurs = array_merge($valeurs, $nomme
                    ? [implode(' ', array_filter($valeur, 'is_string'))]
                    : $this->champsDeLivraison($valeur));
            } elseif ($nomme && is_string($valeur) && trim($valeur) !== '') {
                $valeurs[] = $valeur;
            }
        }

        return array_values(array_filter($valeurs, fn ($v) => trim($v) !== ''));
    }

    /** Tous les textes de la pièce, sauf ce qui décrit l'émetteur. */
    private function textes(array $brut): array
    {
        $textes = [];
        foreach ($brut as $cle => $valeur) {
            if (in_array($cle, self::CHAMPS_IGNORES, true)) {
                continue;
            }
            if (is_array($valeur)) {
                $textes = array_merge($textes, $this->textes($valeur));
            } elseif (is_string($valeur) && preg_match('/liv|destination|deliver|ship/i', $valeur)) {
                $textes[] = $valeur;
            }
        }

        return $textes;
    }

    /** @return array<int, string> */
    private function livraisonsDuTexte(string $texte): array
    {
        $texte = preg_replace('#<\s*(br|/p|/div|/li)\s*/?\s*>#i', "\n", $texte) ?? '';
        $texte = html_entity_decode(strip_tags($texte), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $lignes = array_values(array_filter(array_map('trim', preg_split('/[\r\n;|]+/', $texte) ?: []), fn ($l) => $l !== ''));

        // « Bon de livraison », « date de livraison » : un document, une date.
        $sauf = '(?<!BON DE )(?<!BONS DE )(?<!DATE DE )(?<!DELAI DE )(?<!DELAIS DE )(?<!BORDEREAU DE )(?<!CONDITIONS DE )(?<!MODE DE )(?<!JOUR DE )(?<!JOURS DE )(?<!HEURE DE )(?<!NUMERO DE )(?<!NOTE DE )(?<!\bA LA )';
        $annonces = [
            '/\b(?:POINT|LIEU|SITE|ADRESSE|ADR|MAGASIN|DEPOT|BOUTIQUE|AGENCE|ENDROIT|ZONE)\s+DE\s+(?:LA\s+)?LIVRAISON\b[\s:=\-]*(.*)$/' => 'annonce',
            '/\b(?:SHIP\s+TO|DELIVERY\s+(?:POINT|ADDRESS|TO)|DELIVERED\s+TO)\b[\s:=\-]*(.*)$/' => 'annonce',
            '/' . $sauf . '\bLIVRAISON\s*[:=\-]+\s*(.*)$/' => 'annonce',
            '/\bDESTINATION\s*[:=]+\s*(.*)$/' => 'annonce',
            '/\bLIV\s*[.:]+\s*(.*)$/' => 'annonce',
            '/' . $sauf . '\b(?:LIVRER|LIVREE?S?|LIVRAISON|EXPEDIEE?S?)\s+(?:A|AU|AUX|CHEZ|SUR|POUR|VERS|DANS)\s+(.*)$/' => 'phrase',
            '/' . $sauf . '\bLIVRAISON\s+([A-Z0-9].*)$/' => 'simple',
        ];

        $lieux = [];
        foreach ($lignes as $n => $ligne) {
            $norme = $this->norme($ligne);
            foreach ($annonces as $motif => $genre) {
                if (! preg_match($motif, $norme, $m, PREG_OFFSET_CAPTURE)) {
                    continue;
                }
                $debut = $m[1][1];
                // Le lieu écrit à la ligne suivant son titre.
                if ($genre === 'annonce' && trim($m[1][0], " .:-=") === '' && isset($lignes[$n + 1])) {
                    $lieu = $this->jusquAuBout($lignes[$n + 1], $this->norme($lignes[$n + 1]), 0);
                } else {
                    $lieu = $this->jusquAuBout($ligne, $norme, $debut);
                }

                $mots = $this->mots($lieu);
                if ($genre === 'simple') {
                    if (in_array($mots[0] ?? '', ['PAR', 'DEPUIS', 'DU', 'DE', 'DES', 'LE', 'N', 'NO'], true)) {
                        break;
                    }
                    $mots = array_slice($mots, 0, 4);
                    $lieu = implode(' ', array_slice(preg_split('/\s+/', $lieu) ?: [], 0, 4));
                }
                if ($mots !== [] && array_intersect($mots, self::MOTS_COMMERCIAUX) === []) {
                    $lieux[] = $this->propre($lieu);
                }
                break;
            }
        }

        return $lieux;
    }

    /** Le lieu s'arrête où commence autre chose : téléphone, commande, provenance… */
    private function jusquAuBout(string $ligne, string $norme, int $debut): string
    {
        $suite = substr($norme, $debut);
        $fin = strlen($suite);
        if (preg_match('/\b(?:TEL|TELEPHONE|CEL|CONTACT|CONTACTS|FAX|EMAIL|E-MAIL|BP|RCCM|NCC|REF|BC|BL|COMMANDE|FACTURE|DATE|REGLEMENT|PAIEMENT|DEPUIS|PAR|PROVENANCE)\b/', $suite, $m, PREG_OFFSET_CAPTURE)) {
            $fin = min($fin, $m[0][1]);
        }
        if (preg_match('/.\bSIEGE\s+SOCIAL\b/', $suite, $m, PREG_OFFSET_CAPTURE)) {
            $fin = min($fin, $m[0][1]);
        }
        if (preg_match('/[A-Z]{4,}(\.)(?:\s|$)/', $suite, $m, PREG_OFFSET_CAPTURE)) {
            $fin = min($fin, $m[1][1]);
        }

        // La forme normée garde une lettre pour une lettre : le lieu se relit
        // dans le texte d'origine, avec ses accents.
        return mb_strlen($ligne) === strlen($norme)
            ? mb_substr($ligne, $debut, min($fin, 160))
            : substr($suite, 0, min($fin, 160));
    }

    /**
     * L'unique point de vente que désignent ces lieux, ou `null` : deux sites
     * possibles, ou un lieu qui n'en désigne aucun à côté d'un autre qui en
     * désigne un, c'est un doute.
     *
     * @param  array<int, string>  $lieux
     * @param  array<int, object>  $sites
     */
    private function concordance(array $lieux, array $sites, string $entreprise): ?object
    {
        $retenu = null;
        foreach ($lieux as $lieu) {
            $site = $this->siteDuLieu($lieu, $sites, $entreprise);
            if (! $site || ($retenu && (int) $retenu->id !== (int) $site->id)) {
                return null;
            }
            $retenu = $site;
        }

        return $retenu;
    }

    private function siteDuLieu(string $lieu, array $sites, string $entreprise): ?object
    {
        $mots = $this->mots($lieu);
        $utiles = array_values(array_diff($mots, self::MOTS_VIDES));
        if ($utiles === []) {
            return null;
        }

        $fiches = $this->fiches($sites, $entreprise);

        // 1. Le nom entier, tel quel ; 2. à défaut, ce qui le distingue.
        $parNom = array_filter($fiches, fn ($f) => $this->porteLeNom($utiles, $f, $fiches))
            ?: array_filter($fiches, fn ($f) => $this->porteLesMotsPropres($utiles, $f, $fiches));

        // « Marcory 2 » plutôt que « Marcory », quand les deux sont lus.
        $parNom = array_filter($parNom, function ($f) use ($parNom) {
            foreach ($parNom as $autre) {
                if ($autre !== $f && count($autre['nom']) > count($f['nom']) && array_diff($f['nom'], $autre['nom']) === []) {
                    return false;
                }
            }

            return true;
        });
        $parCommune = array_filter($fiches, fn ($f) => $f['commune'] !== [] && $f['commune'] !== $f['ville'] && array_diff($f['commune'], $utiles) === []);

        if (count($parNom) > 1) {
            return null;
        }
        if (count($parNom) === 1) {
            $f = reset($parNom);
            // Un nom de plusieurs mots lu en entier ne laisse pas de doute :
            // « ANGRE 7EME TRANCHE 2 » est « 7è TRANCHE 2 », même si Angré est
            // la commune d'un autre site.
            if (count($f['nom']) > 1 && $this->porteLeNom($utiles, $f, $fiches)) {
                return $f['site'];
            }
            foreach ($parCommune as $autre) {
                // Le nom d'un site et la commune d'un autre : un doute.
                if ($autre !== $f && $autre['commune'] !== $f['commune'] && array_diff($autre['commune'], $f['nom']) !== []) {
                    return null;
                }
            }

            return $f['site'];
        }
        if ($parCommune !== []) {
            // « ANGRE 8ème » n'est pas le seul site d'Angré : un numéro que le
            // site ne porte pas dit que le lieu est plus précis que la commune.
            $f = reset($parCommune);
            $numeros = array_filter($utiles, fn ($m) => preg_match('/^\d{1,2}$/', $m) && ! in_array($m, $f['nom'], true));

            return count($parCommune) === 1 && $numeros === [] ? $f['site'] : null;
        }

        // 3. La ville seule, sans autre précision qui la contredirait.
        $parVille = array_filter($fiches, fn ($f) => $f['ville'] !== []
            && array_diff($f['ville'], $utiles) === []
            && array_diff($utiles, $f['ville'], $f['nom'], self::MOTS_DE_LIEU, ['COTE', 'IVOIRE', 'CI'], $this->mots($entreprise)) === []);

        return count($parVille) === 1 ? reset($parVille)['site'] : null;
    }

    /** @return array<int, array{site: object, nom: array, propre: array, commune: array, ville: array}> */
    private function fiches(array $sites, string $entreprise): array
    {
        $nomEntreprise = $this->mots($entreprise);
        $noms = array_map(fn ($s) => array_values(array_diff($this->mots((string) $s->nom), self::MOTS_VIDES)), $sites);
        // Ce que tous les points de vente portent (« Atelier … ») ne distingue rien.
        $communs = count($noms) > 1 ? array_intersect(...$noms) : [];

        $fiches = [];
        foreach ($sites as $i => $site) {
            $fiches[] = [
                'site'    => $site,
                'nom'     => $noms[$i],
                'propre'  => array_values(array_diff($noms[$i], self::MOTS_DE_LIEU, $communs, $nomEntreprise)),
                'commune' => array_values(array_diff($this->mots((string) $site->commune), self::MOTS_VIDES)),
                'ville'   => array_values(array_diff($this->mots((string) $site->ville), self::MOTS_VIDES)),
            ];
        }

        return $fiches;
    }

    private function porteLeNom(array $utiles, array $fiche, array $fiches): bool
    {
        $nom = $fiche['nom'];
        if ($nom === []) {
            return false;
        }
        // « Dépôt », « Magasin 2 » : rien de propre, il faut le nom et lui seul.
        if (array_filter($fiche['propre'], fn ($m) => preg_match('/[A-Z]{3,}/', $m)) === []) {
            return $utiles === $nom;
        }
        for ($i = 0; $i <= count($utiles) - count($nom); $i++) {
            if (array_slice($utiles, $i, count($nom)) === $nom) {
                return ! $this->autreNumero($utiles[$i + count($nom)] ?? '', $nom, $fiches);
            }
        }

        return false;
    }

    private function porteLesMotsPropres(array $utiles, array $fiche, array $fiches): bool
    {
        $propre = $fiche['propre'];
        if (array_filter($propre, fn ($m) => preg_match('/[A-Z]{4,}/', $m)) === []) {
            return false;
        }
        foreach ($propre as $mot) {
            $trouve = false;
            foreach ($utiles as $i => $lu) {
                if ($lu === $mot || $this->fauteDeFrappe($lu, $mot, $fiches)) {
                    $trouve = ! $this->autreNumero($utiles[$i + 1] ?? '', $propre, $fiches);
                    break;
                }
            }
            if (! $trouve) {
                return false;
            }
        }

        return true;
    }

    /** « Marcory 3 » n'est pas « Marcory » quand l'entreprise numérote ses sites. */
    private function autreNumero(string $suivant, array $nom, array $fiches): bool
    {
        if (! preg_match('/^\d{1,2}$/', $suivant) || in_array($suivant, $nom, true)) {
            return false;
        }
        foreach ($fiches as $f) {
            $enPlus = array_diff($f['nom'], $nom, self::MOTS_DE_LIEU);
            if ($enPlus !== [] && array_filter($enPlus, fn ($m) => ! ctype_digit((string) $m)) === []) {
                return true;
            }
        }

        return false;
    }

    /** Une lettre d'écart sur un mot long, et jamais le mot d'un autre site. */
    private function fauteDeFrappe(string $lu, string $mot, array $fiches): bool
    {
        if (strlen($lu) < 6 || strlen($mot) < 6 || preg_match('/\d/', $lu . $mot) || levenshtein($lu, $mot) > 1) {
            return false;
        }
        foreach ($fiches as $f) {
            if (in_array($lu, $f['nom'], true) || in_array($lu, $f['commune'], true) || in_array($lu, $f['ville'], true)) {
                return false;
            }
        }

        return true;
    }

    /** @return array<int, string> */
    private function mots(string $texte): array
    {
        $norme = $this->norme($texte);
        // « M'Batto », « N'Douci » s'écrivent aussi sans apostrophe.
        $norme = preg_replace("/\b([MN])'(?=[A-Z])/", '$1', $norme);
        $norme = preg_replace('/[^A-Z0-9]+/', ' ', (string) $norme);
        // « 7è », « 7e », « 7ème », « 7 eme » : le même rang (NEYD, 22/12/2026).
        $norme = preg_replace('/\b(\d{1,2})(?:E|\s*(?:EME|IEME|ERE|ER|ND|NDE))\b/', '$1', (string) $norme);
        // Des lieux de deux mots dont l'un, seul, serait un autre lieu :
        // « Deux Plateaux » n'est pas « Plateau ».
        $norme = preg_replace(
            ['/\b(?:2|II|DEUX|LES|LES DEUX|LES 2|LES II)?\s*PLATEAUX\b/', '/\bPORT BOUET\b/', '/\bGRAND BASSAM\b/', '/\bGRAND LAHOU\b/', '/\bSAN PEDRO\b/'],
            [' DEUXPLATEAUX', 'PORTBOUET', 'GRANDBASSAM', 'GRANDLAHOU', 'SANPEDRO'],
            (string) $norme
        );

        return array_map(
            fn ($m) => self::ABREVIATIONS[$m] ?? $m,
            preg_split('/\s+/', trim((string) $norme), -1, PREG_SPLIT_NO_EMPTY) ?: []
        );
    }

    /** Majuscules sans accents, une lettre pour une lettre. */
    private function norme(string $texte): string
    {
        return strtoupper(strtr($texte, [
            'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ã' => 'a', 'À' => 'A', 'Â' => 'A', 'Ä' => 'A', 'Á' => 'A', 'Ã' => 'A',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Ë' => 'E',
            'î' => 'i', 'ï' => 'i', 'í' => 'i', 'Î' => 'I', 'Ï' => 'I', 'Í' => 'I',
            'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'Ô' => 'O', 'Ö' => 'O', 'Ó' => 'O',
            'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ú' => 'u', 'Ù' => 'U', 'Û' => 'U', 'Ü' => 'U', 'Ú' => 'U',
            'ç' => 'c', 'Ç' => 'C', 'ñ' => 'n', 'Ñ' => 'N', '’' => "'", '‘' => "'", '–' => '-', '—' => '-', "\u{00A0}" => ' ', "\u{202F}" => ' ',
        ]));
    }

    private function propre(string $texte): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $texte), " \t.,:;-=");
    }

    /** @return array{site: object|null, code: string, raison: string} */
    private function reponse(?object $site, string $code, string $raison): array
    {
        return ['site' => $site, 'code' => $code, 'raison' => $raison];
    }
}
