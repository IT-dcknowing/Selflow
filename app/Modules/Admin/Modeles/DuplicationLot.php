<?php

namespace App\Modules\Admin\Modeles;

use Illuminate\Database\Eloquent\Model;

/** Une duplication de toutes les factures d'une période, en brouillon (30/11/2026). */
class DuplicationLot extends Model
{
    protected $table = 'duplications_lot';

    protected $fillable = ['entreprise_id', 'nature', 'du', 'au', 'tiers_id', 'executer_le', 'date_brouillons', 'libelle',
        'statut', 'crees', 'faite_le', 'utilisateur_id'];

    protected function casts(): array
    {
        return ['du' => 'date', 'au' => 'date', 'executer_le' => 'date', 'date_brouillons' => 'date', 'faite_le' => 'datetime'];
    }
}
