<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Alerte de la plateforme vers DC-Knowing, mise en forme (17/12/2026).
 *
 * Partait en texte brut (`Mail::raw`). Le corps reste celui que fournit
 * l'appelant : chaque ligne « Libellé : valeur » devient une rangée du
 * tableau, les autres lignes restent du texte.
 */
class AlerteSuperadminCourriel extends Mailable
{
    /**
     * @param  array{adresse: string, libelle: string}|null  $lien
     */
    public function __construct(
        public readonly string $sujet,
        public readonly string $corps,
        public readonly ?array $lien = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: '[Selflow] ' . $this->sujet);
    }

    public function content(): Content
    {
        $rangees = [];
        $textes = [];
        foreach (preg_split('/\r\n|\r|\n/', trim($this->corps)) ?: [] as $ligne) {
            $ligne = trim($ligne);
            if ($ligne === '') {
                continue;
            }
            if (preg_match('/^([^:]{1,40}?)\s*:\s*(.+)$/u', $ligne, $m)) {
                $rangees[] = ['libelle' => $m[1], 'valeur' => $m[2]];
            } else {
                $textes[] = $ligne;
            }
        }

        return new Content(
            view: 'emails.compte.alerte-superadmin',
            with: [
                'titre'      => $this->sujet,
                'badge'      => str_starts_with($this->sujet, 'Nouvelle inscription')
                    ? ['ton' => 'attente', 'texte' => 'À valider']
                    : ['ton' => 'info', 'texte' => 'Alerte Selflow'],
                'titreRecap' => str_starts_with($this->sujet, 'Nouvelle inscription') ? 'La demande' : 'Détail',
                'rangees'    => $rangees,
                'textes'  => $textes,
                'lien'    => $this->lien,
            ],
        );
    }
}
