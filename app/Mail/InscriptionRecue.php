<?php

namespace App\Mail;

use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Regles\Abonnements;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * « Votre inscription à Selflow est prise en compte. » (17/12/2026)
 *
 * Premier courriel du titulaire : il part dès la demande enregistrée — nom
 * de l'entreprise et pack choisis —, avant toute validation. Il dit que la
 * demande est en cours de validation et ce qui vient ensuite. Le nom de
 * l'entreprise y figure : c'est celui que le titulaire vient de saisir
 * (propriétaire, 17/12/2026). Aucun mot de passe.
 */
class InscriptionRecue extends Mailable
{
    public function __construct(
        public readonly Utilisateur $utilisateur,
        public readonly bool $viaGoogle,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Votre inscription à Selflow est prise en compte');
    }

    public function content(): Content
    {
        $entreprise = $this->utilisateur->entreprise;
        $nom = $entreprise?->nom;

        return new Content(
            view: 'emails.compte.inscription-recue',
            with: [
                'prenom'        => trim((string) ($this->utilisateur->prenom ?: $this->utilisateur->nom)),
                'adresse'       => $this->utilisateur->email,
                'viaGoogle'     => $this->viaGoogle,
                'nomEntreprise' => $nom === Entreprise::NOM_PROVISOIRE ? null : $nom,
                'pack'          => $entreprise ? self::packDemande($entreprise) : null,
            ],
        );
    }

    /** « Business, 3 mois », « Pass cadeau, 7 jours offerts », « Sur mesure, sur devis ». */
    public static function packDemande(Entreprise $entreprise): ?string
    {
        $code = $entreprise->abonnement_demande;
        $offre = Abonnements::offres()[$code] ?? null;
        if (! $offre) {
            return null;
        }
        if ($offre['prix'] === null) {
            return $offre['nom'] . ', sur devis';
        }
        if ((int) $offre['prix'] === 0) {
            return $offre['nom'] . ', ' . Abonnements::DUREE_PASS_CADEAU_JOURS . ' jours offerts';
        }
        $mois = (int) ($entreprise->abonnement_demande_mois ?? 0);

        return $offre['nom'] . ($mois > 0 ? ', ' . $mois . ' mois' : '');
    }

    /**
     * Le corps de l'alerte au superadministrateur, ligne par ligne
     * (« Libellé : valeur »), mis en forme par AlerteSuperadminCourriel.
     */
    public static function resumePourSuperadmin(Entreprise $entreprise, Utilisateur $utilisateur, string $voie): string
    {
        return "Entreprise : {$entreprise->nom}\n"
            . 'Administrateur : ' . trim(($utilisateur->prenom ?? '') . ' ' . ($utilisateur->nom ?? '')) . "\n"
            . "Courriel : {$utilisateur->email}\n"
            . ($entreprise->telephone ? "Téléphone : {$entreprise->telephone}\n" : '')
            . "Inscription : {$voie}\n"
            . 'Pack demandé : ' . (self::packDemande($entreprise) ?? '—') . "\n"
            . 'Reçue le : ' . now()->format('d/m/Y à H:i') . "\n"
            . 'Le compte reste fermé jusqu\'à votre validation.';
    }
}
