@extends('emails.compte.gabarit')

@section('badge')
    @include('emails.compte.badge', ['ton' => 'info', 'texte' => 'Portail FNE'])
@endsection

@section('titre', $annonce)

@section('corps')
    @if($essai)
        <p style="margin:0 0 14px;font-size:13.5px;color:#b45309;line-height:1.6;">Message d'essai&nbsp;: les nombres ci-dessous sont un exemple.</p>
    @endif
    <p style="margin:0 0 14px;font-size:15px;color:#1e293b;line-height:1.6;">Bonjour{{ $prenom ? ' ' . $prenom : '' }},</p>
    <p style="margin:0 0 22px;font-size:15px;color:#334155;line-height:1.7;">
        Selflow a récupéré {{ $annonce }} pour
        <strong style="color:#002B5C;">{{ $nomEntreprise }}</strong> sur le portail de la DGI depuis le dernier relevé.
    </p>

    @include('emails.compte.recap', [
        'titre' => 'Relevé du ' . $releve,
        'rangees' => $rangees,
    ])

    @if($autreEntreprise)
        <p style="margin:0 0 16px;font-size:13.5px;color:#64748b;line-height:1.7;">
            Votre compte est en ce moment sur une autre entreprise du groupe&nbsp;: passez sur {{ $nomEntreprise }}
            avec «&nbsp;Changer d'entreprise&nbsp;» pour voir ces factures.
        </p>
    @endif

    @include('emails.compte.bouton', ['adresse' => $lien, 'libelle' => 'Voir les factures'])

    <p style="margin:0 0 4px;font-size:13px;color:#94a3b8;line-height:1.7;">
        Vous recevez ce message parce que vous êtes administrateur de {{ $nomEntreprise }} dans Selflow. Sans nouvelle facture, aucun message n'est envoyé.
    </p>
@endsection
