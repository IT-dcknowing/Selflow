<?php

namespace Tests\Feature;

use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Authentification\Modeles\Utilisateur;
use App\Modules\Authentification\Regles\Habilitations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Pages mortes (cahier de tests du 17/12/2026) : aucune page GET du projet ne
 * doit répondre 500.
 *
 * Chaque route GET sans paramètre obligatoire est ouverte par trois comptes :
 * l'administrateur d'une entreprise qui a le module Comptabilité, celui d'une
 * entreprise qui ne l'a pas, et un caissier qui a toutes les habilitations.
 * Une redirection, un refus (403/404) ou une demande d'authentification sont
 * des réponses ; seule la panne (500, ou 5xx sur exception) fait échouer
 * l'épreuve.
 *
 * Restent dehors : la déconnexion et la sortie d'assistance, la CGA, Google
 * (adresse extérieure), et tout ce qui enverrait à la DGI/FNE ou à
 * Comptaflow. Par sûreté, aucune requête HTTP ne peut partir (Http::fake et
 * preventStrayRequests) et aucune tâche ne s'exécute (Queue::fake).
 */
class PagesMortesTest extends TestCase
{
    use RefreshDatabase;

    /** Noms de routes laissés de côté, et pourquoi. */
    private const EXCLUES = [
        'assistance.quitter.lien' => 'termine une incarnation (équivaut à une déconnexion)',
        'auth.google'             => 'redirige vers Google',
        'auth.google.callback'    => 'rappel de Google (appel extérieur)',
        'auth.callback'           => 'rappel de Google (appel extérieur)',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Http::preventStrayRequests();
        Queue::fake();
        Mail::fake();
        Notification::fake();
    }

