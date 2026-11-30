<?php

namespace App\Modules\Admin\Modeles\Referentiel;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Un mot ou un libellé qui désigne une famille du référentiel (30/11/2026).
 * Le mot est rangé sans accents, en minuscules : « Honoraires » et
 * « honoraires » sont le même mot.
 */
class MotCle extends Model
{
    protected $table = 'referentiel_mots_cles';
    protected $fillable = ['mot', 'famille_id', 'source', 'poids'];

    public const GENERIQUE = 1;
    public const PRECIS = 2;

    public const REFERENTIEL = 'referentiel';
    public const SUPERADMIN = 'superadmin';

    public function famille(): BelongsTo
    {
        return $this->belongsTo(Famille::class, 'famille_id');
    }

    public static function normaliser(string $texte): string
    {
        $t = Str::lower(Str::ascii($texte));
        $t = preg_replace('/[^a-z0-9]+/', ' ', $t) ?? '';

        return trim(preg_replace('/\s+/', ' ', $t) ?? '');
    }
}
