<?php

namespace App\Modules\Admin\Modeles;

use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** Une facture dupliquée en brouillon à date fixe (30/11/2026). */
class RecurrenceFacture extends Model
{
    protected $table = 'recurrences_factures';

    public const FREQUENCES = [
        'unique'        => 'Une seule fois',
        'hebdomadaire'  => 'Chaque semaine',
        'mensuelle'     => 'Chaque mois',
        'trimestrielle' => 'Chaque trimestre',
        'semestrielle'  => 'Chaque semestre',
        'annuelle'      => 'Chaque année',
    ];

    protected $fillable = ['entreprise_id', 'nature', 'piece_id', 'libelle', 'frequence', 'prochaine_le', 'fin_le',
        'derniere_le', 'generations', 'active', 'utilisateur_id'];

    protected function casts(): array
    {
        return ['prochaine_le' => 'date', 'fin_le' => 'date', 'derniere_le' => 'date', 'active' => 'boolean'];
    }

    public function vente(): BelongsTo
    {
        return $this->belongsTo(Vente::class, 'piece_id');
    }

    public function achat(): BelongsTo
    {
        return $this->belongsTo(Achat::class, 'piece_id');
    }

    public function piece(): ?Model
    {
        return $this->nature === 'achat' ? $this->achat : $this->vente;
    }

    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class);
    }

    /** La date qui suit `$date` selon la fréquence ; null pour « une seule fois ». */
    public function dateSuivante(Carbon $date): ?Carbon
    {
        $d = $date->copy();

        return match ($this->frequence) {
            'hebdomadaire'  => $d->addWeek(),
            'mensuelle'     => $d->addMonthNoOverflow(),
            'trimestrielle' => $d->addMonthsNoOverflow(3),
            'semestrielle'  => $d->addMonthsNoOverflow(6),
            'annuelle'      => $d->addYearNoOverflow(),
            default         => null,
        };
    }
}
