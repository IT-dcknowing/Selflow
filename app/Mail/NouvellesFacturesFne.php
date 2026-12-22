<?php

namespace App\Mail;

use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Carbon;

/**
 * « 12 nouvelles factures FNE » (22/12/2026).
 *
 * Aux administrateurs d'une entreprise, après un passage du robot du portail
 * FNE. Des nombres seulement : ni montant, ni nom de fournisseur, ni numéro
 * de facture. Voir AnnonceFacturesFneService.
 */
class NouvellesFacturesFne extends Mailable
{
    /** @param  array{achats: int, ventes: int, avoirs_recus: int, avoirs_emis: int}  $nombres */
    public function __construct(
        public readonly Entreprise $entreprise,
        public readonly ?Utilisateur $destinataire,
        public readonly array $nombres,
        public readonly Carbon $passage,
        public readonly bool $essai = false,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: ($this->essai ? '[Essai] ' : '') . $this->entreprise->nom . ' : ' . $this->annonce());
    }

    public function content(): Content
    {
        $lignes = [
            'achats'       => 'Factures d\'achat de vos fournisseurs',
            'ventes'       => 'Factures de vente à vos clients',
            'avoirs_recus' => 'Avoirs de vos fournisseurs',
            'avoirs_emis'  => 'Avoirs à vos clients',
        ];
        $rangees = [];
        foreach ($lignes as $cle => $libelle) {
            if (($this->nombres[$cle] ?? 0) > 0) {
                $rangees[] = ['libelle' => $libelle, 'valeur' => number_format($this->nombres[$cle], 0, ',', ' ')];
            }
        }

        return new Content(
            view: 'emails.compte.nouvelles-factures-fne',
            with: [
                'prenom'        => trim((string) ($this->destinataire?->prenom ?: $this->destinataire?->nom)),
                'annonce'       => $this->annonce(),
                'nomEntreprise' => $this->entreprise->nom,
                'releve'        => $this->passage->format('d/m/Y') . ' à ' . $this->passage->format('H') . ' h'
                    . ($this->passage->format('i') === '00' ? '' : ' ' . $this->passage->format('i')),
                'rangees'       => $rangees,
                'lien'          => route('admin.ventes.portail_fne.index'),
                // Compte de groupe, placé en ce moment sur une autre entreprise.
                'autreEntreprise' => $this->destinataire !== null
                    && (int) $this->destinataire->entreprise_id !== (int) $this->entreprise->id,
                'essai'         => $this->essai,
            ],
        );
    }

    private function annonce(): string
    {
        $n = array_sum($this->nombres);

        return number_format($n, 0, ',', ' ') . ($n > 1 ? ' nouvelles factures FNE' : ' nouvelle facture FNE');
    }
}
