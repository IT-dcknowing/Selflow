{{-- Étapes numérotées. `$etapes` : liste de phrases (texte simple). --}}
@if(! empty($titre))
    <div style="font-size:16px;font-weight:bold;color:#002B5C;margin:0 0 10px;">{{ $titre }}</div>
@endif
<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:0 0 20px;">
    @foreach($etapes as $etape)
        <tr>
            <td width="34" style="width:34px;padding:6px 0;vertical-align:top;">
                <div style="width:24px;height:24px;line-height:24px;border-radius:12px;background:#1d4ed8;color:#ffffff;font-size:12px;font-weight:bold;text-align:center;">{{ $loop->iteration }}</div>
            </td>
            <td style="padding:7px 0;font-size:14.5px;color:#334155;line-height:1.55;vertical-align:top;">{{ $etape }}</td>
        </tr>
    @endforeach
</table>
