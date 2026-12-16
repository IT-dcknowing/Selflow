<?php

namespace App\Modules\Admin\Services;

/**
 * L'avoir attend sa facture d'origine, demandée au portail FNE (16/12/2026).
 *
 * Ce n'est pas une pièce « à compléter à la main » : personne n'a rien à
 * choisir. Le robot va chercher la facture d'origine sur le portail, et
 * l'avoir s'y rattache au passage suivant.
 */
class OrigineDemandeeAuPortail extends \DomainException
{
}
