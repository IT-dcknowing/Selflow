<?php

namespace App\Modules\Admin\Modeles;

use App\Modules\Admin\Modeles\Concerns\IdentifiantOpaque;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Client extends Model
{
    use IdentifiantOpaque;

    protected $table = 'clients';
    protected $fillable = ['entreprise_id', 'type_facturation', 'nom', 'telephone', 'email', 'adresse', 'ncc', 'regime_imposition', 'rccm', 'compte_comptable', 'numero_tiers', 'source', 'numero_original', 'est_apporteur', 'preferences'];

    protected $casts = ['est_apporteur' => 'boolean', 'preferences' => 'array'];

    /**
     * La fiche client enrichie d'un espace sur mesure (23/11/2026, métiers de
     * la beauté : salon FOR MEN). Seulement quand le module « fiche_client »
     * de l'espace de l'entreprise est actif.
     */
    public const PREFERENCES = [
        'style'        => ['Style habituel', 'Ex. : dégradé américain, tresses collées, French manucure'],
        'cheveux_peau' => ['Type de cheveux ou de peau', 'Ex. : crépus, défrisés, peau sensible'],
        'prestataire'  => ['Prestataire préféré', 'Le coiffeur, la coiffeuse ou l\'esthéticienne qu\'il demande'],
        'anniversaire' => ['Date d\'anniversaire', 'JJ/MM'],
        'remarques'    => ['Remarques', 'Allergies, produits à éviter, préférences'],
    ];

    public static function fichePreferencesActive(?Entreprise $entreprise): bool
    {
        if (! $entreprise || ! \App\Support\Structure::aColonne('clients', 'preferences')) {
            return false;
        }

        return (bool) EspaceSurMesure::pourEntreprise((int) $entreprise->id)?->moduleActif('fiche_client');
    }

    /** Les préférences postées, nettoyées : seulement les champs connus. */
    public static function preferencesDepuis($valeurs): array
    {
        return collect((array) $valeurs)
            ->only(array_keys(self::PREFERENCES))
            ->map(fn ($v) => mb_substr(trim((string) $v), 0, 500))
            ->filter(fn ($v) => $v !== '')
            ->all();
    }

    /**
     * Les types de clients dont la fiche garde un NCC : l'entreprise (B2B),
     * qui l'exige, et l'administration (B2G), qui en a un.
     *
     * Le NCC n'était gardé qu'en B2B : celui d'un ministère ou d'une mairie,
     * saisi à l'écran qui le demande, s'effaçait à l'enregistrement sans un
     * mot (recette du 08/10/2026). Un particulier (B2C) n'en a pas ; un client
     * à l'international (B2F) n'a pas de NCC ivoirien.
     */
    public const TYPES_AVEC_NCC = ['B2B', 'B2G'];

    /** Le NCC que la fiche retient pour ce type de client. */
    public static function nccRetenu(?string $type, ?string $ncc): ?string
    {
        return in_array($type, self::TYPES_AVEC_NCC, true) && filled($ncc) ? $ncc : null;
    }

    /**
     * Toute fiche naît avec son compte collectif et son numéro de tiers.
     *
     * Seul l'écran les posait. L'API mobile, le parcours B2B et le tiers d'un
     * BAPA créaient des fiches sans l'un ni l'autre : leurs écritures
     * partaient sans numéro de tiers et retombaient en vrac sur le collectif
     * chez Comptaflow. Un numéro déjà fourni (fiche venue de Comptaflow, tiers
     * divers) n'est jamais remplacé.
     */
    protected static function booted(): void
    {
        static::creating(function (self $tiers) {
            // Le site où le tiers naît (20/10/2026) : chaque point de vente
            // retrouve ses tiers.
            if (blank($tiers->point_de_vente_id)) {
                $tiers->point_de_vente_id = \App\Modules\Admin\Services\SiteConsulte::actifPour($tiers->entreprise_id);
            }

            if (blank($tiers->compte_comptable)) {
                $tiers->compte_comptable = config('selflow.plan_comptable_defaut.client_collectif');
            }

            if (blank($tiers->numero_tiers) && $tiers->entreprise_id
                && ($entreprise = Entreprise::find($tiers->entreprise_id))) {
                $tiers->numero_tiers = \App\Modules\Admin\Services\NumerotationTiersService::pourClient(
                    $entreprise, (string) $tiers->compte_comptable, (string) $tiers->nom
                );
            }
        });
    }

    public function entreprise(): BelongsTo
    {
        return $this->belongsTo(Entreprise::class, 'entreprise_id');
    }

    public function ventes(): HasMany
    {
        return $this->hasMany(Vente::class, 'client_id');
    }

    /** Le numéro de tiers du client de passage, chez toutes les entreprises. */
    public const NUMERO_DIVERS = '410000';

    /**
     * Le client de passage.
     *
     * Une vente sans client nommé laissait `compte_tiers` vide : tout se
     * rangeait sur le collectif `411000`, et le grand livre ne distinguait
     * plus les ventes de comptoir des créances d'un client identifié. Une
     * fiche unique par entreprise suffit à les séparer — inutile d'en créer
     * une par ticket de caisse.
     *
     * Elle est posée à la souscription, mais se crée aussi à la demande : les
     * entreprises déjà en service n'ont pas repassé par le parcours.
     */
    public static function divers(Entreprise $entreprise): self
    {
        return self::firstOrCreate(
            ['entreprise_id' => $entreprise->id, 'numero_tiers' => self::NUMERO_DIVERS],
            [
                'nom'              => 'Client divers',
                'type_facturation' => 'B2C',
                'compte_comptable' => config('selflow.plan_comptable_defaut.client_collectif'),
                'source'           => 'systeme',
            ]
        );
    }

    /**
     * Les noms réellement facturés sous « Client divers » (15/12/2026) : un
     * client sans NCC est rangé sous la fiche commune, mais son nom reste sur
     * la facture (`ventes.nom_client_origine`). Le plus récent d'abord.
     *
     * @return \Illuminate\Support\Collection<int, object{nom: string, factures: int, total: float, derniere: ?string}>
     */
    public static function nomsDivers(int $entrepriseId, ?string $recherche = null, int $limite = 500)
    {
        $divers = self::where('entreprise_id', $entrepriseId)->where('numero_tiers', self::NUMERO_DIVERS)->value('id');
        if (! $divers || ! \App\Support\Structure::aColonne('ventes', 'nom_client_origine')) {
            return collect();
        }

        return \Illuminate\Support\Facades\DB::table('ventes')
            ->where('client_id', $divers)
            ->whereNotNull('nom_client_origine')->where('nom_client_origine', '!=', '')
            ->when(filled($recherche), fn ($q) => $q->where('nom_client_origine', 'like', '%' . trim((string) $recherche) . '%'))
            ->groupBy('nom_client_origine')
            ->selectRaw('nom_client_origine as nom, COUNT(*) as factures, SUM(montant_ttc) as total, MAX(date_vente) as derniere')
            ->orderByDesc('derniere')->orderBy('nom')
            ->limit($limite)->get();
    }

    public static function obtenirClientsPrioritaires($entrepriseId, ?int $pointDeVenteId = null)
    {
        // Les clients du point de vente actif (20/10/2026) : deux magasins
        // peuvent avoir chacun leur « Kouassi », qui ne sont pas la même
        // personne. Sans site, tous.
        $hasComptaflow = self::where('entreprise_id', $entrepriseId)->where('source', 'comptaflow')->exists();
        if ($hasComptaflow) {
            return self::where('entreprise_id', $entrepriseId)->where('source', 'comptaflow')->duSite($pointDeVenteId)->orderBy('nom')->get();
        }
        return self::where('entreprise_id', $entrepriseId)->duSite($pointDeVenteId)->orderBy('nom')->get();
    }

    /**
     * Les tiers d'un point de vente (20/10/2026) : nés sur ce site, ou qui y
     * ont des pièces. Un tiers sans site ni pièce reste commun. `null` : tous.
     */
    public function scopeDuSite($requete, ?int $site)
    {
        if (!$site) {
            return $requete;
        }

        return $requete->where(function ($q) use ($site) {
            $q->where('clients.point_de_vente_id', $site)
              ->orWhereHas('ventes', fn ($p) => $p->withoutGlobalScopes()->where('point_de_vente_id', $site))
              ->orWhere(fn ($commun) => $commun->whereNull('clients.point_de_vente_id')->whereDoesntHave('ventes', fn ($p) => $p->withoutGlobalScopes()));
        });
    }
}
