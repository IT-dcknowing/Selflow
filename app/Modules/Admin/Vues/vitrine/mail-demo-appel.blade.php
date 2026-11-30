<!DOCTYPE html>
<html lang="fr">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Démonstration Selflow</title></head>
<body style="margin:0;padding:0;background:#f1f5f9;font-family:Arial,Helvetica,sans-serif;color:#0f172a;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f1f5f9;padding:24px 12px;">
<tr><td align="center">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border-radius:14px;overflow:hidden;">
    <tr><td style="background:#050b1f;padding:22px 28px;color:#ffffff;font-size:20px;font-weight:bold;">Selflow <span style="font-weight:normal;color:#93c5fd;font-size:14px;">· démonstration</span></td></tr>
    @if($quand)
    <tr><td style="padding:22px 28px 0;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eff6ff;border:1px solid #bfdbfe;border-radius:12px;">
            <tr><td style="padding:14px 18px;font-size:15px;color:#1e3a8a;">
                <strong>Votre rendez-vous en visio</strong><br>
                {{ ucfirst($quand->locale('fr')->translatedFormat('l j F Y')) }} à {{ $quand->format('H\hi') }}
                @if(!empty($reglages['visio']))<br><a href="{{ $reglages['visio'] }}" style="color:#1d4ed8;">Rejoindre la visio</a>@endif
            </td></tr>
        </table>
    </td></tr>
    @endif
    <tr><td style="padding:22px 28px;font-size:15px;line-height:1.7;color:#334155;">
        @foreach($paragraphes as $p)
            <p style="margin:0 0 14px;">{!! nl2br(e($p)) !!}</p>
        @endforeach
    </td></tr>
    <tr><td style="padding:18px 28px;background:#f8fafc;border-top:1px solid #e2e8f0;font-size:13px;line-height:1.7;color:#475569;">
        <strong style="color:#0f172a;">DC-Knowing, éditeur de Selflow</strong><br>
        Téléphone : {{ $reglages['telephone'] }}<br>
        Adresse : {{ $reglages['adresse'] }}
    </td></tr>
</table>
</td></tr>
</table>
</body>
</html>
