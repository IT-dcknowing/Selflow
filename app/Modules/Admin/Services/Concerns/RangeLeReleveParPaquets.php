<?php

namespace App\Modules\Admin\Services\Concerns;

use App\Modules\Admin\Modeles\PortailFneImport;
use Illuminate\Database\DetectsLostConnections;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Un relevé du portail FNE rangé par paquets de pièces, chacun dans une
 * transaction courte (16/12/2026).
 *
 * ## Pourquoi
 *
 * Le relevé des ventes de L'ARTISAN AUTOMOBILE (2197588Q, 3 680 factures)
 * échouait avec « 2006 Le serveur MySQL a été déconnecté ». Tout le fichier
 * était rangé dans une seule transaction, et la ligne du relevé recopiait le
 * fichier entier dans `donnees_brutes` : une seule requête de plusieurs
 * mégaoctets, au-delà de ce que le serveur MySQL de l'hébergeur accepte, puis
 * des dizaines de milliers de requêtes dans la même transaction. Quand la
 * connexion tombe, l'annulation échoue à son tour, et c'est elle qu'on lit
 * dans le journal (`ManagesTransactions.php`).
 *
 * Pire : la ligne d'erreur gardait l'empreinte du fichier, et le passage
 * suivant le disait « déjà importé ». Le relevé n'était plus jamais relu.
 *
 * ## Ce qui change
 *
 * - `donnees_brutes` ne garde que l'enveloppe (login, source, période, nombre
 *   de pièces) : chaque pièce porte déjà son propre `contenu_brut`.
 * - Les pièces sont rangées par paquets, une transaction courte par paquet ;
 *   une connexion perdue est rouverte et le paquet repris une fois. Ranger une
 *   pièce deux fois ne la double pas (clé login + référence).
 * - La ligne du relevé est ouverte « en erreur » (lecture interrompue) et ne
 *   passe « importé » qu'une fois tout rangé : un relevé interrompu, ou tombé
 *   avec la connexion, est relu au passage suivant, sur la même ligne. Un
 *   fichier illisible reste écarté, comme avant.
 *
 * Aucun réglage MySQL n'est demandé à l'hébergeur.
 */
trait RangeLeReleveParPaquets
{
    use DetectsLostConnections;

    private const LECTURE_INTERROMPUE = 'Lecture interrompue';

    /** Pièces rangées par transaction. */
    protected function tailleDuPaquet(): int
    {
        return 200;
    }

    /**
     * La ligne qui dispense de relire ce fichier : un relevé rangé jusqu'au
     * bout, ou un échec qui se répéterait (fichier illisible, hors format).
     * Un relevé interrompu, ou tombé avec la connexion, n'en dispense pas : il
     * est relu au passage suivant.
     */
    protected function releveDejaRange(string $empreinte): ?PortailFneImport
    {
        $import = PortailFneImport::where('fichier_empreinte', $empreinte)->first();

        if ($import === null || $import->statut === PortailFneImport::STATUT_IMPORTE) {
            return $import;
        }

        return $this->echecPassager((string) $import->message) ? null : $import;
    }

    /** Un échec qu'un nouveau passage peut lever : lecture interrompue, connexion perdue. */
    protected function echecPassager(string $message): bool
    {
        return str_starts_with($message, self::LECTURE_INTERROMPUE)
            || $this->connexionPerdue(new \RuntimeException($message));
    }

    /**
     * Connexion perdue : les messages que Laravel reconnaît, et les codes
     * MySQL 2006 et 2013 quel que soit la langue du message.
     */
    protected function connexionPerdue(Throwable $e): bool
    {
        return $this->causedByLostConnection($e)
            || preg_match('/SQLSTATE\[HY000\][^0-9]*\b(2006|2013)\b/u', $e->getMessage()) === 1;
    }

    /**
     * L'enveloppe du fichier, sans les pièces.
     *
     * @param  array<string, mixed>  $enveloppe
     * @return array<string, mixed>
     */
    protected function enveloppeSansLesPieces(array $enveloppe): array
    {
        $nombre = is_array($enveloppe['factures'] ?? null) ? count($enveloppe['factures']) : 0;
        unset($enveloppe['factures']);

        return $enveloppe + ['nombre_pieces' => $nombre];
    }

    /**
     * La ligne du relevé, ouverte avant de ranger : la même pour ce fichier,
     * même après un échec. Elle reste « en erreur » tant que tout n'est pas rangé.
     *
     * @param  array<string, mixed>  $valeurs
     */
    protected function ouvrirLeReleve(string $empreinte, array $valeurs): PortailFneImport
    {
        return $this->avecReconnexion(fn () => PortailFneImport::updateOrCreate(
            ['fichier_empreinte' => $empreinte],
            $valeurs + [
                'statut'  => PortailFneImport::STATUT_ERREUR,
                'message' => self::LECTURE_INTERROMPUE . ' : le fichier sera relu au prochain passage.',
            ]
        ));
    }

    /**
     * Range les pièces par paquets et additionne les comptes.
     *
     * @param  array<int, mixed>  $pieces
     * @param  callable(array<int, mixed>): array<string, int>  $ranger
     * @param  array<string, int>  $compte
     * @return array<string, int>
     */
    protected function rangerParPaquets(array $pieces, callable $ranger, array $compte): array
    {
        foreach (array_chunk($pieces, max(1, $this->tailleDuPaquet())) as $paquet) {
            $partiel = $this->enTransactionCourte(fn () => $ranger($paquet));

            foreach ((array) $partiel as $cle => $valeur) {
                $compte[$cle] = ($compte[$cle] ?? 0) + (int) $valeur;
            }
        }

        return $compte;
    }

    /** Une transaction courte, reprise une fois si la connexion est tombée. */
    protected function enTransactionCourte(callable $travail): mixed
    {
        return $this->avecReconnexion(fn () => DB::transaction(fn () => $travail()));
    }

    /**
     * Garde la trace d'un fichier qui n'a pas pu être rangé, sur sa ligne.
     *
     * @param  array<string, mixed>  $valeurs
     */
    protected function noterLEchec(string $empreinte, array $valeurs, Throwable $e): PortailFneImport
    {
        return $this->avecReconnexion(fn () => PortailFneImport::updateOrCreate(
            ['fichier_empreinte' => $empreinte],
            $valeurs + [
                'statut'  => PortailFneImport::STATUT_ERREUR,
                'message' => mb_substr($e->getMessage(), 0, 2000),
            ]
        ));
    }

    /**
     * Rejoue une fois le travail quand la connexion est tombée. Seulement hors
     * d'une transaction ouverte par l'appelant : celle-là est à lui.
     */
    private function avecReconnexion(callable $travail): mixed
    {
        $niveau = DB::transactionLevel();

        try {
            return $travail();
        } catch (Throwable $e) {
            if ($niveau > 0 || ! $this->connexionPerdue($e)) {
                throw $e;
            }

            // Une connexion neuve, et plus aucune transaction en suspens : si
            // Laravel n'a pas reconnu la perte, son compteur en garde une.
            DB::reconnect();
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            return $travail();
        }
    }
}
