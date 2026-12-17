<?php

namespace Tests\Feature;

use App\Modules\Admin\Modeles\ParametrePlateforme;
use App\Modules\Admin\Services\AlerteSuperadminService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Les alertes de la plateforme vers DC-Knowing (16/10/2026). */
class AlerteSuperadminTest extends TestCase
{
    use RefreshDatabase;

    public function test_sans_configuration_les_courriels_du_cabinet_sont_retenus(): void
    {
        $this->assertContains('it.dcknowing@gmail.com', AlerteSuperadminService::courriels());
    }

    public function test_les_destinataires_configures_priment(): void
    {
        ParametrePlateforme::ecrire(ParametrePlateforme::ALERTES_EMAILS, "a@dc.com\nb@dc.com\npas-un-email");
        $this->assertSame(['a@dc.com', 'b@dc.com'], AlerteSuperadminService::courriels());
    }

    public function test_alerter_envoie_un_courriel_aux_destinataires(): void
    {
        Mail::fake();
        ParametrePlateforme::ecrire(ParametrePlateforme::ALERTES_EMAILS, 'alerte@dc.com');

        AlerteSuperadminService::alerter(AlerteSuperadminService::PAIEMENT, 'Paiement', "Entreprise : Axenova\nMontant : 25000");

        Mail::assertSent(\App\Mail\AlerteSuperadminCourriel::class, function ($mail) {
            $rendu = $mail->render();

            return $mail->hasTo('alerte@dc.com')
                && str_contains($mail->envelope()->subject, 'Paiement')
                && str_contains($rendu, 'Axenova')
                && str_contains($rendu, '#002B5C');
        });
    }

    public function test_whatsapp_part_au_relais_quand_il_est_configure(): void
    {
        Mail::fake();
        Http::fake(['relais.test/*' => Http::response(['ok' => true])]);
        ParametrePlateforme::ecrire(ParametrePlateforme::ALERTES_WHATSAPP, '+225 07 00 00 00 00');
        ParametrePlateforme::ecrire(ParametrePlateforme::ALERTES_WHATSAPP_WEBHOOK, 'https://relais.test/envoyer');

        AlerteSuperadminService::alerter(AlerteSuperadminService::ATTAQUE, 'Attaque', 'corps');

        Http::assertSent(fn ($r) => str_contains($r->url(), 'relais.test')
            && $r['message'] !== null
            && in_array('+225 07 00 00 00 00', $r['numeros'], true));
    }

    public function test_une_alerte_qui_echoue_ne_leve_jamais(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp down'));
        $this->expectNotToPerformAssertions();
        AlerteSuperadminService::alerter(AlerteSuperadminService::PANNE, 'x', 'y');
    }
}
