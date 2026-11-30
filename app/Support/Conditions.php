<?php

namespace App\Support;

/**
 * Les conditions d'utilisation (politique de Selflow) à accepter par chaque
 * utilisateur avant d'accéder à l'application (30/11/2026, propriétaire),
 * quelle que soit la manière dont son compte a été créé.
 *
 * Changer VERSION (la date de la politique) soumet la nouvelle version à
 * l'acceptation de tous.
 */
final class Conditions
{
    public const VERSION = '2026-11-30';

    public static function obligatoires(): bool
    {
        return (bool) config('selflow.conditions_obligatoires', true)
            && Structure::aColonne('utilisateurs', 'conditions_version');
    }

    public static function acceptees($utilisateur): bool
    {
        return $utilisateur && ($utilisateur->conditions_version ?? null) === self::VERSION;
    }
}
