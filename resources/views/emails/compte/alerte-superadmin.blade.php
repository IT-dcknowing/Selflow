@extends('emails.compte.gabarit')

@section('titre', $titre)

@section('corps')
    @if($rangees !== [])
        <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%"
            style="border:1px solid #e2e8f0;border-radius:10px;margin:0 0 20px;border-collapse:separate;">
            @foreach($rangees as $rangee)
                <tr>
                    <td style="padding:11px 16px;font-size:13px;color:#64748b;width:38%;vertical-align:top;{{ $loop->last ? '' : 'border-bottom:1px solid #f1f5f9;' }}">{{ $rangee['libelle'] }}</td>
                    <td style="padding:11px 16px;font-size:14px;color:#1e293b;font-weight:bold;vertical-align:top;{{ $loop->last ? '' : 'border-bottom:1px solid #f1f5f9;' }}">{{ $rangee['valeur'] }}</td>
                </tr>
            @endforeach
        </table>
    @endif
    @foreach($textes as $texte)
        <p style="margin:0 0 14px;font-size:14px;color:#475569;line-height:1.7;">{{ $texte }}</p>
    @endforeach
    @if($lien)
        @include('emails.compte.bouton', ['adresse' => $lien['adresse'], 'libelle' => $lien['libelle']])
    @endif
@endsection
