<?php

namespace App\Modules\Admin\Modeles;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Une prestation ou un produit d'un passage, avec qui l'a réalisé. */
class PassageLigne extends Model
{
    protected $table = 'passage_lignes';

    protected $fillable = ['passage_id', 'produit_id', 'libelle', 'quantite', 'prix_unitaire', 'remise_taux', 'intervenant_id'];

    protected function casts(): array
    {
        return ['quantite' => 'float', 'prix_unitaire' => 'float', 'remise_taux' => 'float'];
    }

    public function produit(): BelongsTo
    {
        return $this->belongsTo(Produit::class);
    }

    public function intervenant(): BelongsTo
    {
        return $this->belongsTo(Intervenant::class);
    }

    public function montant(): float
    {
        return round($this->quantite * $this->prix_unitaire * (1 - $this->remise_taux / 100), 2);
    }
}
