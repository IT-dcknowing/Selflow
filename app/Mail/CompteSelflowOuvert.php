<?php

namespace App\Mail;

use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * « Votre accès à Selflow est ouvert. »
 *
 * Aucun courriel ne partait à la création d'un compte — ni à l'inscription,
 * ni quand un responsable ouvre l'accès d'un employé, ni quand le
 * superadministrateur crée une entreprise. La règle posée pour Comptaflow
 * vaut ici : un compte ne s'ouvre pas au nom de quelqu'un sans qu'il
 * l'apprenne, et le message dit *lequel* est le mot de passe, jamais *quel*
 * il est.
 */
class CompteSelflowOuvert extends Mailable
{
    public function __construct(
        public readonly Utilisateur $utilisateur,
        public readonly bool $creeParUnTiers,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->creeParUnTiers
            ? 'Votre accès à Selflow est prêt : choisissez votre mot de passe'
            : 'Votre espace Selflow est ouvert');
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.compte.ouvert',
            with: [
                'prenom'           => trim((string) ($this->utilisateur->prenom ?: $this->utilisateur->nom)),
                'identifiant'      => $this->utilisateur->email,
                // Le nom provisoire de l'inscription Google n'est pas un nom
                // d'entreprise : il ne s'affiche jamais (17/12/2026).
                'nomEntreprise'    => ($nom = $this->utilisateur->entreprise?->nom) === \App\Modules\Admin\Modeles\Entreprise::NOM_PROVISOIRE ? null : $nom,
                'creeParUnTiers'   => $this->creeParUnTiers,
                'administrateur'   => $this->utilisateur->role === 'admin',
                // Compte né d'une inscription Google : son avatar vient de Google.
                'viaGoogle'        => str_starts_with((string) $this->utilisateur->avatar_path, 'http'),
                'adresseConnexion' => rtrim((string) config('app.url'), '/') . route('connexion', [], false),
                // Compte ouvert par un tiers : un lien pour choisir son mot de
                // passe, jamais « celui que vous a remis… » (18/12/2026).
                'lienMotDePasse'   => $this->creeParUnTiers
                    ? \App\Modules\Authentification\Controleurs\DefinitionMotDePasseControleur::lien($this->utilisateur)
                    : null,
                'joursLien'        => \App\Modules\Authentification\Controleurs\DefinitionMotDePasseControleur::VALIDITE_JOURS,
            ],
        );
    }
}
