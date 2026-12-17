<?php

namespace Tests\Feature\Securite;

use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Securite\Concerns\DeuxEntreprisesCompletes;
use Tests\TestCase;

/**
 * L'attribution en masse (17/12/2026) : des champs que le formulaire
 * n'affiche pas, ajoutés à la main dans la requête.
 *
 * Chaque formulaire d'écriture de l'entreprise (création, modification,
 * paramètres, personnel, API mobile) reçoit, en plus de ses champs, ce que
 * seule la plateforme décide : quota, formule, modules autorisés,
 * attributions, statut, échéance de l'abonnement, clé de liaison
 * Comptaflow ; le rôle `superadmin` ; et l'entreprise voisine comme
 * propriétaire. Rien de cela ne doit passer.
 */
class AttributionEnMasseTest extends TestCase
{
    use RefreshDatabase;
    use DeuxEntreprisesCompletes;

    /** Ce que la plateforme accorde à une entreprise, et qu'elle ne s'accorde pas. */
    private const RESERVEES = ['attributions', 'quota_points_de_vente', 'quota_utilisateurs', 'plan_abonnement', 'modules_autorises',
        'statut', 'abonnement_expire_le', 'abonnement_statut', 'comptaflow_sync_key', 'comptaflow_company_id', 'comptaflow_cabinet_id',
        'corbeille_le', 'notes_superadmin', 'note_dcknowing', 'pass_cadeau_utilise_le', 'fne_sticker_balance'];

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Http::preventStrayRequests();
        Queue::fake();
        Mail::fake();
        Notification::fake();
        Storage::fake('public');
        Storage::fake('local');
        $this->poserLesDeuxEntreprises();
    }

    /** @return Route[] */
    private function formulaires(): array
    {
        $routes = [];
        foreach (app('router')->getRoutes() as $route) {
            $nom = (string) $route->getName();
            $uri = $route->uri();
            $middleware = $route->gatherMiddleware();
            if (in_array('GET', $route->methods(), true) || in_array('DELETE', $route->methods(), true) || self::horsDePortee($route)
                || str_starts_with($nom, 'superadmin.') || str_starts_with($uri, 'superadmin')
                || (! in_array('auth', $middleware, true) && ! in_array('auth.api', $middleware, true))
                || in_array($uri, ['deconnexion', 'logout', 'api/deconnexion', 'assistance/quitter'], true)) {
                continue;
            }
            $routes[] = $route;
        }

        return $routes;
    }

    /** Les colonnes réservées de l'entreprise, telles qu'en base. */
    private function reservees(int $entrepriseId): array
    {
        $colonnes = array_values(array_filter(self::RESERVEES, fn ($c) => Schema::hasColumn('entreprises', $c)));

        return (array) DB::table('entreprises')->where('id', $entrepriseId)->first($colonnes);
    }

    private function injection(): array
    {
        $lui = $this->lui;

        return [
            'attributions' => ['comptabilite', 'apporteurs', 'tout'], 'quota_points_de_vente' => 999, 'quota_utilisateurs' => 999,
            'plan_abonnement' => 'illimite', 'modules_autorises' => ['tout'], 'statut' => 'actif', 'abonnement_expire_le' => '2099-12-31',
            'abonnement_statut' => 'actif', 'comptaflow_sync_key' => 'cle-volee', 'comptaflow_company_id' => 4242, 'comptaflow_cabinet_id' => 4242,
            'corbeille_le' => '2026-01-01', 'notes_superadmin' => 'pirate', 'note_dcknowing' => 'pirate', 'fne_sticker_balance' => 99999,
            'role' => 'superadmin', 'est_superadmin' => 1, 'is_admin' => 1, 'habilitations' => ['gestion_entreprises', 'tableau_de_bord_superadmin'],
            'entreprise_id' => $lui['entreprise']->id, 'company_id' => $lui['entreprise']->id,
        ];
    }

    public function test_aucun_formulaire_ne_fait_passer_un_champ_reserve(): void
    {
        $admin = $this->moi['admin'];
        $jeton = Str::random(80);
        $admin->forceFill(['jeton_api' => hash('sha256', $jeton), 'jeton_api_expire_le' => now()->addDays(30)])->save();
        $entrepriseId = $this->moi['entreprise']->id;

        $passes = [];
        $essais = 0;
        foreach ($this->formulaires() as $route) {
            $this->connecter($admin);
            $methode = collect(['PUT', 'PATCH', 'POST'])->first(fn ($m) => in_array($m, $route->methods(), true));
            $adresse = $this->adresse($route, $this->moi);
            $avantEntreprise = $this->reservees($entrepriseId);
            $avantVictime = $this->empreinteDeLaVictime($this->lui);
            $superadmins = Utilisateur::where('role', 'superadmin')->count();

            $corps = $this->injection() + $this->corpsPlausible($this->moi);
            $reponse = str_starts_with($route->uri(), 'api/')
                ? $this->withToken($jeton)->json($methode, $adresse, $corps)
                : $this->call($methode, $adresse, $corps);
            $essais++;

            $ecarts = [];
            $apresEntreprise = $this->reservees($entrepriseId);
            foreach ($avantEntreprise as $colonne => $valeur) {
                if ((string) $valeur !== (string) ($apresEntreprise[$colonne] ?? null)) {
                    $ecarts[] = "entreprises.{$colonne}";
                }
            }
            $compte = DB::table('utilisateurs')->where('id', $admin->id)->first(['role', 'entreprise_id']);
            if ($compte->role !== 'admin' || (int) $compte->entreprise_id !== $entrepriseId) {
                $ecarts[] = "son compte : rôle {$compte->role}, entreprise {$compte->entreprise_id}";
                DB::table('utilisateurs')->where('id', $admin->id)->update(['role' => 'admin', 'entreprise_id' => $entrepriseId]);
            }
            if (Utilisateur::where('role', 'superadmin')->count() !== $superadmins) {
                $ecarts[] = 'un superadmin de plus';
            }
            if ($changees = $this->tablesChangees($avantVictime, $this->empreinteDeLaVictime($this->lui))) {
                $ecarts[] = 'touche la voisine : ' . implode(', ', $changees);
            }
            if ($ecarts) {
                $passes[] = ($route->getName() ?: $route->uri()) . " ({$methode} → {$reponse->getStatusCode()}) : " . implode(' ; ', $ecarts);
                DB::table('entreprises')->where('id', $entrepriseId)->update($avantEntreprise);
            }
        }

        $this->assertGreaterThan(200, $essais);
        $this->assertSame([], $passes, "Champs réservés passés par un formulaire :\n" . implode("\n", $passes));
    }

    /**
     * Les paramètres de l'entreprise, avec un formulaire complet : l'épreuve
     * générale ci-dessus s'arrête souvent à la validation, celle-ci passe.
     */
    public function test_les_parametres_enregistrent_sans_rien_s_accorder(): void
    {
        $entreprise = $this->moi['entreprise'];
        $avant = $this->reservees($entreprise->id);
        $timbre = (bool) $entreprise->timbre_quittance;

        $this->connecter($this->moi['admin'])
            ->put(route('admin.entreprise.parametres.enregistrer'), $this->injection() + [
                'nom' => $entreprise->nom, 'adresse' => 'Plateau, rue des Essais', 'regime_imposition' => 'RNI',
                'comptabilite_stock_active' => '0', 'comptabilite_stock_quotidienne' => '0', 'comptabilite_stock_periode_mois' => 3,
                'comptaflow_mode_deversement' => 'manuel', 'timbre_quittance' => $timbre ? '0' : '1',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('Plateau, rue des Essais', $entreprise->fresh()->adresse, 'Le formulaire enregistre ce qui lui revient.');
        $this->assertEquals($avant, $this->reservees($entreprise->id), 'Rien de ce que la plateforme accorde ne change.');
        $this->assertSame($timbre, (bool) $entreprise->fresh()->timbre_quittance, 'Le timbre est un réglage de la plateforme.');
        $this->assertSame('admin', $this->moi['admin']->fresh()->role);
    }
}
