<?php

namespace App\Modules\Admin\Modeles;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class Stock extends Model
{
    protected $table = 'stocks';

    /** @var bool|null */
    private static ?bool $colonneNumeroProduit = null;

    protected $fillable = [
        'produit_id',
        'point_de_vente_id',
        'quantite_disponible',
        'cump',
        'stock_minimum',
        'stock_maximum',
        // L'article est-il référencé sur ce site (20/10/2026) ?
        'reference',
        // Numéro d'ordre propre à ce point de vente (1, 2, 3…).
        'numero_produit',
        // Le prix de vente propre au site ; vide, celui de l'article.
        'prix_vente',
    ];

    protected static function booted(): void
    {
        static::creating(function (Stock $stock) {
            if (!self::colonneNumeroProduitExiste() || !$stock->point_de_vente_id) {
                return;
            }
            $estReference = $stock->reference === null ? true : (bool) $stock->reference;
            if ($estReference && empty($stock->numero_produit)) {
                $stock->numero_produit = self::prochainNumeroProduit((int) $stock->point_de_vente_id);
            }
        });

        static::updating(function (Stock $stock) {
            if (!self::colonneNumeroProduitExiste() || !$stock->point_de_vente_id) {
                return;
            }
            if ((bool) $stock->reference && empty($stock->numero_produit)) {
                $stock->numero_produit = self::prochainNumeroProduit((int) $stock->point_de_vente_id);
            }
        });
    }

    /**
     * Garde-fou avant migration sur le serveur (erreur 1054 du 22/10/2026).
     */
    public static function colonneNumeroProduitExiste(): bool
    {
        if (self::$colonneNumeroProduit === true) {
            return true;
        }

        $existe = Schema::hasTable('stocks') && Schema::hasColumn('stocks', 'numero_produit');
        if ($existe) {
            self::$colonneNumeroProduit = true;
        }

        return $existe;
    }

    public static function oublierColonneNumeroProduit(): void
    {
        self::$colonneNumeroProduit = null;
    }

    public static function prochainNumeroProduit(int $pointDeVenteId): int
    {
        if (!self::colonneNumeroProduitExiste()) {
            return 1;
        }

        return ((int) self::where('point_de_vente_id', $pointDeVenteId)->max('numero_produit')) + 1;
    }

    /**
     * Précision des quantités physiques : le gramme sur le kilo, le millilitre
     * sur le litre. Un `integer` faisait entrer 12,5 kg de cacao pour 12.
     */
    public const DECIMALES = 3;

    /**
     * Précision du **CUMP** (Coût Unitaire Moyen Pondéré) : quatre décimales.
     *
     * Une de plus que les quantités. Le coût unitaire d'un article vendu au
     * gramme se joue au centime du millier, et arrondir le coût avant de le
     * multiplier par la quantité propage l'erreur sur toute la sortie.
     */
    public const DECIMALES_COUT = 4;

    /**
     * Les quantités sont lues en `float` et non en `decimal:3`.
     *
     * Le cast `decimal` de Laravel rend des chaînes — « 12.500 » — qui se
     * comparent mal, ne s'additionnent pas dans un `array_sum` et ressortent
     * telles quelles en JSON. Le `float` garde l'arithmétique naturelle ; la
     * dérive binaire est écartée autrement : la colonne est un `decimal(15,3)`
     * en base, elle fait foi, et toute écriture passe par `StockService` qui
     * arrondit à trois décimales. Aucun cumul ne se fait en mémoire d'une
     * opération à l'autre.
     */
    protected function casts(): array
    {
        return [
            'quantite_disponible' => 'float',
            'cump'                => 'float',
            'stock_minimum'       => 'float',
            'stock_maximum'       => 'float',
            'numero_produit'      => 'integer',
        ];
    }

    public function produit(): BelongsTo
    {
        return $this->belongsTo(Produit::class, 'produit_id');
    }

    public function pointDeVente(): BelongsTo
    {
        return $this->belongsTo(PointDeVente::class, 'point_de_vente_id');
    }
}
