<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        \Illuminate\Pagination\Paginator::useBootstrapFive();

        // Traçabilité des actions par entreprise et par utilisateur (30/11/2026).
        foreach (array_keys(\App\Observers\TraceurDActions::NOMS) as $modele) {
            $modele::observe(\App\Observers\TraceurDActions::class);
        }

        // La facture envoyée au client par e-mail (23/11/2026, Selflow sur
        // mesure). Une pièce reprise du portail FNE naît déjà normalisée : elle
        // a été émise ailleurs, elle ne part pas d'ici.
        \App\Modules\Admin\Modeles\Vente::created(function ($vente) {
            if (! $vente->normalise) {
                \App\Modules\Admin\Services\EnvoiFactureClientService::programmer($vente, 'emission');
            }
        });
        \App\Modules\Admin\Modeles\Vente::updated(function ($vente) {
            if ($vente->wasChanged('etape') && $vente->etape === 'Facture' && ! $vente->normalise) {
                \App\Modules\Admin\Services\EnvoiFactureClientService::programmer($vente, 'emission');
            }
            if ($vente->wasChanged('normalise') && $vente->normalise) {
                \App\Modules\Admin\Services\EnvoiFactureClientService::programmer($vente, 'certification');
            }
        });

        // Une relation lue sur un modèle d'une collection se charge pour toute
        // la collection, en une requête. Mesuré le 06/10/2026 (lot 43) : la
        // caisse lisait la catégorie et le stock de chaque carte un par un —
        // 20 020 requêtes et 14 secondes pour ouvrir « Nouvelle vente ». Les
        // écrans en cartes et en tableaux en sont pleins, et un `with()` oublié
        // sur le prochain suffirait à recommencer : la règle est posée une fois.
        \Illuminate\Database\Eloquent\Model::automaticallyEagerLoadRelationships();

        $this->declarerLAffichageDesQuantites();
        $this->declarerLAffichageDesMontants();
    }

    /**
     * `@montant(...)` — l'affichage d'un montant en francs CFA (17/12/2026).
     *
     * « Aucun arrondi sur les montants : les montants de fin doivent être les
     * mêmes que ceux de départ » (propriétaire). Les montants sont stockés au
     * centime ; `number_format(..., 0)` affichait 4 720 là où la base portait
     * 4 719,99, et le caissier saisissait 4 720, que le serveur refusait
     * (ANO-SF-06). Un montant rond s'affiche comme avant, sans décimales ; un
     * montant qui a des centimes les montre, toujours deux.
     */
    private function declarerLAffichageDesMontants(): void
    {
        \Illuminate\Support\Facades\Blade::directive('montant', function (string $expression) {
            return "<?php echo e(\\App\\Providers\\AppServiceProvider::montant({$expression})); ?>";
        });
    }

    /**
     * Formatage d'un montant : séparateur de milliers espace, virgule
     * décimale, deux décimales s'il y a des centimes, aucune sinon. Le montant
     * n'est jamais arrondi au franc : seule l'imprécision du flottant au-delà
     * du centime est retirée.
     */
    public static function montant($valeur): string
    {
        $centimes = round((float) $valeur, 2);
        $decimales = abs($centimes - round($centimes)) >= 0.005 ? 2 : 0;

        return number_format($centimes, $decimales, ',', ' ');
    }

    /**
     * `@qte(...)` — l'affichage d'une quantité physique.
     *
     * Depuis que les quantités sont décimales, `{{ $m->quantite }}` rend
     * « 12.5 » : un point décimal là où l'on écrit une virgule, et « 3 » qui
     * devient « 3.0 » dès qu'un autre article du tableau porte une fraction.
     * La directive coupe les zéros inutiles et pose la virgule : « 12,5 »,
     * « 3 », « 0,125 ».
     *
     * Une directive plutôt qu'une fonction d'aide : elle n'a de sens que dans
     * une vue, et le projet n'a pas de fichier de fonctions globales à charger
     * pour une seule.
     */
    private function declarerLAffichageDesQuantites(): void
    {
        \Illuminate\Support\Facades\Blade::directive('qte', function (string $expression) {
            return "<?php echo \\App\\Providers\\AppServiceProvider::quantite({$expression}); ?>";
        });
    }

    /**
     * Formatage d'une quantité : trois décimales au plus, zéros de fin coupés,
     * virgule décimale, espace insécable comme séparateur de milliers.
     */
    public static function quantite($valeur): string
    {
        $decimales = \App\Modules\Admin\Modeles\Stock::DECIMALES;
        $texte = number_format(round((float) $valeur, $decimales), $decimales, ',', ' ');

        return str_contains($texte, ',') ? rtrim(rtrim($texte, '0'), ',') : $texte;
    }
}
