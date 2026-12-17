<?php

namespace Tests\Feature\Securite;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Securite\Concerns\DeuxEntreprisesCompletes;
use Tests\TestCase;

/**
 * Le script glissé dans un nom (17/12/2026).
 *
 * Un caissier, un client du portail, une entreprise à l'inscription saisit
 * un nom qui contient du HTML : client, article, fournisseur, famille, site,
 * membre du personnel, entreprise. Chaque écran qui l'affiche — pour
 * l'administrateur, le caissier, et la plateforme qui voit toutes les
 * entreprises — doit le montrer comme du texte, jamais l'exécuter.
 */
class XssStockeeTest extends TestCase
{
    use RefreshDatabase;
    use DeuxEntreprisesCompletes;

    /** Deux formes : une balise, et une sortie d'attribut. */
    private const CHARGES = ['<img src=x onerror=alert(7331)>', '"><svg onload=alert(7332)>'];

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

        [$balise, $attribut] = self::CHARGES;
        $m = $this->moi;
        DB::table('clients')->where('id', $m['client']->id)->update(['nom' => 'Client ' . $balise, 'adresse' => $attribut]);
        DB::table('produits')->where('id', $m['produit']->id)->update(['nom' => 'Article ' . $balise, 'reference' => 'REF' . $attribut]);
        DB::table('fournisseurs')->where('id', $m['fournisseur']->id)->update(['nom' => 'Fournisseur ' . $balise]);
        DB::table('categories')->where('id', $m['categorie']->id)->update(['nom' => 'Famille ' . $attribut]);
        DB::table('points_de_vente')->where('id', $m['site']->id)->update(['nom' => 'Site ' . $balise, 'responsable' => $attribut]);
        DB::table('utilisateurs')->where('id', $m['caissier']->id)->update(['nom' => 'Caissier ' . $balise, 'prenom' => $attribut]);
        DB::table('entreprises')->where('id', $m['entreprise']->id)->update(['nom' => 'ATTAQUANT ' . $balise, 'adresse' => $attribut]);
    }

    /** @return Route[] */
    private function ecrans(bool $plateforme): array
    {
        $ecrans = [];
        foreach (app('router')->getRoutes() as $route) {
            $nom = (string) $route->getName();
            $uri = $route->uri();
            $middleware = $route->gatherMiddleware();
            if (! in_array('GET', $route->methods(), true) || self::horsDePortee($route) || str_starts_with($uri, 'api/')
                || ! in_array('auth', $middleware, true)
                || in_array($uri, ['deconnexion', 'logout', 'assistance/quitter'], true)) {
                continue;
            }
            if ((str_starts_with($nom, 'superadmin.') || str_starts_with($uri, 'superadmin')) === $plateforme) {
                $ecrans[] = $route;
            }
        }

        return $ecrans;
    }

    /** @return string[] Les écrans HTML où une charge ressort telle quelle. */
    private function executees($compte, array $monde, array $ecrans): array
    {
        $trouvees = [];
        foreach ($ecrans as $route) {
            $this->connecter($compte);
            $reponse = $this->get(preg_replace('#/\{\w+\?\}#', '', $this->adresse($route, $monde)));
            if (! str_contains((string) $reponse->headers->get('Content-Type'), 'html')) {
                continue;
            }
            try {
                $contenu = (string) $reponse->getContent();
            } catch (\Throwable) {
                continue;
            }
            // Une chaîne JSON dans un bloc <script> n'est pas du HTML : le
            // `</script>` y est toujours échappé (`<\/script>`). Ce qu'en fait
            // le script (innerHTML) relève de l'écran lui-même ; les cas
            // connus sont éprouvés à part.
            $contenu = preg_replace('#<script\b[^>]*>.*?</script>#is', '', $contenu);
            foreach (self::CHARGES as $charge) {
                if (str_contains($contenu, $charge)) {
                    $trouvees[] = ($route->getName() ?: $route->uri()) . ' : ' . $charge;
                }
            }
        }

        return $trouvees;
    }

    public function test_aucun_ecran_de_l_administrateur_n_execute_un_nom(): void
    {
        $trouvees = $this->executees($this->moi['admin'], $this->moi, $this->ecrans(false));
        $this->assertSame([], $trouvees, "Noms rendus sans échappement :\n" . implode("\n", $trouvees));
    }

    public function test_aucun_ecran_du_caissier_n_execute_un_nom(): void
    {
        $trouvees = $this->executees($this->moi['caissier'], $this->moi, $this->ecrans(false));
        $this->assertSame([], $trouvees, "Noms rendus sans échappement :\n" . implode("\n", $trouvees));
    }

    public function test_aucun_ecran_de_la_plateforme_n_execute_le_nom_d_une_entreprise(): void
    {
        // La plateforme voit l'entreprise qui a piégé ses noms.
        $trouvees = $this->executees($this->superadmin, $this->moi, $this->ecrans(true));
        $this->assertSame([], $trouvees, "Noms rendus sans échappement :\n" . implode("\n", $trouvees));
    }

    public function test_les_noms_sont_bien_affiches_comme_du_texte(): void
    {
        // Sans quoi l'épreuve ne prouverait rien : la charge est à l'écran,
        // échappée.
        $this->connecter($this->moi['admin'])->get(route('admin.clients.index'))
            ->assertOk()->assertSee('Client ' . self::CHARGES[0]);
    }

    public function test_la_saisie_d_un_achat_ne_glisse_pas_un_nom_d_article_dans_ses_lignes(): void
    {
        // Le script de l'écran place le nom de l'article tel quel dans le
        // HTML de la ligne (innerHTML) : il doit lui arriver échappé.
        $contenu = (string) $this->connecter($this->moi['admin'])->get(route('admin.achats.nouveau'))->assertOk()->getContent();
        preg_match('#const produits = (\[.*?\]);#s', $contenu, $m);
        $this->assertNotEmpty($m, 'La liste des articles est bien dans la page.');
        $this->assertStringNotContainsString('<img', $m[1]);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(7331)&gt;', json_decode($m[1], true)[0]['nom']);
    }

    public function test_la_fenetre_de_details_de_la_plateforme_ne_glisse_aucun_texte_de_l_entreprise(): void
    {
        // Le script de la fenêtre « Détails » place les secteurs et toutes
        // les autres informations de l'entreprise dans son HTML (innerHTML).
        // Ces textes, l'entreprise les saisit : ils doivent arriver échappés.
        DB::table('entreprises')->where('id', $this->moi['entreprise']->id)->update([
            'secteur_activite' => json_encode([self::CHARGES[0]]),
            'gerant_nom' => self::CHARGES[0],
        ]);

        $contenu = (string) $this->connecter($this->superadmin)->get(route('superadmin.entreprises'))->assertOk()->getContent();
        preg_match_all('#ouvrirModalDetails\((.*?), \d+, \d+, \d+\)"#', $contenu, $m);
        $donnees = collect($m[1])->map(fn ($j) => json_decode(html_entity_decode($j, ENT_QUOTES | ENT_HTML5), true))
            ->first(fn ($d) => is_array($d) && ($d['id'] ?? null) === $this->moi['entreprise']->id);

        $this->assertIsArray($donnees);
        $this->assertSame([e(self::CHARGES[0])], $donnees['secteur_activite']);
        $this->assertSame(e(self::CHARGES[0]), $donnees['gerant_nom']);
        $this->assertSame(e(self::CHARGES[1]), $donnees['adresse']);
        // Ce que le script écrit comme du texte reste tel quel.
        $this->assertSame('ATTAQUANT ' . self::CHARGES[0], $donnees['nom']);
        $this->assertArrayNotHasKey('comptaflow_sync_key', $donnees);
    }
}
