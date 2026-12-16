<?php

namespace App\Modules\Admin\Modeles;

use Illuminate\Database\Eloquent\Model;

/**
 * La facture d'origine d'un avoir, d'une année antérieure, gardée pour la
 * seule référence (16/12/2026).
 *
 * Ce n'est ni une vente, ni un achat, ni une pièce du relevé : aucune
 * écriture, aucun total, aucun tableau de bord ne la lit. Elle dit seulement
 * sur quelle facture l'avoir a été émis.
 */
class PortailFneFactureOrigine extends Model
{
    protected $table = 'portail_fne_factures_origines';

    protected $fillable = [
        'entreprise_id', 'login', 'reference', 'liste_portail', 'date_facture',
        'montant_ht', 'montant_tva', 'montant_ttc', 'tiers_nom', 'tiers_ncc', 'contenu_brut',
    ];

    protected function casts(): array
    {
        return [
            'date_facture' => 'datetime',
            'montant_ht'   => 'float',
            'montant_tva'  => 'float',
            'montant_ttc'  => 'float',
            'contenu_brut' => 'array',
        ];
    }
}
