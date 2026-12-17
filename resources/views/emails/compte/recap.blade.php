{{--
    Encadré récapitulatif. `$rangees` : liste de ['libelle', 'valeur',
    'ton' facultatif : attente, ok, alerte].
--}}
@php
    $couleurs = ['attente' => '#b45309', 'ok' => '#15803d', 'alerte' => '#b91c1c'];
@endphp
<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%"
    style="background:#f7f9fc;border:1px solid #e2e8f0;border-radius:12px;margin:0 0 22px;border-collapse:separate;">
    <tr>
        <td style="padding:16px 20px 6px;">
            @if(! empty($titre))
                <div style="font-size:11.5px;font-weight:bold;color:#64748b;letter-spacing:1px;text-transform:uppercase;margin:0 0 6px;">{{ $titre }}</div>
            @endif
            <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%">
                @foreach($rangees as $rangee)
                    <tr>
                        <td style="padding:10px 0;font-size:13.5px;color:#64748b;vertical-align:top;{{ $loop->last ? '' : 'border-bottom:1px solid #e8edf3;' }}">{{ $rangee['libelle'] }}</td>
                        <td align="right" style="padding:10px 0 10px 12px;font-size:14px;font-weight:bold;vertical-align:top;color:{{ $couleurs[$rangee['ton'] ?? ''] ?? '#0f172a' }};{{ $loop->last ? '' : 'border-bottom:1px solid #e8edf3;' }}">{{ $rangee['valeur'] }}</td>
                    </tr>
                @endforeach
            </table>
        </td>
    </tr>
</table>
