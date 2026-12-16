<?php

namespace App\Modules\Admin\Modeles;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Un passage en salon (30/11/2026) : ouvert, puis réglé (facture) ou annulé. */
class Passage extends Model
{
    protected $table = 'passages';

    public const OUVERT = 'ouvert';
    public const REGLE = 'regle';
    public const ANNULE = 'annule';

    protected $fillable = ['entreprise_id', 'point_de_vente_id', 'client_id', 'statut', 'notes', 'vente_id', 'utilisateur_id', 'regle_le'];

    protected function casts(): array
    {
        return ['regle_le' => 'datetime'];
    }

    public static function moduleActif(?Entreprise $entreprise): bool
    {
        return $entreprise && \App\Support\Structure::aTable('passages')
            && (bool) EspaceSurMesure::pourEntreprise((int) $entreprise->id)?->moduleActif('passages');
    }

    public function lignes(): HasMany
    {
        return $this->hasMany(PassageLigne::class)->orderBy('id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function pointDeVente(): BelongsTo
    {
        return $this->belongsTo(PointDeVente::class);
    }

    public function vente(): BelongsTo
    {
        return $this->belongsTo(Vente::class);
    }

    public function numero(): string
    {
        return 'PAS-' . str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    public function total(): float
    {
        return round($this->lignes->sum(fn (PassageLigne $l) => $l->montant()), 2);
    }
}
