<?php

namespace App\Mail;

use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * « Votre inscription à Selflow est bien reçue. » (17/12/2026)
 *
 * Premier courriel du titulaire : il part dès la demande enregistrée, avant
 * toute validation. Il dit que la demande est en cours de vérification et ce
 * qui vient ensuite. Il ne cite pas le nom de l'entreprise (propriétaire,
 * 17/12/2026) et ne contient aucun mot de passe.
 */
class InscriptionRecue extends Mailable
{
    public function __construct(
        public readonly Utilisateur $utilisateur,
        public readonly bool $viaGoogle,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Votre inscription à Selflow est bien reçue');
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.compte.inscription-recue',
            with: [
                'prenom'    => trim((string) ($this->utilisateur->prenom ?: $this->utilisateur->nom)),
                'adresse'   => $this->utilisateur->email,
                'viaGoogle' => $this->viaGoogle,
            ],
        );
    }
}
