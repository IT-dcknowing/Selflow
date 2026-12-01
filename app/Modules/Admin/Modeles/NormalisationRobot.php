<?php

namespace App\Modules\Admin\Modeles;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Une demande de normalisation confiée au robot du portail FNE (30/11/2026). */
class NormalisationRobot extends Model
{
    protected $table = 'normalisations_robot';

    public const STATUTS = [
        'en_attente'  => 'En attente du robot',
        'sauvegardee' => 'Enregistrée sur la FNE (non certifiée)',
        'generee'     => 'Certifiée par le portail',
        'echec'       => 'Échec',
    ];

    protected $fillable = ['entreprise_id', 'vente_id', 'achat_id', 'document', 'login', 'mode', 'portail', 'statut', 'message', 'reference', 'capture', 'ecarts', 'utilisateur_id', 'traitee_le'];

    protected function casts(): array
    {
        return ['ecarts' => 'array', 'traitee_le' => 'datetime'];
    }

    public function achat(): BelongsTo
    {
        return $this->belongsTo(Achat::class);
    }

    public function vente(): BelongsTo
    {
        return $this->belongsTo(Vente::class);
    }
}
