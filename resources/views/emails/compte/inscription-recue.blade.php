@extends('emails.compte.gabarit')

@section('titre', 'Votre inscription est bien reçue')

@section('corps')
    <p style="margin:0 0 16px;font-size:15px;color:#1e293b;line-height:1.6;">Bonjour{{ $prenom ? ' ' . $prenom : '' }},</p>
    <p style="margin:0 0 20px;font-size:14px;color:#475569;line-height:1.7;">
        Merci de votre confiance. Votre demande d'inscription à Selflow a bien été enregistrée.
        Notre équipe la vérifie en ce moment.
    </p>
    <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%"
        style="background:#eff6ff;border:1px solid #bfdbfe;border-radius:10px;margin:0 0 22px;">
        <tr>
            <td style="padding:16px 18px;font-size:14px;color:#1e3a8a;line-height:1.8;">
                <strong>La suite</strong><br>
                1.&nbsp;Notre équipe valide votre inscription.<br>
                2.&nbsp;Vous recevez un courriel dès que votre espace est ouvert.<br>
                @if($viaGoogle)
                    3.&nbsp;Vous vous connectez avec le bouton «&nbsp;Se connecter avec Google&nbsp;», avec ce même compte Google.
                @else
                    3.&nbsp;Vous vous connectez avec votre adresse et le mot de passe choisi à l'inscription.
                @endif
            </td>
        </tr>
    </table>
    <p style="margin:0 0 6px;font-size:13px;color:#475569;line-height:1.7;">
        Adresse enregistrée&nbsp;: <strong>{{ $adresse }}</strong>
    </p>
    <p style="margin:0 0 6px;font-size:12.5px;color:#64748b;line-height:1.6;">
        Une question en attendant&nbsp;? Répondez simplement à ce courriel.
    </p>
    <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%"
        style="background:#fffbeb;border:1px solid #fcd34d;border-radius:10px;margin:18px 0 0;">
        <tr>
            <td style="padding:14px 18px;font-size:12.5px;color:#92400e;line-height:1.7;">
                <strong>Vous n'êtes pas à l'origine de cette demande&nbsp;?</strong> Répondez à ce message : nous l'annulerons.
            </td>
        </tr>
    </table>
@endsection
