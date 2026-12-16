<?php

namespace App\Modules\Admin\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * La file des relevés du portail FNE (08/12/2026).
 *
 * ## Le défaut
 *
 * À chaque passage (01:00, 13:00, 20:00), Selflow lançait d'un coup les quatre
 * relevés — fiche, ventes, achats, avoirs — de TOUTES les entreprises. Un seul
 * navigateur les sert à tour de rôle (`navigateur.lock`), la fiche en
 * priorité, et chaque relevé n'attend son tour que 12 minutes avant de
 * renoncer (« relevé reporté »). Dès quelques entreprises, les fiches
 * passaient et les factures renonçaient. La relance des échecs ne les
 * rattrapait pas : elle lit l'état de la CONNEXION, que la fiche venait de
 * réussir. Trois entreprises activées le même jour (NEYD, B-HOME, LA FABRIQUE)
 * n'ont reçu que leur paramétrage ; seul « Actualiser », en journée, file
 * vide, ramenait les factures.
 *
 * ## La file
 *
 * Les relevés entrent dans une file (login, type) ; une tâche de chaque
 * minute lance le suivant quand le navigateur est libre. Plus rien n'attend
 * au-delà de son tour, plus rien ne renonce faute de place.
 */
class FileDuRobotService
{
    private const CLE = 'portail-fne:file';
    private const DERNIER = 'portail-fne:file:dernier-lancement';

    /** Délai minimal entre deux lancements : le temps qu'un relevé prenne le navigateur. */
    private const ECART_SECONDES = 90;

    public const TYPES = ['fiche', 'ventes', 'achats', 'avoirs'];

    /** Mettre en file les relevés d'un login (tous les types par défaut). */
    public static function ajouter(string $login, ?array $types = null): void
    {
        $login = strtoupper(trim($login));
        if ($login === '') {
            return;
        }
        $file = self::file();
        foreach ($types ?? self::TYPES as $type) {
            $cle = $login . '|' . $type;
            if (! in_array($cle, $file, true)) {
                $file[] = $cle;
            }
        }
        Cache::forever(self::CLE, $file);

        // La veille fait avancer la file et importe les relevés, même sans
        // planificateur sur le serveur (15/12/2026).
        ArtisanEnArrierePlan::lancer('veille-robot', ['portail-fne:veiller --minutes=120'], 125);
    }

    /** Le passage programmé : tous les logins autorisés, tous les types. */
    public static function planifierLePassage(array $logins): int
    {
        foreach ($logins as $login) {
            self::ajouter((string) $login);
        }

        return count(self::file());
    }

    /**
     * Lancer le relevé suivant si le navigateur est libre.
     *
     * @return string|null ce qui a été lancé (« LOGIN|type »), ou null
     */
    public static function avancer(): ?string
    {
        if (self::file() === [] || Cache::has(self::DERNIER) || self::navigateurOccupe()) {
            return null;
        }

        // Un relevé écarté (type éteint, accès retiré) cède aussitôt la place
        // au suivant, sans attendre la minute d'après.
        for ($essai = 0; $essai < 12 && self::file() !== []; $essai++) {
            $lance = self::lancerLeSuivant($suivant);
            if ($lance) {
                Cache::put(self::DERNIER, $suivant, now()->addSeconds(self::ECART_SECONDES));

                return $suivant;
            }
        }

        return null;
    }

    private static function lancerLeSuivant(?string &$suivant): bool
    {
        $file = self::file();
        $suivant = array_shift($file);
        Cache::forever(self::CLE, $file);
        [$login, $type] = explode('|', (string) $suivant) + [null, null];

        try {
            $lance = match ($type) {
                'fiche'  => ScraperPortailFneService::lancerPourLogin($login, true),
                'ventes' => ScraperPortailFneService::lancerVentes($login),
                'achats' => ScraperPortailFneService::lancerAchats($login),
                'avoirs' => ScraperPortailFneService::lancerAvoirs($login),
                // La facture d'origine d'un avoir (16/12/2026) : à la demande, jamais au passage programmé.
                'origines' => ScraperPortailFneService::lancerOrigines($login),
                default  => false,
            };
        } catch (\Throwable $e) {
            $lance = false;
            Log::warning('[portail FNE] file : ' . $suivant . ' non lancé — ' . $e->getMessage());
        }

        return (bool) $lance;
    }

    /** @return array<int, string> */
    public static function file(): array
    {
        $file = Cache::get(self::CLE, []);

        return is_array($file) ? array_values($file) : [];
    }

    /** Un relevé tient-il le navigateur (verrou posé par un processus vivant) ? */
    public static function navigateurOccupe(): bool
    {
        $base = rtrim((string) config('selflow.portail_fne.dossier_import', storage_path('app/portail-fne')), '/\\');
        $verrou = $base . '/navigateur.lock';
        if (! is_file($verrou)) {
            return false;
        }
        $tenant = json_decode((string) @file_get_contents($verrou), true);
        $pid = (int) ($tenant['pid'] ?? 0);

        return $pid > 0 && (is_dir('/proc/' . $pid) || (function_exists('posix_kill') && @posix_kill($pid, 0)));
    }
}
