@extends('emails.compte.gabarit')

@if($badge)
    @section('badge')
        @include('emails.compte.badge', ['ton' => $badge['ton'], 'texte' => $badge['texte']])
    @endsection
@endif

@section('titre', $titre)

@section('corps')
    @if($rangees !== [])
        @include('emails.compte.recap', ['titre' => $titreRecap, 'rangees' => $rangees])
    @endif
    @foreach($textes as $texte)
        <p style="margin:0 0 16px;font-size:14.5px;color:#334155;line-height:1.7;">{{ $texte }}</p>
    @endforeach
    @if($lien)
        @include('emails.compte.bouton', ['adresse' => $lien['adresse'], 'libelle' => $lien['libelle']])
    @endif
@endsection
