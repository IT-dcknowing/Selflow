<?php

namespace Tests\Feature;

use App\Mail\LienReinitialisationMotDePasse;
use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Le lien de réinitialisation est construit sur l'adresse de l'application
 * (17/12/2026), jamais sur l'en-tête Host de la requête.
 *
 * Une demande envoyée avec un Host pirate mettait dans le courriel de la
 * victime un lien vers le serveur de l'attaquant : au premier clic, il
 * recevait le jeton et changeait le mot de passe.
 */
class LienDeReinitialisationTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_en_tete_host_pirate_ne_change_pas_l_adresse_du_lien(): void
    {
        config(['app.url' => 'https://selflow.exemple.ci']);
        Mail::fake();

        $entreprise = Entreprise::create(['nom' => 'Axenova']);
        Utilisateur::create([
            'entreprise_id' => $entreprise->id, 'nom' => 'Assem', 'prenom' => 'Eve',
            'email' => 'eve@axenova.ci', 'password' => bcrypt('ancien-mot-de-passe'),
            'role' => 'admin', 'statut' => 'actif',
        ]);

        $this->post('http://pirate.exemple.invalid/mot-de-passe/oublie', ['email' => 'eve@axenova.ci'], ['Host' => 'pirate.exemple.invalid']);

        Mail::assertSent(LienReinitialisationMotDePasse::class, function ($m) {
            $this->assertStringStartsWith('https://selflow.exemple.ci/mot-de-passe/reinitialiser/', $m->lien);
            $this->assertStringNotContainsString('pirate', $m->lien);

            return true;
        });
    }
}
