<?php

namespace App\Modules\Admin\Regles;

use App\Modules\Authentification\Modeles\Utilisateur;

/**
 * Qui peut créer, modifier, bloquer ou supprimer quel compte (17/12/2026).
 *
 * ## Le défaut corrigé
 *
 * L'écran du personnel — et son double de l'API mobile — ne vérifiait qu'une
 * chose : l'habilitation « Personnels, accès & habilitations ». Un délégué qui
 * l'avait reçue pouvait donc :
 *
 * - **se donner le rôle `admin`**, en postant son propre compte ;
 * - **créer un administrateur**, puis se connecter avec lui ;
 * - **changer l'adresse ou le mot de passe de l'administrateur principal**,
 *   puis demander la réinitialisation sur sa nouvelle adresse : le
 *   propriétaire de l'entreprise perdait son compte.
 *
 * ## Les trois règles
 *
 * 1. seul un administrateur crée un administrateur, ou modifie, bloque ou
 *    supprime un administrateur ;
 * 2. personne ne change son propre rôle ;
 * 3. seul l'administrateur principal — le premier administrateur de
 *    l'entreprise — touche à son compte ; le superadministrateur le fait
 *    depuis ses propres écrans.
 *
 * Les deux contrôleurs, web et API, posent la même question ici : la règle
 * n'existe qu'une fois.
 */
final class GestionDuPersonnel
{
    /** Le motif du refus de créer ce compte, ou `null` si c'est permis. */
    public static function refusCreation(Utilisateur $acteur, ?string $role): ?string
    {
        if ($role === 'admin' && ! self::estAdministrateur($acteur)) {
            return 'Seul un administrateur de l\'entreprise peut créer un compte administrateur.';
        }

        return null;
    }

    /** Le motif du refus de modifier ce compte, ou `null` si c'est permis. */
    public static function refusModification(Utilisateur $acteur, Utilisateur $cible, ?string $nouveauRole): ?string
    {
        if ($refus = self::refusPrincipal($acteur, $cible)) {
            return $refus;
        }

        if ($acteur->id === $cible->id && $nouveauRole !== null && $nouveauRole !== $cible->role) {
            return 'Vous ne pouvez pas changer votre propre rôle.';
        }

        if (($cible->estAdmin() || $nouveauRole === 'admin') && ! self::estAdministrateur($acteur)) {
            return 'Seul un administrateur de l\'entreprise peut modifier un compte administrateur ou donner ce rôle.';
        }

        return null;
    }

    /** Le motif du refus de bloquer, débloquer ou supprimer ce compte. */
    public static function refusStatutOuSuppression(Utilisateur $acteur, Utilisateur $cible): ?string
    {
        if ($refus = self::refusPrincipal($acteur, $cible)) {
            return $refus;
        }

        if ($cible->estAdmin() && ! self::estAdministrateur($acteur)) {
            return 'Seul un administrateur de l\'entreprise peut bloquer ou supprimer un compte administrateur.';
        }

        return null;
    }

    private static function refusPrincipal(Utilisateur $acteur, Utilisateur $cible): ?string
    {
        if ($acteur->id !== $cible->id && ! $acteur->estSuperAdmin() && $cible->estAdministrateurPrincipal()) {
            return 'Le compte de l\'administrateur principal ne peut être modifié que par lui-même.';
        }

        return null;
    }

    private static function estAdministrateur(Utilisateur $acteur): bool
    {
        return $acteur->estAdmin() || $acteur->estSuperAdmin();
    }
}
