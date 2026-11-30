<?php

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Modeles\DemandeDemo;
use App\Modules\Admin\Modeles\ParametrePlateforme;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * La démo par appel (30/11/2026, propriétaire) : le prospect reçoit aussitôt
 * un courriel mis en forme, avec la date de l'appel (J+7 pour tous), le
 * téléphone et l'adresse du cabinet. Le sujet et le texte se modifient dans
 * Superadmin › Démos ; des modèles y sont proposés.
 */
class DemoParAppelService
{
    public const CLE_SUJET     = 'demo_appel_sujet';
    public const CLE_CORPS     = 'demo_appel_corps';
    public const CLE_TELEPHONE = 'demo_cabinet_telephone';
    public const CLE_ADRESSE   = 'demo_cabinet_adresse';
    public const CLE_VISIO     = 'demo_appel_lien_visio';
    public const CLE_HEURE     = 'demo_appel_heure';

    public const DELAI_JOURS = 7;

    public const VARIABLES = ['{email}', '{whatsapp}', '{date}', '{heure}', '{telephone_cabinet}', '{adresse_cabinet}', '{lien_visio}'];

    /** Des propositions de messages, à choisir puis retoucher. */
    public const MODELES = [
        'cordial' => [
            'titre' => 'Cordial',
            'sujet' => 'Votre démonstration Selflow du {date}',
            'corps' => "Bonjour,\n\nMerci de l'intérêt que vous portez à Selflow, la gestion commerciale qui fait certifier vos factures par la DGI (FNE).\n\nNotre équipe vous présentera l'application en visio le {date} à {heure}. La présentation dure environ trente minutes et répond à vos questions : ventes, achats, stock, trésorerie et facture normalisée.\n\nLien de la visio : {lien_visio}\n\nUn empêchement ? Appelez-nous au {telephone_cabinet}, nous fixerons un autre moment.\n\nÀ très bientôt,\nL'équipe Selflow",
        ],
        'professionnel' => [
            'titre' => 'Professionnel',
            'sujet' => 'Confirmation : démonstration de Selflow le {date} à {heure}',
            'corps' => "Madame, Monsieur,\n\nNous accusons réception de votre demande de démonstration de Selflow.\n\nRendez-vous en visioconférence :\n- Date : {date}\n- Heure : {heure}\n- Lien : {lien_visio}\n\nAu programme : la facture normalisée électronique (FNE), la gestion des ventes et des achats, le suivi du stock et de la trésorerie, et la liaison avec votre comptabilité.\n\nPour toute question, notre cabinet reste joignable au {telephone_cabinet}, {adresse_cabinet}.\n\nVeuillez agréer nos salutations distinguées.\nDC-Knowing, éditeur de Selflow",
        ],
        'court' => [
            'titre' => 'Court',
            'sujet' => 'Démo Selflow : rendez-vous le {date}',
            'corps' => "Bonjour,\n\nVotre démo Selflow est fixée au {date} à {heure}, en visio : {lien_visio}\n\nUne question ? {telephone_cabinet}.\n\nL'équipe Selflow",
        ],
    ];

    public static function reglages(): array
    {
        return [
            'sujet'     => ParametrePlateforme::lire(self::CLE_SUJET) ?: self::MODELES['cordial']['sujet'],
            'corps'     => ParametrePlateforme::lire(self::CLE_CORPS) ?: self::MODELES['cordial']['corps'],
            'telephone' => ParametrePlateforme::lire(self::CLE_TELEPHONE) ?: (string) config('selflow.assistance_telephone'),
            'adresse'   => ParametrePlateforme::lire(self::CLE_ADRESSE) ?: 'Abidjan, Côte d\'Ivoire',
            'visio'     => ParametrePlateforme::lire(self::CLE_VISIO) ?: '',
            'heure'     => ParametrePlateforme::lire(self::CLE_HEURE) ?: '10:00',
        ];
    }

    public static function enregistrer(array $donnees): void
    {
        foreach (['sujet' => self::CLE_SUJET, 'corps' => self::CLE_CORPS, 'telephone' => self::CLE_TELEPHONE,
            'adresse' => self::CLE_ADRESSE, 'visio' => self::CLE_VISIO, 'heure' => self::CLE_HEURE] as $champ => $cle) {
            ParametrePlateforme::ecrire($cle, filled($donnees[$champ] ?? null) ? trim((string) $donnees[$champ]) : null);
        }
    }

    /** Le jour de l'appel : J+7 à l'heure du cabinet, repoussé au lundi s'il tombe un week-end. */
    public static function dateDeLAppel(?Carbon $depuis = null): Carbon
    {
        [$h, $m] = array_map('intval', explode(':', self::reglages()['heure'] . ':0'));
        $jour = ($depuis ?? now())->copy()->addDays(self::DELAI_JOURS)->setTime($h, $m);
        while ($jour->isWeekend()) {
            $jour->addDay();
        }

        return $jour;
    }

    /** Sujet et corps, variables remplacées. */
    public static function rendre(DemandeDemo $demande, ?array $reglages = null): array
    {
        $r = $reglages ?? self::reglages();
        $quand = $demande->appel_le ?? self::dateDeLAppel();
        $valeurs = [
            '{email}' => $demande->email, '{whatsapp}' => $demande->whatsapp,
            '{date}' => $quand->locale('fr')->translatedFormat('l j F Y'), '{heure}' => $quand->format('H\hi'),
            '{telephone_cabinet}' => $r['telephone'], '{adresse_cabinet}' => $r['adresse'],
            '{lien_visio}' => $r['visio'] !== '' ? $r['visio'] : 'communiqué la veille par courriel et sur WhatsApp',
        ];

        return [strtr($r['sujet'], $valeurs), strtr($r['corps'], $valeurs), $r];
    }

    /** Le courriel HTML, bien mis en forme. */
    public static function html(string $corps, array $r, DemandeDemo $demande): string
    {
        return view('admin::vitrine.mail-demo-appel', [
            'paragraphes' => preg_split("/\n{2,}/", trim($corps)),
            'reglages'    => $r,
            'quand'       => $demande->appel_le,
        ])->render();
    }

    public static function envoyer(DemandeDemo $demande): bool
    {
        [$sujet, $corps, $r] = self::rendre($demande);
        try {
            Mail::html(self::html($corps, $r, $demande), fn ($m) => $m->to($demande->email)->subject($sujet));
            $demande->forceFill(['courriel_envoye_le' => now()])->save();

            return true;
        } catch (\Throwable $e) {
            Log::warning('[démo] courriel d\'appel non parti vers ' . $demande->email . ' : ' . $e->getMessage());

            return false;
        }
    }
}
