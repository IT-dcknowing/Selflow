<?php

namespace App\Modules\Admin\Modeles;

use Illuminate\Database\Eloquent\Model;

/**
 * Modèle pour la table journal_audit.
 * Cette table est en INSERTION UNIQUEMENT - jamais modifiable ni supprimable par un utilisateur.
 */
class JournalAudit extends Model
{
    protected $table = 'journal_audit';

    // Pas de updated_at (insert only)
    public const UPDATED_AT = null;

    protected $fillable = [
        'utilisateur_id',
        'entreprise_id',
        'action',
        'entite',
        'entite_id',
        'ancienne_valeur',
        'nouvelle_valeur',
        'adresse_ip',
        'point_de_vente_id',
        'description',
    ];

    protected $casts = [
        'ancienne_valeur' => 'array',
        'nouvelle_valeur' => 'array',
        'created_at'      => 'datetime',
    ];

    /**
     * Les secrets qui n'entrent pas au journal (17/12/2026).
     *
     * La modification d'un membre du personnel journalisait l'état avant et
     * après, mot de passe compris : l'empreinte de l'ancien et du nouveau
     * mot de passe restait lisible à l'écran du journal. Le journal garde
     * qu'ils ont changé, jamais leur valeur.
     */
    public const SECRETS = ['password', 'mot_de_passe', 'remember_token', 'jeton_api', 'token', 'fne_mot_de_passe',
        'comptaflow_sync_key', 'cle_reelle', 'cle_test', 'secret', 'api_key', 'cle_api'];

    protected static function booted(): void
    {
        static::saving(function (self $ligne) {
            foreach (['ancienne_valeur', 'nouvelle_valeur'] as $champ) {
                if (is_array($ligne->{$champ})) {
                    $ligne->{$champ} = self::masquer($ligne->{$champ});
                }
            }
        });
    }

    /** Remplace la valeur des secrets, à toute profondeur, par « (masqué) ». */
    public static function masquer(array $valeurs): array
    {
        foreach ($valeurs as $cle => $valeur) {
            if (is_string($cle) && in_array(strtolower($cle), self::SECRETS, true)) {
                $valeurs[$cle] = $valeur === null || $valeur === '' ? $valeur : '(masqué)';
            } elseif (is_array($valeur)) {
                $valeurs[$cle] = self::masquer($valeur);
            }
        }

        return $valeurs;
    }

    public function utilisateur()
    {
        return $this->belongsTo(\App\Modules\Authentification\Modeles\Utilisateur::class, 'utilisateur_id');
    }

    public function entreprise()
    {
        return $this->belongsTo(Entreprise::class, 'entreprise_id');
    }

    /** Un libellé lisible pour l'action (« creation_vente » → « Création — Vente »). */
    public function libelleAction(): string
    {
        $cle = (string) $this->action;
        $verbes = [
            'creation' => 'Création', 'modification' => 'Modification', 'suppression' => 'Suppression',
            'annulation' => 'Annulation', 'connexion' => 'Connexion', 'deconnexion' => 'Déconnexion',
            'normalisation' => 'Normalisation', 'mise' => 'Mise en corbeille', 'restauration' => 'Restauration',
            'effacement' => 'Effacement', 'blocage' => 'Blocage', 'deblocage' => 'Déblocage',
            'vidage' => 'Vidage', 'facturation' => 'Facturation', 'deversement' => 'Déversement',
        ];
        $premier = explode('_', $cle)[0];
        $verbe = $verbes[$premier] ?? ucfirst(str_replace('_', ' ', $cle));

        return $this->entite ? $verbe . ' — ' . $this->entite : $verbe;
    }
}
