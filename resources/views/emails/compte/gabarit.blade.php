{{--
    Gabarit commun des courriels de compte (réinitialisation, ouverture,
    inscription, alertes). Tableaux imbriqués et styles portés par les
    balises : Outlook rend avec le moteur de Word, Gmail retire les feuilles
    de style. Nouveau dessin le 17/12/2026 : logo en tête, carte blanche à
    liseré bleu, pastille d'état facultative (`@section('badge')`), encadré
    récapitulatif (`emails.compte.recap`) et étapes numérotées
    (`emails.compte.etapes`).
--}}
<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%"
    style="background:#eef2f7;margin:0;padding:28px 0 36px;font-family:Arial,Helvetica,sans-serif;">
    <tr>
        <td align="center" style="padding:0 12px;">
            <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:0 auto 20px;">
                <tr>
                    <td style="vertical-align:middle;padding-right:12px;">
                        <img src="{{ asset('images/selflow/logo-bleu.png') }}" width="44" height="44" alt="Selflow"
                            style="display:block;width:44px;height:44px;border:0;">
                    </td>
                    <td style="vertical-align:middle;font-size:21px;font-weight:bold;color:#002B5C;letter-spacing:2px;">SELFLOW</td>
                </tr>
            </table>
            <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="600"
                style="max-width:600px;width:100%;background:#ffffff;border-radius:14px;overflow:hidden;border:1px solid #dde3ec;">
                <tr>
                    <td style="height:6px;line-height:6px;font-size:0;background:#002B5C;background-image:linear-gradient(90deg,#1d4ed8,#002B5C);">&nbsp;</td>
                </tr>
                <tr>
                    <td style="padding:30px 34px 6px;">
                        @hasSection('badge')
                            <div style="margin:0 0 16px;">@yield('badge')</div>
                        @endif
                        <h1 style="margin:0 0 18px;font-size:23px;line-height:1.3;color:#002B5C;font-weight:bold;">@yield('titre')</h1>
                        @yield('corps')
                    </td>
                </tr>
                <tr>
                    <td style="padding:18px 34px 26px;">
                        <div style="border-top:1px solid #e2e8f0;padding-top:16px;font-size:12px;color:#94a3b8;line-height:1.7;">
                            <strong style="color:#64748b;">Nous ne vous demanderons jamais votre mot de passe</strong>, ni par courriel,
                            ni par téléphone. Aucun mot de passe ne figure dans ce message.
                        </div>
                    </td>
                </tr>
            </table>
            <p style="margin:18px 0 0;font-size:12px;color:#94a3b8;line-height:1.7;text-align:center;">
                Courriel envoyé automatiquement par Selflow.<br>
                © {{ now()->year }} Selflow — Ventes, stock et factures normalisées · DC-Knowing
            </p>
        </td>
    </tr>
</table>
