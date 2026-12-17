@extends('emails.compte.gabarit')

@section('titre', 'Votre inscription est prise en compte')

@section('corps')
    <p style="margin:0 0 16px;font-size:15px;color:#1e293b;line-height:1.6;">Bonjour{{ $prenom ? ' ' . $prenom : '' }},</p>
    <p style="margin:0 0 20px;font-size:14px;color:#475569;line-height:1.7;">
        Merci de votre confiance. Votre demande d'inscription à Selflow
        @if($nomEntreprise)
            pour <strong style="color:#1e293b;">{{ $nomEntreprise }}</strong>
        @endif
        est bien prise en compte. Elle est en cours de validation par notre équipe.
    </p>
    <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%"
        style="border:1px solid #e2e8f0;border-radius:10px;margin:0 0 20px;border-collapse:separate;">
        @if($nomEntreprise)
            <tr>
                <td style="padding:11px 16px;font-size:13px;color:#64748b;width:38%;border-bottom:1px solid #f1f5f9;">Entreprise</td>
                <td style="padding:11px 16px;font-size:14px;color:#1e293b;font-weight:bold;border-bottom:1px solid #f1f5f9;">{{ $nomEntreprise }}</td>
            </tr>
        @endif
        @if($pack)
            <tr>
                <td style="padding:11px 16px;font-size:13px;color:#64748b;width:38%;border-bottom:1px solid #f1f5f9;">Pack demandé</td>
                <td style="padding:11px 16px;font-size:14px;color:#1e293b;font-weight:bold;border-bottom:1px solid #f1f5f9;">{{ $pack }}</td>
            </tr>
        @endif
        <tr>
            <td style="padding:11px 16px;font-size:13px;color:#64748b;width:38%;border-bottom:1px solid #f1f5f9;">Identifiant</td>
            <td style="padding:11px 16px;font-size:14px;color:#1e293b;font-weight:bold;border-bottom:1px solid #f1f5f9;">{{ $adresse }}</td>
        </tr>
        <tr>
            <td style="padding:11px 16px;font-size:13px;color:#64748b;width:38%;">Statut</td>
            <td style="padding:11px 16px;font-size:14px;color:#b45309;font-weight:bold;">En cours de validation</td>
        </tr>
    </table>
    <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%"
        style="background:#eff6ff;border:1px solid #bfdbfe;border-radius:10px;margin:0 0 20px;">
        <tr>
            <td style="padding:16px 18px;font-size:14px;color:#1e3a8a;line-height:1.8;">
                <strong>La suite</strong><br>
                1.&nbsp;Notre équipe vérifie votre demande.<br>
                2.&nbsp;Vous recevez un courriel dès que votre espace est ouvert.<br>
                @if($viaGoogle)
                    3.&nbsp;Vous vous connectez avec le bouton «&nbsp;Se connecter avec Google&nbsp;», avec ce même compte Google.
                @else
                    3.&nbsp;Vous vous connectez avec votre adresse et le mot de passe choisi à l'inscription.
                @endif
            </td>
        </tr>
    </table>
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