    /** @return array<int, Route> */
    private function routesAOuvrir(): array
    {
        $routes = [];
        foreach (app('router')->getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true)) {
                continue;
            }
            // Un paramètre obligatoire : `{x}` ; `{x?}` est facultatif.
            if (preg_match('/\{\w+\}/', $route->uri())) {
                continue;
            }
            $nom = (string) $route->getName();
            $adresse = strtolower($route->uri() . ' ' . $nom . ' ' . (is_string($route->getAction('uses')) ? $route->getAction('uses') : ''));
            if (isset(self::EXCLUES[$nom])
                || str_contains($adresse, 'cga')
                || str_contains($adresse, 'logout') || str_contains($adresse, 'deconnexion')
                || str_contains($adresse, 'webhook')) {
                continue;
            }
            $routes[] = $route;
        }

        return $routes;
    }

    private function entreprise(bool $avecComptabilite): array
    {
        $modules = ['principal', 'ventes', 'achats', 'stock', 'production', 'produits', 'tiers', 'points_de_vente', 'rapports', 'b2b', 'fne'];
        if ($avecComptabilite) {
            $modules[] = 'comptabilite';
        }
        $entreprise = Entreprise::create([
            'nom' => 'PAGES ' . ($avecComptabilite ? 'AVEC' : 'SANS') . ' ' . uniqid(), 'regime_imposition' => 'TEE', 'adresse' => 'Riviera II',
            'rccm' => 'CI-ABJ-2018-B-31734', 'ncc' => '1864699A', 'gerant_fonction' => 'Gérant',
            'secteur_activite' => ['Commerce'], 'modules_actifs' => $modules,
        ]);
        if ($avecComptabilite) {
            // Tout ce que la plateforme peut accorder, pour ouvrir le plus de
            // pages possible : les attributions et les modules sur mesure.
            $entreprise->forceFill([
                'comptabilite_activee' => true,
                'attributions' => array_keys(Entreprise::ATTRIBUTIONS),
            ])->save();
            \App\Modules\Admin\Modeles\EspaceSurMesure::create(['entreprise_id' => $entreprise->id, 'actif' => false,
                'sous_domaine' => 'pages' . $entreprise->id, 'modules' => array_keys(\App\Modules\Admin\Modeles\EspaceSurMesure::MODULES)]);
        }
        $site = PointDeVente::create(['entreprise_id' => $entreprise->id, 'nom' => 'Site', 'ville' => 'Abidjan', 'commune' => 'Marcory']);

        return [$entreprise, $site];
    }

    private function compte(string $role, bool $avecComptabilite): array
    {
        [$entreprise, $site] = $this->entreprise($avecComptabilite);
        $valeurs = [
            'nom' => 'Pages', 'prenom' => ucfirst($role), 'email' => $role . uniqid() . '@exemple.ci',
            'password' => bcrypt('secret-de-test'), 'role' => $role, 'statut' => 'actif',
            'entreprise_id' => $entreprise->id, 'point_de_vente_id' => $site->id,
        ];
        if ($role === 'caissier') {
            $valeurs['habilitations'] = collect(Habilitations::CATALOGUE)
                ->flatMap(fn ($groupe) => collect($groupe)->flatMap(fn ($droits) => array_keys($droits)))
                ->unique()->values()->all();
        }

        $compte = Utilisateur::create($valeurs);

        // Un peu de matière, pour que les listes aient quelque chose à montrer.
        $client = \App\Modules\Admin\Modeles\Client::create(['entreprise_id' => $entreprise->id, 'nom' => 'Konan Yao']);
        \App\Modules\Admin\Modeles\Fournisseur::create(['entreprise_id' => $entreprise->id, 'nom' => 'Grossiste du Port', 'ncc' => '2602222G']);
        \App\Modules\Admin\Modeles\Produit::create(['entreprise_id' => $entreprise->id, 'reference' => 'SRV-001', 'nom' => 'Consultation',
            'type' => 'service', 'unite' => 'heure', 'prix_achat' => 0, 'prix_vente' => 50000.5, 'taux_tva' => 18]);
        \App\Modules\Admin\Modeles\Vente::create(['point_de_vente_id' => $site->id, 'client_id' => $client->id, 'numero_facture' => 'VTE-PAGES-' . $compte->id,
            'date_vente' => now()->toDateString(), 'mode_paiement' => 'Caisse', 'montant_ht' => 1000.25, 'montant_tva' => 0, 'montant_ttc' => 1000.25,
            'etape' => 'Facture', 'statut' => 'Payé', 'utilisateur_id' => $compte->id]);

        return [$compte, $site];
    }

    /** @return array<string, string> route => cause de la panne */
    private function pannes(Utilisateur $compte, PointDeVente $site): array
    {
        $pannes = [];
        foreach ($this->routesAOuvrir() as $route) {
            $this->actingAs($compte)->withSession(['point_de_vente_actif_id' => $site->id]);
            $adresse = '/' . ltrim(preg_replace('/\{\w+\?\}/', '', $route->uri()), '/');
            $reponse = $this->get($adresse);
            // 500, ou toute réponse 5xx née d'une exception non rattrapée. Les
            // 502/503 voulus (relevé du portail absent, jeton du hub non
            // configuré) sont des réponses JSON écrites, sans exception.
            $e = $reponse->exception;
            if ($reponse->getStatusCode() === 500 || ($reponse->getStatusCode() >= 500 && $e !== null)) {
                $pannes[($route->getName() ?: $route->uri())] = $e
                    ? class_basename($e) . ' : ' . mb_substr($e->getMessage(), 0, 300) . ' (' . str_replace(base_path() . '/', '', $e->getFile()) . ':' . $e->getLine() . ')'
                    : 'HTTP ' . $reponse->getStatusCode();
            }
            app('auth')->forgetGuards();
        }

        return $pannes;
    }

    private function rapport(array $pannes): string
    {
        return "Pages en panne (500) :\n" . implode("\n", array_map(fn ($r, $c) => "- {$r} : {$c}", array_keys($pannes), $pannes));
    }

    public function test_il_y_a_bien_des_pages_a_ouvrir(): void
    {
        $noms = array_map(fn ($r) => $r->getName(), $this->routesAOuvrir());
        $this->assertGreaterThan(100, count($noms));
        $this->assertContains('admin.tableau_de_bord', $noms);
        $this->assertContains('caissier.ventes.nouvelle', $noms);
        $this->assertNotContains('assistance.quitter.lien', $noms);
    }

    public function test_aucune_page_en_panne_pour_l_administrateur_avec_la_comptabilite(): void
    {
        [$admin, $site] = $this->compte('admin', true);
        $pannes = $this->pannes($admin, $site);
        $this->assertSame([], $pannes, $this->rapport($pannes));
    }

    public function test_aucune_page_en_panne_pour_l_administrateur_sans_la_comptabilite(): void
    {
        [$admin, $site] = $this->compte('admin', false);
        $pannes = $this->pannes($admin, $site);
        $this->assertSame([], $pannes, $this->rapport($pannes));
    }

    public function test_aucune_page_en_panne_pour_le_caissier(): void
    {
        [$caissier, $site] = $this->compte('caissier', true);
        $pannes = $this->pannes($caissier, $site);
        $this->assertSame([], $pannes, $this->rapport($pannes));
    }
}
